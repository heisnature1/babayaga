<?php
/**
 * Loaded by every page. Sets up sessions, DB, security headers and helpers.
 */
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/config/config.php';

// Fail closed on a deployment with missing production settings. Never fall back to
// localhost MySQL or emit PHP diagnostics/source in a serverless production request.
if (getenv('VERCEL') !== false && (DATABASE_URL === '' || strlen(APP_SECRET) < 32 || strlen(WEBHOOK_SECRET) < 32)) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BABAYAGA — launch setup</title><main style="font:16px system-ui;background:#090910;color:#eee;min-height:100vh;display:grid;place-items:center;text-align:center;padding:24px"><div><h1 style="color:#f5b70a">BABAYAGA E-GAMES</h1><p>We are finishing secure launch setup. Please check back shortly.</p></div></main>';
    exit;
}

date_default_timezone_set(APP_TIMEZONE);
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

// ---- Base URL detection (strips /admin and /api sub-folders)
if (BASE_URL_OVERRIDE !== '') {
    define('BASE_URL', rtrim(BASE_URL_OVERRIDE, '/'));
} else {
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = preg_replace('#/(admin|api)$#', '', $dir);
    define('BASE_URL', rtrim($dir, '/'));
}

require_once ROOT_PATH . '/includes/db.php';

// ---- Secure, durable session storage in PostgreSQL for Vercel/serverless.
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || getenv('VERCEL') !== false;
    session_name('BBYG_SID');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => (BASE_URL ?: '/'), 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    if (db_driver() === 'pgsql') {
        require_once ROOT_PATH . '/includes/session_store.php';
        session_set_save_handler(new PostgresSessionHandler(), true);
    }
    ini_set('session.use_strict_mode', '1');
    session_start();
    // Idle timeout: 2 hours
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 7200) {
        session_unset(); session_destroy(); session_start();
    }
    $_SESSION['last_activity'] = time();
}

// ---- Security headers
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

require ROOT_PATH . '/includes/functions.php';
require ROOT_PATH . '/includes/ledger.php';
require ROOT_PATH . '/includes/payments.php';
require ROOT_PATH . '/includes/engine.php';
require ROOT_PATH . '/includes/partials.php';
