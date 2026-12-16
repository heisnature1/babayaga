<?php
/** STEP 7 → 8: creates the payment and the pending registration. Never confirms anything itself. */
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
if (!is_post()) redirect('tournaments.php');
csrf_check();

$t = row('SELECT * FROM tournaments WHERE id = ?', [(int)input('tournament_id')]);
if (!$t) redirect('tournaments.php');
$back = 'tournament.php?slug=' . urlencode($t['slug']) . '#register';
$fail = function (string $m) use ($back) { flash('danger', e($m)); redirect($back); };

if (empty($_POST['read']) || empty($_POST['terms'])) $fail('Please confirm you have read the rules and accept the tournament terms.');
if ($t['status'] !== 'open' || strtotime($t['reg_closes_at']) < time()) $fail('Registration is closed.');
if (confirmed_count((int)$t['id']) >= (int)$t['max_participants']) $fail('This tournament is full.');
if (row("SELECT id FROM tournament_registrations WHERE tournament_id = ? AND user_id = ? AND status = 'confirmed'", [$t['id'], $me['id']])) $fail('You are already registered.');
if (rate_limited('checkout:' . $me['id'], 10, 600)) $fail('Too many attempts. Please wait a few minutes.');

$extra = ['in_game_id' => substr((string)input('in_game_id'), 0, 60), 'team_name' => substr((string)input('team_name'), 0, 60), 'teammates' => substr((string)input('teammates'), 0, 255)];
if ($t['team_mode'] !== '1v1' && ($extra['team_name'] === '' || $extra['teammates'] === '')) $fail('Team name and teammates are required for team tournaments.');
$method = (string)input('method', 'wallet');
if (!isset(PAY_METHODS[$method])) $fail('Choose a payment method.');
$fee = (float)$t['entry_fee'];
if ($err = payment_precheck($me, $fee)) $fail($err);

// Save in-game ID to profile for next time
$game = row('SELECT account_field FROM games WHERE id = ?', [$t['game_id']]);
if ($game['account_field'] && $extra['in_game_id'] !== '') q('UPDATE gamer_profiles SET ' . $game['account_field'] . ' = COALESCE(' . $game['account_field'] . ', ?) WHERE user_id = ?', [$extra['in_game_id'], $me['id']]);

if ($method === 'wallet' || $fee <= 0) {
    try {
        $r = register_with_wallet($me, $t, $extra);
        flash('success', 'Registration confirmed for <b>' . e($t['name']) . '</b>. Ref ' . e($r['reference']) . '. Match details will appear in My Matches.');
        redirect('tournament.php?slug=' . urlencode($t['slug']));
    } catch (Throwable $e) { $fail($e->getMessage()); }
}

$msisdn = normalize_phone((string)input('msisdn'));
if ($method !== 'card' && !$msisdn) $fail('Enter a valid mobile money number.');

$idem = 'entry-' . $me['id'] . '-' . preg_replace('/[^a-f0-9]/', '', (string)input('idem'));
$pay = payment_create((int)$me['id'], 'tournament_entry', $fee, $method, $msisdn, (int)$t['id'], $idem);
if ($pay['status'] === 'pending') {
    q("DELETE FROM tournament_registrations WHERE tournament_id = ? AND user_id = ? AND status <> 'confirmed'", [$t['id'], $me['id']]);
    q("INSERT INTO tournament_registrations (tournament_id, user_id, payment_id, team_name, teammates, in_game_id, status, terms_accepted_at) VALUES (?,?,?,?,?,?,'pending_payment',NOW())",
      [$t['id'], $me['id'], $pay['id'], $extra['team_name'] ?: null, $extra['teammates'] ?: null, $extra['in_game_id'] ?: null]);
}
redirect('pay.php?ref=' . urlencode($pay['reference']));
