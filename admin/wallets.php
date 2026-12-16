<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('wallets');
$pageTitle = 'Wallets & Ledger'; $active = 'wallets';
$tab = qs('tab', 'wallets');
$issues = null;
if (is_post()) { csrf_check(); $issues = ledger_integrity(); audit('ledger_integrity_check', null, null, ['issues' => count($issues)]); }

$tot = row('SELECT COALESCE(SUM(deposit_balance),0) d, COALESCE(SUM(prize_balance),0) p, COALESCE(SUM(promo_balance),0) pr, COALESCE(SUM(pending_winnings),0) pw FROM wallets');
$accounts = rows("SELECT CASE WHEN account LIKE 'user:%:deposit' THEN 'Players: deposit balances' WHEN account LIKE 'user:%:prize' THEN 'Players: withdrawable prizes'
    WHEN account LIKE 'user:%:promo' THEN 'Players: promo credit' WHEN account LIKE 'escrow:t:%' THEN 'Tournament escrow (unsettled entries)' WHEN account LIKE 'pool:t:%' THEN 'Prize pools awaiting payout' ELSE account END grp,
    SUM(CASE WHEN direction='debit' THEN amount ELSE 0 END) dr, SUM(CASE WHEN direction='credit' THEN amount ELSE 0 END) cr
    FROM wallet_transactions GROUP BY grp ORDER BY grp");
$page = max(1, (int)qs('page', '1')); $per = 40;
if ($tab === 'ledger') {
    $acc = qs('account'); $grp = qs('group');
    $w = ['1=1']; $pa = [];
    if ($acc !== '') { $w[] = 'account LIKE ?'; $pa[] = str_replace('*', '%', $acc); }
    if ($grp !== '') { $w[] = 'txn_group = ?'; $pa[] = $grp; }
    $where = implode(' AND ', $w);
    $total = (int)val("SELECT COUNT(*) FROM wallet_transactions WHERE $where", $pa);
    $list = rows("SELECT * FROM wallet_transactions WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $pa);
} else {
    $q = qs('q');
    $total = (int)val('SELECT COUNT(*) FROM wallets w JOIN users u ON u.id = w.user_id WHERE u.username LIKE ?', ['%' . $q . '%']);
    $list = rows("SELECT w.*, u.username, u.status FROM wallets w JOIN users u ON u.id = w.user_id WHERE u.username LIKE ? ORDER BY (w.deposit_balance + w.prize_balance + w.promo_balance) DESC LIMIT $per OFFSET " . (($page - 1) * $per), ['%' . $q . '%']);
}
require __DIR__ . '/_header.php'; ?>
<div class="kpi-row mb2">
  <div class="stat"><div class="ic b"><i class="bi bi-wallet2"></i></div><div><b><?= money0($tot['d']) ?></b><span>Deposit balances (liability)</span></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-cash"></i></div><div><b><?= money0($tot['p']) ?></b><span>Withdrawable prizes</span></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-gift"></i></div><div><b><?= money0($tot['pr']) ?></b><span>Promo credit</span></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-hourglass"></i></div><div><b><?= money0($tot['pw']) ?></b><span>Pending winnings</span></div></div>
</div>
<div class="grid split21">
  <div>
    <div class="tabs"><a class="<?= $tab !== 'ledger' ? 'active' : '' ?>" href="?tab=wallets">Player wallets</a><a class="<?= $tab === 'ledger' ? 'active' : '' ?>" href="?tab=ledger">Ledger entries</a></div>
    <?php if ($tab === 'ledger'): ?>
      <form class="toolbar" method="get"><input type="hidden" name="tab" value="ledger"><input class="input input-sm" name="account" value="<?= e(qs('account')) ?>" placeholder="Account e.g. platform:revenue or user:5:*"><input class="input input-sm" name="group" value="<?= e(qs('group')) ?>" placeholder="Txn group"><button class="btn btn-ghost btn-sm">Filter</button></form>
      <div class="table-wrap"><table class="tbl"><tr><th>Group</th><th>Account</th><th>Description</th><th class="num">Debit</th><th class="num">Credit</th><th>When</th></tr>
      <?php foreach ($list as $l): ?><tr><td class="mono tiny"><a href="?tab=ledger&group=<?= e($l['txn_group']) ?>"><?= e($l['txn_group']) ?></a></td><td class="mono small"><?= e($l['account']) ?></td><td class="small"><?= e($l['description']) ?> <?= $l['is_simulated'] ? '<span class="sim-tag">SIM</span>' : '' ?></td>
        <td class="num"><?= $l['direction'] === 'debit' ? money($l['amount']) : '' ?></td><td class="num"><?= $l['direction'] === 'credit' ? money($l['amount']) : '' ?></td><td class="small muted"><?= fmt_date($l['created_at'], 'M j, g:i A') ?></td></tr><?php endforeach; ?></table></div>
    <?php else: ?>
      <form class="toolbar" method="get"><input class="input input-sm" name="q" value="<?= e(qs('q')) ?>" placeholder="Search username"><button class="btn btn-ghost btn-sm">Search</button></form>
      <div class="table-wrap"><table class="tbl"><tr><th>Gamer</th><th class="num">Deposit</th><th class="num">Prize</th><th class="num">Promo</th><th class="num">Pending</th><th class="num">Entries</th><th class="num">Won</th><th class="num">Withdrawn</th></tr>
      <?php foreach ($list as $w): ?><tr><td><a href="<?= url('admin/player.php?id=' . $w['user_id']) ?>"><?= e($w['username']) ?></a> <?= $w['status'] !== 'active' ? status_badge($w['status']) : '' ?></td><td class="num"><?= money($w['deposit_balance']) ?></td><td class="num green"><?= money($w['prize_balance']) ?></td><td class="num purple"><?= money($w['promo_balance']) ?></td><td class="num gold"><?= money($w['pending_winnings']) ?></td><td class="num"><?= money($w['total_entries']) ?></td><td class="num"><?= money($w['total_prizes']) ?></td><td class="num"><?= money($w['total_withdrawn']) ?></td></tr><?php endforeach; ?></table></div>
    <?php endif; ?>
    <?= pager($total, $per, $page, array_filter(['tab' => $tab, 'q' => qs('q'), 'account' => qs('account'), 'group' => qs('group')])) ?>
  </div>
  <div>
    <div class="card"><h4>Trial balance by account</h4>
      <table class="tbl"><tr><th>Account</th><th class="num">Debits</th><th class="num">Credits</th><th class="num">Net (Cr−Dr)</th></tr>
      <?php $sd = 0; $sc = 0; foreach ($accounts as $a): $sd += $a['dr']; $sc += $a['cr']; ?><tr><td class="small"><?= e($a['grp']) ?></td><td class="num small"><?= money($a['dr']) ?></td><td class="num small"><?= money($a['cr']) ?></td><td class="num small"><b><?= money($a['cr'] - $a['dr']) ?></b></td></tr><?php endforeach; ?>
      <tr><td><b>Total</b></td><td class="num"><b><?= money($sd) ?></b></td><td class="num"><b><?= money($sc) ?></b></td><td class="num <?= abs($sd - $sc) < .01 ? 'green' : 'red' ?>"><b><?= abs($sd - $sc) < .01 ? 'Balanced' : money($sc - $sd) ?></b></td></tr></table>
      <p class="tiny muted mt1">Clearing accounts carry debit balances (money held at the provider); player, escrow, pool and platform accounts carry credit balances.</p>
    </div>
    <div class="card mt2"><h4>Integrity check</h4><p class="small muted">Verifies every transaction group balances and every cached wallet equals its ledger balance.</p>
      <form method="post"><?= csrf_field() ?><button class="btn btn-blue btn-sm">Run check</button></form>
      <?php if ($issues !== null): ?><?= $issues ? '<div class="bb-alert bb-alert-danger mt2"><i class="bi bi-x-octagon"></i><span>' . implode('<br>', array_map('e', $issues)) . '</span></div>' : '<div class="bb-alert bb-alert-success mt2"><i class="bi bi-check-circle"></i><span>Ledger balanced. All wallets match.</span></div>' ?><?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/_footer.php';
