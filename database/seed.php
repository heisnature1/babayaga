<?php
/**
 * Seeds base data (settings, admin & staff accounts, games, achievements) and optional
 * realistic DEMO data. All demo money is SIMULATED (is_simulated = 1).
 */

const DEFAULT_ADMINS = [
    ['admin',     'Super Administrator', 'admin@babayaga-egames.local',     'Admin@12345',     'super_admin'],
    ['finance',   'Finance Officer',     'finance@babayaga-egames.local',   'Finance@123',     'finance'],
    ['moderator', 'Match Moderator',     'moderator@babayaga-egames.local', 'Moderator@123',   'moderator'],
    ['support',   'Support Agent',       'support@babayaga-egames.local',   'Support@123',     'support'],
];

function seed_base(bool $createDefaultAdmins = true): void
{
    $settings = [
        'real_money_enabled' => '0', 'regulator_name' => '', 'license_reference' => '', 'license_approved_on' => '',
        'payment_provider_approval' => '', 'kyc_required_for_withdrawal' => '1', 'min_age' => '18',
        'min_withdrawal' => '10', 'max_single_deposit' => '2000', 'match_interval_minutes' => '60',
        'evidence_required' => '1', 'auto_verify_agreed' => '0', 'maintenance_mode' => '0',
        'support_phone' => '+233 30 000 0000', 'support_email' => 'support@babayaga-egames.local',
        'announcement' => 'Demo mode: all payments, prizes and payouts are SIMULATED. No real money moves.',
    ];
    foreach ($settings as $k => $v) q('INSERT IGNORE INTO platform_settings (skey, svalue) VALUES (?,?)', [$k, $v]);

    if ($createDefaultAdmins) {
        foreach (DEFAULT_ADMINS as [$u, $n, $e, $p, $r]) {
            q('INSERT IGNORE INTO admin_users (username, full_name, email, password_hash, role, must_change_password) VALUES (?,?,?,?,?,1)',
              [$u, $n, $e, password_hash($p, PASSWORD_DEFAULT), $r]);
        }
    }

    $games = [
        ['EA Sports FC', 'ea-sports-fc', 'FC', 'Football', 'PS5 · Xbox · PC', '#1E5BFF', '#00E0FF', 'dribbble', 'ea_id'],
        ['eFootball Mobile', 'efootball', 'eFOOTBALL', 'Football', 'Android · iOS · Console', '#0047FF', '#7A00FF', 'dribbble', 'konami_id'],
        ['Dream League Soccer', 'dream-league-soccer', 'DLS', 'Football', 'Android · iOS', '#00B86B', '#0A84FF', 'trophy', null],
        ['Call of Duty Mobile', 'call-of-duty-mobile', 'CODM', 'Shooter', 'Android · iOS', '#3A3A3A', '#F5B70A', 'crosshair', 'codm_uid'],
        ['PUBG Mobile', 'pubg-mobile', 'PUBG', 'Battle Royale', 'Android · iOS', '#C88A12', '#5B3A00', 'bullseye', 'pubg_uid'],
        ['Free Fire', 'free-fire', 'FREE FIRE', 'Battle Royale', 'Android · iOS', '#FF5A1F', '#FFB800', 'fire', 'freefire_uid'],
        ['Mortal Kombat', 'mortal-kombat', 'MK', 'Fighting', 'PS5 · Xbox · PC · Mobile', '#B30000', '#FFB000', 'lightning-charge-fill', 'psn_id'],
        ['Chess', 'chess', 'CHESS', 'Strategy', 'Web · Mobile', '#2B2B2B', '#B9B9B9', 'grid-3x3-gap-fill', 'chess_username'],
        ['Tekken 8', 'tekken-8', 'TEKKEN', 'Fighting', 'PS5 · Xbox · PC', '#7A00FF', '#FF2E6E', 'person-arms-up', 'psn_id'],
    ];
    foreach ($games as $i => $g) {
        q('INSERT IGNORE INTO games (name, slug, short_name, genre, platforms, color_a, color_b, icon, account_field, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)', [...$g, $i + 1]);
    }

    $ach = [
        ['first_entry', 'Into the Arena', 'Registered for your first tournament', 'door-open', 100],
        ['first_win', 'First Blood', 'Won your first verified match', 'lightning', 150],
        ['ten_wins', 'Ten Down', 'Won 10 verified matches', 'fire', 400],
        ['champion', 'Champion', 'Won a tournament', 'trophy', 1000],
        ['podium', 'Podium Finish', 'Finished in the top 3 of a tournament', 'award', 300],
        ['ten_entries', 'Regular', 'Entered 10 tournaments', 'calendar-check', 300],
        ['verified', 'Verified Gamer', 'Completed identity verification', 'patch-check', 200],
    ];
    foreach ($ach as $a) q('INSERT IGNORE INTO achievements (code, name, description, icon, xp_reward) VALUES (?,?,?,?,?)', $a);
}

function seed_user(string $username, string $password, array $extra = []): int
{
    $phone = $extra['phone'] ?? ('02' . random_int(0, 9) . random_int(1000000, 9999999));
    $ip = '102.176.' . random_int(1, 254) . '.' . random_int(1, 254);
    q("INSERT INTO users (username, email, phone, password_hash, full_name, date_of_birth, phone_verified_at, kyc_status, signup_ip, last_ip, last_seen_at, created_at)
       VALUES (?,?,?,?,?,?,NOW(),?,?,?,?,?)",
      [$username, strtolower($username) . '@demo.babayaga.local', $phone, password_hash($password, PASSWORD_DEFAULT), $extra['name'] ?? $username,
       date('Y-m-d', strtotime('-' . random_int(19, 34) . ' years')), $extra['kyc'] ?? 'none', $ip, $ip,
       $extra['online'] ?? false ? date('Y-m-d H:i:s') : date('Y-m-d H:i:s', strtotime('-' . random_int(1, 72) . ' hours')),
       date('Y-m-d H:i:s', strtotime('-' . random_int(1, 75) . ' days -' . random_int(0, 1400) . ' minutes'))]);
    $id = (int)db()->lastInsertId();
    q('INSERT INTO gamer_profiles (user_id, gamer_id, bio, konami_id, ea_id, codm_uid) VALUES (?,?,?,?,?,?)',
      [$id, 'BBY-' . str_pad((string)(10000 + $id), 6, '0', STR_PAD_LEFT), $extra['bio'] ?? null, $username . '_KNM', $username . '_EA', (string)random_int(6000000000, 6999999999)]);
    wallet_for($id);
    return $id;
}

function seed_deposit(int $uid, float $amount, string $method = 'mtn_momo', bool $ok = true): void
{
    $u = row('SELECT * FROM users WHERE id = ?', [$uid]);
    $p = payment_create($uid, 'deposit', $amount, $method, $u['phone'], null, 'seed-' . bin2hex(random_bytes(8)));
    if ($ok) payment_apply_success((int)$p['id'], 'SIM-' . rand_code(10));
    else payment_mark_failed((int)$p['id'], 'Declined by payer (simulated)');
}

function seed_register(int $uid, int $tid, string $how = 'wallet'): void
{
    $u = row('SELECT * FROM users WHERE id = ?', [$uid]);
    $t = row('SELECT * FROM tournaments WHERE id = ?', [$tid]);
    if ($how === 'wallet') { register_with_wallet($u, $t, ['team_name' => '', 'teammates' => '', 'in_game_id' => $u['username']]); return; }
    $p = payment_create($uid, 'tournament_entry', (float)$t['entry_fee'], $how, $u['phone'], $tid, 'seed-' . bin2hex(random_bytes(8)));
    q("INSERT INTO tournament_registrations (tournament_id, user_id, payment_id, in_game_id, status, terms_accepted_at) VALUES (?,?,?,?,'pending_payment',NOW())", [$tid, $uid, $p['id'], $u['username']]);
    payment_apply_success((int)$p['id'], 'SIM-' . rand_code(10));
}

function seed_tournament(array $f): int
{
    $gid = (int)val('SELECT id FROM games WHERE slug = ?', [$f['game']]);
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $f['name']), '-')) . '-' . rand_code(4, 'abcdefghjkmnpqrstuvwxyz23456789');
    q('INSERT INTO tournaments (game_id, name, slug, description, rules, format, team_mode, entry_fee, max_participants, min_participants, prize_pct, platform_pct, reserve_pct, prize_split, sponsor_prize, reg_opens_at, reg_closes_at, starts_at, status, is_featured, created_by, approved_by, approved_at)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?,?,?,?,?,?)', [
        $gid, $f['name'], $slug, $f['desc'] ?? 'Compete against the best players in Ghana. Verified results only — fair play enforced.',
        $f['rules'] ?? default_rules($f['game']), $f['format'] ?? 'single_elimination', $f['mode'] ?? '1v1', $f['fee'], $f['max'], $f['min'] ?? 4,
        $f['prize_pct'] ?? 70, $f['platform_pct'] ?? 20, $f['reserve_pct'] ?? 10, $f['split'] ?? '50,30,20', $f['sponsor'] ?? 0,
        date('Y-m-d H:i:s', strtotime($f['closes'])), date('Y-m-d H:i:s', strtotime($f['starts'])), $f['status'] ?? 'open', $f['featured'] ?? 0,
        ($f['status'] ?? 'open') === 'pending_approval' ? 3 : 1, in_array($f['status'] ?? 'open', ['draft', 'pending_approval'], true) ? null : 1,
        in_array($f['status'] ?? 'open', ['draft', 'pending_approval'], true) ? null : date('Y-m-d H:i:s'),
    ]);
    return (int)db()->lastInsertId();
}


function seed_demo(): void
{
    $ev = 'assets/img/sample-evidence.png';
    $nap = seed_user('NapoleonGamer', 'Player@123', ['name' => 'Napoleon', 'phone' => '0244000001', 'kyc' => 'verified', 'online' => true, 'bio' => 'eFootball & MK main. Accra 🇬🇭']);
    $tags = ['KingLegend', 'GameMastrer', 'ProPlayer', 'DeyLegend', 'KingBoss', 'KofiStrike', 'AmaBlaze', 'KwameKicks', 'YawSniper', 'AbenaQueen',
        'EsiStorm', 'KojoFinesse', 'AkosuaAce', 'NiiTactics', 'ManuGoalz', 'SelorShadow', 'EdemFury', 'DelaliDrift', 'ElormEagle', 'FiifiFlash',
        'PapaYawGG', 'NanaKrown', 'AdwoaArrow', 'KwesiKombat', 'AtoAssassin', 'YaaVenom', 'MensahMaestro', 'OwusuOverdrive', 'BoatengBlitz', 'AgyeiAim',
        'TemaTitan', 'KumasiKing', 'TamaleTiger', 'CapeCoastCobra', 'HoTsnipe', 'OsuOutlaw', 'LapazLion', 'MadinaMamba', 'SpintexSpectre'];
    $ids = [];
    foreach ($tags as $i => $tg) $ids[] = seed_user($tg, 'Player@123', ['kyc' => $i % 3 === 0 ? 'verified' : ($i % 7 === 0 ? 'pending' : 'none'), 'online' => $i % 4 === 0]);
    $all = array_merge([$nap], $ids);

    foreach ($all as $i => $u) seed_deposit($u, [50, 80, 60, 120, 70, 100][$i % 6], ['mtn_momo', 'telecel_cash', 'at_money', 'mtn_momo', 'card'][$i % 5]);
    foreach (array_slice($ids, 0, 6) as $u) seed_deposit($u, 15, 'mtn_momo', false);
    seed_deposit($nap, 150, 'mtn_momo');

    // ---------- Completed tournament: DLS Masters (8 players, single elimination)
    $dls = seed_tournament(['name' => 'DLS Masters Cup', 'game' => 'dream-league-soccer', 'fee' => 10, 'max' => 8, 'min' => 4,
        'closes' => '+1 hour', 'starts' => '+2 hours', 'featured' => 0]);
    $dlsPlayers = array_merge([$nap], array_slice($ids, 0, 7));
    foreach ($dlsPlayers as $k => $u) seed_register($u, $dls, $k % 2 ? 'mtn_momo' : 'wallet');
    engine_generate($dls);
    play_out($dls, $nap, $ev);
    foreach (rows("SELECT id, position FROM prize_distributions WHERE tournament_id = ? ORDER BY position", [$dls]) as $pd)
        if ((int)$pd['position'] === 1) prize_approve((int)$pd['id'], 2);
    q("UPDATE tournaments SET reg_closes_at = NOW() - INTERVAL 9 DAY, starts_at = NOW() - INTERVAL 8 DAY, completed_at = NOW() - INTERVAL 7 DAY, created_at = NOW() - INTERVAL 14 DAY WHERE id = ?", [$dls]);
    q("UPDATE matches SET scheduled_at = NOW() - INTERVAL 8 DAY, completed_at = NOW() - INTERVAL 8 DAY WHERE tournament_id = ?", [$dls]);

    // ---------- Live tournament: Mortal Kombat Fight Night (8 players)
    $mk = seed_tournament(['name' => 'Mortal Kombat Fight Night', 'game' => 'mortal-kombat', 'fee' => 5, 'max' => 8, 'closes' => '+1 hour', 'starts' => '+2 hours']);
    $mkPlayers = array_merge([$nap], array_slice($ids, 7, 7));
    foreach ($mkPlayers as $k => $u) seed_register($u, $mk, $k % 3 ? 'wallet' : 'telecel_cash');
    engine_generate($mk);
    $r1 = rows('SELECT * FROM matches WHERE tournament_id = ? AND round_no = 1 ORDER BY match_no', [$mk]);
    $napMatch = null; $others = [];
    foreach ($r1 as $m) { if ($m['player1_id'] == $nap || $m['player2_id'] == $nap) $napMatch = $m; else $others[] = $m; }
    if (isset($others[0])) { submit_result((int)$others[0]['id'], (int)$others[0]['player1_id'], 2, 1, $ev, ''); submit_result((int)$others[0]['id'], (int)$others[0]['player2_id'], 1, 2, $ev, ''); complete_match((int)$others[0]['id'], (int)$others[0]['player1_id'], 2, 1, 3); }
    if (isset($others[1])) { submit_result((int)$others[1]['id'], (int)$others[1]['player1_id'], 0, 2, $ev, ''); submit_result((int)$others[1]['id'], (int)$others[1]['player2_id'], 2, 0, $ev, 'GG'); }
    if (isset($others[2])) { submit_result((int)$others[2]['id'], (int)$others[2]['player1_id'], 2, 0, $ev, 'Clean win'); submit_result((int)$others[2]['id'], (int)$others[2]['player2_id'], 2, 1, $ev, 'I won the last round, his screenshot is old'); }
    q("UPDATE tournaments SET reg_closes_at = NOW() - INTERVAL 1 DAY, starts_at = NOW() - INTERVAL 30 MINUTE WHERE id = ?", [$mk]);
    q("UPDATE matches SET scheduled_at = NOW() - INTERVAL 20 MINUTE WHERE tournament_id = ? AND round_no = 1", [$mk]);
    q("UPDATE matches SET scheduled_at = NOW() + INTERVAL 40 MINUTE WHERE tournament_id = ? AND round_no > 1", [$mk]);
    if ($napMatch) q('UPDATE matches SET scheduled_at = NOW() + INTERVAL 1 MINUTE WHERE id = ?', [$napMatch['id']]);

    // ---------- Live league: Chess Blitz League (6 players round robin)
    $ch = seed_tournament(['name' => 'Chess Blitz League', 'game' => 'chess', 'fee' => 2, 'max' => 6, 'format' => 'round_robin', 'closes' => '+1 hour', 'starts' => '+2 hours', 'split' => '60,40']);
    foreach (array_slice($ids, 14, 6) as $u) seed_register($u, $ch, 'wallet');
    engine_generate($ch);
    foreach (rows('SELECT * FROM matches WHERE tournament_id = ? AND round_no <= 2', [$ch]) as $k => $m) {
        $s1 = $k % 3 === 2 ? 1 : ($k % 2 ? 0 : 1); $s2 = $k % 3 === 2 ? 1 : 1 - $s1;
        complete_match((int)$m['id'], $s1 === $s2 ? null : ($s1 > $s2 ? (int)$m['player1_id'] : (int)$m['player2_id']), $s1, $s2, 3);
    }
    q("UPDATE tournaments SET reg_closes_at = NOW() - INTERVAL 3 DAY, starts_at = NOW() - INTERVAL 2 DAY WHERE id = ?", [$ch]);

    // ---------- Open tournaments
    $fc = seed_tournament(['name' => 'FC25 Championship', 'game' => 'ea-sports-fc', 'fee' => 5, 'max' => 64, 'closes' => '+5 days', 'starts' => '+6 days 19:00', 'featured' => 1, 'sponsor' => 200]);
    foreach (array_slice($all, 0, 22) as $k => $u) seed_register($u, $fc, $k % 2 ? 'mtn_momo' : 'wallet');
    $ef = seed_tournament(['name' => 'eFootball Weekend Cup', 'game' => 'efootball', 'fee' => 2, 'max' => 100, 'closes' => '+3 days', 'starts' => '+4 days 18:00', 'featured' => 1,
        'desc' => 'Our flagship low-entry cup. 100 players, GH₵2 entry. Prize pool: 70% of entries (GH₵140 at full capacity), split 50/30/20.']);
    foreach (array_slice($all, 5, 30) as $k => $u) seed_register($u, $ef, $k % 3 ? 'wallet' : 'at_money');
    $pubg = seed_tournament(['name' => 'PUBG Mobile Battle Royale', 'game' => 'pubg-mobile', 'fee' => 3, 'max' => 64, 'closes' => '+7 days', 'starts' => '+8 days 13:00', 'format' => 'swiss', 'featured' => 1]);
    foreach (array_slice($all, 10, 18) as $u) seed_register($u, $pubg, 'wallet');
    $cod = seed_tournament(['name' => 'CODM Duo Showdown', 'game' => 'call-of-duty-mobile', 'fee' => 10, 'max' => 32, 'mode' => '2v2', 'closes' => '+10 days', 'starts' => '+11 days 20:00']);
    foreach (array_slice($all, 20, 9) as $u) seed_register($u, $cod, 'mtn_momo');
    $ff = seed_tournament(['name' => 'Free Fire Clash Squad', 'game' => 'free-fire', 'fee' => 2, 'max' => 50, 'mode' => 'team', 'format' => 'league', 'closes' => '+12 days', 'starts' => '+13 days 17:00']);
    foreach (array_slice($all, 25, 8) as $u) seed_register($u, $ff, 'wallet');
    seed_tournament(['name' => 'Tekken 8 Invitational', 'game' => 'tekken-8', 'fee' => 15, 'max' => 16, 'closes' => '+14 days', 'starts' => '+15 days 18:00', 'status' => 'pending_approval']);
    seed_tournament(['name' => 'eFootball Accra Derby', 'game' => 'efootball', 'fee' => 5, 'max' => 32, 'closes' => '+20 days', 'starts' => '+21 days 18:00', 'status' => 'draft']);
    seed_tournament(['name' => 'Free Fire Rookie Night', 'game' => 'free-fire', 'fee' => 0, 'max' => 40, 'closes' => '+2 days', 'starts' => '+3 days 20:00',
        'desc' => 'Free entry practice tournament. No prize pool — XP and badges only.', 'split' => '100']);

    // ---------- Withdrawals (Napoleon won DLS → has prize balance)
    $napU = row('SELECT * FROM users WHERE id = ?', [$nap]);
    $bal = (float)wallet_for($nap)['prize_balance'];
    if ($bal >= 20) {
        $w1 = withdrawal_request($napU, 10, 'mtn_momo', '0244000001', 'Napoleon');
        withdrawal_approve((int)$w1['id'], 2, 'Verified');
        withdrawal_request($napU, 10, 'mtn_momo', '0244000001', 'Napoleon');
    }
    foreach (rows("SELECT u.* FROM users u JOIN wallets w ON w.user_id = u.id WHERE w.prize_balance >= 10 AND u.id <> ? AND u.kyc_status = 'verified'", [$nap]) as $u)
        withdrawal_request($u, 10, 'telecel_cash', $u['phone'], $u['full_name']);

    // ---------- Promotions, tickets
    q("INSERT INTO promotions (title, body, promo_code, credit_amount, max_redemptions, ends_at, created_by) VALUES
       ('Welcome Bonus', 'New gamers get GH₵5 promo credit for tournament entries. Promo credit cannot be withdrawn.', 'WELCOME5', 5, 500, NOW() + INTERVAL 30 DAY, 1),
       ('FC25 Launch Week', 'Sponsored GH₵200 top-up on the FC25 Championship prize pool.', NULL, 0, NULL, NOW() + INTERVAL 7 DAY, 1)");
    $tk = [[$ids[3], 'Payments', 'MoMo deducted but registration not showing', 'I paid GH₵5 for FC25 and the money left my MoMo. Please check.'],
           [$ids[8], 'Match', 'Opponent did not show up', 'My Mortal Kombat opponent never joined the lobby. Can I get a walkover?'],
           [$nap, 'Account', 'Link PSN account', 'How do I connect my PSN ID to my profile for MK tournaments?']];
    foreach ($tk as $t) q('INSERT INTO support_tickets (user_id, category, subject, message) VALUES (?,?,?,?)', $t);

    // ---------- Spread payments over the last 30 days for analytics
    foreach (rows('SELECT id FROM payment_transactions') as $p)
        q('UPDATE payment_transactions SET created_at = NOW() - INTERVAL ? MINUTE WHERE id = ?', [random_int(10, 30 * 1440), $p['id']]);
    q('UPDATE payment_transactions p JOIN tournament_registrations r ON r.payment_id = p.id JOIN tournaments t ON t.id = r.tournament_id SET p.created_at = t.created_at + INTERVAL 1 HOUR WHERE t.id IN (?,?,?)', [$dls, $mk, $ch]);
    q('UPDATE payment_transactions SET verified_at = created_at + INTERVAL 40 SECOND WHERE verified_at IS NOT NULL');
    q('UPDATE tournament_registrations r JOIN payment_transactions p ON p.id = r.payment_id SET r.created_at = p.created_at, r.confirmed_at = p.verified_at, r.terms_accepted_at = p.created_at');
    q('UPDATE wallet_transactions w JOIN payment_transactions p ON w.ref_type = \'payment\' AND w.ref_id = p.id SET w.created_at = p.created_at');
    q("UPDATE users SET created_at = NOW() - INTERVAL 60 DAY WHERE id = ?", [$nap]);
    q("UPDATE admin_users SET last_login_at = NOW() - INTERVAL 2 HOUR WHERE id > 1");
    q('UPDATE notifications SET is_read = 1 WHERE created_at < NOW() - INTERVAL 1 HOUR OR id % 3 = 0');
}

/** Play an elimination tournament to the end; $favourite wins every match they are in. */
function play_out(int $tid, int $favourite, string $ev): void
{
    for ($guard = 0; $guard < 50; $guard++) {
        $m = row("SELECT * FROM matches WHERE tournament_id = ? AND status = 'scheduled' ORDER BY round_no, is_third_place, match_no LIMIT 1", [$tid]);
        if (!$m) break;
        $p1 = (int)$m['player1_id']; $p2 = (int)$m['player2_id'];
        $p1wins = $p1 === $favourite ? true : ($p2 === $favourite ? false : (bool)random_int(0, 1));
        $a = random_int(1, 4); $b = random_int(0, $a - 1);
        [$s1, $s2] = $p1wins ? [$a, $b] : [$b, $a];
        submit_result((int)$m['id'], $p1, $s1, $s2, $ev, '');
        submit_result((int)$m['id'], $p2, $s2, $s1, $ev, '');
        complete_match((int)$m['id'], $p1wins ? $p1 : $p2, $s1, $s2, 3);
    }
}
