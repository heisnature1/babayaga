<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
if (current_admin()) redirect('admin/index.php');
$error = null; $need2fa = !empty($_SESSION['admin_2fa_pending']);

if (is_post()) {
    csrf_check();
    if (input('action') === 'cancel') { unset($_SESSION['admin_2fa_pending']); redirect('admin/login.php'); }
    if (rate_limited('admin-login:' . client_ip(), 8, 900)) $error = 'Too many attempts. Wait 15 minutes.';
    elseif ($need2fa) {
        $a = row('SELECT * FROM admin_users WHERE id = ? AND is_active = 1', [$_SESSION['admin_2fa_pending']]);
        if ($a && totp_verify((string)$a['totp_secret'], (string)input('code'))) {
            unset($_SESSION['admin_2fa_pending']);
            admin_finish_login($a);
        }
        $error = 'Invalid authenticator code.';
    } else {
        $a = row('SELECT * FROM admin_users WHERE username = ? OR email = ?', [(string)input('username'), strtolower((string)input('username'))]);
        if ($a && $a['is_active'] && password_verify((string)($_POST['password'] ?? ''), $a['password_hash'])) {
            if ($a['totp_secret']) { $_SESSION['admin_2fa_pending'] = (int)$a['id']; redirect('admin/login.php'); }
            admin_finish_login($a);
        }
        $error = 'Invalid credentials or account disabled.';
        q("INSERT INTO audit_logs (actor_type, action, entity, details, ip) VALUES ('system','admin_login_failed','admin_users',?,?)", [json_encode(['username' => (string)input('username')]), client_ip()]);
    }
}
function admin_finish_login(array $a): never
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$a['id'];
    q('UPDATE admin_users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?', [client_ip(), $a['id']]);
    q("INSERT INTO audit_logs (actor_type, actor_id, action, entity, entity_id, ip) VALUES ('admin',?,'admin_login','admin_users',?,?)", [$a['id'], $a['id'], client_ip()]);
    redirect('admin/index.php');
}
$pageTitle = 'Admin Login';
require ROOT_PATH . '/includes/layout/head.php'; ?>
<body class="admin">
<div class="auth-wrap" style="min-height:100vh"><div class="auth-card" style="border-color:rgba(30,167,255,.35)">
  <img class="logo" src="<?= asset('img/logo.png') ?>" alt="BABAYAGA E-GAMES">
  <h2 style="text-align:center"><i class="bi bi-shield-lock-fill blue"></i> Admin Console</h2>
  <p class="muted small" style="text-align:center">Authorised staff only. All actions are logged.</p>
  <?php if ($error): ?><div class="bb-alert bb-alert-danger"><i class="bi bi-x-octagon"></i><span><?= e($error) ?></span></div><?php endif; ?>
  <?= flashes() ?>
  <?php if ($need2fa): ?>
    <form method="post"><?= csrf_field() ?>
      <div class="fld"><label>Authenticator code</label><input class="input" name="code" inputmode="numeric" maxlength="6" autofocus required style="text-align:center;font-size:1.6rem;letter-spacing:8px"></div>
      <button class="btn btn-blue btn-block btn-lg">Verify</button></form>
    <form method="post" class="mt1"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost btn-sm btn-block">Cancel</button></form>
  <?php else: ?>
    <form method="post"><?= csrf_field() ?>
      <div class="fld input-icon"><i class="bi bi-person-badge"></i><input class="input" name="username" placeholder="Username or email" required autofocus></div>
      <div class="fld input-icon"><i class="bi bi-key"></i><input class="input" type="password" name="password" placeholder="Password" required></div>
      <button class="btn btn-blue btn-block btn-lg">Sign in <i class="bi bi-arrow-right"></i></button></form>
    <?php if ((int)val('SELECT COUNT(*) FROM admin_users WHERE must_change_password = 1 AND username = ?', ['admin'])): ?>
      <div class="bb-alert bb-alert-warning mt2 small"><i class="bi bi-key"></i><span>A bootstrap administrator account is available. Use the credentials provided privately by the site owner and change the password after first sign-in.</span></div>
    <?php endif; ?>
  <?php endif; ?>
</div></div>
<script src="<?= asset('vendor/jquery.min.js') ?>"></script><script src="<?= asset('js/app.js') ?>"></script>
</body></html>
