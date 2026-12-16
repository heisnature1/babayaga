<?php
/** Secure Vercel front controller for this legacy multi-page PHP app. */
$requested = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$requested = rawurldecode($requested);
$relative = ltrim($requested, '/');
if ($relative === '' || str_ends_with($relative, '/')) $relative .= 'index.php';
if (!str_ends_with(strtolower($relative), '.php') || str_contains($relative, "\0") || str_contains($relative, '\\')) {
    http_response_code(404);
    exit('Not found');
}
$relative = preg_replace('#/+#', '/', $relative);
$parts = explode('/', $relative);
$forbidden = ['config', 'includes', 'database', 'uploads'];
if (in_array($parts[0] ?? '', $forbidden, true) || str_contains($relative, '..') || basename($relative) === '.htaccess'
    || $relative === 'api/router.php' || $relative === 'install.php') {
    http_response_code(404);
    exit('Not found');
}
$root = dirname(__DIR__);
$target = realpath($root . '/' . $relative);
if (!$target || !str_starts_with($target, $root . DIRECTORY_SEPARATOR) || !is_file($target)) {
    http_response_code(404);
    exit('Not found');
}
$_SERVER['SCRIPT_NAME'] = '/' . $relative;
$_SERVER['PHP_SELF'] = '/' . $relative;
$_SERVER['SCRIPT_FILENAME'] = $target;
require $target;
