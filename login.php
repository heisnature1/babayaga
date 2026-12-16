<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('index.php');
$error = null; $login = '';
if (is_post()) {
    csrf_check();
    $login = (string)input('login');
    $pw = (string)($_POST['password'] ?? '');
    if (rate_limited('login:' . client_ip(), 10, 900) || rate_limited('login-user:' . strtolower($login), 6, 900)) {
        $error = 'Too many login attempts. Wait 15 minutes and try again.';
    } else {
        $phone = normalize_phone($login);
        $u = row('SELECT * FROM users WHERE username = ? OR email = ? OR phone = ? LIMIT 1', [$login, strtolower($login), $phone ?? '-']);
        if ($u && password_verify($pw, $u['password_hash'])) {
            if ($u['status'] !== 'active') $error = 'This account is ' . $u['status'] . '. Contact support.';
            else {
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
                login_user((int)$u['id']);
                audit('user_login', 'users', (int)$u['id']);
                $to = $_SESSION['after_login'] ?? ''; unset($_SESSION['after_login']);
                if (!$u['phone_verified_at']) { otp_issue((int)$u['id']); redirect('verify-otp.php'); }
                redirect($to && str_starts_with($to, BASE_URL . '/') && !str_starts_with($to, '//') ? $to : 'index.php');
            }
        } else $error = 'Invalid username/phone or password.';
    }
}
$pageTitle = 'Login';
require __DIR__ . '/includes/layout/pub_header.php'; ?>
<div class="auth-wrap"><div class="auth-card">
  <img class="logo" src="<?= asset('img/logo.png') ?>" alt="BABAYAGA E-GAMES">
  <div class="auth-tabs"><a href="<?= url('register.php') ?>">Sign Up</a><a class="active" href="<?= url('login.php') ?>">Login</a></div>
  <?php if ($error): ?><div class="bb-alert bb-alert-danger"><i class="bi bi-x-octagon"></i><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <div class="fld input-icon"><i class="bi bi-person"></i><input class="input" name="login" placeholder="Username, email or phone" value="<?= e($login) ?>" required autofocus></div>
    <div class="fld input-icon"><i class="bi bi-lock"></i><input class="input" type="password" name="password" placeholder="Password" required></div>
    <button class="btn btn-gold btn-block btn-lg">Login <i class="bi bi-arrow-right"></i></button>
  </form>
  <div class="row between mt2 small"><a href="<?= url('forgot.php') ?>">Forgot password?</a><a href="<?= url('register.php') ?>">New here? Create account</a></div>
  <?php if (!real_money_enabled()): ?><div class="bb-alert bb-alert-info mt2 small"><i class="bi bi-info-circle"></i><span>Demo player: <b>NapoleonGamer</b> / <b>Player@123</b></span></div><?php endif; ?>
</div></div>
<?php require __DIR__ . '/includes/layout/pub_footer.php';
