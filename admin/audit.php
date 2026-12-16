<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('audit');
$pageTitle = 'Audit Logs'; $active = 'audit';
$f = ['actor' => qs('actor'), 'action' => qs('action'), 'entity' => qs('entity')];
$w = ['1=1']; $p = [];
if ($f['actor'] !== '') { $w[] = 'l.actor_type = ?'; $p[] = $f['actor']; }
if ($f['action'] !== '') { $w[] = 'l.action LIKE ?'; $p[] = '%' . $f['action'] . '%'; }
if ($f['entity'] !== '') { $w[] = 'l.entity = ?'; $p[] = $f['entity']; }
$where = implode(' AND ', $w);
$page = max(1, (int)qs('page', '1')); $per = 50;
$total = (int)val("SELECT COUNT(*) FROM audit_logs l WHERE $where", $p);
$list = rows("SELECT l.*, a.username aname, u.username uname FROM audit_logs l LEFT JOIN admin_users a ON l.actor_type = 'admin' AND a.id = l.actor_id LEFT JOIN users u ON l.actor_type = 'user' AND u.id = l.actor_id WHERE $where ORDER BY l.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p);
$entities = array_column(rows('SELECT DISTINCT entity FROM audit_logs WHERE entity IS NOT NULL ORDER BY entity'), 'entity');
require __DIR__ . '/_header.php'; ?>
<form class="toolbar auto-submit" method="get">
  <select class="input input-sm" name="actor"><option value="">Any actor</option><?php foreach (['admin', 'user', 'system'] as $a): ?><option <?= $f['actor'] === $a ? 'selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="entity"><option value="">Any entity</option><?php foreach ($entities as $en): ?><option <?= $f['entity'] === $en ? 'selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?></select>
  <input class="input input-sm" name="action" value="<?= e($f['action']) ?>" placeholder="Action contains…"><button class="btn btn-ghost btn-sm">Filter</button>
  <span class="small muted">Append-only record of every sensitive action. <?= number_format($total) ?> entries.</span>
</form>
<div class="table-wrap"><table class="tbl"><tr><th>When</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr>
<?php foreach ($list as $l): ?><tr><td class="small"><?= fmt_date($l['created_at'], 'M j, H:i:s') ?></td><td class="small"><span class="badge-st <?= ['admin' => 'st-blue', 'user' => 'st-gray', 'system' => 'st-purple'][$l['actor_type']] ?>"><?= e($l['actor_type']) ?></span> <?= e($l['aname'] ?? $l['uname'] ?? '') ?></td>
  <td><b><?= e(label($l['action'])) ?></b></td><td class="small mono"><?= e($l['entity']) ?><?= $l['entity_id'] ? ' #' . (int)$l['entity_id'] : '' ?></td><td class="tiny mono muted" style="max-width:380px;word-break:break-all"><?= e(mb_substr((string)$l['details'], 0, 220)) ?></td><td class="small muted"><?= e($l['ip']) ?></td></tr><?php endforeach; ?>
</table></div>
<?= pager($total, $per, $page, array_filter($f)) ?>
<?php require __DIR__ . '/_footer.php';
