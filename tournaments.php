<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$pageTitle = 'Tournaments'; $active = 'tournaments';
$games = rows('SELECT id, name, slug FROM games WHERE is_active = 1 ORDER BY sort_order');
$f = ['game' => qs('game'), 'fee' => qs('fee'), 'prize' => qs('prize'), 'date' => qs('date'), 'status' => qs('status', 'open'), 'format' => qs('format'), 'q' => qs('q'), 'sort' => qs('sort', 'soon')];
$where = ["t.status NOT IN ('draft','pending_approval')"]; $p = [];
if ($f['status'] === 'open') $where[] = "t.status = 'open' AND t.reg_closes_at > NOW()";
elseif (in_array($f['status'], ['live', 'completed'], true)) { $where[] = 't.status = ?'; $p[] = $f['status']; }
if ($f['game']) { $where[] = 'g.slug = ?'; $p[] = $f['game']; }
if ($f['format'] && isset(FORMAT_LABELS[$f['format']])) { $where[] = 't.format = ?'; $p[] = $f['format']; }
if ($f['q'] !== '') { $where[] = 't.name LIKE ?'; $p[] = '%' . $f['q'] . '%'; }
$fees = ['free' => 't.entry_fee = 0', 'low' => 't.entry_fee BETWEEN 0.01 AND 5', 'mid' => 't.entry_fee BETWEEN 5.01 AND 20', 'high' => 't.entry_fee > 20'];
if (isset($fees[$f['fee']])) $where[] = $fees[$f['fee']];
if ($f['date'] === 'today') $where[] = 'DATE(t.starts_at) = CURDATE()';
elseif ($f['date'] === 'week') $where[] = 't.starts_at BETWEEN NOW() AND NOW() + INTERVAL 7 DAY';
elseif ($f['date'] === 'month') $where[] = 't.starts_at BETWEEN NOW() AND NOW() + INTERVAL 30 DAY';
$order = ['soon' => 't.starts_at ASC', 'fee' => 't.entry_fee ASC', 'prize' => '(t.entry_fee * t.max_participants * t.prize_pct / 100 + t.sponsor_prize) DESC', 'popular' => 'regs DESC'][$f['sort']] ?? 't.starts_at ASC';
$list = tournaments_query(implode(' AND ', $where), $p, $order, 120);
$prizeMin = ['50' => 50, '200' => 200, '1000' => 1000][$f['prize']] ?? 0;
if ($prizeMin) $list = array_values(array_filter($list, fn($t) => prize_breakdown($t)['pool'] >= $prizeMin));

require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="section-h"><div><h2>Browse <span class="gold">Tournaments</span></h2><p class="muted mb0"><?= count($list) ?> tournament<?= count($list) === 1 ? '' : 's' ?> found</p></div></div>
<form class="filters auto-submit card" method="get" style="padding:14px">
  <input class="input input-sm" style="max-width:200px" name="q" value="<?= e($f['q']) ?>" placeholder="Search…">
  <select class="input input-sm" style="width:auto" name="status"><?php foreach (['open' => 'Open for registration', 'live' => 'Live now', 'completed' => 'Completed', 'all' => 'All'] as $k => $v): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="input input-sm" style="width:auto" name="game"><option value="">All games</option><?php foreach ($games as $g): ?><option value="<?= e($g['slug']) ?>" <?= $f['game'] === $g['slug'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select>
  <select class="input input-sm" style="width:auto" name="fee"><option value="">Any entry fee</option><?php foreach (['free' => 'Free', 'low' => 'Up to GH₵5', 'mid' => 'GH₵5 – 20', 'high' => 'Over GH₵20'] as $k => $v): ?><option value="<?= $k ?>" <?= $f['fee'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="input input-sm" style="width:auto" name="prize"><option value="">Any prize pool</option><?php foreach (['50' => 'GH₵50+', '200' => 'GH₵200+', '1000' => 'GH₵1,000+'] as $k => $v): ?><option value="<?= $k ?>" <?= $f['prize'] === (string)$k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="input input-sm" style="width:auto" name="date"><option value="">Any date</option><?php foreach (['today' => 'Today', 'week' => 'Next 7 days', 'month' => 'Next 30 days'] as $k => $v): ?><option value="<?= $k ?>" <?= $f['date'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="input input-sm" style="width:auto" name="format"><option value="">Any format</option><?php foreach (FORMAT_LABELS as $k => $v): ?><option value="<?= $k ?>" <?= $f['format'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="input input-sm" style="width:auto" name="sort"><?php foreach (['soon' => 'Starting soon', 'prize' => 'Biggest prize', 'fee' => 'Lowest fee', 'popular' => 'Most players'] as $k => $v): ?><option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <a class="btn btn-ghost btn-sm" href="<?= url('tournaments.php') ?>">Reset</a>
</form>
<?php if ($list): ?><div class="t-grid"><?php foreach ($list as $t) echo t_card($t); ?></div>
<?php else: ?><div class="card empty"><i class="bi bi-trophy"></i>No tournaments match these filters.</div><?php endif; ?>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
