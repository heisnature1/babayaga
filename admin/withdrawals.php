<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('withdrawals');
$pageTitle = 'Withdrawals'; $active = 'withdrawals';
if (is_post()) {
    csrf_check();
    try {
        if (!require_sudo()) redirect('admin/withdrawals.php');
        $wid = (int)input('id');
        if (input('action') === 'approve') { withdrawal_approve($wid, (int)$A['id'], (string)input('note')); flash('success', 'Withdrawal approved and paid out' . (real_money_enabled() ? '.' : ' (SIMULATED).')); }
        if (input('action') === 'reject') { if (trim((string)input('note')) === '') throw new RuntimeException('A reason is required to reject.'); withdrawal_reject($wid, (int)$A['id'], (string)input('note')); flash('success', 'Withdrawal rejected; funds returned to prize balance.'); }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/withdrawals.php');
}
$status = qs('status', 'pending');
$list = rows("SELECT w.*, u.username, u.full_name, u.kyc_status, u.risk_flag, u.status ustatus, a.username reviewer,
              (SELECT COALESCE(SUM(amount),0) FROM prize_distributions pd WHERE pd.user_id = w.user_id AND pd.status = 'paid') won,
              (SELECT COUNT(*) FROM withdrawals x WHERE x.user_id = w.user_id AND x.created_at > NOW() - INTERVAL 7 DAY) recent
              FROM withdrawals w JOIN users u ON u.id = w.user_id LEFT JOIN admin_users a ON a.id = w.reviewed_by
              WHERE " . ($status === 'all' ? '1=1' : 'w.status = ?') . ' ORDER BY w.id ' . ($status === 'pending' ? 'ASC' : 'DESC') . ' LIMIT 200', $status === 'all' ? [] : [$status]);
$sum = row("SELECT SUM(status='pending') pn, COALESCE(SUM(CASE WHEN status='pending' THEN amount END),0) pa, COALESCE(SUM(CASE WHEN status='completed' AND completed_at > NOW() - INTERVAL 30 DAY THEN amount END),0) paid30 FROM withdrawals");
require __DIR__ . '/_header.php'; ?>
<div class="kpi-row mb2">
  <div class="stat"><div class="ic"><i class="bi bi-hourglass"></i></div><div><b><?= (int)$sum['pn'] ?></b><span>Pending requests</span></div></div>
  <div class="stat"><div class="ic r"><i class="bi bi-cash-stack"></i></div><div><b><?= money0($sum['pa']) ?></b><span>Pending amount</span></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-send-check"></i></div><div><b><?= money0($sum['paid30']) ?></b><span>Paid last 30 days</span></div></div>
</div>
<div class="tabs"><?php foreach (['pending', 'completed', 'rejected', 'all'] as $s): ?><a class="<?= $status === $s ? 'active' : '' ?>" href="?status=<?= $s ?>"><?= ucfirst($s) ?></a><?php endforeach; ?></div>
<?php if ($status === 'pending' && !admin_sudo_ok()): ?><div class="bb-alert bb-alert-info small"><i class="bi bi-shield-lock"></i><span>Approving or rejecting payouts needs your password<?= $A['totp_secret'] ? ' and 2FA code' : '' ?> (once per 10 minutes).</span></div><?php endif; ?>
<div class="table-wrap"><table class="tbl">
  <tr><th>Request</th><th>Gamer</th><th class="num">Amount</th><th>Payout to</th><th>Checks</th><th>Status</th><th style="min-width:280px"></th></tr>
  <?php foreach ($list as $w): ?>
  <tr>
    <td class="mono small"><?= e($w['reference']) ?> <?= $w['is_simulated'] ? '<span class="sim-tag">SIM</span>' : '' ?><div class="tiny muted"><?= fmt_date($w['created_at'], 'M j, g:i A') ?></div></td>
    <td><a href="<?= url('admin/player.php?id=' . $w['user_id']) ?>"><b><?= e($w['username']) ?></b></a><div class="tiny muted"><?= e($w['full_name']) ?></div></td>
    <td class="num"><b class="gold"><?= money($w['amount']) ?></b></td>
    <td class="small"><?= PAY_METHODS[$w['method']] ?? 'Bank' ?><div class="mono"><?= e($w['msisdn']) ?></div><div class="muted"><?= e($w['account_name']) ?></div></td>
    <td class="small">
      <div><?= $w['kyc_status'] === 'verified' ? '<i class="bi bi-check-circle-fill green"></i>' : '<i class="bi bi-x-circle-fill red"></i>' ?> KYC</div>
      <div><?= strcasecmp(trim((string)$w['full_name']), trim($w['account_name'])) === 0 ? '<i class="bi bi-check-circle-fill green"></i>' : '<i class="bi bi-exclamation-triangle-fill gold"></i>' ?> Name match</div>
      <div><?= $w['ustatus'] === 'active' ? '<i class="bi bi-check-circle-fill green"></i>' : '<i class="bi bi-x-circle-fill red"></i>' ?> Account <?= e($w['ustatus']) ?></div>
      <?php if ($w['risk_flag']): ?><div class="red"><i class="bi bi-flag-fill"></i> <?= e($w['risk_flag']) ?></div><?php endif; ?>
      <div class="muted">Won <?= money0($w['won']) ?> · <?= (int)$w['recent'] ?> req/7d</div>
    </td>
    <td><?= status_badge($w['status']) ?><?php if ($w['reviewer']): ?><div class="tiny muted">by <?= e($w['reviewer']) ?></div><?php endif; ?><?php if ($w['payout_ref']): ?><div class="tiny mono"><?= e($w['payout_ref']) ?></div><?php endif; ?><?php if ($w['review_note']): ?><div class="tiny muted"><?= e($w['review_note']) ?></div><?php endif; ?></td>
    <td><?php if ($w['status'] === 'pending'): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
        <input class="input input-sm mb2" name="note" placeholder="Note (required to reject)" style="margin-bottom:6px">
        <?php require __DIR__ . '/_sudo.php'; ?>
        <button class="btn btn-green btn-sm" name="action" value="approve" onclick="return confirm('Send <?= e(money($w['amount'])) ?> to <?= e($w['msisdn']) ?>?')">Approve & pay</button>
        <button class="btn btn-red btn-sm" name="action" value="reject" formnovalidate>Reject</button></form>
    <?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="empty"><i class="bi bi-inbox"></i>Nothing here.</td></tr><?php endif; ?>
</table></div>
<?php require __DIR__ . '/_footer.php';
