<?php
/**
 * Production-only baseline catalog/bootstrap. Run from a trusted CLI after applying
 * schema.postgres.sql; never expose this as a web endpoint and never seed demo data.
 * Optional first admin credentials are read only from process environment.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found'); }
require_once dirname(__DIR__) . '/includes/bootstrap.php';
if (db_driver() !== 'pgsql') throw new RuntimeException('Production bootstrap requires DATABASE_URL for PostgreSQL.');
require_once __DIR__ . '/seed.php';
seed_base(false);

$username = getenv('ADMIN_BOOTSTRAP_USERNAME') ?: '';
$email = getenv('ADMIN_BOOTSTRAP_EMAIL') ?: '';
$password = getenv('ADMIN_BOOTSTRAP_PASSWORD') ?: '';
if ($username !== '' || $email !== '' || $password !== '') {
    if ($username === '' || $email === '' || strlen($password) < 16) {
        throw new RuntimeException('Set ADMIN_BOOTSTRAP_USERNAME, ADMIN_BOOTSTRAP_EMAIL, and a 16+ character ADMIN_BOOTSTRAP_PASSWORD together.');
    }
    $existing = row('SELECT id FROM admin_users WHERE username = ? OR email = ?', [$username, $email]);
    if (!$existing) {
        q("INSERT INTO admin_users (username, full_name, email, password_hash, role, must_change_password) VALUES (?,?,?,?, 'super_admin', 1)",
            [$username, 'Platform Administrator', $email, password_hash($password, PASSWORD_DEFAULT)]);
        echo "Created the initial super-admin account. Change its password and enable 2FA at first sign-in.\n";
    } else {
        echo "An admin account already exists for that username or email; no account was changed.\n";
    }
} else {
    echo "Base platform data seeded. No admin account was created; set secure ADMIN_BOOTSTRAP_* variables to create one.\n";
}
