<?php
/**
 * Payments, registrations, withdrawals.
 *
 * Rule: a player is only ever registered after the server marks the payment `success`
 * — via a signed provider webhook / status check (payment_apply_success), never from a
 * browser "success" redirect.
 */

function payment_provider(): string { return real_money_enabled() ? 'hubtel' : 'simulator'; }

function webhook_signature(string $body): string { return hash_hmac('sha256', $body, WEBHOOK_SECRET); }

/** Responsible-gaming and account checks before any money-in. Returns error string or null. */
function payment_precheck(array $user, float $amount): ?string
{
    if ($user['status'] !== 'active') return 'Your account is not active.';
    if ($user['self_excluded_until'] && strtotime($user['self_excluded_until']) > time())
        return 'You are in a self-exclusion period until ' . fmt_date($user['self_excluded_until'], 'M j, Y') . '.';
    if ($user['daily_deposit_limit'] !== null) {
        $today = (float)val("SELECT COALESCE(SUM(amount),0) FROM payment_transactions WHERE user_id = ? AND method <> 'wallet' AND status IN ('pending','success') AND created_at >= CURDATE()", [$user['id']]);
        if ($today + $amount > (float)$user['daily_deposit_limit'] + 0.001)
            return 'This would exceed your daily spending limit of ' . money($user['daily_deposit_limit']) . '.';
    }
    $max = (float)setting('max_single_deposit', '2000');
    if ($amount > $max) return 'Maximum single payment is ' . money($max) . '.';
    return null;
}

/** Create a pending external payment (MoMo / card). Returns the payment row. Idempotent on $idemKey. */
function payment_create(int $userId, string $purpose, float $amount, string $method, ?string $msisdn, ?int $tournamentId, string $idemKey): array
{
    $existing = row('SELECT * FROM payment_transactions WHERE idempotency_key = ?', [$idemKey]);
    if ($existing) return $existing;
    $ref = 'BBP' . date('ymd') . rand_code(8);
    $provider = payment_provider();
    q('INSERT INTO payment_transactions (reference, idempotency_key, user_id, purpose, tournament_id, amount, method, msisdn, provider, is_simulated) VALUES (?,?,?,?,?,?,?,?,?,?)',
      [$ref, $idemKey, $userId, $purpose, $tournamentId, round($amount, 2), $method, $msisdn, $provider, $provider === 'simulator' ? 1 : 0]);
    $pay = row('SELECT * FROM payment_transactions WHERE reference = ?', [$ref]);
    if ($provider === 'hubtel') hubtel_initiate($pay);
    audit('payment_created', 'payment_transactions', (int)$pay['id'], ['ref' => $ref, 'amount' => $amount, 'purpose' => $purpose]);
    return $pay;
}

/**
 * Webhook entry point (also used by the simulator). Verifies HMAC signature, then applies.
 * Payload: {reference, status: success|failed, provider_ref, amount}
 */
function payment_handle_callback(string $rawBody, string $signature): array
{
    if (!hash_equals(webhook_signature($rawBody), $signature)) return ['ok' => false, 'error' => 'bad signature'];
    $p = json_decode($rawBody, true);
    if (!is_array($p) || empty($p['reference'])) return ['ok' => false, 'error' => 'bad payload'];
    $pay = row('SELECT * FROM payment_transactions WHERE reference = ?', [$p['reference']]);
    if (!$pay) return ['ok' => false, 'error' => 'unknown reference'];
    if (abs((float)$p['amount'] - (float)$pay['amount']) > 0.001) {
        payment_mark_failed((int)$pay['id'], 'Amount mismatch from provider', $rawBody);
        return ['ok' => false, 'error' => 'amount mismatch'];
    }
    if (($p['status'] ?? '') === 'success') payment_apply_success((int)$pay['id'], (string)($p['provider_ref'] ?? ''), $rawBody);
    else payment_mark_failed((int)$pay['id'], (string)($p['reason'] ?? 'Declined by payer'), $rawBody);
    return ['ok' => true];
}

function payment_mark_failed(int $payId, string $reason, string $raw = ''): void
{
    q("UPDATE payment_transactions SET status='failed', failure_reason=?, raw_callback=?, verified_at=NOW() WHERE id=? AND status='pending'", [$reason, $raw, $payId]);
    $pay = row('SELECT * FROM payment_transactions WHERE id = ?', [$payId]);
    if ($pay && $pay['purpose'] === 'tournament_entry') {
        q("DELETE FROM tournament_registrations WHERE payment_id = ? AND status = 'pending_payment'", [$payId]);
    }
    if ($pay) notify((int)$pay['user_id'], 'payment', 'Payment not completed', 'Payment ' . $pay['reference'] . ' was not completed: ' . $reason, 'transactions.php');
}

/** Idempotent: locks the payment row; only a `pending` payment moves to `success`. */
function payment_apply_success(int $payId, string $providerRef, string $raw = ''): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pay = row('SELECT * FROM payment_transactions WHERE id = ? FOR UPDATE', [$payId]);
        if (!$pay || $pay['status'] !== 'pending') { $pdo->commit(); return false; }
        q("UPDATE payment_transactions SET status='success', provider_ref=?, raw_callback=?, verified_at=NOW() WHERE id=?", [$providerRef ?: null, $raw, $payId]);
        $sim = (bool)$pay['is_simulated'];
        $clearing = 'clearing:' . $pay['provider'];
        $uid = (int)$pay['user_id'];
        $amt = (float)$pay['amount'];

        if ($pay['purpose'] === 'deposit') {
            ledger_post([[$clearing, 'debit', $amt], ["user:$uid:deposit", 'credit', $amt]], 'payment', $payId, 'Deposit ' . $pay['reference'], $sim);
            $pdo->commit();
            notify($uid, 'payment', 'Deposit received', money($amt) . ' added to your wallet (' . PAY_METHODS[$pay['method']] . ').', 'wallet.php', 'app,sms');
            return true;
        }

        // Tournament entry paid directly
        $tid = (int)$pay['tournament_id'];
        $t = row('SELECT * FROM tournaments WHERE id = ? FOR UPDATE', [$tid]);
        $reg = row('SELECT * FROM tournament_registrations WHERE payment_id = ? FOR UPDATE', [$payId]);
        $full = confirmed_count($tid) >= (int)$t['max_participants'];
        if (!$reg || $t['status'] !== 'open' || $full) {
            // Can't seat the player any more: money goes to their deposit wallet instead (no loss).
            ledger_post([[$clearing, 'debit', $amt], ["user:$uid:deposit", 'credit', $amt]], 'payment', $payId, 'Entry could not be seated — credited to wallet', $sim);
            if ($reg) q("UPDATE tournament_registrations SET status='cancelled' WHERE id=?", [$reg['id']]);
            $pdo->commit();
            notify($uid, 'payment', 'Tournament full — funds credited', 'Your payment for ' . $t['name'] . ' was received but the tournament had filled or closed. ' . money($amt) . ' was added to your wallet.', 'wallet.php');
            return true;
        }
        ledger_post([[$clearing, 'debit', $amt], ["escrow:t:$tid", 'credit', $amt]], 'tournament_entry', $tid, 'Entry fee — ' . $t['name'], $sim);
        registration_confirm((int)$reg['id'], $payId);
        $pdo->commit();
        registration_post_confirm((int)$reg['id']);
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('payment_apply_success: ' . $e->getMessage());
        throw $e;
    }
}

/** Pay an entry fee from wallet (promo credit used first, then deposit balance). */
function register_with_wallet(array $user, array $t, array $extra): array
{
    $pdo = db();
    $uid = (int)$user['id']; $tid = (int)$t['id']; $fee = (float)$t['entry_fee'];
    $pdo->beginTransaction();
    try {
        $t = row('SELECT * FROM tournaments WHERE id = ? FOR UPDATE', [$tid]);
        if ($t['status'] !== 'open' || strtotime($t['reg_closes_at']) < time()) throw new RuntimeException('Registration is closed.');
        if (confirmed_count($tid) >= (int)$t['max_participants']) throw new RuntimeException('This tournament is full.');
        if (row("SELECT id FROM tournament_registrations WHERE tournament_id=? AND user_id=? AND status = 'confirmed'", [$tid, $uid]))
            throw new RuntimeException('You are already registered for this tournament.');
        // An abandoned MoMo attempt is replaced; if that payment later succeeds it is credited to the wallet instead.
        $w = wallet_for($uid, true);
        $promo = min((float)$w['promo_balance'], $fee);
        $dep = round($fee - $promo, 2);
        if ($dep > (float)$w['deposit_balance'] + 0.001) throw new RuntimeException('Insufficient wallet balance. Deposit or pay with Mobile Money.');

        $ref = 'BBW' . date('ymd') . rand_code(8);
        q("INSERT INTO payment_transactions (reference, idempotency_key, user_id, purpose, tournament_id, amount, method, provider, status, is_simulated, verified_at)
           VALUES (?,?,?,'tournament_entry',?,?,'wallet','wallet','success',?,NOW())", [$ref, 'wallet-' . $ref, $uid, $tid, $fee, real_money_enabled() ? 0 : 1]);
        $payId = (int)$pdo->lastInsertId();
        q("DELETE FROM tournament_registrations WHERE tournament_id=? AND user_id=? AND status <> 'confirmed'", [$tid, $uid]);
        q('INSERT INTO tournament_registrations (tournament_id, user_id, payment_id, team_name, teammates, in_game_id, status, terms_accepted_at) VALUES (?,?,?,?,?,?,\'pending_payment\',NOW())',
          [$tid, $uid, $payId, $extra['team_name'] ?: null, $extra['teammates'] ?: null, $extra['in_game_id'] ?: null]);
        $regId = (int)$pdo->lastInsertId();
        if ($fee > 0) {
            $lines = [];
            if ($promo > 0) $lines[] = ["user:$uid:promo", 'debit', $promo];
            if ($dep > 0)   $lines[] = ["user:$uid:deposit", 'debit', $dep];
            $lines[] = ["escrow:t:$tid", 'credit', $fee];
            ledger_post($lines, 'tournament_entry', $tid, 'Entry fee (wallet) — ' . $t['name'], !real_money_enabled());
        }
        registration_confirm($regId, $payId);
        $pdo->commit();
        registration_post_confirm($regId);
        return ['reg_id' => $regId, 'reference' => $ref];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Inside transaction: mark registration confirmed and seat participant. */
function registration_confirm(int $regId, int $payId): void
{
    $reg = row('SELECT * FROM tournament_registrations WHERE id = ?', [$regId]);
    q("UPDATE tournament_registrations SET status='confirmed', confirmed_at=NOW(), payment_id=? WHERE id=?", [$payId, $regId]);
    q('INSERT IGNORE INTO tournament_participants (tournament_id, user_id) VALUES (?,?)', [$reg['tournament_id'], $reg['user_id']]);
    $fee = (float)val('SELECT entry_fee FROM tournaments WHERE id = ?', [$reg['tournament_id']]);
    wallet_for((int)$reg['user_id']);
    q('UPDATE wallets SET total_entries = total_entries + ? WHERE user_id = ?', [$fee, $reg['user_id']]);
}

/** After commit: notifications, XP, achievements, multi-account heuristics. */
function registration_post_confirm(int $regId): void
{
    $reg = row('SELECT r.*, t.name, t.starts_at, t.slug, t.entry_fee FROM tournament_registrations r JOIN tournaments t ON t.id = r.tournament_id WHERE r.id = ?', [$regId]);
    $uid = (int)$reg['user_id'];
    notify($uid, 'registration', 'You\'re in: ' . $reg['name'], 'Registration confirmed. Competition starts ' . fmt_date($reg['starts_at']) . '. Match details will appear in My Matches.', 'tournament.php?slug=' . $reg['slug'], 'app,sms,email');
    add_xp($uid, 25);
    grant_achievement($uid, 'first_entry');
    if ((int)val("SELECT COUNT(*) FROM tournament_registrations WHERE user_id=? AND status='confirmed'", [$uid]) >= 10) grant_achievement($uid, 'ten_entries');
    // Multi-account heuristic: another confirmed entrant shares signup/last IP.
    $u = row('SELECT signup_ip, last_ip FROM users WHERE id = ?', [$uid]);
    $dupe = val("SELECT GROUP_CONCAT(u.username) FROM tournament_registrations r JOIN users u ON u.id = r.user_id
                 WHERE r.tournament_id = ? AND r.status = 'confirmed' AND u.id <> ? AND (u.signup_ip IN (?,?) OR u.last_ip IN (?,?))",
                 [$reg['tournament_id'], $uid, $u['signup_ip'], $u['last_ip'], $u['signup_ip'], $u['last_ip']]);
    if ($dupe) {
        q('UPDATE users SET risk_flag = ? WHERE id = ?', ['Shares IP with ' . substr($dupe, 0, 200) . ' in tournament #' . $reg['tournament_id'], $uid]);
        audit('fraud_flag_multi_account', 'users', $uid, ['tournament' => $reg['tournament_id'], 'shared_with' => $dupe]);
    }
}

// ----------------------------------------------------------------------------- withdrawals
function withdrawal_request(array $user, float $amount, string $method, string $msisdn, string $accountName): array
{
    $min = (float)setting('min_withdrawal', '10');
    if ($amount < $min) throw new RuntimeException('Minimum withdrawal is ' . money($min) . '.');
    if (setting('kyc_required_for_withdrawal', '1') === '1' && $user['kyc_status'] !== 'verified')
        throw new RuntimeException('Identity verification (KYC) is required before withdrawing. Submit it under My Profile.');
    if (!isset(PAY_METHODS[$method]) && $method !== 'bank') throw new RuntimeException('Choose a payout method.');
    if ((int)val("SELECT COUNT(*) FROM withdrawals WHERE user_id=? AND status IN ('pending','approved')", [$user['id']]) >= 3)
        throw new RuntimeException('You already have withdrawals being processed.');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $w = wallet_for((int)$user['id'], true);
        if ($amount > (float)$w['prize_balance'] + 0.001) throw new RuntimeException('Only verified prize winnings can be withdrawn. Available: ' . money($w['prize_balance']));
        $ref = 'BBW' . date('ymd') . rand_code(7);
        q('INSERT INTO withdrawals (reference, user_id, amount, method, msisdn, account_name, is_simulated) VALUES (?,?,?,?,?,?,?)',
          [$ref, $user['id'], round($amount, 2), $method, $msisdn, $accountName, real_money_enabled() ? 0 : 1]);
        $wid = (int)$pdo->lastInsertId();
        ledger_post([["user:{$user['id']}:prize", 'debit', $amount], ['payout:pending', 'credit', $amount]], 'withdrawal', $wid, 'Withdrawal request ' . $ref, !real_money_enabled());
        $pdo->commit();
        notify((int)$user['id'], 'withdrawal', 'Withdrawal requested', money($amount) . ' to ' . $msisdn . ' is pending review.', 'wallet.php');
        audit('withdrawal_requested', 'withdrawals', $wid, ['amount' => $amount]);
        return row('SELECT * FROM withdrawals WHERE id = ?', [$wid]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function withdrawal_approve(int $wid, int $adminId, string $note = ''): void
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $w = row('SELECT * FROM withdrawals WHERE id = ? FOR UPDATE', [$wid]);
        if (!$w || $w['status'] !== 'pending') throw new RuntimeException('Withdrawal is not pending.');
        $provider = $w['is_simulated'] ? 'simulator' : 'hubtel';
        $payoutRef = $provider === 'simulator' ? 'SIM-PAYOUT-' . rand_code(8) : hubtel_payout($w);
        q("UPDATE withdrawals SET status='completed', reviewed_by=?, review_note=?, reviewed_at=NOW(), completed_at=NOW(), payout_ref=? WHERE id=?", [$adminId, $note ?: null, $payoutRef, $wid]);
        ledger_post([['payout:pending', 'debit', (float)$w['amount']], ['clearing:' . $provider, 'credit', (float)$w['amount']]], 'withdrawal', $wid, 'Payout ' . $w['reference'], (bool)$w['is_simulated']);
        q('UPDATE wallets SET total_withdrawn = total_withdrawn + ? WHERE user_id = ?', [$w['amount'], $w['user_id']]);
        $pdo->commit();
        notify((int)$w['user_id'], 'withdrawal', 'Withdrawal completed', money($w['amount']) . ' sent to ' . $w['msisdn'] . ($w['is_simulated'] ? ' (SIMULATED — demo mode)' : '') . '. Ref ' . $payoutRef, 'wallet.php', 'app,sms');
        audit('withdrawal_approved', 'withdrawals', $wid, ['amount' => $w['amount'], 'payout_ref' => $payoutRef]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function withdrawal_reject(int $wid, int $adminId, string $note): void
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $w = row('SELECT * FROM withdrawals WHERE id = ? FOR UPDATE', [$wid]);
        if (!$w || $w['status'] !== 'pending') throw new RuntimeException('Withdrawal is not pending.');
        q("UPDATE withdrawals SET status='rejected', reviewed_by=?, review_note=?, reviewed_at=NOW() WHERE id=?", [$adminId, $note, $wid]);
        ledger_post([['payout:pending', 'debit', (float)$w['amount']], ["user:{$w['user_id']}:prize", 'credit', (float)$w['amount']]], 'withdrawal', $wid, 'Withdrawal rejected — funds returned', (bool)$w['is_simulated']);
        $pdo->commit();
        notify((int)$w['user_id'], 'withdrawal', 'Withdrawal not approved', money($w['amount']) . ' returned to your prize balance. Reason: ' . $note, 'wallet.php');
        audit('withdrawal_rejected', 'withdrawals', $wid, ['note' => $note]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ----------------------------------------------------------------------------- Hubtel adapter
/**
 * Live integration points. These run only when real money is enabled (compliance gate passed
 * AND credentials set). Confirm request fields and endpoints against your Hubtel merchant
 * documentation before going live — they differ per product (Online Checkout vs Direct Receive).
 */
function hubtel_request(string $url, array $body): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Basic ' . base64_encode(HUBTEL_CLIENT_ID . ':' . HUBTEL_CLIENT_SECRET)],
        CURLOPT_POSTFIELDS => json_encode($body),
    ]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => json_decode((string)$res, true) ?? []];
}
function hubtel_channel(string $method): string
{
    return ['mtn_momo' => 'mtn-gh', 'telecel_cash' => 'vodafone-gh', 'at_money' => 'tigo-gh', 'card' => 'card'][$method] ?? 'mtn-gh';
}
function hubtel_initiate(array $pay): void
{
    $r = hubtel_request(HUBTEL_RECEIVE_URL, [
        'CustomerMsisdn' => $pay['msisdn'], 'Channel' => hubtel_channel($pay['method']), 'Amount' => (float)$pay['amount'],
        'PrimaryCallbackUrl' => (isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] : '') . url('api/payment-webhook.php'),
        'Description' => 'BABAYAGA E-GAMES ' . $pay['purpose'], 'ClientReference' => $pay['reference'],
    ]);
    if ($r['code'] >= 400) payment_mark_failed((int)$pay['id'], 'Provider rejected request', json_encode($r['body']));
}
/** Server-side status check (reconciliation). Never trust the browser. */
function hubtel_check_status(array $pay): ?string
{
    if (HUBTEL_STATUS_URL === '') return null;
    $r = hubtel_request(HUBTEL_STATUS_URL, ['ClientReference' => $pay['reference']]);
    $s = strtolower((string)($r['body']['data']['status'] ?? $r['body']['Status'] ?? ''));
    return in_array($s, ['success', 'paid', 'successful'], true) ? 'success' : (in_array($s, ['failed', 'cancelled'], true) ? 'failed' : null);
}
function hubtel_payout(array $w): string
{
    $r = hubtel_request(HUBTEL_SEND_URL, [
        'RecipientMsisdn' => $w['msisdn'], 'RecipientName' => $w['account_name'], 'Channel' => hubtel_channel($w['method']),
        'Amount' => (float)$w['amount'], 'ClientReference' => $w['reference'], 'Description' => 'BABAYAGA prize payout',
    ]);
    if ($r['code'] >= 400) throw new RuntimeException('Payout provider error: ' . json_encode($r['body']));
    return (string)($r['body']['data']['transactionId'] ?? $r['body']['TransactionId'] ?? $w['reference']);
}

// ----------------------------------------------------------------------------- promotions
/** Redeem a promo code into promotional credit (entries only, never withdrawable). Returns amount. */
function redeem_promo(int $userId, string $code): float
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $p = row('SELECT * FROM promotions WHERE promo_code = ? FOR UPDATE', [strtoupper(trim($code))]);
        if (!$p || !$p['is_active'] || (float)$p['credit_amount'] <= 0) throw new RuntimeException('Invalid promo code.');
        if ($p['ends_at'] && strtotime($p['ends_at']) < time()) throw new RuntimeException('This promotion has ended.');
        if ($p['max_redemptions'] !== null && (int)$p['redemptions'] >= (int)$p['max_redemptions']) throw new RuntimeException('This promotion is fully redeemed.');
        if (val("SELECT id FROM wallet_transactions WHERE ref_type = 'promo' AND ref_id = ? AND user_id = ? LIMIT 1", [$p['id'], $userId])) throw new RuntimeException('You already used this code.');
        $u = row('SELECT phone_verified_at FROM users WHERE id = ?', [$userId]);
        if (!$u['phone_verified_at']) throw new RuntimeException('Verify your phone first.');
        ledger_post([['platform:marketing', 'debit', (float)$p['credit_amount']], ["user:$userId:promo", 'credit', (float)$p['credit_amount']]], 'promo', (int)$p['id'], 'Promo ' . $p['promo_code'], !real_money_enabled());
        q('UPDATE promotions SET redemptions = redemptions + 1 WHERE id = ?', [$p['id']]);
        $pdo->commit();
        notify($userId, 'promo', 'Promo credit added', money($p['credit_amount']) . ' promotional credit for tournament entries (not withdrawable).', 'wallet.php');
        return (float)$p['credit_amount'];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
