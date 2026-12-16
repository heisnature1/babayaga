<?php
/**
 * Payment provider webhook (server-to-server).
 * Expects JSON {reference, status, amount, provider_ref} with header X-Signature: hex HMAC-SHA256(body, WEBHOOK_SECRET).
 * Idempotent: repeated callbacks for the same reference are ignored after the first state change.
 * For Hubtel: map their callback fields (ClientReference, Status, Amount, TransactionId) to this shape in the adapter below,
 * and validate using their recommended method (IP allow-list and/or status re-query via hubtel_check_status()).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
if (!is_post()) json_out(['ok' => false, 'error' => 'POST only'], 405);
$raw = file_get_contents('php://input') ?: '';
$sig = $_SERVER['HTTP_X_SIGNATURE'] ?? '';

// --- Hubtel-style callback adapter: re-verify with provider instead of trusting the body.
$j = json_decode($raw, true);
if (!$sig && is_array($j) && isset($j['Data']['ClientReference'])) {
    $pay = row('SELECT * FROM payment_transactions WHERE reference = ?', [$j['Data']['ClientReference']]);
    if ($pay && $pay['provider'] === 'hubtel') {
        $s = hubtel_check_status($pay); // never trust the callback alone
        if ($s === 'success') payment_apply_success((int)$pay['id'], (string)($j['Data']['TransactionId'] ?? ''), $raw);
        elseif ($s === 'failed') payment_mark_failed((int)$pay['id'], 'Provider reported failure', $raw);
    }
    json_out(['ok' => true]);
}
$res = payment_handle_callback($raw, $sig);
audit('payment_webhook', 'payment_transactions', null, ['ok' => $res['ok'], 'error' => $res['error'] ?? null]);
json_out($res, $res['ok'] ? 200 : 400);
