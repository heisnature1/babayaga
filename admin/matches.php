<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('matches');
$pageTitle = 'Match Verification'; $active = 'matches';
if (is_post()) {
    csrf_check();
    $mid = (int)input('id'); $act = input('action');
    try {
        $m = row('SELECT m.*, t.format FROM matches m JOIN tournaments t ON t.id = m.tournament_id WHERE m.id = ?', [$mid]);
        if ($act === 'verify' || $act === 'override') {
            if (!$m) throw new RuntimeException('Match not found.');
            $s1 = (int)input('score1'); $s2 = (int)input('score2');
            $elim = in_array($m['format'], ['single_elimination', 'double_elimination'], true);
            if ($elim && $s1 === $s2) throw new RuntimeException('Knockout matches need a winner.');
            $winner = $s1 === $s2 ? null : ($s1 > $s2 ? (int)$m['player1_id'] : (int)$m['player2_id']);
            complete_match($mid, $winner, $s1, $s2, (int)$A['id']);
            audit('match_verified', 'matches', $mid, ['score' => "$s1-$s2", 'override' => $act === 'override']);
            flash('success', 'Result verified: ' . $s1 . '–' . $s2 . '. Bracket and leaderboard updated.');
        } elseif ($act === 'walkover') {
            $w = (int)input('winner');
            if (!$m || !in_array($w, [(int)$m['player1_id'], (int)$m['player2_id']], true)) throw new RuntimeException('Pick the player who receives the walkover.');
            complete_match($mid, $w, $w === (int)$m['player1_id'] ? 3 : 0, $w === (int)$m['player2_id'] ? 3 : 0, (int)$A['id']);
            audit('match_walkover', 'matches', $mid, ['winner' => $w]);
            flash('success', 'Walkover awarded.');
        } elseif ($act === 'reschedule') {
            q('UPDATE matches SET scheduled_at = ? WHERE id = ?', [date('Y-m-d H:i:s', strtotime((string)input('when'))), $mid]);
            foreach ([$m['player1_id'], $m['player2_id']] as $p) if ($p) notify((int)$p, 'match', 'Match rescheduled ' . $m['code'], 'New time: ' . fmt_date((string)input('when')), 'match.php?id=' . $mid);
            audit('match_rescheduled', 'matches', $mid); flash('success', 'Rescheduled and players notified.');
        } elseif ($act === 'reset') {
            q('DELETE FROM match_results WHERE match_id = ?', [$mid]);
            q("UPDATE matches SET status = 'scheduled' WHERE id = ? AND status IN ('awaiting_confirmation','awaiting_verification','disputed')", [$mid]);
            foreach ([$m['player1_id'], $m['player2_id']] as $p) if ($p) notify((int)$p, 'match', 'Please resubmit result ' . $m['code'], 'An admin reset the reported results. Submit the final score again with clear evidence.', 'match.php?id=' . $mid);
            audit('match_results_reset', 'matches', $mid); flash('info', 'Submissions cleared; players asked to resubmit.');
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/matches.php?' . http_build_query(['view' => qs('view')]));
}
$view = qs('view', 'queue');
$where = $view === 'queue' ? "m.status IN ('awaiting_verification','awaiting_confirmation')" : ($view === 'scheduled' ? "m.status IN ('scheduled','pending')" : ($view === 'done' ? "m.status IN ('completed','walkover')" : '1=1'));
$list = rows("SELECT m.*, t.name tname, t.format, u1.username u1, u2.username u2 FROM matches m JOIN tournaments t ON t.id = m.tournament_id LEFT JOIN users u1 ON u1.id = m.player1_id LEFT JOIN users u2 ON u2.id = m.player2_id
              WHERE $where ORDER BY FIELD(m.status,'awaiting_verification','disputed','awaiting_confirmation','scheduled','pending','completed','walkover'), m.scheduled_at LIMIT 150");
$subs = [];
if ($list) foreach (rows('SELECT r.*, u.username FROM match_results r JOIN users u ON u.id = r.submitted_by WHERE r.match_id IN (' . implode(',', array_map('intval', array_column($list, 'id'))) . ')') as $s) $subs[$s['match_id']][] = $s;
require __DIR__ . '/_header.php'; ?>
<div class="tabs"><?php foreach (['queue' => 'Needs verification', 'scheduled' => 'Scheduled', 'done' => 'Completed', 'all' => 'All'] as $k => $v): ?><a class="<?= $view === $k ? 'active' : '' ?>" href="?view=<?= $k ?>"><?= $v ?></a><?php endforeach; ?><a href="<?= url('admin/disputes.php') ?>">Disputes →</a></div>
<div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(420px,1fr))">
<?php foreach ($list as $m):
    $ss = $subs[$m['id']] ?? [];
    $suggest = [null, null];
    foreach ($ss as $s) { if ($s['submitted_by'] == $m['player1_id']) $suggest = [(int)$s['my_score'], (int)$s['opponent_score']]; elseif (!$suggest[0] && $suggest[0] !== 0) $suggest = [(int)$s['opponent_score'], (int)$s['my_score']]; }
    $open = !in_array($m['status'], ['completed', 'walkover'], true) && $m['player1_id'] && $m['player2_id']; ?>
  <div class="card">
    <div class="row between center"><div><b><?= e($m['tname']) ?></b><div class="small muted"><span class="mono"><?= e($m['code']) ?></span> · Round <?= (int)$m['round_no'] ?><?= $m['is_third_place'] ? ' (3rd)' : '' ?> · <?= fmt_date($m['scheduled_at'], 'M j, g:i A') ?></div></div><?= status_badge($m['status']) ?></div>
    <div class="row center between mt2"><b style="font-size:1.2rem"><?= e($m['u1'] ?? 'TBD') ?></b><span class="t-prize" style="font-size:1.6rem"><?= $m['score1'] !== null ? (int)$m['score1'] . ' – ' . (int)$m['score2'] : 'vs' ?></span><b style="font-size:1.2rem"><?= e($m['u2'] ?? 'TBD') ?></b></div>
    <?php foreach ($ss as $s): ?><div class="breakdown mt1"><div><span><b><?= e($s['username']) ?></b> reported <?= (int)$s['my_score'] ?>–<?= (int)$s['opponent_score'] ?> <small class="muted">(own first)</small></span><span class="tiny muted"><?= e($s['ip']) ?> · <?= time_ago($s['created_at']) ?></span></div>
      <?php if ($s['note']): ?><div class="small muted"><?= e($s['note']) ?></div><?php endif; ?>
      <?php if ($s['evidence_path']): ?><a href="<?= url($s['evidence_path']) ?>" target="_blank"><?= preg_match('/\.(mp4|mov)$/', $s['evidence_path']) ? '<i class="bi bi-film"></i> Video evidence' : '<img src="' . url($s['evidence_path']) . '" style="max-height:90px;border-radius:8px" alt="evidence">' ?></a><?php else: ?><span class="tiny red">No evidence</span><?php endif; ?></div><?php endforeach; ?>
    <?php if ($open): ?>
      <form method="post" class="row center mt2" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <input class="input input-sm" style="width:64px" type="number" name="score1" value="<?= $suggest[0] ?>" min="0" required><span>–</span><input class="input input-sm" style="width:64px" type="number" name="score2" value="<?= $suggest[1] ?>" min="0" required>
        <button class="btn btn-green btn-sm" name="action" value="<?= $m['status'] === 'awaiting_verification' ? 'verify' : 'override' ?>"><?= $m['status'] === 'awaiting_verification' ? 'Verify result' : 'Set result' ?></button>
        <?php if ($ss): ?><button class="btn btn-ghost btn-sm" name="action" value="reset" formnovalidate>Ask to resubmit</button><?php endif; ?></form>
      <details class="mt1 small"><summary class="muted" style="cursor:pointer">Walkover / reschedule</summary>
        <form method="post" class="row mt1" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="walkover">
          <select class="input input-sm" name="winner" style="width:auto"><option value="<?= (int)$m['player1_id'] ?>"><?= e($m['u1']) ?></option><option value="<?= (int)$m['player2_id'] ?>"><?= e($m['u2']) ?></option></select><button class="btn btn-ghost btn-sm" onclick="return confirm('Award walkover?')">Award walkover</button></form>
        <form method="post" class="row mt1" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="reschedule">
          <input class="input input-sm" type="datetime-local" name="when" required style="width:auto"><button class="btn btn-ghost btn-sm">Reschedule</button></form></details>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php if (!$list): ?><div class="card empty"><i class="bi bi-check2-all"></i>Nothing waiting. Nice.</div><?php endif; ?>
<?php require __DIR__ . '/_footer.php';
