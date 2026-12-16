<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
$pageTitle = 'Transactions'; $active = 'transactions';
$tab = qs('tab', 'payments');
$page = max(1, (int)qs('page', '1')); $per = 25; $off = ($page - 1) * $per;
if ($tab === 'ledger') {
    $total = (int)val('SELECT COUNT(*) FROM wallet_transactions WHERE user_id = ?', [$me['id']]);
    $list = rows("SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT $per OFFSET $off", [$me['id']]);
} else {
    $total = (int)val('SELECT COUNT(*) FROM payment_transactions WHERE user_id = ?', [$me['id']]);
    $list = rows("SELECT p.*, t.name tname FROM payment_transactions p LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE p.user_id = ? ORDER BY p.id DESC LIMIT $per OFFSET $off", [$me['id']]);
}
require __DIR__ . '/includes/layout/header.php'; ?>
<div class="section-h"><h2>Transactions</h2></div>
<div class="tabs"><a class="<?= $tab !== 'ledger' ? 'active' : '' ?>" href="?tab=payments">Payments</a><a class="<?= $tab === 'ledger' ? 'active' : '' ?>" href="?tab=ledger">Wallet ledger</a></div>
<div class="table-wrap"><table class="tbl">
<?php if ($tab === 'ledger'): ?>
  <tr><th>Date</th><th>Description</th><th>Balance</th><th class="num">Amount</th><th>Ref</th></tr>
  <?php foreach ($list as $r): $in = $r['direction'] === 'credit'; ?>
  <tr><td class="small"><?= fmt_date($r['created_at'], 'M j, Y g:i A') ?></td><td><?= e($r['description']) ?> <?= $r['is_simulated'] ? '<span class="sim-tag">SIM</span>' : '' ?></td><td><?= ucfirst(explode(':', $r['account'])[2] ?? '') ?></td><td class="num <?= $in ? 'green' : 'red' ?>"><b><?= $in ? '+' : '−' ?><?= money($r['amount']) ?></b></td><td class="mono tiny muted"><?= e($r['txn_group']) ?></td></tr>
  <?php endforeach; ?>
<?php else: ?>
  <tr><th>Date</th><th>Reference</th><th>Purpose</th><th>Method</th><th class="num">Amount</th><th>Status</th></tr>
  <?php foreach ($list as $p): ?>
  <tr><td class="small"><?= fmt_date($p['created_at'], 'M j, Y g:i A') ?></td><td class="mono small"><?= $p['status'] === 'pending' ? '<a href="' . url('pay.php?ref=' . urlencode($p['reference'])) . '">' . e($p['reference']) . '</a>' : e($p['reference']) ?> <?= $p['is_simulated'] ? '<span class="sim-tag">SIM</span>' : '' ?></td>
    <td><?= $p['purpose'] === 'deposit' ? 'Wallet deposit' : 'Entry: ' . e($p['tname']) ?></td><td><?= PAY_METHODS[$p['method']] ?></td><td class="num"><b><?= money($p['amount']) ?></b></td><td><?= status_badge($p['status']) ?><?php if ($p['failure_reason']): ?><div class="tiny muted"><?= e($p['failure_reason']) ?></div><?php endif; ?></td></tr>
  <?php endforeach; ?>
<?php endif; ?>
<?php if (!$list): ?><tr><td colspan="6" class="empty">No transactions yet.</td></tr><?php endif; ?>
</table></div>
<?= pager($total, $per, $page, ['tab' => $tab]) ?>
<?php require __DIR__ . '/includes/layout/footer.php';
