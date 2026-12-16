<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$pageTitle = 'Leaderboard'; $active = 'leaderboard';
$games = rows('SELECT id, name, short_name, slug FROM games WHERE is_active = 1 ORDER BY sort_order');
$gslug = qs('game');
$game = $gslug ? row('SELECT * FROM games WHERE slug = ?', [$gslug]) : null;
$scope = $game ? 'game:' . $game['id'] : 'overall';
$page = max(1, (int)qs('page', '1')); $per = 50;
$total = (int)val("SELECT COUNT(*) FROM leaderboards l JOIN users u ON u.id = l.user_id WHERE l.scope = ? AND u.status = 'active'", [$scope]);
$list = rows("SELECT l.*, u.username, u.country, p.avatar, p.level FROM leaderboards l JOIN users u ON u.id = l.user_id JOIN gamer_profiles p ON p.user_id = u.id
              WHERE l.scope = ? AND u.status = 'active' ORDER BY l.points DESC, l.wins DESC, l.prizes_total DESC, u.username LIMIT $per OFFSET " . (($page - 1) * $per), [$scope]);
$mine = $me ? row("SELECT l.*, (SELECT COUNT(*) + 1 FROM leaderboards x WHERE x.scope = l.scope AND (x.points > l.points OR (x.points = l.points AND x.wins > l.wins))) pos FROM leaderboards l WHERE l.user_id = ? AND l.scope = ?", [$me['id'], $scope]) : null;
require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="section-h"><div><h2><?= $game ? e($game['name']) : 'Overall Championship' ?> <span class="gold">Leaderboard</span></h2><p class="muted mb0">Points: win 3 · draw 1 · tournament played 1 · podium bonus 15/10/6. Verified results only.</p></div></div>
<div class="tabs"><a class="<?= !$game ? 'active' : '' ?>" href="<?= url('leaderboard.php') ?>">Overall</a><?php foreach ($games as $g): ?><a class="<?= $game && $game['id'] == $g['id'] ? 'active' : '' ?>" href="<?= url('leaderboard.php?game=' . $g['slug']) ?>"><?= e($g['short_name']) ?></a><?php endforeach; ?></div>

<?php if ($page === 1 && count($list) >= 3): $pod = [$list[1], $list[0], $list[2]]; ?>
<div class="lb-podium">
  <?php foreach ($pod as $i => $r): $pos = [2, 1, 3][$i]; ?>
  <div class="podium p<?= $pos ?>">
    <?php if ($pos === 1): ?><span style="font-size:1.8rem">👑</span><br><?php endif; ?>
    <a href="<?= url('profile.php?u=' . urlencode($r['username'])) ?>"><img src="<?= e(avatar_url($r)) ?>" alt=""></a>
    <div class="rank" style="color:<?= ['', '#F5B70A', '#d9d9d9', '#CD7F32'][$pos] ?>">#<?= $pos ?></div>
    <b><?= e($r['username']) ?></b><div class="small muted"><?= (int)$r['wins'] ?> wins · <?= (int)$r['points'] ?> pts</div><div class="gold"><?= money0($r['prizes_total']) ?></div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($mine): ?><div class="bb-alert bb-alert-warning"><i class="bi bi-person-badge"></i><span>Your position: <b>#<?= (int)$mine['pos'] ?></b> · <?= (int)$mine['points'] ?> pts · <?= (int)$mine['wins'] ?>W / <?= (int)$mine['losses'] ?>L</span></div><?php endif; ?>

<div class="table-wrap"><table class="tbl">
  <tr><th>Rank</th><th>Player</th><th class="hide-sm">Country</th><th class="num">Tournaments</th><th class="num">W</th><th class="num">L</th><th class="num">Win %</th><th class="num hide-sm">Level</th><th class="num">Verified prizes</th><th class="num">Pts</th></tr>
  <?php foreach ($list as $i => $r): $pos = ($page - 1) * $per + $i + 1; $wr = $r['matches_played'] ? round($r['wins'] / $r['matches_played'] * 100) : 0; ?>
  <tr class="<?= $me && $r['user_id'] == $me['id'] ? 'me-row' : '' ?>">
    <td><span class="rank-badge <?= $pos <= 3 ? 'r' . $pos : '' ?>"><?= $pos ?></span></td>
    <td><?= user_cell($r) ?></td><td class="hide-sm"><span class="flag-gh"></span> <?= e($r['country']) ?></td>
    <td class="num"><?= (int)$r['tournaments_played'] ?></td><td class="num green"><?= (int)$r['wins'] ?></td><td class="num red"><?= (int)$r['losses'] ?></td>
    <td class="num"><?= $wr ?>%</td><td class="num hide-sm"><?= (int)$r['level'] ?></td><td class="num gold"><?= money($r['prizes_total']) ?></td><td class="num"><b><?= (int)$r['points'] ?></b></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="10" class="empty">No ranked players yet for this game.</td></tr><?php endif; ?>
</table></div>
<?= pager($total, $per, $page, $gslug ? ['game' => $gslug] : []) ?>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
