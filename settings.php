<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
$pageTitle = 'Settings'; $active = 'settings';
if (is_post()) {
    csrf_check();
    $act = input('action');
    try {
        if ($act === 'password') {
            if (!password_verify((string)input('current'), $me['password_hash'])) throw new RuntimeException('Current password is incorrect.');
            if ($p = password_problem((string)input('new'))) throw new RuntimeException($p);
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string)input('new'), PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            audit('password_changed', 'users', (int)$me['id']);
            flash('success', 'Password changed.');
        } elseif ($act === 'email') {
            $em = strtolower(trim((string)input('email')));
            if (!filter_var($em, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid email.');
            if (val('SELECT id FROM users WHERE email = ? AND id <> ?', [$em, $me['id']])) throw new RuntimeException('Email already in use.');
            q('UPDATE users SET email = ? WHERE id = ?', [$em, $me['id']]);
            flash('success', 'Email updated.');
        } elseif ($act === 'limit') {
            $raw = trim((string)input('limit'));
            $new = $raw === '' ? null : max(1, round((float)$raw, 2));
            $cur = $me['daily_deposit_limit'] !== null ? (float)$me['daily_deposit_limit'] : null;
            // Lowering applies immediately; raising/removing waits 24h (cooling-off) — stored via setting row per user.
            if ($cur !== null && ($new === null || $new > $cur)) {
                q('INSERT INTO platform_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)', ['limit_req:' . $me['id'], json_encode(['limit' => $new, 'at' => time() + 86400])]);
                flash('info', 'Limit increases take effect after a 24-hour cooling-off period.');
            } else {
                q('UPDATE users SET daily_deposit_limit = ? WHERE id = ?', [$new, $me['id']]);
                flash('success', 'Daily spending limit set to ' . ($new === null ? 'none' : money($new)) . '.');
            }
            audit('deposit_limit_change', 'users', (int)$me['id'], ['limit' => $new]);
        } elseif ($act === 'exclude') {
            $days = (int)input('days');
            if (!in_array($days, [1, 7, 30, 90, 180, 365], true)) throw new RuntimeException('Choose a period.');
            q('UPDATE users SET self_excluded_until = NOW() + INTERVAL ? DAY WHERE id = ?', [$days, $me['id']]);
            audit('self_exclusion', 'users', (int)$me['id'], ['days' => $days]);
            flash('warning', "Self-exclusion active for $days day(s). You won't be able to pay entries or deposit until it ends.");
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('settings.php');
}
// apply matured limit increase
if ($req = setting('limit_req:' . $me['id'])) {
    $r = json_decode($req, true);
    if ($r && $r['at'] <= time()) { q('UPDATE users SET daily_deposit_limit = ? WHERE id = ?', [$r['limit'], $me['id']]); q('DELETE FROM platform_settings WHERE skey = ?', ['limit_req:' . $me['id']]); redirect('settings.php'); }
}
require __DIR__ . '/includes/layout/header.php'; ?>
<div class="section-h"><h2>Settings</h2></div>
<div class="grid g2">
  <div class="card"><h3 class="panel-title"><i class="bi bi-person-gear"></i> Account</h3>
    <dl class="dl mt2"><dt>Username</dt><dd><?= e($me['username']) ?></dd><dt>Phone</dt><dd><?= e($me['phone']) ?> <span class="badge-st st-green">Verified</span></dd><dt>Gamer ID</dt><dd class="mono"><?= e($me['gamer_id']) ?></dd></dl>
    <form method="post" class="mt2"><?= csrf_field() ?><input type="hidden" name="action" value="email">
      <div class="fld"><label>Email</label><div class="row" style="gap:8px"><input class="input grow" type="email" name="email" value="<?= e($me['email']) ?>" style="width:auto"><button class="btn btn-ghost">Save</button></div></div></form>
    <hr class="sep">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password"><h4>Change password</h4>
      <div class="fld"><input class="input" type="password" name="current" placeholder="Current password" required></div>
      <div class="fld"><input class="input" type="password" name="new" placeholder="New password (8+, letters & numbers)" required></div>
      <button class="btn btn-gold">Update password</button></form>
  </div>
  <div class="card"><h3 class="panel-title"><i class="bi bi-heart-pulse"></i> Responsible gaming</h3>
    <p class="small muted mt2">Competitive gaming should stay fun. Set limits that work for you. If gaming or spending feels out of control, take a break and talk to someone you trust.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="limit">
      <div class="fld"><label>Daily spending limit (deposits + entry payments)</label><div class="row" style="gap:8px"><input class="input grow" style="width:auto" type="number" step="0.01" min="1" name="limit" value="<?= e($me['daily_deposit_limit']) ?>" placeholder="No limit"><button class="btn btn-ghost">Set</button></div>
      <div class="help">Lower limits apply immediately. Increases wait 24 hours.</div></div></form>
    <?php if ($req = setting('limit_req:' . $me['id'])): $r = json_decode($req, true); ?><div class="bb-alert bb-alert-info small"><i class="bi bi-clock"></i><span>Pending change to <?= $r['limit'] === null ? 'no limit' : money($r['limit']) ?> on <?= date('M j, g:i A', $r['at']) ?>.</span></div><?php endif; ?>
    <hr class="sep">
    <?php if ($me['self_excluded_until'] && strtotime($me['self_excluded_until']) > time()): ?>
      <div class="bb-alert bb-alert-warning"><i class="bi bi-pause-circle"></i><span>Self-excluded until <?= fmt_date($me['self_excluded_until'], 'M j, Y g:i A') ?>.</span></div>
    <?php else: ?>
      <form method="post" data-confirm="Self-exclusion cannot be cancelled early. Continue?"><?= csrf_field() ?><input type="hidden" name="action" value="exclude">
        <div class="fld"><label>Take a break (self-exclusion)</label><div class="row" style="gap:8px"><select class="input grow" name="days" style="width:auto"><option value="1">24 hours</option><option value="7">7 days</option><option value="30">30 days</option><option value="90">90 days</option><option value="180">6 months</option><option value="365">1 year</option></select><button class="btn btn-red">Start break</button></div>
        <div class="help">During a break you can't deposit or pay entry fees. Withdrawals of verified winnings remain available.</div></div></form>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
