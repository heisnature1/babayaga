<?php
/**
 * Tournament engine: bracket generation, result reporting, verification, advancement,
 * settlement, prize accounting and leaderboard updates.
 */

function match_code(): string { return '#' . rand_code(2, 'ABCDEFGHJKLMNPQRSTUVWXYZ') . rand_code(4, '0123456789'); }

function round_name(int $round, int $totalRounds, bool $elim): string
{
    if (!$elim) return 'Round ' . $round;
    $left = $totalRounds - $round;
    return [0 => 'Final', 1 => 'Semi-finals', 2 => 'Quarter-finals'][$left] ?? 'Round of ' . (2 ** ($left + 1));
}

function create_round(int $tid, int $round, string $name): int
{
    q('INSERT INTO tournament_brackets (tournament_id, round_no, round_name) VALUES (?,?,?) ON DUPLICATE KEY UPDATE round_name = VALUES(round_name)', [$tid, $round, $name]);
    return (int)val('SELECT id FROM tournament_brackets WHERE tournament_id = ? AND round_no = ?', [$tid, $round]);
}

function insert_match(int $tid, int $bracketId, int $round, int $no, ?int $p1, ?int $p2, string $when, bool $third = false): int
{
    do { $code = match_code(); } while (val('SELECT id FROM matches WHERE code = ?', [$code]));
    $status = ($p1 && $p2) ? 'scheduled' : 'pending';
    q('INSERT INTO matches (code, tournament_id, bracket_id, round_no, match_no, is_third_place, player1_id, player2_id, scheduled_at, status) VALUES (?,?,?,?,?,?,?,?,?,?)',
      [$code, $tid, $bracketId, $round, $no, $third ? 1 : 0, $p1, $p2, $when, $status]);
    return (int)db()->lastInsertId();
}

function round_time(array $t, int $round): string
{
    $gap = (int)setting('match_interval_minutes', '60');
    return date('Y-m-d H:i:s', strtotime($t['starts_at']) + ($round - 1) * $gap * 60);
}

/** Generate matches for a tournament. Returns number of matches created. */
function engine_generate(int $tid): int
{
    $t = row('SELECT * FROM tournaments WHERE id = ?', [$tid]);
    if (!$t) throw new RuntimeException('Tournament not found.');
    if (!in_array($t['status'], ['open', 'closed'], true)) throw new RuntimeException('Brackets can only be generated for open/closed tournaments.');
    if ((int)val('SELECT COUNT(*) FROM matches WHERE tournament_id = ?', [$tid]) > 0) throw new RuntimeException('Matches already exist for this tournament.');
    $players = array_map('intval', array_column(rows("SELECT user_id FROM tournament_participants WHERE tournament_id = ? AND status = 'active'", [$tid]), 'user_id'));
    if (count($players) < max(2, (int)$t['min_participants'])) throw new RuntimeException('Not enough confirmed participants (' . count($players) . ' / min ' . $t['min_participants'] . ').');
    shuffle($players);
    foreach ($players as $i => $p) q('UPDATE tournament_participants SET seed = ? WHERE tournament_id = ? AND user_id = ?', [$i + 1, $tid, $p]);

    $pdo = db(); $pdo->beginTransaction();
    try {
        $created = match ($t['format']) {
            'round_robin', 'league' => gen_round_robin($t, $players),
            'swiss' => gen_swiss_round($t, 1),
            default => gen_single_elim($t, $players), // double elimination uses the same main bracket (see README)
        };
        q("UPDATE tournaments SET status = 'live' WHERE id = ?", [$tid]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }

    foreach (rows("SELECT * FROM matches WHERE tournament_id = ? AND status = 'scheduled'", [$tid]) as $m) notify_match_assigned($m, $t);
    foreach ($players as $p) lb_bump($p, (int)$t['game_id'], ['tournaments_played' => 1, 'points' => 1]);
    audit('bracket_generated', 'tournaments', $tid, ['matches' => $created, 'format' => $t['format']]);
    return $created;
}

function gen_single_elim(array $t, array $players): int
{
    $tid = (int)$t['id']; $n = count($players);
    $size = 1; while ($size < $n) $size *= 2;
    $R = (int)log($size, 2);
    $ids = []; $count = 0;
    // Build from the final backwards so next_match ids are known.
    for ($r = $R; $r >= 1; $r--) {
        $br = create_round($tid, $r, round_name($r, $R, true));
        $mCount = $size >> $r;
        for ($i = 1; $i <= $mCount; $i++) {
            $ids[$r][$i] = insert_match($tid, $br, $r, $i, null, null, round_time($t, $r));
            $count++;
            if ($r < $R) q('UPDATE matches SET next_match_id = ?, next_slot = ? WHERE id = ?', [$ids[$r + 1][(int)ceil($i / 2)], ($i % 2) ? 1 : 2, $ids[$r][$i]]);
        }
    }
    if ($R >= 2) { // third-place play-off between semi-final losers
        $br = create_round($tid, $R, round_name($R, $R, true));
        $third = insert_match($tid, $br, $R, 2, null, null, round_time($t, $R), true);
        $count++;
        q('UPDATE matches SET loser_next_match_id = ?, loser_next_slot = 1 WHERE id = ?', [$third, $ids[$R - 1][1]]);
        q('UPDATE matches SET loser_next_match_id = ?, loser_next_slot = 2 WHERE id = ?', [$third, $ids[$R - 1][2]]);
    }
    // Seed round 1: every match gets a player1; extra players fill player2; empty player2 = bye.
    $m1 = $size / 2;
    for ($i = 1; $i <= $m1; $i++) {
        $p1 = $players[$i - 1];
        $p2 = $players[$m1 + $i - 1] ?? null;
        q('UPDATE matches SET player1_id = ?, player2_id = ?, status = ? WHERE id = ?', [$p1, $p2, $p2 ? 'scheduled' : 'pending', $ids[1][$i]]);
    }
    for ($i = 1; $i <= $m1; $i++) {
        $m = row('SELECT * FROM matches WHERE id = ?', [$ids[1][$i]]);
        if (!$m['player2_id']) complete_match((int)$m['id'], (int)$m['player1_id'], null, null, null, true, false);
    }
    return $count;
}

function gen_round_robin(array $t, array $players): int
{
    $tid = (int)$t['id'];
    if (count($players) % 2) $players[] = null; // bye
    $n = count($players); $rounds = $n - 1; $count = 0;
    for ($r = 1; $r <= $rounds; $r++) {
        $br = create_round($tid, $r, 'Matchday ' . $r);
        $no = 1;
        for ($i = 0; $i < $n / 2; $i++) {
            $a = $players[$i]; $b = $players[$n - 1 - $i];
            if ($a && $b) { insert_match($tid, $br, $r, $no++, $a, $b, round_time($t, $r)); $count++; }
        }
        $fixed = array_shift($players); $last = array_pop($players); array_unshift($players, $last); array_unshift($players, $fixed); // circle method
    }
    return $count;
}

function swiss_total_rounds(array $t): int
{
    $n = confirmed_count((int)$t['id']);
    return (int)($t['swiss_rounds'] ?: max(1, (int)ceil(log(max(2, $n), 2))));
}

function gen_swiss_round(array $t, int $round): int
{
    $tid = (int)$t['id'];
    $br = create_round($tid, $round, 'Swiss Round ' . $round);
    $ps = rows("SELECT user_id, points FROM tournament_participants WHERE tournament_id = ? AND status = 'active' ORDER BY points DESC, RAND()", [$tid]);
    $played = [];
    foreach (rows('SELECT player1_id a, player2_id b FROM matches WHERE tournament_id = ?', [$tid]) as $m) { $played[$m['a'] . '-' . $m['b']] = 1; $played[$m['b'] . '-' . $m['a']] = 1; }
    $pool = array_map(fn($p) => (int)$p['user_id'], $ps);
    $no = 1; $count = 0;
    while (count($pool) > 1) {
        $a = array_shift($pool); $pick = 0;
        foreach ($pool as $k => $b) if (!isset($played["$a-$b"])) { $pick = $k; break; }
        $b = $pool[$pick]; array_splice($pool, $pick, 1);
        insert_match($tid, $br, $round, $no++, $a, $b, round_time($t, $round)); $count++;
    }
    if ($pool) { // bye = free win
        $id = insert_match($tid, $br, $round, $no, $pool[0], null, round_time($t, $round)); $count++;
        complete_match($id, $pool[0], null, null, null, true, false);
    }
    return $count;
}

function notify_match_assigned(array $m, array $t): void
{
    foreach ([$m['player1_id'], $m['player2_id']] as $p) if ($p) {
        $opp = (int)($p == $m['player1_id'] ? $m['player2_id'] : $m['player1_id']);
        $oppName = val('SELECT username FROM users WHERE id = ?', [$opp]);
        notify((int)$p, 'match', 'Match assigned ' . $m['code'], 'You face ' . $oppName . ' in ' . $t['name'] . ' — ' . fmt_date($m['scheduled_at']) . '.', 'match.php?id=' . $m['id'], 'app,sms');
    }
}

/** Put a player into a slot of a later match and schedule it if both slots filled. */
function place_in_match(int $matchId, int $slot, int $userId): void
{
    q('UPDATE matches SET player' . ($slot === 1 ? '1' : '2') . '_id = ? WHERE id = ?', [$userId, $matchId]);
    $m = row('SELECT * FROM matches WHERE id = ?', [$matchId]);
    if ($m['player1_id'] && $m['player2_id'] && $m['status'] === 'pending') {
        q("UPDATE matches SET status = 'scheduled' WHERE id = ?", [$matchId]);
        $m['status'] = 'scheduled';
        notify_match_assigned($m, row('SELECT * FROM tournaments WHERE id = ?', [$m['tournament_id']]));
    }
}

// ------------------------------------------------------------------------- result reporting
function submit_result(int $matchId, int $userId, int $my, int $opp, ?string $evidence, string $note): string
{
    $m = row('SELECT m.*, t.format, t.name tname FROM matches m JOIN tournaments t ON t.id = m.tournament_id WHERE m.id = ?', [$matchId]);
    if (!$m) throw new RuntimeException('Match not found.');
    if ($userId != $m['player1_id'] && $userId != $m['player2_id']) throw new RuntimeException('You are not a player in this match.');
    if (!in_array($m['status'], ['scheduled', 'live', 'awaiting_confirmation'], true)) throw new RuntimeException('Results cannot be submitted for this match now (' . label($m['status']) . ').');
    if ($my < 0 || $opp < 0 || $my > 99 || $opp > 99) throw new RuntimeException('Enter valid scores.');
    $elim = in_array($m['format'], ['single_elimination', 'double_elimination'], true);
    if ($elim && $my === $opp) throw new RuntimeException('Knockout matches need a winner — include extra time / penalties in the score.');
    if (setting('evidence_required', '1') === '1' && !$evidence) throw new RuntimeException('Upload a screenshot or video of the final score.');
    if (row('SELECT id FROM match_results WHERE match_id = ? AND submitted_by = ?', [$matchId, $userId])) throw new RuntimeException('You already submitted a result for this match.');

    q('INSERT INTO match_results (match_id, submitted_by, my_score, opponent_score, evidence_path, note, ip) VALUES (?,?,?,?,?,?,?)', [$matchId, $userId, $my, $opp, $evidence, $note ?: null, client_ip()]);
    $opponent = (int)($userId == $m['player1_id'] ? $m['player2_id'] : $m['player1_id']);
    $subs = rows('SELECT * FROM match_results WHERE match_id = ?', [$matchId]);
    if (count($subs) < 2) {
        q("UPDATE matches SET status = 'awaiting_confirmation' WHERE id = ?", [$matchId]);
        notify($opponent, 'match', 'Confirm result ' . $m['code'], 'Your opponent reported ' . $my . '–' . $opp . ' (their score first). Submit your result to confirm or dispute.', 'match.php?id=' . $matchId);
        return 'Result submitted. Waiting for your opponent to confirm.';
    }
    [$a, $b] = $subs;
    $agree = ((int)$a['my_score'] === (int)$b['opponent_score']) && ((int)$a['opponent_score'] === (int)$b['my_score']);
    if (!$agree) {
        q("UPDATE matches SET status = 'disputed' WHERE id = ?", [$matchId]);
        q('INSERT INTO disputes (match_id, raised_by, reason) VALUES (?,?,?)', [$matchId, $userId, 'Automatic: submitted scores do not match. ' . ($note ? 'Note: ' . $note : '')]);
        foreach ([$userId, $opponent] as $p) notify($p, 'dispute', 'Result disputed ' . $m['code'], 'The two reported scores do not match. An admin will review the evidence.', 'match.php?id=' . $matchId);
        return 'Scores do not match your opponent\'s report. The match is now in dispute review.';
    }
    q("UPDATE matches SET status = 'awaiting_verification' WHERE id = ?", [$matchId]);
    foreach ([$userId, $opponent] as $p) notify($p, 'match', 'Result confirmed by both players', 'Match ' . $m['code'] . ' is awaiting admin verification.', 'match.php?id=' . $matchId);
    if (setting('auto_verify_agreed', '0') === '1') {
        [$s1, $s2] = $a['submitted_by'] == $m['player1_id'] ? [(int)$a['my_score'], (int)$a['opponent_score']] : [(int)$a['opponent_score'], (int)$a['my_score']];
        complete_match($matchId, $s1 === $s2 ? null : ($s1 > $s2 ? (int)$m['player1_id'] : (int)$m['player2_id']), $s1, $s2, null);
        return 'Both players agree — result recorded.';
    }
    return 'Both players agree. Result is awaiting admin verification.';
}

function raise_dispute(int $matchId, int $userId, string $reason, ?string $evidence): void
{
    $m = row('SELECT * FROM matches WHERE id = ?', [$matchId]);
    if (!$m || ($userId != $m['player1_id'] && $userId != $m['player2_id'])) throw new RuntimeException('Not your match.');
    if ($m['status'] === 'completed' || $m['status'] === 'walkover') throw new RuntimeException('This match is already verified. Contact support.');
    if (row("SELECT id FROM disputes WHERE match_id = ? AND status IN ('open','under_review')", [$matchId])) throw new RuntimeException('A dispute is already open for this match.');
    q('INSERT INTO disputes (match_id, raised_by, reason, evidence_path) VALUES (?,?,?,?)', [$matchId, $userId, $reason, $evidence]);
    q("UPDATE matches SET status = 'disputed' WHERE id = ?", [$matchId]);
    $opp = (int)($userId == $m['player1_id'] ? $m['player2_id'] : $m['player1_id']);
    if ($opp) notify($opp, 'dispute', 'Dispute raised on ' . $m['code'], 'Your opponent raised a dispute. An admin will review.', 'match.php?id=' . $matchId);
}

/**
 * Record a final result and advance the bracket.
 * $winnerId null = draw (league / round robin only).
 */
function complete_match(int $matchId, ?int $winnerId, ?int $s1, ?int $s2, ?int $adminId, bool $walkover = false, bool $ownTxn = true): void
{
    $pdo = db();
    $own = $ownTxn && !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $m = row('SELECT * FROM matches WHERE id = ? FOR UPDATE', [$matchId]);
        if (in_array($m['status'], ['completed', 'walkover'], true)) { if ($own) $pdo->commit(); return; }
        $t = row('SELECT * FROM tournaments WHERE id = ?', [$m['tournament_id']]);
        q('UPDATE matches SET score1 = ?, score2 = ?, winner_id = ?, status = ?, verified_by = ?, completed_at = NOW() WHERE id = ?',
          [$s1, $s2, $winnerId, $walkover ? 'walkover' : 'completed', $adminId, $matchId]);
        q("UPDATE disputes SET status = 'resolved', resolved_by = ?, resolved_at = NOW(), resolution = COALESCE(resolution, 'Result verified by admin') WHERE match_id = ? AND status IN ('open','under_review')", [$adminId, $matchId]);
        $p1 = (int)$m['player1_id']; $p2 = (int)$m['player2_id'];
        $loser = $winnerId ? ($winnerId === $p1 ? $p2 : $p1) : 0;
        $elim = in_array($t['format'], ['single_elimination', 'double_elimination'], true);

        if (!$walkover && $p1 && $p2) {
            foreach ([$p1, $p2] as $p) {
                $won = $winnerId === $p; $draw = $winnerId === null;
                lb_bump($p, (int)$t['game_id'], ['matches_played' => 1, 'wins' => $won ? 1 : 0, 'losses' => (!$won && !$draw) ? 1 : 0, 'points' => $won ? 3 : ($draw ? 1 : 0)]);
                add_xp($p, $won ? 150 : 50);
                if ($won) { grant_achievement($p, 'first_win'); if ((int)val("SELECT wins FROM leaderboards WHERE user_id=? AND scope='overall'", [$p]) >= 10) grant_achievement($p, 'ten_wins'); }
            }
            foreach ([$p1, $p2] as $p) notify($p, 'result', 'Result verified ' . $m['code'], 'Final: ' . $s1 . '–' . $s2 . '. ' . ($winnerId === $p ? 'You won! 🏆' : ($winnerId ? 'Better luck next round.' : 'Draw.')), 'match.php?id=' . $matchId);
        }
        if (!$elim) {
            foreach ([$p1, $p2] as $p) if ($p) {
                $pts = $winnerId === $p ? 3 : ($winnerId === null ? 1 : 0);
                q('UPDATE tournament_participants SET points = points + ? WHERE tournament_id = ? AND user_id = ?', [$pts, $t['id'], $p]);
            }
        }
        if ($elim) {
            if ($winnerId && $m['next_match_id']) place_in_match((int)$m['next_match_id'], (int)$m['next_slot'], $winnerId);
            if ($loser && $m['loser_next_match_id']) place_in_match((int)$m['loser_next_match_id'], (int)$m['loser_next_slot'], $loser);
            elseif ($loser) q("UPDATE tournament_participants SET status = 'eliminated' WHERE tournament_id = ? AND user_id = ?", [$t['id'], $loser]);
            // third-place match left with one player because a semi was a bye
            if ($m['loser_next_match_id']) {
                $tp = row('SELECT * FROM matches WHERE id = ?', [$m['loser_next_match_id']]);
                $semisDone = (int)val("SELECT COUNT(*) FROM matches WHERE loser_next_match_id = ? AND status IN ('completed','walkover')", [$tp['id']]) === 2;
                if ($semisDone && ((bool)$tp['player1_id'] xor (bool)$tp['player2_id'])) complete_match((int)$tp['id'], (int)($tp['player1_id'] ?: $tp['player2_id']), null, null, $adminId, true, false);
            }
        }
        engine_check_completion((int)$t['id'], $adminId);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function engine_check_completion(int $tid, ?int $adminId): void
{
    $t = row('SELECT * FROM tournaments WHERE id = ?', [$tid]);
    if ($t['status'] !== 'live') return;
    $open = (int)val("SELECT COUNT(*) FROM matches WHERE tournament_id = ? AND status NOT IN ('completed','walkover')", [$tid]);
    if ($open > 0) return;
    if ($t['format'] === 'swiss') {
        $round = (int)val('SELECT MAX(round_no) FROM matches WHERE tournament_id = ?', [$tid]);
        if ($round < swiss_total_rounds($t)) { gen_swiss_round($t, $round + 1); return; }
    }
    finalize_tournament($tid, $adminId);
}

/** Standings → final positions, settle escrow, create prize records awaiting admin approval. */
function finalize_tournament(int $tid, ?int $adminId): void
{
    $t = row('SELECT * FROM tournaments WHERE id = ?', [$tid]);
    $positions = [];
    if (in_array($t['format'], ['single_elimination', 'double_elimination'], true)) {
        $R = (int)val('SELECT MAX(round_no) FROM matches WHERE tournament_id = ?', [$tid]);
        $final = row('SELECT * FROM matches WHERE tournament_id = ? AND round_no = ? AND is_third_place = 0', [$tid, $R]);
        $third = row('SELECT * FROM matches WHERE tournament_id = ? AND is_third_place = 1', [$tid]);
        if ($final && $final['winner_id']) {
            $positions[1] = (int)$final['winner_id'];
            $positions[2] = (int)($final['winner_id'] == $final['player1_id'] ? $final['player2_id'] : $final['player1_id']);
        }
        if ($third && $third['winner_id']) {
            $positions[3] = (int)$third['winner_id'];
            $l = (int)($third['winner_id'] == $third['player1_id'] ? $third['player2_id'] : $third['player1_id']);
            if ($l) $positions[4] = $l;
        }
    } else {
        $stand = rows('SELECT tp.user_id, tp.points,
            COALESCE((SELECT SUM(CASE WHEN m.player1_id = tp.user_id THEN m.score1 - m.score2 ELSE m.score2 - m.score1 END) FROM matches m
              WHERE m.tournament_id = tp.tournament_id AND m.status = \'completed\' AND (m.player1_id = tp.user_id OR m.player2_id = tp.user_id)), 0) gd
            FROM tournament_participants tp WHERE tp.tournament_id = ? ORDER BY tp.points DESC, gd DESC, tp.seed ASC', [$tid]);
        foreach ($stand as $i => $s) $positions[$i + 1] = (int)$s['user_id'];
    }
    foreach ($positions as $pos => $uid) {
        if (!$uid) continue;
        q('UPDATE tournament_participants SET final_position = ?, status = ? WHERE tournament_id = ? AND user_id = ?', [$pos, $pos === 1 ? 'winner' : 'eliminated', $tid, $uid]);
        $bonus = [1 => 15, 2 => 10, 3 => 6][$pos] ?? 0;
        if ($bonus) lb_bump($uid, (int)$t['game_id'], ['points' => $bonus]);
    }
    if (!empty($positions[1])) { grant_achievement($positions[1], 'champion'); add_xp($positions[1], 500); }
    if (!empty($positions[2])) grant_achievement($positions[2], 'podium');
    if (!empty($positions[3])) grant_achievement($positions[3], 'podium');

    // ---- settlement of entry fees held in escrow
    $escrow = round(ledger_balance("escrow:t:$tid"), 2);
    $prizePct = (float)$t['prize_pct']; $platPct = (float)$t['platform_pct'];
    $pool = round($escrow * $prizePct / 100, 2);
    $plat = round($escrow * $platPct / 100, 2);
    $reserve = round($escrow - $pool - $plat, 2);
    $sim = !real_money_enabled();
    if ($escrow > 0) {
        $lines = [["escrow:t:$tid", 'debit', $escrow]];
        if ($pool > 0) $lines[] = ["pool:t:$tid", 'credit', $pool];
        if ($plat > 0) $lines[] = ['platform:revenue', 'credit', $plat];
        if ($reserve > 0) $lines[] = ['platform:reserve', 'credit', $reserve];
        ledger_post($lines, 'settlement', $tid, 'Settlement — ' . $t['name'], $sim);
    }
    if ((float)$t['sponsor_prize'] > 0) {
        ledger_post([['platform:marketing', 'debit', (float)$t['sponsor_prize']], ["pool:t:$tid", 'credit', (float)$t['sponsor_prize']]], 'settlement', $tid, 'Sponsored prize top-up — ' . $t['name'], $sim);
        $pool += (float)$t['sponsor_prize'];
    }
    $bd = prize_breakdown($t);
    $allocated = 0.0; $places = $bd['splits'];
    foreach ($places as $i => $pct) {
        $pos = $i + 1;
        if (empty($positions[$pos])) continue;
        $amt = ($i === count($places) - 1) ? round($pool - $allocated, 2) : round($pool * $pct / 100, 2);
        $allocated += $amt;
        if ($amt <= 0) continue;
        q('INSERT INTO prize_distributions (tournament_id, user_id, position, amount) VALUES (?,?,?,?)', [$tid, $positions[$pos], $pos, $amt]);
        wallet_for($positions[$pos]);
        q('UPDATE wallets SET pending_winnings = pending_winnings + ? WHERE user_id = ?', [$amt, $positions[$pos]]);
        notify($positions[$pos], 'prize', 'You placed ' . ordinal($pos) . ' in ' . $t['name'] . '!', 'Prize of ' . money($amt) . ' is pending verification. It will be credited after admin approval.', 'wallet.php', 'app,sms,email');
    }
    q("UPDATE tournaments SET status = 'completed', completed_at = NOW() WHERE id = ?", [$tid]);
    audit('tournament_finalized', 'tournaments', $tid, ['positions' => $positions, 'escrow' => $escrow, 'pool' => $pool]);
}

function prize_approve(int $pdId, int $adminId): void
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pd = row('SELECT pd.*, t.name tname, t.game_id FROM prize_distributions pd JOIN tournaments t ON t.id = pd.tournament_id WHERE pd.id = ? FOR UPDATE', [$pdId]);
        if (!$pd || $pd['status'] !== 'pending_approval') throw new RuntimeException('Prize is not awaiting approval.');
        $open = (int)val("SELECT COUNT(*) FROM disputes d JOIN matches m ON m.id = d.match_id WHERE m.tournament_id = ? AND d.status IN ('open','under_review')", [$pd['tournament_id']]);
        if ($open) throw new RuntimeException('Resolve the open disputes in this tournament first.');
        $u = row('SELECT status FROM users WHERE id = ?', [$pd['user_id']]);
        if ($u['status'] !== 'active') throw new RuntimeException('Player account is ' . $u['status'] . '. Withhold or investigate.');
        ledger_post([["pool:t:{$pd['tournament_id']}", 'debit', (float)$pd['amount']], ["user:{$pd['user_id']}:prize", 'credit', (float)$pd['amount']]], 'prize', $pdId, ordinal((int)$pd['position']) . ' place — ' . $pd['tname'], !real_money_enabled());
        q("UPDATE prize_distributions SET status = 'paid', approved_by = ?, approved_at = NOW() WHERE id = ?", [$adminId, $pdId]);
        q('UPDATE wallets SET pending_winnings = GREATEST(0, pending_winnings - ?), total_prizes = total_prizes + ? WHERE user_id = ?', [$pd['amount'], $pd['amount'], $pd['user_id']]);
        lb_bump((int)$pd['user_id'], (int)$pd['game_id'], ['prizes_total' => (float)$pd['amount']]);
        $pdo->commit();
        notify((int)$pd['user_id'], 'prize', 'Prize approved: ' . money($pd['amount']), 'Your ' . ordinal((int)$pd['position']) . ' place prize from ' . $pd['tname'] . ' is now in your withdrawable balance.', 'wallet.php', 'app,sms,email');
        audit('prize_approved', 'prize_distributions', $pdId, ['amount' => $pd['amount'], 'user' => $pd['user_id']]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function prize_withhold(int $pdId, int $adminId, string $note): void
{
    $pd = row('SELECT * FROM prize_distributions WHERE id = ?', [$pdId]);
    if (!$pd || $pd['status'] !== 'pending_approval') throw new RuntimeException('Prize is not awaiting approval.');
    q("UPDATE prize_distributions SET status = 'withheld', note = ?, approved_by = ?, approved_at = NOW() WHERE id = ?", [$note, $adminId, $pdId]);
    q('UPDATE wallets SET pending_winnings = GREATEST(0, pending_winnings - ?) WHERE user_id = ?', [$pd['amount'], $pd['user_id']]);
    notify((int)$pd['user_id'], 'prize', 'Prize on hold', 'Your prize is withheld pending review: ' . $note . ' Contact support if you have questions.', 'support.php');
    audit('prize_withheld', 'prize_distributions', $pdId, ['note' => $note]);
}

/** Cancel tournament: refund every confirmed entry back to where the money came from. */
function cancel_tournament(int $tid, string $reason): int
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $t = row('SELECT * FROM tournaments WHERE id = ? FOR UPDATE', [$tid]);
        if (in_array($t['status'], ['completed', 'cancelled'], true)) throw new RuntimeException('Tournament already ' . $t['status'] . '.');
        $n = 0; $sim = !real_money_enabled();
        foreach (rows("SELECT r.*, p.method FROM tournament_registrations r LEFT JOIN payment_transactions p ON p.id = r.payment_id WHERE r.tournament_id = ? AND r.status = 'confirmed'", [$tid]) as $r) {
            $uid = (int)$r['user_id']; $lines = []; $total = 0.0;
            if ($r['method'] === 'wallet') {
                foreach (rows("SELECT account, SUM(amount) amt FROM wallet_transactions WHERE ref_type = 'tournament_entry' AND ref_id = ? AND user_id = ? AND direction = 'debit' GROUP BY account", [$tid, $uid]) as $l) {
                    $lines[] = [$l['account'], 'credit', (float)$l['amt']]; $total += (float)$l['amt'];
                }
            } elseif ((float)$t['entry_fee'] > 0) { $lines[] = ["user:$uid:deposit", 'credit', (float)$t['entry_fee']]; $total = (float)$t['entry_fee']; }
            if ($total > 0) { array_unshift($lines, ["escrow:t:$tid", 'debit', $total]); ledger_post($lines, 'refund', $tid, 'Refund — ' . $t['name'] . ' cancelled', $sim); }
            q("UPDATE tournament_registrations SET status = 'refunded' WHERE id = ?", [$r['id']]);
            q('UPDATE wallets SET total_entries = GREATEST(0, total_entries - ?) WHERE user_id = ?', [$t['entry_fee'], $uid]);
            notify($uid, 'tournament', $t['name'] . ' cancelled', 'Your entry fee of ' . money($t['entry_fee']) . ' was refunded to your wallet. Reason: ' . $reason, 'wallet.php', 'app,sms');
            $n++;
        }
        q("UPDATE tournaments SET status = 'cancelled' WHERE id = ?", [$tid]);
        q("UPDATE matches SET status = 'walkover' WHERE tournament_id = ? AND status NOT IN ('completed','walkover')", [$tid]);
        $pdo->commit();
        audit('tournament_cancelled', 'tournaments', $tid, ['refunds' => $n, 'reason' => $reason]);
        return $n;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ------------------------------------------------------------------------- leaderboard
function lb_bump(int $userId, int $gameId, array $inc): void
{
    foreach ([['overall', null], ['game:' . $gameId, $gameId]] as [$scope, $gid]) {
        q('INSERT IGNORE INTO leaderboards (user_id, scope, game_id) VALUES (?,?,?)', [$userId, $scope, $gid]);
        $sets = []; $params = [];
        foreach ($inc as $col => $v) {
            if (!in_array($col, ['tournaments_played', 'matches_played', 'wins', 'losses', 'prizes_total', 'points'], true)) continue;
            $sets[] = "$col = $col + ?"; $params[] = $v;
        }
        if ($sets) { $params[] = $userId; $params[] = $scope; q('UPDATE leaderboards SET ' . implode(', ', $sets) . ' WHERE user_id = ? AND scope = ?', $params); }
    }
}

/** Full rebuild from verified matches & paid prizes (admin tool). */
function lb_rebuild(): void
{
    q('UPDATE leaderboards SET tournaments_played = 0, matches_played = 0, wins = 0, losses = 0, prizes_total = 0, points = 0');
    foreach (rows("SELECT tp.user_id, t.game_id FROM tournament_participants tp JOIN tournaments t ON t.id = tp.tournament_id WHERE t.status IN ('live','completed')") as $r)
        lb_bump((int)$r['user_id'], (int)$r['game_id'], ['tournaments_played' => 1, 'points' => 1]);
    foreach (rows("SELECT m.*, t.game_id FROM matches m JOIN tournaments t ON t.id = m.tournament_id WHERE m.status = 'completed' AND m.player1_id IS NOT NULL AND m.player2_id IS NOT NULL") as $m)
        foreach ([(int)$m['player1_id'], (int)$m['player2_id']] as $p) {
            $won = (int)$m['winner_id'] === $p; $draw = !$m['winner_id'];
            lb_bump($p, (int)$m['game_id'], ['matches_played' => 1, 'wins' => $won ? 1 : 0, 'losses' => (!$won && !$draw) ? 1 : 0, 'points' => $won ? 3 : ($draw ? 1 : 0)]);
        }
    foreach (rows("SELECT tp.user_id, tp.final_position, t.game_id FROM tournament_participants tp JOIN tournaments t ON t.id = tp.tournament_id WHERE tp.final_position BETWEEN 1 AND 3") as $r)
        lb_bump((int)$r['user_id'], (int)$r['game_id'], ['points' => [1 => 15, 2 => 10, 3 => 6][(int)$r['final_position']]]);
    foreach (rows("SELECT pd.user_id, pd.amount, t.game_id FROM prize_distributions pd JOIN tournaments t ON t.id = pd.tournament_id WHERE pd.status = 'paid'") as $r)
        lb_bump((int)$r['user_id'], (int)$r['game_id'], ['prizes_total' => (float)$r['amount']]);
}
