<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin();
$pageTitle = 'My Account'; $active = 'account';
if (is_post()) {
    csrf_check();
    $act = input('action');
    if ($act === 'password') {
        if (!password_verify((string)input('current'), $A['password_hash'])) flash('danger', 'Current password is incorrect.');
        elseif (strlen((string)input('new')) < 10 || !preg_match('/[A-Z]/', (string)input('new')) || !preg_match('/\d/', (string)input('new')) || !preg_match('/[^A-Za-z0-9]/', (string)input('new'))) flash('danger', 'Admin passwords need 10+ characters with an uppercase letter, a number and a symbol.');
        elseif (input('new') !== input('new2')) flash('danger', 'Passwords do not match.');
        elseif (password_verify((string)input('new'), $A['password_hash'])) flash('danger', 'Choose a different password.');
        else {
            q('UPDATE admin_users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash((string)input('new'), PASSWORD_DEFAULT), $A['id']]);
            session_regenerate_id(true); audit('admin_password_changed', 'admin_users', (int)$A['id']);
            flash('success', 'Password changed.');
        }
    } elseif ($act === '2fa_start') {
        $_SESSION['totp_setup'] = totp_new_secret();
    } elseif ($act === '2fa_confirm') {
        $sec = $_SESSION['totp_setup'] ?? '';
        if ($sec && totp_verify($sec, (string)input('code'))) {
            q('UPDATE admin_users SET totp_secret = ? WHERE id = ?', [$sec, $A['id']]); unset($_SESSION['totp_setup']);
            audit('admin_2fa_enabled', 'admin_users', (int)$A['id']); flash('success', 'Two-factor authentication enabled.');
        } else flash('danger', 'Code did not match. Check your phone clock and try again.');
    } elseif ($act === '2fa_disable') {
        if (password_verify((string)input('current'), $A['password_hash']) && totp_verify((string)$A['totp_secret'], (string)input('code'))) {
            q('UPDATE admin_users SET totp_secret = NULL WHERE id = ?', [$A['id']]); audit('admin_2fa_disabled', 'admin_users', (int)$A['id']); flash('warning', '2FA disabled.');
        } else flash('danger', 'Password or code incorrect.');
    }
    redirect('admin/account.php');
}
$setup = $_SESSION['totp_setup'] ?? null;
$uri = $setup ? 'otpauth://totp/' . rawurlencode('BABAYAGA Admin:' . $A['username']) . '?secret=' . $setup . '&issuer=' . rawurlencode('BABAYAGA E-GAMES') : null;
require __DIR__ . '/_header.php'; ?>
<div class="grid g2">
  <div class="card"><h3 class="panel-title"><i class="bi bi-key"></i> Change password</h3>
    <dl class="dl mt2"><dt>Username</dt><dd><?= e($A['username']) ?></dd><dt>Role</dt><dd><span class="role-tag role-<?= $A['role'] ?>"><?= label($A['role']) ?></span></dd><dt>Last login</dt><dd><?= fmt_date($A['last_login_at']) ?> from <?= e($A['last_login_ip']) ?></dd></dl>
    <form method="post" class="mt2"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="fld"><input class="input" type="password" name="current" placeholder="Current password" required></div>
      <div class="fld"><input class="input" type="password" name="new" placeholder="New password (10+, A-Z, 0-9, symbol)" required></div>
      <div class="fld"><input class="input" type="password" name="new2" placeholder="Repeat new password" required></div>
      <button class="btn btn-gold">Update password</button></form></div>
  <div class="card"><h3 class="panel-title"><i class="bi bi-shield-check"></i> Two-factor authentication</h3>
    <?php if ($A['totp_secret']): ?>
      <div class="bb-alert bb-alert-success mt2"><i class="bi bi-shield-check"></i><span>2FA is on. Login and sensitive actions require your authenticator code.</span></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="2fa_disable"><div class="row" style="gap:6px"><input class="input input-sm grow" style="width:auto" type="password" name="current" placeholder="Password" required><input class="input input-sm" style="width:110px" name="code" placeholder="Code" required><button class="btn btn-red btn-sm">Disable</button></div></form>
    <?php elseif ($setup): ?>
      <p class="mt2">Scan with Google Authenticator, Microsoft Authenticator or Authy, then enter the 6-digit code.</p>
      <div id="qr" style="background:#fff;padding:12px;border-radius:12px;display:inline-block"></div>
      <p class="small muted">Or enter key manually: <code class="mono"><?= e(chunk_split($setup, 4, ' ')) ?></code></p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="2fa_confirm"><div class="row" style="gap:6px"><input class="input" style="width:160px;letter-spacing:6px;text-align:center" name="code" maxlength="6" required><button class="btn btn-blue">Confirm</button></div></form>
    <?php else: ?>
      <p class="mt2 muted">Protect your admin account with an authenticator app. Strongly recommended for super admins and finance staff.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="2fa_start"><button class="btn btn-blue">Set up 2FA</button></form>
    <?php endif; ?>
  </div>
</div>
<?php if ($uri) $pageScripts = '<script src="' . asset('vendor/qrcode.min.js') . '"></script><script>new QRCode(document.getElementById("qr"),{text:' . json_encode($uri) . ',width:180,height:180});</script>';
require __DIR__ . '/_footer.php';
