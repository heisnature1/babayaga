<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = current_user();
if (!$me) json_out(['ok' => false, 'error' => 'auth'], 401);
if (is_post()) {
    csrf_check();
    if (input('action') === 'read_all') q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$me['id']]);
    elseif (input('action') === 'read') q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id = ?', [$me['id'], (int)input('id')]);
    json_out(['ok' => true]);
}
if (qs('count')) json_out(['ok' => true, 'unread' => unread_count((int)$me['id']), 'online' => online_count()]);
$items = rows('SELECT id, type, title, body, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 15', [$me['id']]);
foreach ($items as &$n) $n['ago'] = time_ago($n['created_at']);
json_out(['ok' => true, 'items' => $items]);
