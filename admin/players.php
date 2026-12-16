<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('players.view');
$pageTitle = 'Gamer Management'; $active = 'players';
$f = ['q' => qs('q'), 'status' => qs('status'), 'kyc' => qs('kyc'), 'flag' => qs('flag'), 'sort' => qs('sort', 'new')];
$w = ['1=1']; $p = [];
if ($f['q'] !== '') { $w[] = '(u.username LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR g.gamer_id LIKE ? OR u.full_name LIKE ?)'; array_push($p, ...array_fill(0, 5, '%' . $f['q'] . '%')); }
if (in_array($f['status'], ['active', 'suspended', 'banned'], true)) { $w[] = 'u.status = ?'; $p[] = $f['status']; }
if (in_array($f['kyc'], ['none', 'pending', 'verified', 'rejected'], true)) { $w[] = 'u.kyc_status = ?'; $p[] = $f['kyc']; }
if ($f['flag']) $w[] = 'u.risk_flag IS NOT NULL';
$order = ['new' => 'u.id DESC', 'old' => 'u.id ASC', 'balance' => '(wl.deposit_balance + wl.prize_balance) DESC', 'seen' => 'u.last_seen_at DESC', 'wins' => 'lb.wins DESC'][$f['sort']] ?? 'u.id DESC';
$page = max(1, (int)qs('page', '1')); $per = 30;
$where = implode(' AND ', $w);
$total = (int)val("SELECT COUNT(*) FROM users u JOIN gamer_profiles g ON g.user_id = u.id WHERE $where", $p);
$list = rows("SELECT u.*, g.gamer_id, g.avatar, g.level, wl.deposit_balance, wl.prize_balance, wl.promo_balance, lb.wins, lb.losses, lb.tournaments_played
              FROM users u JOIN gamer_profiles g ON g.user_id = u.id LEFT JOIN wallets wl ON wl.user_id = u.id LEFT JOIN leaderboards lb ON lb.user_id = u.id AND lb.scope = 'overall'
              WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $p);
if (qs('export') === 'csv') {
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="gamers-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w'); fputcsv($out, ['ID', 'Username', 'Gamer ID', 'Email', 'Phone', 'Status', 'KYC', 'Deposit', 'Prize', 'Promo', 'Wins', 'Joined']);
    foreach (rows("SELECT u.*, g.gamer_id, wl.deposit_balance, wl.prize_balance, wl.promo_balance, lb.wins FROM users u JOIN gamer_profiles g ON g.user_id = u.id LEFT JOIN wallets wl ON wl.user_id = u.id LEFT JOIN leaderboards lb ON lb.user_id = u.id AND lb.scope='overall' WHERE $where ORDER BY u.id", $p) as $r)
        fputcsv($out, [$r['id'], $r['username'], $r['gamer_id'], $r['email'], $r['phone'], $r['status'], $r['kyc_status'], $r['deposit_balance'], $r['prize_balance'], $r['promo_balance'], $r['wins'], $r['created_at']]);
    audit('export_players', 'users', null, ['count' => $total]);
    exit;
}
$sum = row("SELECT COUNT(*) n, SUM(status='active') a, SUM(status='suspended') s, SUM(status='banned') b, SUM(kyc_status='verified') v, SUM(kyc_status='pending') kp, SUM(risk_flag IS NOT NULL) rf FROM users");
require __DIR__ . '/_header.php'; ?>
<div class="kpi-row mb2">
  <div class="stat"><div class="ic b"><i class="bi bi-people"></i></div><div><b><?= (int)$sum['n'] ?></b><span>All gamers</span></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-check-circle"></i></div><div><b><?= (int)$sum['a'] ?></b><span>Active</span></div></div>
  <div class="stat"><div class="ic r"><i class="bi bi-slash-circle"></i></div><div><b><?= (int)$sum['s'] + (int)$sum['b'] ?></b><span>Suspended / banned</span></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-patch-check"></i></div><div><b><?= (int)$sum['v'] ?></b><span>KYC verified · <?= (int)$sum['kp'] ?> pending</span></div></div>
  <div class="stat"><div class="ic"><i class="bi bi-flag"></i></div><div><b><?= (int)$sum['rf'] ?></b><span>Risk flagged</span></div></div>
</div>
<form class="toolbar auto-submit" method="get">
  <input class="input input-sm" name="q" value="<?= e($f['q']) ?>" placeholder="Search name, phone, email, gamer ID…" style="min-width:260px">
  <select class="input input-sm" name="status"><option value="">Any status</option><?php foreach (['active', 'suspended', 'banned'] as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="kyc"><option value="">Any KYC</option><?php foreach (['none', 'pending', 'verified', 'rejected'] as $s): ?><option <?= $f['kyc'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="sort"><?php foreach (['new' => 'Newest', 'old' => 'Oldest', 'seen' => 'Last seen', 'balance' => 'Balance', 'wins' => 'Wins'] as $k2 => $v): ?><option value="<?= $k2 ?>" <?= $f['sort'] === $k2 ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <label class="check small"><input type="checkbox" name="flag" value="1" <?= $f['flag'] ? 'checked' : '' ?> onchange="this.form.submit()"> Risk flagged</label>
  <button class="btn btn-ghost btn-sm">Search</button>
  <a class="btn btn-ghost btn-sm" href="?<?= e(http_build_query(array_merge($f, ['export' => 'csv']))) ?>"><i class="bi bi-download"></i> CSV</a>
</form>
<div class="table-wrap"><table class="tbl">
  <tr><th>Gamer</th><th>Contact</th><th>Status</th><th>KYC</th><th class="num">Deposit</th><th class="num">Prize</th><th class="num">W/L</th><th>Last seen</th><th></th></tr>
  <?php foreach ($list as $u): ?>
  <tr>
    <td><div class="user-cell"><img src="<?= e(avatar_url($u)) ?>" alt=""><div><b><?= e($u['username']) ?></b><small class="mono"><?= e($u['gamer_id']) ?> · Lv.<?= (int)$u['level'] ?></small><?php if ($u['risk_flag']): ?><div class="tiny red"><i class="bi bi-flag-fill"></i> <?= e($u['risk_flag']) ?></div><?php endif; ?></div></div></td>
    <td class="small"><?= e($u['phone']) ?><?= $u['phone_verified_at'] ? ' <i class="bi bi-check-circle-fill green"></i>' : '' ?><div class="muted"><?= e($u['email']) ?></div></td>
    <td><?= status_badge($u['status']) ?></td><td><?= status_badge($u['kyc_status']) ?></td>
    <td class="num"><?= money($u['deposit_balance']) ?></td><td class="num green"><?= money($u['prize_balance']) ?></td>
    <td class="num"><?= (int)$u['wins'] ?>/<?= (int)$u['losses'] ?></td><td class="small muted"><?= time_ago($u['last_seen_at']) ?></td>
    <td class="num"><a class="btn btn-ghost btn-sm" href="<?= url('admin/player.php?id=' . $u['id']) ?>">Manage</a></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="9" class="empty">No gamers match.</td></tr><?php endif; ?>
</table></div>
<?= pager($total, $per, $page, array_filter($f)) ?>
<?php require __DIR__ . '/_footer.php';
