<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
$pageTitle = 'Notifications'; $active = 'notifications';
if (is_post()) { csrf_check(); q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$me['id']]); redirect('notifications.php'); }
$list = rows('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$me['id']]);
$icons = ['payment' => 'credit-card', 'registration' => 'ticket-perforated', 'match' => 'controller', 'result' => 'flag', 'prize' => 'trophy', 'withdrawal' => 'cash-stack', 'dispute' => 'exclamation-diamond', 'achievement' => 'award', 'tournament' => 'calendar-event', 'promo' => 'gift'];
require __DIR__ . '/includes/layout/header.php'; ?>
<div class="section-h"><h2>Notifications</h2><form method="post"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Mark all as read</button></form></div>
<div class="card" style="padding:0">
  <?php foreach ($list as $n): ?>
    <a class="notif <?= !$n['is_read'] ? 'unread' : '' ?>" href="<?= $n['link'] ? url($n['link']) : '#' ?>" style="color:inherit">
      <div class="n-ic"><i class="bi bi-<?= $icons[$n['type']] ?? 'bell' ?>"></i></div>
      <div class="grow"><b><?= e($n['title']) ?></b><p><?= e($n['body']) ?></p></div>
      <div class="small muted" style="white-space:nowrap"><?= time_ago($n['created_at']) ?><br><span class="tiny"><?= e(str_replace(',', ' · ', $n['channels'])) ?></span></div>
    </a>
  <?php endforeach; ?>
  <?php if (!$list): ?><div class="empty"><i class="bi bi-bell-slash"></i>No notifications yet.</div><?php endif; ?>
</div>
<?php q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$me['id']]);
require __DIR__ . '/includes/layout/footer.php';
