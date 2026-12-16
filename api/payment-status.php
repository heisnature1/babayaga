<?php
/** Polled by the payment page. Returns the SERVER's view of the payment; may trigger a server-side status check. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = current_user();
if (!$me) json_out(['ok' => false], 401);
$pay = row('SELECT p.*, t.slug FROM payment_transactions p LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE p.reference = ? AND p.user_id = ?', [qs('ref'), $me['id']]);
if (!$pay) json_out(['ok' => false, 'status' => 'unknown'], 404);
if ($pay['status'] === 'pending' && $pay['provider'] === 'hubtel' && strtotime($pay['created_at']) < time() - 20) {
    $s = hubtel_check_status($pay);
    if ($s === 'success') payment_apply_success((int)$pay['id'], 'status-check');
    elseif ($s === 'failed') payment_mark_failed((int)$pay['id'], 'Declined or timed out');
    $pay = row('SELECT p.*, t.slug FROM payment_transactions p LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE p.id = ?', [$pay['id']]);
}
json_out(['ok' => true, 'status' => $pay['status'], 'reason' => $pay['failure_reason'],
  'redirect' => url('pay.php?ref=' . urlencode($pay['reference'])),
  'back' => $pay['purpose'] === 'deposit' ? url('wallet.php') : url('tournament.php?slug=' . urlencode((string)$pay['slug']) . '#register')]);
