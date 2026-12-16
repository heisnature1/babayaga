<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('dashboard');
$pageTitle = 'Dashboard & Analytics'; $active = 'dashboard';
$days = in_array((int)qs('days', '30'), [7, 30, 90], true) ? (int)qs('days', '30') : 30;

$k = row("SELECT
  (SELECT COUNT(*) FROM users) users_total,
  (SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL ? DAY) users_new,
  (SELECT COUNT(*) FROM users WHERE last_seen_at >= NOW() - INTERVAL 7 DAY) users_active,
  (SELECT COUNT(*) FROM users WHERE status <> 'active') users_restricted,
  (SELECT COALESCE(SUM(amount),0) FROM payment_transactions WHERE status='success' AND purpose='tournament_entry' AND created_at >= NOW() - INTERVAL ? DAY) entries_gross,
  (SELECT COALESCE(SUM(amount),0) FROM payment_transactions WHERE status='success' AND purpose='deposit' AND created_at >= NOW() - INTERVAL ? DAY) deposits,
  (SELECT COUNT(*) FROM payment_transactions WHERE created_at >= NOW() - INTERVAL ? DAY AND method <> 'wallet') pay_n,
  (SELECT COUNT(*) FROM payment_transactions WHERE status='success' AND created_at >= NOW() - INTERVAL ? DAY AND method <> 'wallet') pay_ok,
  (SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE account='platform:revenue' AND direction='credit' AND created_at >= NOW() - INTERVAL ? DAY) revenue,
  (SELECT COALESCE(SUM(amount),0) FROM prize_distributions WHERE status='paid') prizes_paid,
  (SELECT COALESCE(SUM(amount),0) FROM prize_distributions WHERE status='pending_approval') prizes_pending,
  (SELECT COALESCE(SUM(amount),0) FROM withdrawals WHERE status='pending') wd_pending,
  (SELECT COUNT(*) FROM tournaments WHERE status='open') t_open,
  (SELECT COUNT(*) FROM tournaments WHERE status='live') t_live,
  (SELECT COUNT(*) FROM tournaments WHERE status='completed') t_done,
  (SELECT COUNT(*) FROM tournament_registrations WHERE status='confirmed' AND created_at >= NOW() - INTERVAL ? DAY) regs",
  array_fill(0, 7, $days));
$payRate = $k['pay_n'] ? round($k['pay_ok'] / $k['pay_n'] * 100) : 0;

// ---- series for charts (fill every day so lines don't skip)
$labels = []; $idx = [];
for ($i = $days - 1; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $idx[$d] = count($labels); $labels[] = date('M j', strtotime($d)); }
$zero = array_fill(0, $days, 0);
$signups = $zero; foreach (rows('SELECT DATE(created_at) d, COUNT(*) n FROM users WHERE created_at >= CURDATE() - INTERVAL ? DAY GROUP BY d', [$days - 1]) as $r) if (isset($idx[$r['d']])) $signups[$idx[$r['d']]] = (int)$r['n'];
$regSeries = $zero; foreach (rows("SELECT DATE(created_at) d, COUNT(*) n FROM tournament_registrations WHERE status='confirmed' AND created_at >= CURDATE() - INTERVAL ? DAY GROUP BY d", [$days - 1]) as $r) if (isset($idx[$r['d']])) $regSeries[$idx[$r['d']]] = (int)$r['n'];
$depS = $zero; $entS = $zero;
foreach (rows("SELECT DATE(created_at) d, purpose, SUM(amount) s FROM payment_transactions WHERE status='success' AND method <> 'wallet' AND created_at >= CURDATE() - INTERVAL ? DAY GROUP BY d, purpose", [$days - 1]) as $r)
    if (isset($idx[$r['d']])) { if ($r['purpose'] === 'deposit') $depS[$idx[$r['d']]] = round((float)$r['s'], 2); else $entS[$idx[$r['d']]] = round((float)$r['s'], 2); }
$methods = rows("SELECT method, COUNT(*) n, SUM(amount) s FROM payment_transactions WHERE status='success' AND method <> 'wallet' AND created_at >= NOW() - INTERVAL ? DAY GROUP BY method ORDER BY FIELD(method,'mtn_momo','telecel_cash','at_money','card')", [$days]);
$byGame = rows("SELECT g.short_name, COUNT(r.id) n FROM games g LEFT JOIN tournaments t ON t.game_id = g.id LEFT JOIN tournament_registrations r ON r.tournament_id = t.id AND r.status='confirmed' GROUP BY g.id ORDER BY n DESC");
$fill = rows("SELECT t.id, t.name, t.max_participants, (SELECT COUNT(*) FROM tournament_registrations r WHERE r.tournament_id = t.id AND r.status='confirmed') regs FROM tournaments t WHERE t.status IN ('open','live') ORDER BY t.starts_at LIMIT 8");
$recentPay = rows('SELECT p.*, u.username FROM payment_transactions p JOIN users u ON u.id = p.user_id ORDER BY p.id DESC LIMIT 8');
$topPlayers = rows("SELECT l.*, u.username, p.avatar, p.level FROM leaderboards l JOIN users u ON u.id = l.user_id JOIN gamer_profiles p ON p.user_id = u.id WHERE l.scope='overall' ORDER BY l.points DESC LIMIT 5");
$queue = [
  ['withdrawals.php', 'cash-stack', 'Withdrawals to review', $cnt_wd = (int)val("SELECT COUNT(*) FROM withdrawals WHERE status='pending'"), money(val("SELECT COALESCE(SUM(amount),0) FROM withdrawals WHERE status='pending'")), 'withdrawals'],
  ['prizes.php', 'award', 'Prizes awaiting approval', (int)val("SELECT COUNT(*) FROM prize_distributions WHERE status='pending_approval'"), money($k['prizes_pending']), 'prizes'],
  ['matches.php', 'controller', 'Results to verify', (int)val("SELECT COUNT(*) FROM matches WHERE status='awaiting_verification'"), '', 'matches'],
  ['disputes.php', 'exclamation-diamond', 'Open disputes', (int)val("SELECT COUNT(*) FROM disputes WHERE status IN ('open','under_review')"), '', 'disputes.view'],
  ['tournaments.php?status=pending_approval', 'trophy', 'Tournaments to approve', (int)val("SELECT COUNT(*) FROM tournaments WHERE status='pending_approval'"), '', 'tournaments'],
  ['players.php?kyc=pending', 'person-vcard', 'KYC to review', (int)val("SELECT COUNT(*) FROM users WHERE kyc_status='pending'"), '', 'players.manage'],
  ['support.php', 'life-preserver', 'Open support tickets', (int)val("SELECT COUNT(*) FROM support_tickets WHERE status='open'"), '', 'support'],
  ['players.php?flag=1', 'flag', 'Risk-flagged accounts', (int)val('SELECT COUNT(*) FROM users WHERE risk_flag IS NOT NULL'), '', 'players.view'],
];
require __DIR__ . '/_header.php'; ?>
<div class="row between center mb2">
  <div><h2 class="mb0">Welcome, <?= e($A['full_name']) ?></h2><span class="muted">Platform overview · last <?= $days ?> days<?= real_money_enabled() ? '' : ' · <span class="sim-tag">SIMULATED MONEY</span>' ?></span></div>
  <div class="tabs mb0"><?php foreach ([7, 30, 90] as $d): ?><a class="<?= $d === $days ? 'active' : '' ?>" href="?days=<?= $d ?>"><?= $d ?> days</a><?php endforeach; ?></div>
</div>

<div class="kpi-row">
  <div class="stat"><div class="ic b"><i class="bi bi-people-fill"></i></div><div><b><?= number_format((int)$k['users_total']) ?></b><span>Total gamers</span><div class="delta green">+<?= (int)$k['users_new'] ?> new · <?= (int)$k['users_active'] ?> active 7d</div></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-ticket-perforated"></i></div><div><b><?= money0($k['entries_gross']) ?></b><span>Entry fees (direct)</span><div class="delta muted"><?= (int)$k['regs'] ?> registrations</div></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-arrow-down-circle"></i></div><div><b><?= money0($k['deposits']) ?></b><span>Deposits</span><div class="delta muted"><?= $payRate ?>% payment success</div></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-graph-up-arrow"></i></div><div><b><?= money0($k['revenue']) ?></b><span>Platform revenue</span><div class="delta muted">settled tournaments</div></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-trophy-fill"></i></div><div><b><?= money0($k['prizes_paid']) ?></b><span>Prizes paid</span><div class="delta gold"><?= money0($k['prizes_pending']) ?> pending</div></div></div>
  <div class="stat"><div class="ic r"><i class="bi bi-cash-stack"></i></div><div><b><?= money0($k['wd_pending']) ?></b><span>Withdrawals pending</span></div></div>
  <div class="stat"><div class="ic b"><i class="bi bi-calendar-event"></i></div><div><b><?= (int)$k['t_open'] ?> / <?= (int)$k['t_live'] ?></b><span>Open / live tournaments</span><div class="delta muted"><?= (int)$k['t_done'] ?> completed</div></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-broadcast"></i></div><div><b><?= number_format(online_count()) ?></b><span>Online now</span><div class="delta muted"><?= (int)$k['users_restricted'] ?> restricted accounts</div></div></div>
</div>

<div class="grid split21 mt2">
  <div class="card"><div class="card-h"><h4>Money in per day (GH₵)</h4><span class="small muted">successful, verified</span></div><div class="chart-box"><canvas id="cMoney" aria-label="Deposits and entry fees per day"></canvas></div></div>
  <div class="card"><div class="card-h"><h4>Action queue</h4></div>
    <table class="tbl"><?php foreach ($queue as $q): if (!admin_can($q[5])) continue; ?>
      <tr><td><a href="<?= url('admin/' . $q[0]) ?>" style="color:inherit"><i class="bi bi-<?= $q[1] ?> gold"></i> <?= $q[2] ?></a><?php if ($q[4]): ?><div class="tiny muted"><?= $q[4] ?></div><?php endif; ?></td><td class="num"><span class="badge-st <?= $q[3] ? 'st-gold' : 'st-gray' ?>"><?= $q[3] ?></span></td></tr>
    <?php endforeach; ?></table></div>
</div>

<div class="grid g3 mt2">
  <div class="card"><div class="card-h"><h4>Sign-ups & registrations</h4></div><div class="chart-box sm"><canvas id="cUsers"></canvas></div></div>
  <div class="card"><div class="card-h"><h4>Payment methods</h4><span class="small muted">share of volume</span></div><div class="chart-box sm"><canvas id="cMethods"></canvas></div></div>
  <div class="card"><div class="card-h"><h4>Registrations by game</h4></div><div class="chart-box sm"><canvas id="cGames"></canvas></div></div>
</div>

<div class="grid g3 mt2">
  <div class="card"><div class="card-h"><h4>Tournament fill rate</h4></div>
    <?php foreach ($fill as $f): $p = $f['max_participants'] ? round($f['regs'] / $f['max_participants'] * 100) : 0; ?>
      <div class="mb2"><div class="row between small"><a href="<?= url('admin/tournament-edit.php?id=' . $f['id']) ?>" style="color:inherit"><?= e($f['name']) ?></a><span class="muted"><?= (int)$f['regs'] ?>/<?= (int)$f['max_participants'] ?> · <?= $p ?>%</span></div><div class="progress mt1"><span style="width:<?= $p ?>%"></span></div></div>
    <?php endforeach; ?></div>
  <div class="card"><div class="card-h"><h4>Recent payments</h4><?php if (admin_can('payments')): ?><a class="small" href="<?= url('admin/payments.php') ?>">All</a><?php endif; ?></div>
    <table class="tbl"><?php foreach ($recentPay as $p): ?><tr><td><b><?= e($p['username']) ?></b><div class="tiny muted"><?= PAY_METHODS[$p['method']] ?> · <?= time_ago($p['created_at']) ?></div></td><td class="num"><?= money($p['amount']) ?></td><td class="num"><?= status_badge($p['status']) ?></td></tr><?php endforeach; ?></table></div>
  <div class="card"><div class="card-h"><h4>Top gamers</h4></div>
    <table class="tbl"><?php foreach ($topPlayers as $i => $r): ?><tr><td><span class="rank-badge <?= $i < 3 ? 'r' . ($i + 1) : '' ?>"><?= $i + 1 ?></span></td><td><?= user_cell($r, false) ?></td><td class="num"><?= (int)$r['wins'] ?>W</td><td class="num"><b><?= (int)$r['points'] ?></b> pts</td></tr><?php endforeach; ?></table></div>
</div>
<?php
$methodLabels = array_map(fn($m) => PAY_METHODS[$m['method']], $methods);
$methodVals = array_map(fn($m) => round((float)$m['s'], 2), $methods);
$pageScripts = '<script src="' . asset('vendor/chart.umd.min.js') . '"></script><script>
const PAL = ["#1C8FE0","#B07A00","#8A55F0","#14966A"]; // brand-stepped, validated for dark surface (CVD-safe)
Chart.defaults.color = "#9A9AB2"; Chart.defaults.font.family = "Rajdhani, sans-serif"; Chart.defaults.font.size = 13;
Chart.defaults.borderColor = "rgba(255,255,255,.06)";
Chart.defaults.plugins.tooltip.backgroundColor = "#1e1e2e"; Chart.defaults.plugins.tooltip.borderColor = "#33334a"; Chart.defaults.plugins.tooltip.borderWidth = 1;
Chart.defaults.plugins.tooltip.titleColor = "#ECECF5"; Chart.defaults.plugins.tooltip.bodyColor = "#ECECF5"; Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.legend.labels.usePointStyle = true; Chart.defaults.plugins.legend.labels.boxWidth = 8;
const L = ' . json_encode($labels) . ';
const ghs = v => "GH₵" + Number(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
new Chart(cMoney, {type:"bar", data:{labels:L, datasets:[
  {label:"Deposits", data:' . json_encode($depS) . ', backgroundColor:PAL[0], borderRadius:4, borderSkipped:"bottom", maxBarThickness:18, borderColor:"#11111a", borderWidth:{right:1,left:1}},
  {label:"Entry fees (direct)", data:' . json_encode($entS) . ', backgroundColor:PAL[1], borderRadius:4, borderSkipped:"bottom", maxBarThickness:18, borderColor:"#11111a", borderWidth:{right:1,left:1}}]},
  options:{maintainAspectRatio:false, interaction:{mode:"index",intersect:false}, scales:{x:{stacked:true,grid:{display:false},ticks:{maxTicksLimit:10}},y:{stacked:true,ticks:{callback:v=>"GH₵"+v}}},
  plugins:{tooltip:{callbacks:{label:c=>c.dataset.label+": "+ghs(c.raw)}}}}});
new Chart(cUsers, {type:"line", data:{labels:L, datasets:[
  {label:"New gamers", data:' . json_encode($signups) . ', borderColor:PAL[0], backgroundColor:PAL[0], borderWidth:2, pointRadius:0, pointHoverRadius:5, tension:.3},
  {label:"Tournament registrations", data:' . json_encode($regSeries) . ', borderColor:PAL[2], backgroundColor:PAL[2], borderWidth:2, pointRadius:0, pointHoverRadius:5, tension:.3}]},
  options:{maintainAspectRatio:false, interaction:{mode:"index",intersect:false}, scales:{x:{grid:{display:false},ticks:{maxTicksLimit:6}},y:{beginAtZero:true,ticks:{precision:0}}}}});
new Chart(cMethods, {type:"doughnut", data:{labels:' . json_encode($methodLabels) . ', datasets:[{data:' . json_encode($methodVals) . ', backgroundColor:PAL, borderColor:"#11111a", borderWidth:2}]},
  options:{maintainAspectRatio:false, cutout:"62%", plugins:{legend:{position:"bottom"}, tooltip:{callbacks:{label:c=>{const t=c.dataset.data.reduce((a,b)=>a+b,0);return c.label+": "+ghs(c.raw)+" ("+Math.round(c.raw/t*100)+"%)"}}}}}});
new Chart(cGames, {type:"bar", data:{labels:' . json_encode(array_column($byGame, 'short_name')) . ', datasets:[{label:"Confirmed registrations", data:' . json_encode(array_map('intval', array_column($byGame, 'n'))) . ', backgroundColor:PAL[0], borderRadius:4, maxBarThickness:22}]},
  options:{indexAxis:"y", maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{x:{beginAtZero:true,ticks:{precision:0}},y:{grid:{display:false}}}}});
</script>';
require __DIR__ . '/_footer.php';
