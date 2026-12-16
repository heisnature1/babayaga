<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('prizes');
$pageTitle = 'Prize Distribution'; $active = 'prizes';
if (is_post()) {
    csrf_check();
    try {
        if (!require_sudo()) redirect('admin/prizes.php');
        $id = (int)input('id');
        if (input('action') === 'approve') { prize_approve($id, (int)$A['id']); flash('success', 'Prize approved and credited to the winner\'s withdrawable balance.'); }
        if (input('action') === 'withhold') { if (trim((string)input('note')) === '') throw new RuntimeException('Give a reason.'); prize_withhold($id, (int)$A['id'], (string)input('note')); flash('warning', 'Prize withheld.'); }
        if (input('action') === 'approve_t') {
            $n = 0; foreach (rows("SELECT id FROM prize_distributions WHERE tournament_id = ? AND status = 'pending_approval'", [(int)input('tid')]) as $p) { prize_approve((int)$p['id'], (int)$A['id']); $n++; }
            flash('success', "$n prizes approved.");
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/prizes.php');
}
$pending = rows("SELECT pd.*, u.username, u.status ustatus, u.kyc_status, u.risk_flag, t.name tname, t.id tid,
   (SELECT COUNT(*) FROM disputes d JOIN matches m ON m.id = d.match_id WHERE m.tournament_id = t.id AND d.status IN ('open','under_review')) open_disputes
   FROM prize_distributions pd JOIN users u ON u.id = pd.user_id JOIN tournaments t ON t.id = pd.tournament_id WHERE pd.status = 'pending_approval' ORDER BY t.id, pd.position");
$done = rows("SELECT pd.*, u.username, t.name tname, a.username approver FROM prize_distributions pd JOIN users u ON u.id = pd.user_id JOIN tournaments t ON t.id = pd.tournament_id LEFT JOIN admin_users a ON a.id = pd.approved_by WHERE pd.status <> 'pending_approval' ORDER BY pd.approved_at DESC LIMIT 50");
$byT = []; foreach ($pending as $p) $byT[$p['tid']][] = $p;
require __DIR__ . '/_header.php'; ?>
<div class="bb-alert bb-alert-info small"><i class="bi bi-info-circle"></i><span>Prizes are computed automatically when a tournament's final result is verified. Nothing is credited until you approve here. Approval is blocked while the tournament has open disputes.</span></div>
<?php foreach ($byT as $tid => $ps): ?>
<div class="card mb2"><div class="card-h"><h4><?= e($ps[0]['tname']) ?></h4>
  <?php if (!$ps[0]['open_disputes']): ?><form method="post" class="row center" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="approve_t"><input type="hidden" name="tid" value="<?= (int)$tid ?>"><?php require __DIR__ . '/_sudo.php'; ?><button class="btn btn-green btn-sm">Approve all</button></form>
  <?php else: ?><span class="badge-st st-red"><?= (int)$ps[0]['open_disputes'] ?> open dispute(s)</span><?php endif; ?></div>
  <table class="tbl"><tr><th>Place</th><th>Winner</th><th>Checks</th><th class="num">Prize</th><th></th></tr>
  <?php foreach ($ps as $p): ?><tr><td><span class="rank-badge r<?= (int)$p['position'] ?>"><?= (int)$p['position'] ?></span></td><td><a href="<?= url('admin/player.php?id=' . $p['user_id']) ?>"><?= e($p['username']) ?></a></td>
    <td class="small"><?= status_badge($p['ustatus']) ?> KYC: <?= e($p['kyc_status']) ?><?= $p['risk_flag'] ? ' <span class="red"><i class="bi bi-flag-fill"></i> flagged</span>' : '' ?></td><td class="num gold"><b><?= money($p['amount']) ?></b></td>
    <td class="num"><form method="post" class="row" style="gap:6px;justify-content:flex-end"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input class="input input-sm" style="width:150px" name="note" placeholder="Withhold reason"><?php require __DIR__ . '/_sudo.php'; ?>
      <button class="btn btn-green btn-sm" name="action" value="approve" <?= $p['open_disputes'] ? 'disabled' : '' ?>>Approve</button><button class="btn btn-red btn-sm" name="action" value="withhold" formnovalidate>Withhold</button></form></td></tr><?php endforeach; ?></table></div>
<?php endforeach; ?>
<?php if (!$byT): ?><div class="card empty"><i class="bi bi-award"></i>No prizes awaiting approval.</div><?php endif; ?>
<h3 class="mt3">History</h3>
<div class="table-wrap"><table class="tbl"><tr><th>Tournament</th><th>Place</th><th>Winner</th><th class="num">Amount</th><th>Status</th><th>By</th><th>When</th></tr>
<?php foreach ($done as $d): ?><tr><td><?= e($d['tname']) ?></td><td><?= ordinal((int)$d['position']) ?></td><td><?= e($d['username']) ?></td><td class="num"><?= money($d['amount']) ?></td><td><?= status_badge($d['status']) ?><?php if ($d['note']): ?><div class="tiny muted"><?= e($d['note']) ?></div><?php endif; ?></td><td class="small"><?= e($d['approver']) ?></td><td class="small muted"><?= time_ago($d['approved_at']) ?></td></tr><?php endforeach; ?>
</table></div>
<?php require __DIR__ . '/_footer.php';
