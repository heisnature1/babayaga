<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('leaderboard');
$pageTitle = 'Leaderboards'; $active = 'leaderboard';
if (is_post()) {
    csrf_check();
    if (input('action') === 'rebuild') { lb_rebuild(); audit('leaderboard_rebuilt'); flash('success', 'Leaderboards rebuilt from verified matches and paid prizes.'); }
    if (input('action') === 'exclude') { q('DELETE FROM leaderboards WHERE user_id = ? AND scope = ?', [(int)input('uid'), (string)input('scope')]); audit('leaderboard_entry_removed', 'users', (int)input('uid'), ['scope' => input('scope')]); flash('success', 'Entry removed (it will return on next rebuild if the player is still eligible — suspend the account to exclude permanently).'); }
    redirect('admin/leaderboard.php?' . http_build_query(['scope' => qs('scope')]));
}
$games = rows('SELECT id, short_name FROM games ORDER BY sort_order');
$scope = qs('scope', 'overall');
$list = rows("SELECT l.*, u.username, u.status FROM leaderboards l JOIN users u ON u.id = l.user_id WHERE l.scope = ? ORDER BY l.points DESC, l.wins DESC LIMIT 100", [$scope]);
require __DIR__ . '/_header.php'; ?>
<div class="row between center mb2"><div class="tabs mb0"><a class="<?= $scope === 'overall' ? 'active' : '' ?>" href="?scope=overall">Overall</a><?php foreach ($games as $g): ?><a class="<?= $scope === 'game:' . $g['id'] ? 'active' : '' ?>" href="?scope=game:<?= $g['id'] ?>"><?= e($g['short_name']) ?></a><?php endforeach; ?></div>
  <form method="post" data-confirm="Recalculate every leaderboard from verified data?"><?= csrf_field() ?><input type="hidden" name="action" value="rebuild"><button class="btn btn-blue btn-sm"><i class="bi bi-arrow-repeat"></i> Rebuild from verified data</button></form></div>
<div class="table-wrap"><table class="tbl"><tr><th>#</th><th>Gamer</th><th class="num">Tournaments</th><th class="num">Matches</th><th class="num">W</th><th class="num">L</th><th class="num">Prizes</th><th class="num">Points</th><th></th></tr>
<?php foreach ($list as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><a href="<?= url('admin/player.php?id=' . $r['user_id']) ?>"><?= e($r['username']) ?></a> <?= $r['status'] !== 'active' ? status_badge($r['status']) : '' ?></td><td class="num"><?= (int)$r['tournaments_played'] ?></td><td class="num"><?= (int)$r['matches_played'] ?></td><td class="num green"><?= (int)$r['wins'] ?></td><td class="num red"><?= (int)$r['losses'] ?></td><td class="num gold"><?= money($r['prizes_total']) ?></td><td class="num"><b><?= (int)$r['points'] ?></b></td>
  <td class="num"><form method="post" data-confirm="Remove this entry?"><?= csrf_field() ?><input type="hidden" name="action" value="exclude"><input type="hidden" name="uid" value="<?= (int)$r['user_id'] ?>"><input type="hidden" name="scope" value="<?= e($scope) ?>"><button class="btn btn-ghost btn-sm">Remove</button></form></td></tr><?php endforeach; ?>
</table></div>
<?php require __DIR__ . '/_footer.php';
