<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$pageTitle = 'Live Matches'; $active = 'live';
$tf = (int)qs('t');
$where = $tf ? 'm.tournament_id = ?' : "t.status = 'live'";
$params = $tf ? [$tf] : [];
$all = rows("SELECT m.*, t.name tname, t.slug, g.short_name, g.color_a, g.color_b, g.icon, g.artwork, u1.username u1, u2.username u2
             FROM matches m JOIN tournaments t ON t.id = m.tournament_id JOIN games g ON g.id = t.game_id
             LEFT JOIN users u1 ON u1.id = m.player1_id LEFT JOIN users u2 ON u2.id = m.player2_id
             WHERE $where AND m.player1_id IS NOT NULL ORDER BY (m.status = 'scheduled' AND m.scheduled_at <= NOW()) DESC, FIELD(m.status,'scheduled','awaiting_confirmation','awaiting_verification','disputed','pending','completed','walkover'), m.scheduled_at LIMIT 200", $params);
$liveNow = array_filter($all, fn($m) => $m['status'] === 'scheduled' && strtotime($m['scheduled_at']) <= time() || in_array($m['status'], ['awaiting_confirmation', 'awaiting_verification', 'disputed'], true));
$upcoming = array_filter($all, fn($m) => in_array($m['status'], ['scheduled', 'pending'], true) && strtotime($m['scheduled_at']) > time());
$recent = array_filter($all, fn($m) => $m['status'] === 'completed');
$liveT = tournaments_query("t.status = 'live'", [], 't.starts_at');

function live_card(array $m): string
{
    $live = $m['status'] === 'scheduled' && strtotime($m['scheduled_at']) <= time();
    ob_start(); ?>
    <a class="card" href="<?= url('match.php?id=' . $m['id']) ?>" style="color:inherit;display:block">
      <div class="row between center small"><span class="muted"><?= e($m['tname']) ?></span><?= $live ? status_badge('live') : status_badge($m['status']) ?></div>
      <div class="row center between mt2" style="gap:6px">
        <b style="font-size:1.2rem;flex:1"><?= e($m['u1'] ?? 'TBD') ?></b>
        <span class="t-prize" style="font-size:1.7rem"><?= $m['score1'] !== null ? (int)$m['score1'] . ' – ' . (int)$m['score2'] : 'VS' ?></span>
        <b style="font-size:1.2rem;flex:1;text-align:right"><?= e($m['u2'] ?? 'TBD') ?></b>
      </div>
      <div class="row between small muted mt1"><span class="mono"><?= e($m['code']) ?></span><span><?= $m['status'] === 'completed' ? time_ago($m['completed_at']) : fmt_date($m['scheduled_at'], 'M j · g:i A') ?></span></div>
    </a>
    <?php return ob_get_clean();
}
require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="section-h"><div><h2><span class="red">●</span> Live <span class="gold">Matches</span></h2><p class="muted mb0">Matches in progress, awaiting verification, and coming up next.</p></div><?php if ($tf): ?><a href="<?= url('live.php') ?>">All live tournaments</a><?php endif; ?></div>
<?php if ($liveT && !$tf): ?><div class="tabs"><?php foreach ($liveT as $t): ?><a href="<?= url('live.php?t=' . $t['id']) ?>"><?= e($t['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
<h3>In progress</h3>
<?php if ($liveNow): ?><div class="grid g3"><?php foreach ($liveNow as $m) echo live_card($m); ?></div><?php else: ?><div class="card empty"><i class="bi bi-broadcast"></i>No matches in progress right now.</div><?php endif; ?>
<h3 class="mt3">Up next</h3>
<?php if ($upcoming): ?><div class="grid g3"><?php foreach (array_slice($upcoming, 0, 12) as $m) echo live_card($m); ?></div><?php else: ?><div class="card empty">Nothing scheduled.</div><?php endif; ?>
<?php if ($recent): ?><h3 class="mt3">Recent results</h3><div class="grid g3"><?php foreach (array_slice($recent, 0, 12) as $m) echo live_card($m); ?></div><?php endif; ?>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
