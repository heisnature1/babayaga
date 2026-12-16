<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('disputes.view');
$pageTitle = 'Disputes'; $active = 'disputes';
if (is_post()) {
    csrf_check();
    try {
        if (!admin_can('disputes')) throw new RuntimeException('Your role can view disputes but not resolve them.');
        $d = row('SELECT d.*, m.player1_id, m.player2_id, m.code, m.status mstatus, t.format FROM disputes d JOIN matches m ON m.id = d.match_id JOIN tournaments t ON t.id = m.tournament_id WHERE d.id = ?', [(int)input('id')]);
        if (!$d) throw new RuntimeException('Not found.');
        $note = trim((string)input('resolution'));
        if ($note === '') throw new RuntimeException('Write the resolution (shown to both players).');
        $act = input('action');
        if ($act === 'review') { q("UPDATE disputes SET status = 'under_review' WHERE id = ?", [$d['id']]); flash('info', 'Marked under review.'); }
        elseif ($act === 'resolve') {
            $s1 = (int)input('score1'); $s2 = (int)input('score2');
            if (in_array($d['format'], ['single_elimination', 'double_elimination'], true) && $s1 === $s2) throw new RuntimeException('Knockout matches need a winner.');
            q("UPDATE disputes SET resolution = ? WHERE id = ?", [$note, $d['id']]);
            complete_match((int)$d['match_id'], $s1 === $s2 ? null : ($s1 > $s2 ? (int)$d['player1_id'] : (int)$d['player2_id']), $s1, $s2, (int)$A['id']);
            flash('success', 'Dispute resolved and result recorded.');
        } elseif ($act === 'reject') {
            q("UPDATE disputes SET status = 'rejected', resolution = ?, resolved_by = ?, resolved_at = NOW() WHERE id = ?", [$note, $A['id'], $d['id']]);
            $hasBoth = (int)val('SELECT COUNT(*) FROM match_results WHERE match_id = ?', [$d['match_id']]) === 2;
            q('UPDATE matches SET status = ? WHERE id = ?', [$hasBoth ? 'awaiting_verification' : 'scheduled', $d['match_id']]);
            flash('info', 'Dispute rejected.');
        }
        foreach ([$d['player1_id'], $d['player2_id']] as $p) if ($p && $act !== 'review') notify((int)$p, 'dispute', 'Dispute update ' . $d['code'], $note, 'match.php?id=' . $d['match_id'], 'app,sms');
        audit('dispute_' . $act, 'disputes', (int)$d['id'], ['resolution' => $note]);
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/disputes.php');
}
$st = qs('status', 'open');
$list = rows("SELECT d.*, u.username raiser, m.code, m.player1_id, m.player2_id, m.score1, m.score2, m.status mstatus, t.name tname, u1.username u1, u2.username u2, a.username resolver
   FROM disputes d JOIN users u ON u.id = d.raised_by JOIN matches m ON m.id = d.match_id JOIN tournaments t ON t.id = m.tournament_id
   LEFT JOIN users u1 ON u1.id = m.player1_id LEFT JOIN users u2 ON u2.id = m.player2_id LEFT JOIN admin_users a ON a.id = d.resolved_by
   WHERE " . ($st === 'open' ? "d.status IN ('open','under_review')" : '1=1') . ' ORDER BY d.id DESC LIMIT 100');
require __DIR__ . '/_header.php'; ?>
<div class="tabs"><a class="<?= $st === 'open' ? 'active' : '' ?>" href="?status=open">Open</a><a class="<?= $st === 'all' ? 'active' : '' ?>" href="?status=all">All</a></div>
<?php foreach ($list as $d): $subs = rows('SELECT r.*, u.username FROM match_results r JOIN users u ON u.id = r.submitted_by WHERE r.match_id = ?', [$d['match_id']]); ?>
<div class="card mb2">
  <div class="row between center"><div><b><?= e($d['tname']) ?></b> · <span class="mono"><?= e($d['code']) ?></span> · <?= e($d['u1']) ?> vs <?= e($d['u2']) ?></div><?= status_badge($d['status']) ?></div>
  <p class="mt1"><b><?= e($d['raiser']) ?>:</b> <?= e($d['reason']) ?> <span class="tiny muted"><?= time_ago($d['created_at']) ?></span></p>
  <?php if ($d['evidence_path']): ?><a href="<?= url($d['evidence_path']) ?>" target="_blank" class="small"><i class="bi bi-paperclip"></i> Dispute evidence</a><?php endif; ?>
  <div class="grid g2 mt1"><?php foreach ($subs as $s): ?><div class="breakdown"><div><span><b><?= e($s['username']) ?></b>: <?= (int)$s['my_score'] ?>–<?= (int)$s['opponent_score'] ?> (own first)</span><span class="tiny muted"><?= e($s['ip']) ?></span></div><?php if ($s['note']): ?><div class="small muted"><?= e($s['note']) ?></div><?php endif; ?><?php if ($s['evidence_path']): ?><a href="<?= url($s['evidence_path']) ?>" target="_blank"><img src="<?= url($s['evidence_path']) ?>" style="max-height:110px;border-radius:8px" alt=""></a><?php endif; ?></div><?php endforeach; ?></div>
  <?php if (in_array($d['status'], ['open', 'under_review'], true) && admin_can('disputes')): ?>
  <form method="post" class="mt2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
    <div class="fld"><textarea class="input" name="resolution" placeholder="Resolution / decision (sent to both players)" style="min-height:60px" required></textarea></div>
    <div class="row center" style="gap:6px"><span class="small"><?= e($d['u1']) ?></span><input class="input input-sm" style="width:64px" type="number" name="score1" min="0" value="0"><span>–</span><input class="input input-sm" style="width:64px" type="number" name="score2" min="0" value="0"><span class="small"><?= e($d['u2']) ?></span>
      <button class="btn btn-green btn-sm" name="action" value="resolve">Resolve with this score</button>
      <button class="btn btn-ghost btn-sm" name="action" value="reject">Reject dispute</button>
      <?php if ($d['status'] === 'open'): ?><button class="btn btn-ghost btn-sm" name="action" value="review">Mark under review</button><?php endif; ?></div></form>
  <?php elseif ($d['resolution']): ?><p class="small green mb0"><b>Resolution<?= $d['resolver'] ? ' by ' . e($d['resolver']) : '' ?>:</b> <?= e($d['resolution']) ?></p><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (!$list): ?><div class="card empty"><i class="bi bi-emoji-smile"></i>No disputes.</div><?php endif; ?>
<?php require __DIR__ . '/_footer.php';
