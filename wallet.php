<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
$pageTitle = 'My Wallet'; $active = 'wallet';

if (is_post()) {
    csrf_check();
    $act = input('action');
    try {
        if ($act === 'deposit') {
            $amt = round((float)input('amount'), 2);
            $method = (string)input('method');
            if ($amt < 1) throw new RuntimeException('Minimum deposit is GH₵1.00.');
            if (!in_array($method, ['mtn_momo', 'telecel_cash', 'at_money', 'card'], true)) throw new RuntimeException('Choose a payment method.');
            if ($err = payment_precheck($me, $amt)) throw new RuntimeException($err);
            $msisdn = normalize_phone((string)input('msisdn'));
            if ($method !== 'card' && !$msisdn) throw new RuntimeException('Enter a valid mobile money number.');
            if (rate_limited('deposit:' . $me['id'], 8, 600)) throw new RuntimeException('Too many attempts. Please wait.');
            $pay = payment_create((int)$me['id'], 'deposit', $amt, $method, $msisdn, null, 'dep-' . $me['id'] . '-' . preg_replace('/[^a-f0-9]/', '', (string)input('idem')));
            redirect('pay.php?ref=' . urlencode($pay['reference']));
        }
        if ($act === 'withdraw') {
            $wd = withdrawal_request($me, round((float)input('amount'), 2), (string)input('method'), (string)input('msisdn'), trim((string)input('account_name')) ?: (string)$me['username']);
            flash('success', 'Withdrawal request ' . e($wd['reference']) . ' submitted for review.');
        }
        if ($act === 'promo') {
            $amt = redeem_promo((int)$me['id'], (string)input('code'));
            flash('success', money($amt) . ' promotional credit added (tournament entries only).');
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('wallet.php');
}

$w = wallet_for((int)$me['id']);
$total = (float)$w['deposit_balance'] + (float)$w['prize_balance'] + (float)$w['promo_balance'];
$withdrawals = rows('SELECT * FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$me['id']]);
$prizes = rows('SELECT pd.*, t.name tname, t.slug FROM prize_distributions pd JOIN tournaments t ON t.id = pd.tournament_id WHERE pd.user_id = ? ORDER BY pd.id DESC', [$me['id']]);
$recent = rows('SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 8', [$me['id']]);
require __DIR__ . '/includes/layout/header.php'; ?>
<div class="grid split32">
  <div class="wallet-hero">
    <div class="row between center"><div class="small muted" style="letter-spacing:2px">TOTAL BALANCE</div><?= real_money_enabled() ? '' : '<span class="sim-tag">SIMULATED</span>' ?></div>
    <div class="big"><?= money($total) ?></div>
    <div class="bal-split">
      <div><span>Withdrawable winnings</span><b class="green"><?= money($w['prize_balance']) ?></b></div>
      <div><span>Deposit (entries only)</span><b><?= money($w['deposit_balance']) ?></b></div>
      <div><span>Promo credit (entries only)</span><b class="purple"><?= money($w['promo_balance']) ?></b></div>
    </div>
    <div class="row mt2"><button class="btn btn-gold" data-modal="#depositModal"><i class="bi bi-plus-lg"></i> Deposit</button><button class="btn btn-ghost" data-modal="#withdrawModal"><i class="bi bi-arrow-up-right"></i> Withdraw</button><button class="btn btn-ghost" data-modal="#promoModal"><i class="bi bi-gift"></i> Promo code</button></div>
  </div>
  <div class="grid g2" style="align-content:start">
    <div class="stat"><div class="ic"><i class="bi bi-hourglass-split"></i></div><div><b><?= money0($w['pending_winnings']) ?></b><span>Pending winnings</span></div></div>
    <div class="stat"><div class="ic b"><i class="bi bi-ticket-perforated"></i></div><div><b><?= money0($w['total_entries']) ?></b><span>Total entries</span></div></div>
    <div class="stat"><div class="ic g"><i class="bi bi-trophy"></i></div><div><b><?= money0($w['total_prizes']) ?></b><span>Prizes won</span></div></div>
    <div class="stat"><div class="ic p"><i class="bi bi-bank"></i></div><div><b><?= money0($w['total_withdrawn']) ?></b><span>Withdrawn</span></div></div>
  </div>
</div>
<div class="bb-alert bb-alert-info mt2 small"><i class="bi bi-info-circle"></i><span>Balances are kept separate: only <b>verified prize winnings</b> can be withdrawn. Deposits and promo credit can be used for tournament entries. Promo credit is used first when you pay from your wallet.</span></div>

<div class="grid g2 mt2">
  <div class="card"><div class="card-h"><h4>Prize history</h4></div>
    <?php if ($prizes): ?><table class="tbl"><?php foreach ($prizes as $p): ?><tr><td><a href="<?= url('tournament.php?slug=' . urlencode($p['slug'])) ?>"><?= e($p['tname']) ?></a><div class="small muted"><?= ordinal((int)$p['position']) ?> place · <?= fmt_date($p['created_at'], 'M j, Y') ?></div></td><td class="num gold"><b><?= money($p['amount']) ?></b></td><td class="num"><?= status_badge($p['status'] === 'pending_approval' ? 'pending' : $p['status']) ?></td></tr><?php endforeach; ?></table>
    <?php else: ?><div class="empty"><i class="bi bi-trophy"></i>No prizes yet — your first one is a tournament away.</div><?php endif; ?>
  </div>
  <div class="card"><div class="card-h"><h4>Withdrawals</h4></div>
    <?php if ($withdrawals): ?><table class="tbl"><?php foreach ($withdrawals as $x): ?><tr><td><b class="mono small"><?= e($x['reference']) ?></b><div class="small muted"><?= PAY_METHODS[$x['method']] ?? 'Bank' ?> · <?= e($x['msisdn']) ?> · <?= time_ago($x['created_at']) ?></div><?php if ($x['review_note'] && $x['status'] === 'rejected'): ?><div class="small red"><?= e($x['review_note']) ?></div><?php endif; ?></td><td class="num"><b><?= money($x['amount']) ?></b></td><td class="num"><?= status_badge($x['status']) ?></td></tr><?php endforeach; ?></table>
    <?php else: ?><div class="empty">No withdrawals yet.</div><?php endif; ?>
  </div>
</div>

<div class="card mt2"><div class="card-h"><h4>Recent activity</h4><a href="<?= url('transactions.php') ?>">All transactions</a></div>
  <?php if ($recent): ?><table class="tbl"><?php foreach ($recent as $r): $in = $r['direction'] === 'credit'; ?>
    <tr><td><b><?= e($r['description']) ?></b><div class="small muted"><?= ucfirst(explode(':', $r['account'])[2] ?? '') ?> balance · <?= fmt_date($r['created_at']) ?> <?= $r['is_simulated'] ? '<span class="sim-tag">SIM</span>' : '' ?></div></td><td class="num <?= $in ? 'green' : 'red' ?>"><b><?= $in ? '+' : '−' ?><?= money($r['amount']) ?></b></td></tr>
  <?php endforeach; ?></table><?php else: ?><div class="empty">No transactions yet.</div><?php endif; ?>
</div>

<div class="modal" id="depositModal"><div class="modal-box"><div class="modal-h"><h3>Deposit</h3><button class="modal-x">&times;</button></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="deposit"><input type="hidden" name="idem" value="<?= bin2hex(random_bytes(16)) ?>">
    <div class="fld"><label>Amount (GH₵)</label><input class="input" type="number" name="amount" min="1" step="0.01" max="<?= e(setting('max_single_deposit', '2000')) ?>" required placeholder="e.g. 20"></div>
    <div class="row" style="gap:6px;margin:-6px 0 14px"><?php foreach ([5, 10, 20, 50, 100] as $q): ?><button type="button" class="btn btn-ghost btn-sm" onclick="this.form.amount.value=<?= $q ?>">GH₵<?= $q ?></button><?php endforeach; ?></div>
    <div class="fld"><label>Method</label><div class="pay-methods">
      <div class="pay-opt"><input type="radio" name="method" id="d-mtn" value="mtn_momo" checked><label for="d-mtn"><span class="pm-logo pm-mtn">MTN<br>MoMo</span>MTN MoMo</label></div>
      <div class="pay-opt"><input type="radio" name="method" id="d-tel" value="telecel_cash"><label for="d-tel"><span class="pm-logo pm-telecel">telecel</span>Telecel Cash</label></div>
      <div class="pay-opt"><input type="radio" name="method" id="d-at" value="at_money"><label for="d-at"><span class="pm-logo pm-at">AT</span>AT Money</label></div>
      <div class="pay-opt"><input type="radio" name="method" id="d-card" value="card"><label for="d-card"><span class="pm-logo pm-card"><i class="bi bi-credit-card"></i></span>Bank Card</label></div>
    </div></div>
    <div class="fld"><label>Mobile money number</label><input class="input" name="msisdn" value="<?= e($me['phone']) ?>"></div>
    <?php if ($me['daily_deposit_limit'] !== null): ?><p class="small muted">Your daily limit: <?= money($me['daily_deposit_limit']) ?> (change in Settings).</p><?php endif; ?>
    <button class="btn btn-gold btn-block">Continue to payment</button></form></div></div>

<div class="modal" id="withdrawModal"><div class="modal-box"><div class="modal-h"><h3>Withdraw winnings</h3><button class="modal-x">&times;</button></div>
  <div class="breakdown mb2"><div><span>Available to withdraw</span><b class="green"><?= money($w['prize_balance']) ?></b></div><div><span>Minimum</span><b><?= money(setting('min_withdrawal', '10')) ?></b></div></div>
  <?php if (setting('kyc_required_for_withdrawal', '1') === '1' && $me['kyc_status'] !== 'verified'): ?>
    <div class="bb-alert bb-alert-warning"><i class="bi bi-person-vcard"></i><span>Identity verification is required before your first withdrawal. <a href="<?= url('profile.php#kyc') ?>">Verify now</a>.</span></div>
  <?php else: ?>
  <form method="post" data-confirm="Submit this withdrawal request?"><?= csrf_field() ?><input type="hidden" name="action" value="withdraw">
    <div class="fld"><label>Amount (GH₵)</label><input class="input" type="number" name="amount" min="<?= e(setting('min_withdrawal', '10')) ?>" max="<?= e($w['prize_balance']) ?>" step="0.01" required></div>
    <div class="fld"><label>Payout method</label><select class="input" name="method"><option value="mtn_momo">MTN Mobile Money</option><option value="telecel_cash">Telecel Cash</option><option value="at_money">AT Money</option><option value="bank">Bank transfer</option></select></div>
    <div class="fld"><label>Number / account</label><input class="input" name="msisdn" value="<?= e($me['phone']) ?>" required></div>
    <div class="fld"><label>Registered account name</label><input class="input" name="account_name" value="<?= e($me['full_name'] ?? '') ?>" required></div>
    <p class="small muted">Withdrawals are reviewed for security, usually within 24 hours. The account name must match your verified identity.</p>
    <button class="btn btn-gold btn-block">Request withdrawal</button></form>
  <?php endif; ?></div></div>

<div class="modal" id="promoModal"><div class="modal-box"><div class="modal-h"><h3>Redeem promo code</h3><button class="modal-x">&times;</button></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="promo"><div class="fld"><input class="input" name="code" placeholder="e.g. WELCOME5" required style="text-transform:uppercase"></div>
  <p class="small muted">Promo credit can only be used for tournament entries and cannot be withdrawn.</p><button class="btn btn-gold btn-block">Redeem</button></form></div></div>
<?php
$pageScripts = '<script>if(location.hash==="#deposit")$("#depositModal").addClass("open");if(location.hash==="#withdraw")$("#withdrawModal").addClass("open");</script>';
require __DIR__ . '/includes/layout/footer.php';
