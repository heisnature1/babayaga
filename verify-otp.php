<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
if (!$me) redirect('login.php');
if ($me['phone_verified_at']) redirect('index.php');
$error = null;
if (is_post()) {
    csrf_check();
    if (input('action') === 'resend') {
        $ok = otp_issue((int)$me['id']);
        flash($ok ? 'info' : 'warning', $ok ? 'A new code was sent.' : 'Please wait a few minutes before requesting another code.');
        redirect('verify-otp.php');
    }
    $code = preg_replace('/\D/', '', (string)input('otp'));
    if (strlen($code) === 6 && otp_verify((int)$me['id'], $code)) {
        q('UPDATE users SET phone_verified_at = NOW() WHERE id = ?', [$me['id']]);
        audit('phone_verified', 'users', (int)$me['id']);
        // Welcome promo code (promotional credit is never withdrawable)
        $code = $_SESSION['pending_promo'] ?? ''; unset($_SESSION['pending_promo']);
        if ($code !== '') {
            try { $amt = redeem_promo((int)$me['id'], $code); flash('success', 'Promo applied: ' . money($amt) . ' promotional credit (entries only).'); }
            catch (Throwable $e) { flash('warning', 'Promo code not applied: ' . e($e->getMessage())); }
        }
        flash('success', 'Phone verified. Welcome to the arena, ' . e($me['username']) . '!');
        redirect('index.php');
    }
    $error = 'Invalid or expired code.';
}
$pageTitle = 'Verify Phone';
require __DIR__ . '/includes/layout/pub_header.php'; ?>
<div class="auth-wrap"><div class="auth-card" style="text-align:center">
  <img src="<?= asset('img/emblem.png') ?>" alt="" style="width:90px;border-radius:50%;box-shadow:0 0 30px rgba(245,183,10,.4)">
  <h2 class="mt2">Verify your phone</h2>
  <p class="muted">Enter the 6-digit code sent to <b style="color:#fff"><?= e(substr($me['phone'], 0, 3) . ' ••• ' . substr($me['phone'], -4)) ?></b></p>
  <?php if (!empty($_SESSION['demo_otp'])): ?><div class="bb-alert bb-alert-info small"><i class="bi bi-chat-dots"></i><span>Demo mode (no SMS gateway configured): your code is <b class="mono" style="font-size:1.2rem"><?= e($_SESSION['demo_otp']) ?></b></span></div><?php endif; ?>
  <?php if ($error): ?><div class="bb-alert bb-alert-danger"><i class="bi bi-x-octagon"></i><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <div class="otp-inputs"><?php for ($i = 0; $i < 6; $i++): ?><input inputmode="numeric" maxlength="1" <?= $i === 0 ? 'autofocus' : '' ?>><?php endfor; ?></div>
    <input type="hidden" name="otp" id="otp">
    <button class="btn btn-gold btn-block btn-lg">Verify <i class="bi bi-shield-check"></i></button>
  </form>
  <form method="post" class="mt2"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><button class="btn btn-ghost btn-sm">Resend code</button></form>
  <form method="post" action="<?= url('logout.php') ?>" class="mt1"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" style="border:0">Use another account</button></form>
</div></div>
<?php require __DIR__ . '/includes/layout/pub_footer.php';
