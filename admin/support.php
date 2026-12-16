<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('support');
$pageTitle = 'Customer Support'; $active = 'support';
if (is_post()) {
    csrf_check();
    $t = row('SELECT * FROM support_tickets WHERE id = ?', [(int)input('id')]);
    if ($t && input('action') === 'reply' && trim((string)input('reply')) !== '') {
        q("UPDATE support_tickets SET admin_reply = ?, replied_by = ?, replied_at = NOW(), status = 'answered' WHERE id = ?", [trim((string)input('reply')), $A['id'], $t['id']]);
        notify((int)$t['user_id'], 'support', 'Support replied: ' . $t['subject'], mb_substr(trim((string)input('reply')), 0, 200), 'support.php', 'app,email');
        audit('ticket_replied', 'support_tickets', (int)$t['id']); flash('success', 'Reply sent.');
    } elseif ($t && input('action') === 'close') { q("UPDATE support_tickets SET status = 'closed' WHERE id = ?", [$t['id']]); flash('success', 'Ticket closed.'); }
    redirect('admin/support.php?' . http_build_query(['status' => qs('status')]));
}
$st = qs('status', 'open');
$list = rows("SELECT s.*, u.username, u.phone FROM support_tickets s JOIN users u ON u.id = s.user_id " . ($st === 'all' ? '' : 'WHERE s.status = ?') . ' ORDER BY s.id DESC LIMIT 100', $st === 'all' ? [] : [$st]);
require __DIR__ . '/_header.php'; ?>
<div class="tabs"><?php foreach (['open', 'answered', 'closed', 'all'] as $s): ?><a class="<?= $st === $s ? 'active' : '' ?>" href="?status=<?= $s ?>"><?= ucfirst($s) ?></a><?php endforeach; ?></div>
<?php foreach ($list as $t): ?>
<div class="card mb2"><div class="row between center"><div><b><?= e($t['subject']) ?></b> <span class="badge-st st-blue"><?= e($t['category']) ?></span><div class="small muted"><?= admin_can('players.view') ? '<a href="' . url('admin/player.php?id=' . $t['user_id']) . '">' . e($t['username']) . '</a>' : e($t['username']) ?> · <?= e($t['phone']) ?> · <?= time_ago($t['created_at']) ?></div></div><?= status_badge($t['status']) ?></div>
  <p><?= nl2br(e($t['message'])) ?></p>
  <?php if ($t['admin_reply']): ?><p class="small" style="border-left:3px solid var(--gold);padding-left:10px"><b class="gold">Reply:</b> <?= nl2br(e($t['admin_reply'])) ?></p><?php endif; ?>
  <?php if ($t['status'] !== 'closed'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>"><div class="fld"><textarea class="input input-sm" name="reply" placeholder="Write a reply…" style="min-height:60px"></textarea></div>
    <button class="btn btn-gold btn-sm" name="action" value="reply">Send reply</button> <button class="btn btn-ghost btn-sm" name="action" value="close" formnovalidate>Close</button></form><?php endif; ?></div>
<?php endforeach; ?>
<?php if (!$list): ?><div class="card empty"><i class="bi bi-inbox"></i>No tickets.</div><?php endif; ?>
<?php require __DIR__ . '/_footer.php';
