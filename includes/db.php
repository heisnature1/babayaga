<?php
/** PDO connection with real prepared statements (SQL-injection safe). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            if (PHP_SAPI !== 'cli' && !str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'install.php')) {
                http_response_code(500);
                $base = defined('BASE_URL') ? BASE_URL : '';
                echo '<div style="font-family:sans-serif;background:#0b0b10;color:#eee;padding:40px">'
                   . '<h2 style="color:#F5B70A">BABAYAGA E-GAMES — database not ready</h2>'
                   . '<p>Could not connect to MySQL database <b>' . htmlspecialchars(DB_NAME) . '</b>.</p>'
                   . '<p>Run the installer: <a style="color:#1EA7FF" href="' . $base . '/install.php">install.php</a> or check <code>config/config.php</code>.</p>'
                   . (APP_DEBUG ? '<pre style="color:#f77">' . htmlspecialchars($e->getMessage()) . '</pre>' : '')
                   . '</div>';
                exit;
            }
            throw $e;
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}
function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}
function val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}
