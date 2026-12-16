<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
$pageTitle = 'My Matches'; $active = 'matches';
$base = "SELECT m.*, t.name tname, t.slug, g.short_name, g.color_a, g.color_b, g.icon, g.artwork, u1.username u1, u2.username u2
         FROM matches m JOIN tournaments t ON t.id = m.tournament_id JOIN games g ON g.id = t.game_id
         LEFT JOIN users u1 ON u1.id = m.player1_id LEFT JOIN users u2 ON u2.id = m.player2_id
         WHERE (m.player1_id = ? OR m.player2_id = ?) ";
$upcoming = rows($base . "AND m.status IN ('scheduled','live','awaiting_confirmation','awaiting_verification','disputed','pending') ORDER BY m.scheduled_at", [$me['id'], $me['id']]);
$history = rows($base . "AND m.status IN ('completed','walkover') ORDER BY m.completed_at DESC LIMIT 50", [$me['id'], $me['id']]);
$regs = tournaments_query("t.id IN (SELECT tournament_id FROM tournament_registrations WHERE user_id = ? AND status = 'confirmed') AND t.status IN ('open','closed')", [$me['id']]);

function match_row(array $m, int $me): string
{
    $mine1 = (int)$m['player1_id'] === $me;
    $opp = $mine1 ? $m['u2'] : $m['u1'];
    $my = $mine1 ? $m['score1'] : $m['score2']; $their = $mine1 ? $m['score2'] : $m['score1'];
    $res = '';
    if (in_array($m['status'], ['completed', 'walkover'], true)) $res = $m['winner_id'] == $me ? '<span class="badge-st st-green">Won</span>' : ($m['winner_id'] ? '<span class="badge-st st-red" style="animation:none">Lost</span>' : '<span class="badge-st st-gray">Draw</span>');
    $action = $m['status'] === 'scheduled' ? 'Report result' : 'Open';
    $live = $m['status'] === 'scheduled' && strtotime($m['scheduled_at']) <= time();
    return '<tr><td><div class="user-cell">' . game_art($m, 'xs') . '<div><b>' . e($m['tname']) . '</b><small>' . e($m['code']) . ' · Round ' . (int)$m['round_no'] . ($m['is_third_place'] ? ' (3rd place)' : '') . '</small></div></div></td>'
         . '<td><b>vs ' . e($opp ?? 'TBD') . '</b></td><td>' . ($my !== null ? '<b>' . (int)$my . ' – ' . (int)$their . '</b> ' : '') . $res . '</td>'
         . '<td>' . ($live ? status_badge('live') : status_badge($m['status'])) . '</td><td class="small">' . fmt_date($m['scheduled_at']) . '</td>'
         . '<td class="num"><a class="btn btn-sm ' . ($m['status'] === 'scheduled' || $m['status'] === 'awaiting_confirmation' ? 'btn-gold' : 'btn-ghost') . '" href="' . url('match.php?id=' . $m['id']) . '">' . $action . '</a></td></tr>';
}
require __DIR__ . '/includes/layout/header.php'; ?>
<div class="section-h"><h2>My <span class="gold">Matches</span></h2></div>
<div class="card" style="padding:0"><div class="card-h" style="padding:16px 18px 0"><h4>Active & upcoming</h4></div>
<?php if ($upcoming): ?><div class="table-wrap" style="border:0"><table class="tbl"><tr><th>Tournament</th><th>Opponent</th><th>Score</th><th>Status</th><th>Time</th><th></th></tr>
<?php foreach ($upcoming as $m) echo match_row($m, (int)$me['id']); ?></table></div>
<?php else: ?><div class="empty"><i class="bi bi-joystick"></i>No active matches. Matches appear here once brackets are generated.</div><?php endif; ?></div>

<?php if ($regs): ?>
<div class="section"><div class="section-h"><h3>Registered — waiting for brackets</h3></div><div class="t-grid"><?php foreach ($regs as $t) echo t_card($t); ?></div></div>
<?php endif; ?>

<div class="card mt3" style="padding:0"><div class="card-h" style="padding:16px 18px 0"><h4>Match history</h4></div>
<?php if ($history): ?><div class="table-wrap" style="border:0"><table class="tbl"><tr><th>Tournament</th><th>Opponent</th><th>Score</th><th>Status</th><th>Time</th><th></th></tr>
<?php foreach ($history as $m) echo match_row($m, (int)$me['id']); ?></table></div>
<?php else: ?><div class="empty">No completed matches yet.</div><?php endif; ?></div>
<?php require __DIR__ . '/includes/layout/footer.php';
