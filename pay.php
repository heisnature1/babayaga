<?php
/**
 * STEP 8–10. Shows the payment prompt and waits for SERVER-SIDE confirmation.
 * In demo mode the "phone prompt" is simulated: approving it sends an HMAC-signed
 * callback through exactly the same handler the real provider webhook uses.
 */
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
$pay = row('SELECT p.*, t.name tname, t.slug FROM payment_transactions p LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE p.reference = ? AND p.user_id = ?', [qs('ref'), $me['id']]);
if (!$pay) { flash('warning', 'Payment not found.'); redirect('transactions.php'); }

if (is_post() && $pay['provider'] === 'simulator' && $pay['status'] === 'pending') {
    csrf_check();
    $approve = input('decision') === 'approve';
    if ($approve && !preg_match('/^\d{4}$/', (string)input('pin'))) { flash('danger', 'Enter any 4-digit PIN to approve the simulated prompt.'); redirect('pay.php?ref=' . urlencode($pay['reference'])); }
    $body = json_encode(['reference' => $pay['reference'], 'status' => $approve ? 'success' : 'failed', 'amount' => (float)$pay['amount'],
                         'provider_ref' => 'SIM-' . rand_code(10), 'reason' => $approve ? null : 'Declined by payer (simulated)', 'simulated' => true]);
    payment_handle_callback($body, webhook_signature($body));
    redirect('pay.php?ref=' . urlencode($pay['reference']));
}

$done = $pay['purpose'] === 'deposit' ? url('wallet.php') : url('tournament.php?slug=' . urlencode((string)$pay['slug']));
if ($pay['status'] === 'success') {
    flash('success', $pay['purpose'] === 'deposit' ? 'Deposit of ' . money($pay['amount']) . ' verified and credited.' : 'Payment verified — registration confirmed for <b>' . e($pay['tname']) . '</b>. Check My Matches for match details.');
    redirect($done);
}
$pageTitle = 'Payment'; $active = $pay['purpose'] === 'deposit' ? 'wallet' : 'tournaments';
require __DIR__ . '/includes/layout/header.php'; ?>
<div style="max-width:560px;margin:0 auto">
  <div class="card glow">
    <h3 class="panel-title"><i class="bi bi-credit-card"></i> Complete your <?= $pay['purpose'] === 'deposit' ? 'deposit' : 'registration' ?></h3>
    <div class="breakdown mt2">
      <div><span>For</span><b><?= $pay['purpose'] === 'deposit' ? 'Wallet deposit' : e($pay['tname']) ?></b></div>
      <div><span>Method</span><b><?= PAY_METHODS[$pay['method']] ?></b></div>
      <?php if ($pay['msisdn']): ?><div><span>Number</span><b><?= e($pay['msisdn']) ?></b></div><?php endif; ?>
      <div><span>Reference</span><b class="mono"><?= e($pay['reference']) ?></b></div>
      <div class="total"><span>Total payable</span><b class="gold"><?= money($pay['amount']) ?></b></div>
    </div>

    <?php if ($pay['status'] === 'failed'): ?>
      <div class="bb-alert bb-alert-danger mt2"><i class="bi bi-x-octagon"></i><span>Payment failed: <?= e($pay['failure_reason']) ?></span></div>
      <a class="btn btn-gold btn-block" href="<?= $pay['purpose'] === 'deposit' ? url('wallet.php') : url('tournament.php?slug=' . urlencode((string)$pay['slug']) . '#register') ?>">Try again</a>
    <?php elseif ($pay['provider'] === 'simulator'): ?>
      <div class="mt2" style="background:#0d0d15;border:1px dashed rgba(139,61,255,.6);border-radius:18px;padding:18px;text-align:center">
        <span class="sim-tag">SIMULATED PAYMENT PROMPT</span>
        <div class="mt1" style="font-size:2.4rem"><i class="bi bi-phone-vibrate gold"></i></div>
        <p class="mb0">This stands in for the <?= PAY_METHODS[$pay['method']] ?> approval prompt on the payer's phone. No real money moves.</p>
        <form method="post" class="mt2"><?= csrf_field() ?>
          <input class="input" style="max-width:160px;margin:0 auto;text-align:center;letter-spacing:8px;font-size:1.4rem" name="pin" maxlength="4" inputmode="numeric" placeholder="PIN" autocomplete="off">
          <div class="row mt2" style="justify-content:center">
            <button class="btn btn-red" name="decision" value="decline" formnovalidate>Decline</button>
            <button class="btn btn-green" name="decision" value="approve">Approve <?= money($pay['amount']) ?></button>
          </div>
        </form>
      </div>
    <?php else: ?>
      <div class="bb-alert bb-alert-info mt2"><i class="bi bi-phone-vibrate"></i><span>Check your phone and approve the <?= PAY_METHODS[$pay['method']] ?> prompt. This page updates automatically.</span></div>
    <?php endif; ?>
    <?php if ($pay['status'] === 'pending'): ?>
      <div id="payStatus" data-ref="<?= e($pay['reference']) ?>" class="mt2 small muted" style="text-align:center"><i class="bi bi-arrow-repeat"></i> Waiting for server-side payment verification…</div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
