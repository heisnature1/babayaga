<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('payments');
$pageTitle = 'Payments'; $active = 'payments';
if (is_post()) {
    csrf_check();
    $pid = (int)input('id'); $act = input('action');
    $p = row('SELECT * FROM payment_transactions WHERE id = ?', [$pid]);
    try {
        if ($act === 'reconcile_all') {
            $n = q("UPDATE payment_transactions SET reconciled = 1 WHERE status IN ('success','failed') AND reconciled = 0 AND created_at < NOW() - INTERVAL 1 HOUR")->rowCount();
            audit('payments_reconciled', 'payment_transactions', null, ['count' => $n]); flash('success', "$n settled payments marked reconciled.");
        } elseif ($p && $act === 'recheck') {
            if ($p['provider'] !== 'hubtel') throw new RuntimeException('Simulated payments can only be completed by the payer prompt.');
            $s = hubtel_check_status($p);
            if ($s === 'success') payment_apply_success($pid, 'admin-recheck'); elseif ($s === 'failed') payment_mark_failed($pid, 'Provider reported failure (admin recheck)');
            audit('payment_rechecked', 'payment_transactions', $pid, ['result' => $s]); flash('info', 'Provider status: ' . ($s ?? 'still pending'));
        } elseif ($p && $act === 'expire') {
            if ($p['status'] !== 'pending' || strtotime($p['created_at']) > time() - 1800) throw new RuntimeException('Only pending payments older than 30 minutes can be expired.');
            payment_mark_failed($pid, 'Expired — no confirmation from provider');
            audit('payment_expired', 'payment_transactions', $pid); flash('success', 'Payment expired.');
        } elseif ($p && $act === 'reconcile') {
            q('UPDATE payment_transactions SET reconciled = 1 WHERE id = ?', [$pid]); audit('payment_reconciled', 'payment_transactions', $pid); flash('success', 'Marked reconciled.');
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/payments.php?' . http_build_query($_GET));
}
$f = ['q' => qs('q'), 'status' => qs('status'), 'method' => qs('method'), 'purpose' => qs('purpose'), 'from' => qs('from', date('Y-m-d', strtotime('-30 days'))), 'to' => qs('to', date('Y-m-d'))];
$w = ['p.created_at >= ?', 'p.created_at < ? + INTERVAL 1 DAY']; $pa = [$f['from'], $f['to']];
if ($f['q'] !== '') { $w[] = '(p.reference LIKE ? OR u.username LIKE ? OR p.msisdn LIKE ? OR p.provider_ref LIKE ?)'; array_push($pa, ...array_fill(0, 4, '%' . $f['q'] . '%')); }
foreach (['status', 'method', 'purpose'] as $c) if ($f[$c] !== '') { $w[] = "p.$c = ?"; $pa[] = $f[$c]; }
$where = implode(' AND ', $w);
$tot = row("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN p.status='success' THEN p.amount END),0) ok, COALESCE(SUM(CASE WHEN p.status='failed' THEN p.amount END),0) bad,
            COALESCE(SUM(CASE WHEN p.status='pending' THEN p.amount END),0) pend, SUM(p.reconciled = 0 AND p.status <> 'pending') unrec FROM payment_transactions p JOIN users u ON u.id = p.user_id WHERE $where", $pa);
$page = max(1, (int)qs('page', '1')); $per = 40;
$list = rows("SELECT p.*, u.username, t.name tname FROM payment_transactions p JOIN users u ON u.id = p.user_id LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE $where ORDER BY p.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $pa);
if (qs('export') === 'csv') {
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="payments-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['Reference', 'Date', 'User', 'Purpose', 'Tournament', 'Method', 'MSISDN', 'Amount', 'Status', 'Provider', 'Provider ref', 'Simulated', 'Reconciled']);
    foreach (rows("SELECT p.*, u.username, t.name tname FROM payment_transactions p JOIN users u ON u.id = p.user_id LEFT JOIN tournaments t ON t.id = p.tournament_id WHERE $where ORDER BY p.id", $pa) as $r)
        fputcsv($o, [$r['reference'], $r['created_at'], $r['username'], $r['purpose'], $r['tname'], $r['method'], $r['msisdn'], $r['amount'], $r['status'], $r['provider'], $r['provider_ref'], $r['is_simulated'], $r['reconciled']]);
    audit('export_payments', 'payment_transactions'); exit;
}
require __DIR__ . '/_header.php'; ?>
<div class="kpi-row mb2">
  <div class="stat"><div class="ic g"><i class="bi bi-check2-circle"></i></div><div><b><?= money0($tot['ok']) ?></b><span>Successful</span></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-hourglass"></i></div><div><b><?= money0($tot['pend']) ?></b><span>Pending</span></div></div>
  <div class="stat"><div class="ic r"><i class="bi bi-x-circle"></i></div><div><b><?= money0($tot['bad']) ?></b><span>Failed</span></div></div>
  <div class="stat"><div class="ic b"><i class="bi bi-list-check"></i></div><div><b><?= (int)$tot['n'] ?></b><span>Transactions · <?= (int)$tot['unrec'] ?> unreconciled</span></div></div>
</div>
<div class="toolbar"><form method="get" class="toolbar mb0" style="margin:0">
  <input class="input input-sm" name="q" value="<?= e($f['q']) ?>" placeholder="Reference, user, number…">
  <select class="input input-sm" name="status"><option value="">Any status</option><?php foreach (['pending', 'success', 'failed', 'reversed'] as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="method"><option value="">Any method</option><?php foreach (PAY_METHODS as $k2 => $v): ?><option value="<?= $k2 ?>" <?= $f['method'] === $k2 ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="purpose"><option value="">Any purpose</option><option value="deposit" <?= $f['purpose'] === 'deposit' ? 'selected' : '' ?>>Deposit</option><option value="tournament_entry" <?= $f['purpose'] === 'tournament_entry' ? 'selected' : '' ?>>Tournament entry</option></select>
  <input class="input input-sm" type="date" name="from" value="<?= e($f['from']) ?>"><input class="input input-sm" type="date" name="to" value="<?= e($f['to']) ?>">
  <button class="btn btn-ghost btn-sm">Filter</button>
  <a class="btn btn-ghost btn-sm" href="?<?= e(http_build_query(array_merge($f, ['export' => 'csv']))) ?>"><i class="bi bi-download"></i> CSV</a>
</form>
  <div class="grow"></div>
  <form method="post" class="inline-form" action="?<?= e(http_build_query($f)) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reconcile_all"><button class="btn btn-blue btn-sm"><i class="bi bi-check2-all"></i> Reconcile settled</button></form>
</div>
<div class="table-wrap"><table class="tbl">
  <tr><th>Reference</th><th>Gamer</th><th>Purpose</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Verified</th><th>Recon.</th><th></th></tr>
  <?php foreach ($list as $p): ?>
  <tr>
    <td class="mono small"><?= e($p['reference']) ?> <?= $p['is_simulated'] ? '<span class="sim-tag">SIM</span>' : '' ?><div class="tiny muted"><?= fmt_date($p['created_at'], 'M j, g:i A') ?></div></td>
    <td><a href="<?= url('admin/player.php?id=' . $p['user_id']) ?>"><?= e($p['username']) ?></a><div class="tiny muted"><?= e($p['msisdn']) ?></div></td>
    <td class="small"><?= $p['purpose'] === 'deposit' ? 'Deposit' : e($p['tname']) ?></td><td class="small"><?= PAY_METHODS[$p['method']] ?></td>
    <td class="num"><b><?= money($p['amount']) ?></b></td><td><?= status_badge($p['status']) ?><?php if ($p['failure_reason']): ?><div class="tiny muted"><?= e($p['failure_reason']) ?></div><?php endif; ?></td>
    <td class="small muted"><?= $p['verified_at'] ? fmt_date($p['verified_at'], 'M j, g:i:s A') : '—' ?><div class="tiny mono"><?= e($p['provider_ref']) ?></div></td>
    <td><?= $p['reconciled'] ? '<i class="bi bi-check-circle-fill green"></i>' : '<i class="bi bi-circle muted"></i>' ?></td>
    <td class="num"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <?php if ($p['status'] === 'pending' && $p['provider'] === 'hubtel'): ?><button class="btn btn-ghost btn-sm" name="action" value="recheck">Re-check</button><?php endif; ?>
      <?php if ($p['status'] === 'pending'): ?><button class="btn btn-ghost btn-sm" name="action" value="expire">Expire</button><?php endif; ?>
      <?php if (!$p['reconciled'] && $p['status'] !== 'pending'): ?><button class="btn btn-ghost btn-sm" name="action" value="reconcile">Reconcile</button><?php endif; ?></form></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="9" class="empty">No payments in this range.</td></tr><?php endif; ?>
</table></div>
<?= pager((int)$tot['n'], $per, $page, $f) ?>
<p class="small muted mt2"><i class="bi bi-info-circle"></i> Payments can't be marked successful by hand: success only comes from a signed provider callback or a server-side status check, so registrations and wallet credits always match real money.</p>
<?php require __DIR__ . '/_footer.php';
