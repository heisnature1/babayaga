<?php
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) { csrf_check(); }
unset($_SESSION['uid']);
session_regenerate_id(true);
flash('info', 'You have been logged out.');
redirect('login.php');
