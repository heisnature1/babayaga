<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('tournaments');
$pageTitle = 'Tournaments'; $active = 'tournaments';
if (is_post()) {
    csrf_check();
    $tid = (int)input('id'); $act = input('action');
    $t = row('SELECT * FROM tournaments WHERE id = ?', [$tid]);
    try {
        if (!$t) throw new RuntimeException('Not found.');
        switch ($act) {
            case 'submit': q("UPDATE tournaments SET status = 'pending_approval' WHERE id = ? AND status = 'draft'", [$tid]); flash('success', 'Submitted for approval.'); break;
            case 'approve':
                if ($t['status'] !== 'pending_approval') throw new RuntimeException('Only pending tournaments can be approved.');
                if ((int)$t['created_by'] === (int)$A['id'] && $A['role'] !== 'super_admin') throw new RuntimeException('Another admin must approve a tournament you created (four-eyes rule).');
                q("UPDATE tournaments SET status = 'open', approved_by = ?, approved_at = NOW() WHERE id = ?", [$A['id'], $tid]);
                flash('success', 'Approved and open for registration.'); break;
            case 'reject': q("UPDATE tournaments SET status = 'draft' WHERE id = ? AND status = 'pending_approval'", [$tid]); flash('info', 'Returned to draft.'); break;
            case 'close': q("UPDATE tournaments SET status = 'closed', reg_closes_at = LEAST(reg_closes_at, NOW()) WHERE id = ? AND status = 'open'", [$tid]); flash('success', 'Registration closed.'); break;
            case 'reopen': q("UPDATE tournaments SET status = 'open' WHERE id = ? AND status = 'closed'", [$tid]); flash('success', 'Reopened.'); break;
            case 'generate': $n = engine_generate($tid); flash('success', "Bracket generated: $n matches created. Players notified."); break;
            case 'cancel':
                if (!require_sudo()) redirect('admin/tournaments.php');
                $n = cancel_tournament($tid, trim((string)input('reason')) ?: 'Cancelled by organiser');
                flash('warning', "Tournament cancelled. $n entries refunded."); break;
            case 'feature': q('UPDATE tournaments SET is_featured = 1 - is_featured WHERE id = ?', [$tid]); flash('success', 'Featured flag toggled.'); break;
            default: throw new RuntimeException('Unknown action.');
        }
        audit('tournament_' . $act, 'tournaments', $tid);
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/tournaments.php?' . http_build_query(['status' => qs('status')]));
}
$status = qs('status');
$list = tournaments_query($status ? 't.status = ?' : '1=1', $status ? [$status] : [], "FIELD(t.status,'pending_approval','live','open','closed','draft','completed','cancelled'), t.starts_at", 200);
$counts = []; foreach (rows('SELECT status, COUNT(*) n FROM tournaments GROUP BY status') as $r) $counts[$r['status']] = (int)$r['n'];
require __DIR__ . '/_header.php'; ?>
<div class="row between center mb2">
  <div class="tabs mb0"><a class="<?= !$status ? 'active' : '' ?>" href="?">All (<?= array_sum($counts) ?>)</a><?php foreach (['pending_approval', 'draft', 'open', 'closed', 'live', 'completed', 'cancelled'] as $s): ?><a class="<?= $status === $s ? 'active' : '' ?>" href="?status=<?= $s ?>"><?= label($s) ?> (<?= $counts[$s] ?? 0 ?>)</a><?php endforeach; ?></div>
  <a class="btn btn-gold" href="<?= url('admin/tournament-edit.php') ?>"><i class="bi bi-plus-lg"></i> Create tournament</a>
</div>
<div class="table-wrap"><table class="tbl">
  <tr><th>Tournament</th><th>Format</th><th class="num">Fee</th><th class="num">Players</th><th class="num">Pool (full)</th><th>Dates</th><th>Status</th><th style="min-width:250px"></th></tr>
  <?php foreach ($list as $t): $bd = prize_breakdown($t); ?>
  <tr>
    <td><div class="user-cell"><?= game_art($t + ['short_name' => $t['short_name']], 'xs') ?><div><a href="<?= url('admin/tournament-edit.php?id=' . $t['id']) ?>"><b><?= e($t['name']) ?></b></a><?= $t['is_featured'] ? ' <i class="bi bi-star-fill gold"></i>' : '' ?><small><?= e($t['game_name']) ?></small></div></div></td>
    <td class="small"><?= FORMAT_LABELS[$t['format']] ?><div class="muted"><?= MODE_LABELS[$t['team_mode']] ?></div></td>
    <td class="num"><?= money($t['entry_fee']) ?></td><td class="num"><?= (int)$t['regs'] ?>/<?= (int)$t['max_participants'] ?></td><td class="num gold"><?= money0($bd['pool']) ?></td>
    <td class="small">Closes <?= fmt_date($t['reg_closes_at'], 'M j, g:i A') ?><div class="muted">Starts <?= fmt_date($t['starts_at'], 'M j, g:i A') ?></div></td>
    <td><?= status_badge($t['status']) ?></td>
    <td><form method="post" class="row" style="gap:5px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
      <?php if ($t['status'] === 'draft'): ?><button class="btn btn-ghost btn-sm" name="action" value="submit">Submit for approval</button><?php endif; ?>
      <?php if ($t['status'] === 'pending_approval'): ?><button class="btn btn-green btn-sm" name="action" value="approve">Approve</button><button class="btn btn-ghost btn-sm" name="action" value="reject">Reject</button><?php endif; ?>
      <?php if ($t['status'] === 'open'): ?><button class="btn btn-ghost btn-sm" name="action" value="close">Close reg.</button><?php endif; ?>
      <?php if ($t['status'] === 'closed'): ?><button class="btn btn-ghost btn-sm" name="action" value="reopen">Reopen</button><?php endif; ?>
      <?php if (in_array($t['status'], ['open', 'closed'], true) && $t['regs'] >= 2): ?><button class="btn btn-blue btn-sm" name="action" value="generate" onclick="return confirm('Generate bracket with <?= (int)$t['regs'] ?> players and start the tournament?')">Generate bracket</button><?php endif; ?>
      <?php if (in_array($t['status'], ['open', 'live'], true)): ?><button class="btn btn-ghost btn-sm" name="action" value="feature"><?= $t['is_featured'] ? 'Unfeature' : 'Feature' ?></button><?php endif; ?>
      <?php if (!in_array($t['status'], ['completed', 'cancelled'], true)): ?><button type="button" class="btn btn-red btn-sm" data-modal="#cancel<?= (int)$t['id'] ?>">Cancel</button><?php endif; ?>
    </form>
    <div class="modal" id="cancel<?= (int)$t['id'] ?>"><div class="modal-box"><div class="modal-h"><h3>Cancel <?= e($t['name']) ?>?</h3><button class="modal-x" type="button">&times;</button></div>
      <p>All <?= (int)$t['regs'] ?> confirmed entries will be refunded to the players' wallets. This cannot be undone.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="action" value="cancel"><div class="fld"><input class="input" name="reason" placeholder="Reason shown to players" required></div><?php require __DIR__ . '/_sudo.php'; ?><button class="btn btn-red btn-block">Cancel & refund</button></form></div></div></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="empty">No tournaments.</td></tr><?php endif; ?>
</table></div>
<?php require __DIR__ . '/_footer.php';
