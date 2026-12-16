<?php
/**
 * Loaded by every page. Sets up sessions, DB, security headers and helpers.
 */
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/config/config.php';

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

// ---- Secure session
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('BBYG_SID');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => (BASE_URL ?: '/') , 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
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

require ROOT_PATH . '/includes/db.php';
require ROOT_PATH . '/includes/functions.php';
require ROOT_PATH . '/includes/ledger.php';
require ROOT_PATH . '/includes/payments.php';
require ROOT_PATH . '/includes/engine.php';
require ROOT_PATH . '/includes/partials.php';
