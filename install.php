<?php
/**
 * BABAYAGA E-GAMES installer.
 * Browser: http://localhost/babayaga-egames/install.php
 * CLI:     php install.php --demo
 * Delete or rename this file after installation.
 */
require_once __DIR__ . '/config/config.php';

$cli = PHP_SAPI === 'cli';
$done = false; $error = null; $log = [];

function install_run(bool $demo, array &$log): void
{
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');
    $log[] = 'Database `' . DB_NAME . '` ready.';
    $sql = file_get_contents(__DIR__ . '/database/schema.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $pdo->exec($stmt);
    $log[] = 'Schema created (' . count($pdo->query('SHOW TABLES')->fetchAll()) . ' tables).';

    require_once __DIR__ . '/includes/bootstrap.php';
    require_once __DIR__ . '/database/seed.php';
    seed_base();
    $log[] = 'Settings, admin & staff accounts, games and achievements seeded.';
    if ($demo) {
        seed_demo();
        $log[] = 'Demo players, tournaments, matches, payments (SIMULATED) and withdrawals seeded.';
    }
    file_put_contents(__DIR__ . '/config/installed.lock', date('c'));
    foreach (['uploads/evidence', 'uploads/avatars', 'uploads/games', 'uploads/kyc'] as $d) if (!is_dir(__DIR__ . '/' . $d)) @mkdir(__DIR__ . '/' . $d, 0775, true);
}

if ($cli) {
    try { install_run(in_array('--demo', $argv, true), $log); echo implode(PHP_EOL, $log), PHP_EOL, "Done.\n"; }
    catch (Throwable $e) { fwrite(STDERR, 'Install failed: ' . $e->getMessage() . PHP_EOL . $e->getTraceAsString() . PHP_EOL); exit(1); }
    exit;
}

if (file_exists(__DIR__ . '/config/installed.lock') && ($_POST['done_view'] ?? '') === '' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(403);
    exit('<body style="background:#07070b;color:#eee;font-family:sans-serif;padding:40px"><h2 style="color:#F5B70A">Installer locked</h2><p>BABAYAGA E-GAMES is already installed. To reinstall, delete <code>config/installed.lock</code> first. Delete install.php on live servers.</p></body>');
}
if (file_exists(__DIR__ . '/config/installed.lock') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') { http_response_code(403); exit('Installer locked.'); }
$exists = false;
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME, DB_USER, DB_PASS);
    $exists = (bool)$pdo->query("SHOW TABLES LIKE 'admin_users'")->fetch();
} catch (Throwable $e) {}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if ($exists && ($_POST['confirm'] ?? '') !== 'RESET') $error = 'Database already installed. Type RESET to wipe and reinstall.';
    else {
        try { set_time_limit(300); install_run(!empty($_POST['demo']), $log); $done = true; }
        catch (Throwable $e) { $error = $e->getMessage(); }
    }
}
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install — BABAYAGA E-GAMES</title>
<style>
body{margin:0;background:#07070b;color:#e9e9f2;font-family:system-ui,Segoe UI,Roboto,sans-serif;display:grid;place-items:center;min-height:100vh;padding:20px}
.box{max-width:620px;width:100%;background:#12121a;border:1px solid #2a2a38;border-radius:18px;padding:32px;box-shadow:0 0 60px #8b3dff22}
h1{font-family:Impact,sans-serif;letter-spacing:1px;color:#F5B70A;margin:0 0 4px}
.muted{color:#9a9ab0}code{background:#1c1c27;padding:2px 6px;border-radius:6px;color:#7fd3ff}
button{background:linear-gradient(90deg,#F5B70A,#ffda5c);border:0;color:#111;font-weight:800;padding:14px 22px;border-radius:12px;cursor:pointer;font-size:15px}
input[type=text]{background:#1c1c27;border:1px solid #333;color:#fff;padding:10px;border-radius:8px}
.err{background:#3a0f14;border:1px solid #a1263a;padding:12px;border-radius:10px}.ok{background:#0e2a1c;border:1px solid #1f8a52;padding:12px;border-radius:10px}
table{width:100%;border-collapse:collapse;margin:14px 0}td,th{padding:8px;border-bottom:1px solid #2a2a38;text-align:left;font-size:14px}
a{color:#1EA7FF}
</style></head><body><div class="box">
<img src="<?= $base ?>/assets/img/logo.png" alt="" style="width:220px;display:block;margin:-10px auto 6px">
<h1>Installer</h1>
<p class="muted">Database: <code><?= htmlspecialchars(DB_NAME) ?></code> on <code><?= htmlspecialchars(DB_HOST) ?></code> as <code><?= htmlspecialchars(DB_USER) ?></code> (edit <code>config/config.php</code>)</p>
<?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if ($done): ?>
  <div class="ok"><?= implode('<br>', array_map('htmlspecialchars', $log)) ?></div>
  <h3>Default admin & staff logins</h3>
  <table><tr><th>Role</th><th>Username</th><th>Password</th></tr>
  <tr><td>Super Admin</td><td><code>admin</code></td><td><code>Admin@12345</code></td></tr>
  <tr><td>Finance</td><td><code>finance</code></td><td><code>Finance@123</code></td></tr>
  <tr><td>Moderator</td><td><code>moderator</code></td><td><code>Moderator@123</code></td></tr>
  <tr><td>Support</td><td><code>support</code></td><td><code>Support@123</code></td></tr>
  <?php if (!empty($_POST['demo'])): ?><tr><td>Demo player</td><td><code>NapoleonGamer</code></td><td><code>Player@123</code></td></tr><?php endif; ?>
  </table>
  <p><a href="<?= $base ?>/admin/login.php">→ Admin panel</a> &nbsp; · &nbsp; <a href="<?= $base ?>/">→ Player site</a></p>
  <p class="err">Security: delete <code>install.php</code> and change every default password now.</p>
<?php else: ?>
  <form method="post">
    <p><label><input type="checkbox" name="demo" value="1" checked> Load realistic demo data (players, tournaments, matches, simulated payments)</label></p>
    <?php if ($exists): ?><p class="err">An installation already exists. Type <b>RESET</b> to wipe all data and reinstall: <input type="text" name="confirm"></p><?php endif; ?>
    <button type="submit">Install BABAYAGA E-GAMES</button>
  </form>
<?php endif; ?>
</div></body></html>
