<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('finance');
$pageTitle = 'Financial Reports'; $active = 'finance';
$from = qs('from', date('Y-m-01', strtotime('-2 months'))); $to = qs('to', date('Y-m-d'));
$acct = fn(string $like, string $dir) => (float)val("SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE account LIKE ? AND direction = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY", [$like, $dir, $from, $to]);
$s = [
  'money_in' => $acct('clearing:%', 'debit'), 'money_out' => $acct('clearing:%', 'credit'),
  'revenue' => $acct('platform:revenue', 'credit'), 'reserve' => $acct('platform:reserve', 'credit'), 'marketing' => $acct('platform:marketing', 'debit'),
  'prizes' => $acct('user:%:prize', 'credit') - (float)val("SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE ref_type = 'withdrawal' AND account LIKE 'user:%:prize' AND direction = 'credit' AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY", [$from, $to]),
  'refunds' => (float)val("SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE ref_type = 'refund' AND direction = 'credit' AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY", [$from, $to]),
];
$tour = rows("SELECT t.id, t.name, t.status, t.entry_fee, t.prize_pct, t.platform_pct, t.completed_at, g.short_name,
   (SELECT COUNT(*) FROM tournament_registrations r WHERE r.tournament_id = t.id AND r.status = 'confirmed') regs,
   (SELECT COALESCE(SUM(CASE WHEN direction='credit' THEN amount ELSE -amount END),0) FROM wallet_transactions WHERE account = CONCAT('escrow:t:', t.id)) escrow,
   (SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE account = CONCAT('escrow:t:', t.id) AND direction = 'credit') gross,
   (SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE account = 'platform:revenue' AND ref_type = 'settlement' AND ref_id = t.id) rev,
   (SELECT COALESCE(SUM(amount),0) FROM prize_distributions pd WHERE pd.tournament_id = t.id AND pd.status = 'paid') paid,
   (SELECT COALESCE(SUM(amount),0) FROM prize_distributions pd WHERE pd.tournament_id = t.id AND pd.status = 'pending_approval') pend
   FROM tournaments t JOIN games g ON g.id = t.game_id WHERE t.status NOT IN ('draft','pending_approval') ORDER BY t.starts_at DESC");
$monthly = rows("SELECT DATE_FORMAT(created_at, '%Y-%m') m,
   SUM(CASE WHEN account LIKE 'clearing:%' AND direction='debit' THEN amount ELSE 0 END) inflow,
   SUM(CASE WHEN account = 'platform:revenue' AND direction='credit' THEN amount ELSE 0 END) revenue,
   SUM(CASE WHEN account LIKE 'clearing:%' AND direction='credit' THEN amount ELSE 0 END) payouts
   FROM wallet_transactions GROUP BY m ORDER BY m DESC LIMIT 12");
if (qs('export') === 'csv') {
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="tournament-pnl-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['Tournament', 'Game', 'Status', 'Entries', 'Gross collected', 'Held in escrow', 'Platform revenue', 'Prizes paid', 'Prizes pending']);
    foreach ($tour as $t) fputcsv($o, [$t['name'], $t['short_name'], $t['status'], $t['regs'], $t['gross'], $t['escrow'], $t['rev'], $t['paid'], $t['pend']]);
    audit('export_finance'); exit;
}
require __DIR__ . '/_header.php'; ?>
<form class="toolbar" method="get"><label class="small muted">From</label><input class="input input-sm" type="date" name="from" value="<?= e($from) ?>"><label class="small muted">To</label><input class="input input-sm" type="date" name="to" value="<?= e($to) ?>"><button class="btn btn-ghost btn-sm">Apply</button>
  <a class="btn btn-ghost btn-sm" href="?<?= e(http_build_query(['from' => $from, 'to' => $to, 'export' => 'csv'])) ?>"><i class="bi bi-download"></i> Tournament P&L CSV</a><?= real_money_enabled() ? '' : '<span class="sim-tag">ALL FIGURES SIMULATED</span>' ?></form>
<div class="kpi-row">
  <div class="stat"><div class="ic g"><i class="bi bi-arrow-down-circle"></i></div><div><b><?= money0($s['money_in']) ?></b><span>Money in (provider)</span></div></div>
  <div class="stat"><div class="ic r"><i class="bi bi-arrow-up-circle"></i></div><div><b><?= money0($s['money_out']) ?></b><span>Payouts sent</span></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-graph-up-arrow"></i></div><div><b><?= money0($s['revenue']) ?></b><span>Platform revenue</span></div></div>
  <div class="stat"><div class="ic b"><i class="bi bi-shield"></i></div><div><b><?= money0($s['reserve']) ?></b><span>Payment costs & reserve</span></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-trophy"></i></div><div><b><?= money0($s['prizes']) ?></b><span>Prizes credited</span></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-megaphone"></i></div><div><b><?= money0($s['marketing']) ?></b><span>Promo & sponsor cost</span></div></div>
</div>
<div class="card mt2"><div class="card-h"><h4>Tournament P&L</h4><span class="small muted">gross = entries collected; revenue booked at settlement</span></div>
  <div class="table-wrap" style="border:0"><table class="tbl"><tr><th>Tournament</th><th>Status</th><th class="num">Entries</th><th class="num">Gross</th><th class="num">In escrow</th><th class="num">Platform rev.</th><th class="num">Prizes paid</th><th class="num">Prizes pending</th></tr>
  <?php foreach ($tour as $t): ?><tr><td><b><?= e($t['name']) ?></b><div class="tiny muted"><?= e($t['short_name']) ?> · <?= money($t['entry_fee']) ?> entry</div></td><td><?= status_badge($t['status']) ?></td><td class="num"><?= (int)$t['regs'] ?></td><td class="num"><?= money($t['gross']) ?></td><td class="num"><?= money($t['escrow']) ?></td><td class="num purple"><?= money($t['rev']) ?></td><td class="num green"><?= money($t['paid']) ?></td><td class="num gold"><?= money($t['pend']) ?></td></tr><?php endforeach; ?>
  </table></div></div>
<div class="card mt2"><h4>Monthly summary</h4><table class="tbl"><tr><th>Month</th><th class="num">Money in</th><th class="num">Platform revenue</th><th class="num">Payouts</th></tr>
  <?php foreach ($monthly as $m): ?><tr><td><?= date('F Y', strtotime($m['m'] . '-01')) ?></td><td class="num"><?= money($m['inflow']) ?></td><td class="num"><?= money($m['revenue']) ?></td><td class="num"><?= money($m['payouts']) ?></td></tr><?php endforeach; ?></table></div>
<?php require __DIR__ . '/_footer.php';
