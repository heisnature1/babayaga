<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$id = (int)qs('id');
$m = row("SELECT m.*, t.name tname, t.slug, t.format, t.game_id, t.rules, g.name gname, b.round_name FROM matches m JOIN tournaments t ON t.id = m.tournament_id JOIN games g ON g.id = t.game_id
          LEFT JOIN tournament_brackets b ON b.id = m.bracket_id WHERE m.id = ?", [$id]);
if (!$m) { flash('warning', 'Match not found.'); redirect('live.php'); }
$p1 = $m['player1_id'] ? row('SELECT u.id, u.username, p.avatar, p.level, p.gamer_id FROM users u JOIN gamer_profiles p ON p.user_id = u.id WHERE u.id = ?', [$m['player1_id']]) : null;
$p2 = $m['player2_id'] ? row('SELECT u.id, u.username, p.avatar, p.level, p.gamer_id FROM users u JOIN gamer_profiles p ON p.user_id = u.id WHERE u.id = ?', [$m['player2_id']]) : null;
$isPlayer = $me && ($me['id'] == $m['player1_id'] || $me['id'] == $m['player2_id']);

if (is_post() && $isPlayer) {
    csrf_check();
    try {
        $ev = null;
        if (!empty($_FILES['evidence']['name'])) $ev = save_upload($_FILES['evidence'], 'evidence', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov'], MAX_EVIDENCE_MB);
        if (input('action') === 'dispute') {
            $reason = trim((string)input('reason'));
            if (strlen($reason) < 10) throw new RuntimeException('Describe the problem (at least 10 characters).');
            raise_dispute($id, (int)$me['id'], $reason, $ev);
            flash('warning', 'Dispute raised. An admin will review the evidence.');
        } else {
            $msg = submit_result($id, (int)$me['id'], (int)input('my_score'), (int)input('opp_score'), $ev, substr((string)input('note'), 0, 500));
            flash('success', e($msg));
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('match.php?id=' . $id);
}

$subs = rows('SELECT r.*, u.username FROM match_results r JOIN users u ON u.id = r.submitted_by WHERE r.match_id = ? ORDER BY r.id', [$id]);
$mySub = null; foreach ($subs as $s) if ($me && $s['submitted_by'] == $me['id']) $mySub = $s;
$disputes = rows('SELECT d.*, u.username FROM disputes d JOIN users u ON u.id = d.raised_by WHERE d.match_id = ? ORDER BY d.id DESC', [$id]);
$canReport = $isPlayer && !$mySub && in_array($m['status'], ['scheduled', 'live', 'awaiting_confirmation'], true) && $p1 && $p2;
$canDispute = $isPlayer && in_array($m['status'], ['scheduled', 'awaiting_confirmation', 'awaiting_verification'], true);
$isLive = $m['status'] === 'scheduled' && strtotime($m['scheduled_at']) <= time();
$opp = $isPlayer ? ($me['id'] == $m['player1_id'] ? $p2 : $p1) : null;
$pageTitle = 'Match Room ' . $m['code']; $active = $isPlayer ? 'matches' : 'live';
require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="row between center mb2">
  <div><a href="<?= url('tournament.php?slug=' . urlencode($m['slug'])) ?>" class="small"><i class="bi bi-arrow-left"></i> <?= e($m['tname']) ?></a>
    <h2 class="mb0">Match Room</h2></div>
  <div class="row center" style="gap:8px"><?= $isLive ? status_badge('live') : status_badge($m['status']) ?><span class="chip mono">Match ID: <?= e($m['code']) ?></span></div>
</div>

<div class="vs-wrap">
  <?php foreach ([[$p1, 1, ''], null, [$p2, 2, 'right']] as $slot):
    if ($slot === null): ?>
      <div class="vs-mid">
        <?php if ($m['score1'] !== null): ?><div class="score"><?= (int)$m['score1'] ?> – <?= (int)$m['score2'] ?></div><div class="small muted">FINAL</div>
        <?php else: ?><div class="vs">VS</div><?php endif; ?>
        <div class="small muted mt1"><?= e($m['gname']) ?> · <?= e($m['round_name'] ?? 'Round ' . $m['round_no']) ?><?= $m['is_third_place'] ? ' · 3rd place' : '' ?></div>
      </div>
    <?php else: [$p, $n, $cls] = $slot; ?>
      <div class="vs-player <?= $cls ?> <?= $m['winner_id'] && $p && $m['winner_id'] == $p['id'] ? 'winner' : '' ?>">
        <?php if ($p): ?><a href="<?= url('profile.php?u=' . urlencode($p['username'])) ?>"><img src="<?= e(avatar_url($p)) ?>" alt=""></a><h3><?= e($p['username']) ?></h3><div class="small muted"><?= e($p['gamer_id']) ?> · Lv.<?= (int)$p['level'] ?> · 🇬🇭</div>
        <?php else: ?><img src="<?= url('api/avatar.php?n=TBD') ?>" alt=""><h3 class="muted"><?= $m['status'] === 'walkover' ? 'BYE' : 'TBD' ?></h3><?php endif; ?>
        <?php if ($m['winner_id'] && $p && $m['winner_id'] == $p['id']): ?><div class="badge-st st-gold mt1"><i class="bi bi-trophy-fill"></i> Winner</div><?php endif; ?>
      </div>
    <?php endif; endforeach; ?>
</div>

<div class="grid split21 mt2">
  <div>
    <?php if ($m['status'] === 'scheduled'): ?>
    <div class="card" style="text-align:center">
      <div class="small muted" style="letter-spacing:2px">MATCH STARTS IN</div>
      <div class="countdown" style="font-size:3.4rem" data-countdown="<?= gmdate('c', strtotime($m['scheduled_at'])) ?>" data-done="LIVE NOW">--:--:--</div>
      <div class="muted"><?= fmt_date($m['scheduled_at']) ?></div>
      <?php if ($isPlayer && $opp): ?><p class="small mt2 mb0">Add your opponent in-game, play the match, then both of you report the final score with a screenshot. <b class="gold">Good luck!</b></p><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($canReport): ?>
    <div class="card glow mt2">
      <h3 class="panel-title"><i class="bi bi-flag"></i> Report result</h3>
      <?php if ($subs): ?><div class="bb-alert bb-alert-info small"><i class="bi bi-info-circle"></i><span>Your opponent has already reported. Enter what actually happened — mismatched scores go to admin review.</span></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="grid g2">
          <div class="fld"><label>Your score (<?= e($me['username']) ?>)</label><input class="input" type="number" name="my_score" min="0" max="99" required></div>
          <div class="fld"><label>Opponent score (<?= e($opp['username'] ?? '') ?>)</label><input class="input" type="number" name="opp_score" min="0" max="99" required></div>
        </div>
        <div class="fld"><label>Screenshot or video of final score <?= setting('evidence_required', '1') === '1' ? '(required)' : '' ?></label>
          <input class="input" type="file" name="evidence" accept="image/*,video/mp4,video/quicktime" data-preview="#evPrev" <?= setting('evidence_required', '1') === '1' ? 'required' : '' ?>>
          <img id="evPrev" class="evidence-thumb mt1 hide" alt=""><div class="help">JPG/PNG/WebP or MP4, max <?= MAX_EVIDENCE_MB ?>MB.</div></div>
        <div class="fld"><label>Note (optional)</label><input class="input" name="note" maxlength="500" placeholder="e.g. won on penalties 4-3"></div>
        <button class="btn btn-gold btn-block">Submit result</button>
      </form>
    </div>
    <?php elseif ($mySub): ?>
      <div class="bb-alert bb-alert-success mt2"><i class="bi bi-check-circle"></i><span>You reported <?= (int)$mySub['my_score'] ?> – <?= (int)$mySub['opponent_score'] ?>. <?= ['awaiting_confirmation' => 'Waiting for your opponent.', 'awaiting_verification' => 'Both reports match — awaiting admin verification.', 'disputed' => 'Under dispute review.', 'completed' => 'Result verified.'][$m['status']] ?? '' ?></span></div>
    <?php endif; ?>

    <?php if ($subs && ($isPlayer || $m['status'] === 'completed')): ?>
    <div class="card mt2"><h4>Submitted results</h4>
      <div class="grid g2">
      <?php foreach ($subs as $s): ?>
        <div class="breakdown"><div><span><b><?= e($s['username']) ?></b></span><span class="small muted"><?= time_ago($s['created_at']) ?></span></div>
          <div><span>Reported</span><b><?= (int)$s['my_score'] ?> – <?= (int)$s['opponent_score'] ?> <small class="muted">(own first)</small></b></div>
          <?php if ($s['note']): ?><div class="small muted"><?= e($s['note']) ?></div><?php endif; ?>
          <?php if ($s['evidence_path']): ?><a href="<?= url($s['evidence_path']) ?>" target="_blank" rel="noopener"><?= preg_match('/\.(mp4|mov)$/', $s['evidence_path']) ? '<i class="bi bi-film"></i> View video' : '<img class="evidence-thumb mt1" src="' . url($s['evidence_path']) . '" alt="evidence">' ?></a><?php endif; ?>
        </div>
      <?php endforeach; ?></div>
    </div>
    <?php endif; ?>

    <?php if ($disputes): ?>
    <div class="card mt2"><h4><i class="bi bi-exclamation-diamond red"></i> Disputes</h4>
      <?php foreach ($disputes as $d): ?><div class="breakdown mb2"><div><span><b><?= e($d['username']) ?></b> · <?= time_ago($d['created_at']) ?></span><?= status_badge($d['status']) ?></div><p class="mb0 small"><?= e($d['reason']) ?></p><?php if ($d['resolution']): ?><p class="small green mb0"><b>Resolution:</b> <?= e($d['resolution']) ?></p><?php endif; ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card"><h4>Match info</h4>
      <dl class="dl"><dt>Tournament</dt><dd><?= e($m['tname']) ?></dd><dt>Format</dt><dd><?= FORMAT_LABELS[$m['format']] ?></dd><dt>Scheduled</dt><dd><?= fmt_date($m['scheduled_at']) ?></dd><dt>Status</dt><dd><?= e(label($m['status'])) ?></dd></dl>
      <button class="btn btn-ghost btn-sm btn-block mt2" data-modal="#mRules">View rules</button>
    </div>
    <?php if ($canDispute): ?>
    <div class="card mt2"><h4>Problem with this match?</h4><p class="small muted">No-show, cheating, disconnection or a wrong score report.</p>
      <button class="btn btn-red btn-sm btn-block" data-modal="#disputeModal"><i class="bi bi-exclamation-diamond"></i> Raise dispute</button></div>
    <?php endif; ?>
  </div>
</div>

<div class="modal" id="mRules"><div class="modal-box"><div class="modal-h"><h3>Rules</h3><button class="modal-x">&times;</button></div><div class="rules"><?= e($m['rules']) ?></div></div></div>
<?php if ($canDispute): ?>
<div class="modal" id="disputeModal"><div class="modal-box"><div class="modal-h"><h3>Raise a dispute</h3><button class="modal-x">&times;</button></div>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="dispute">
    <div class="fld"><label>What happened?</label><textarea class="input" name="reason" required minlength="10"></textarea></div>
    <div class="fld"><label>Evidence (optional)</label><input class="input" type="file" name="evidence" accept="image/*,video/mp4"></div>
    <button class="btn btn-red btn-block">Submit dispute</button></form></div></div>
<?php endif; ?>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
