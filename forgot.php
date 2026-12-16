<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('index.php');
$error = null;
$step = isset($_SESSION['reset_uid']) ? 2 : 1;
if (is_post()) {
    csrf_check();
    if (input('action') === 'restart') { unset($_SESSION['reset_uid']); redirect('forgot.php'); }
    if ($step === 1) {
        $phone = normalize_phone((string)input('phone'));
        if (rate_limited('reset:' . client_ip(), 5, 900)) $error = 'Too many attempts. Try later.';
        elseif (!$phone) $error = 'Enter a valid Ghana phone number.';
        else {
            $uid = val('SELECT id FROM users WHERE phone = ?', [$phone]);
            if ($uid) { otp_issue((int)$uid, 'reset'); $_SESSION['reset_uid'] = (int)$uid; }
            else $_SESSION['reset_uid'] = 0; // don't reveal whether the number exists
            redirect('forgot.php');
        }
    } else {
        $uid = (int)$_SESSION['reset_uid'];
        $pw = (string)($_POST['password'] ?? '');
        if ($p = password_problem($pw)) $error = $p;
        elseif (!$uid || !otp_verify($uid, preg_replace('/\D/', '', (string)input('otp')), 'reset')) $error = 'Invalid or expired code.';
        else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $uid]);
            audit('password_reset', 'users', $uid);
            unset($_SESSION['reset_uid']);
            flash('success', 'Password updated. You can log in now.');
            redirect('login.php');
        }
    }
}
$pageTitle = 'Reset Password';
require __DIR__ . '/includes/layout/pub_header.php'; ?>
<div class="auth-wrap"><div class="auth-card">
  <h2 style="text-align:center">Reset password</h2>
  <?php if ($error): ?><div class="bb-alert bb-alert-danger"><i class="bi bi-x-octagon"></i><span><?= e($error) ?></span></div><?php endif; ?>
  <?php if ($step === 1): ?>
    <p class="muted">Enter the phone number on your account. We'll send a reset code.</p>
    <form method="post"><?= csrf_field() ?>
      <div class="fld input-icon"><i class="bi bi-phone"></i><input class="input" name="phone" placeholder="024 123 4567" required></div>
      <button class="btn btn-gold btn-block">Send code</button></form>
  <?php else: ?>
    <p class="muted">If that number has an account, a code was sent to it.</p>
    <?php if (!empty($_SESSION['demo_otp'])): ?><div class="bb-alert bb-alert-info small"><i class="bi bi-chat-dots"></i><span>Demo mode code: <b class="mono"><?= e($_SESSION['demo_otp']) ?></b></span></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?>
      <div class="fld"><label>6-digit code</label><input class="input" name="otp" inputmode="numeric" maxlength="6" required></div>
      <div class="fld"><label>New password</label><input class="input" type="password" name="password" required></div>
      <button class="btn btn-gold btn-block">Update password</button></form>
    <form method="post" class="mt1"><?= csrf_field() ?><input type="hidden" name="action" value="restart"><button class="btn btn-ghost btn-sm">Start over</button></form>
  <?php endif; ?>
</div></div>
<?php require __DIR__ . '/includes/layout/pub_footer.php';
