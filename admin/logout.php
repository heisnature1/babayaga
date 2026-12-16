<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
if (is_post()) csrf_check();
if ($a = current_admin()) audit('admin_logout', 'admin_users', (int)$a['id']);
unset($_SESSION['admin_id'], $_SESSION['admin_sudo']);
session_regenerate_id(true);
redirect('admin/login.php');
