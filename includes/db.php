<?php
/** PDO database connection and small MySQL-to-PostgreSQL compatibility layer. */
function db_driver(): string
{
    return DATABASE_URL !== '' || getenv('VERCEL') !== false ? 'pgsql' : 'mysql';
}

function database_dsn(): array
{
    if (DATABASE_URL === '') {
        if (getenv('VERCEL') !== false) throw new RuntimeException('DATABASE_URL is not configured for PostgreSQL.');
        return ['mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS];
    }

    $parts = parse_url(DATABASE_URL);
    if (!$parts || empty($parts['host']) || empty($parts['user']) || !isset($parts['pass'])) {
        throw new RuntimeException('DATABASE_URL must be a PostgreSQL connection URL.');
    }
    parse_str($parts['query'] ?? '', $query);
    $host = $parts['host'];
    $port = (int)($parts['port'] ?? 5432);
    $database = ltrim($parts['path'] ?? '/postgres', '/') ?: 'postgres';
    $sslmode = $query['sslmode'] ?? 'require';
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $host, $port, $database, $sslmode);
    return [$dsn, rawurldecode($parts['user']), rawurldecode($parts['pass'])];
}

/** Translate the limited MySQL SQL idioms used by this app when PostgreSQL is selected. */
function postgres_sql(string $sql): string
{
    $sql = preg_replace('/\bCURDATE\s*\(\s*\)/i', 'CURRENT_DATE', $sql);
    $sql = preg_replace_callback('/DATE_FORMAT\s*\(\s*([^,]+?)\s*,\s*\'([^\']*)\'\s*\)/i', static function ($m) {
        return "TO_CHAR(" . $m[1] . ", '" . strtr($m[2], [
            '%Y' => 'YYYY', '%y' => 'YY', '%m' => 'MM', '%c' => 'FMMM', '%d' => 'DD', '%e' => 'FMDD',
            '%H' => 'HH24', '%h' => 'HH12', '%i' => 'MI', '%s' => 'SS', '%M' => 'Month', '%b' => 'Mon',
        ]) . "')";
    }, $sql);
    $sql = preg_replace_callback('/GROUP_CONCAT\s*\(\s*(DISTINCT\s+)?([\w.]+)\s*\)/i', static function ($m) {
        return 'string_agg(' . (!empty($m[1]) ? 'DISTINCT ' : '') . $m[2] . "::text, ',')";
    }, $sql);
    $sql = preg_replace_callback('/FIELD\s*\(\s*([\w.]+)\s*,\s*([^()]*)\)/i', static function ($m) {
        $values = str_getcsv($m[2], ',', "'", '\\');
        $cases = [];
        foreach ($values as $index => $value) {
            $literal = trim($value);
            $cases[] = 'WHEN ' . $literal . ' THEN ' . ($index + 1);
        }
        return '(CASE ' . $m[1] . ' ' . implode(' ', $cases) . ' ELSE 0 END)';
    }, $sql);
    $sql = preg_replace('/\bORDER\s+BY\s+RAND\s*\(\s*\)/i', 'ORDER BY random()', $sql);
    $sql = preg_replace_callback('/SUM\s*\(([^()]*(?:=|<>|<=|>=|IS NOT NULL)[^()]*)\)/i', static function ($m) {
        return 'COUNT(*) FILTER (WHERE ' . trim($m[1]) . ')';
    }, $sql);
    $sql = preg_replace_callback('/INTERVAL\s+\?\s+(SECOND|MINUTE|HOUR|DAY|WEEK|MONTH|YEAR)\b/i', static function ($m) {
        return "(? * INTERVAL '1 " . strtolower($m[1]) . "')";
    }, $sql);
    $sql = preg_replace_callback('/INTERVAL\s+(\d+)\s+(SECOND|MINUTE|HOUR|DAY|WEEK|MONTH|YEAR)\b/i', static function ($m) {
        return "INTERVAL '" . $m[1] . ' ' . strtolower($m[2]) . "s'";
    }, $sql);

    if (preg_match('/^\s*INSERT\s+IGNORE\s+/i', $sql)) {
        $sql = preg_replace('/^(\s*)INSERT\s+IGNORE\s+/i', '$1INSERT ', $sql);
        return rtrim($sql, " ;\n\r\t") . ' ON CONFLICT DO NOTHING';
    }
    if (stripos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
        $conflicts = [
            'tournament_brackets' => '(tournament_id, round_no)',
            'platform_settings' => '(skey)',
        ];
        $table = '';
        if (preg_match('/^\s*INSERT\s+INTO\s+([a-z_]+)/i', $sql, $tableMatch)) $table = strtolower($tableMatch[1]);
        if (!isset($conflicts[$table])) throw new RuntimeException('Unsupported MySQL upsert for PostgreSQL table: ' . $table);
        $sql = preg_replace_callback('/ON DUPLICATE KEY UPDATE\s+(.+)$/is', static function ($m) use ($conflicts, $table) {
            $assignments = preg_split('/\s*,\s*(?![^()]*\))/', trim($m[1]));
            $updates = [];
            foreach ($assignments as $assignment) {
                if (preg_match('/^([a-z_]+)\s*=\s*VALUES\(\s*([a-z_]+)\s*\)$/i', trim($assignment), $set)) {
                    $updates[] = $set[1] . ' = EXCLUDED.' . $set[2];
                } else {
                    throw new RuntimeException('Unsupported MySQL upsert assignment in PostgreSQL mode.');
                }
            }
            return 'ON CONFLICT ' . $conflicts[$table] . ' DO UPDATE SET ' . implode(', ', $updates);
        }, $sql);
    }
    return $sql;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            [$dsn, $user, $pass] = database_dsn();
            $urlParts = DATABASE_URL !== '' ? parse_url(DATABASE_URL) : [];
            $useTransactionPooler = db_driver() === 'pgsql' && (int)($urlParts['port'] ?? 5432) === 6543;
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Supabase's transaction pooler requires client-side prepared statements.
                PDO::ATTR_EMULATE_PREPARES   => $useTransactionPooler,
            ]);
            if (db_driver() === 'pgsql') $pdo->exec("SET TIME ZONE 'UTC'");
            else $pdo->exec("SET time_zone = '+00:00'");
        } catch (Throwable $e) {
            if (PHP_SAPI !== 'cli' && !str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'install.php')) {
                http_response_code(500);
                echo '<div style="font-family:sans-serif;background:#0b0b10;color:#eee;padding:40px">'
                   . '<h2 style="color:#F5B70A">BABAYAGA E-GAMES — database not ready</h2>'
                   . '<p>Check the server-side database connection settings in the deployment environment.</p>'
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
    if (db_driver() === 'pgsql') $sql = postgres_sql($sql);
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
