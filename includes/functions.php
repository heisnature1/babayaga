<?php
/** General helpers: escaping, URLs, money, settings, CSRF, auth, rate limits, notifications, audit. */

function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string
{
    if (str_starts_with($path, 'storage://')) {
        [$bucket, $object] = array_pad(explode('/', substr($path, 10), 2), 2, '');
        $encoded = implode('/', array_map('rawurlencode', explode('/', $object)));
        if ($bucket === 'kyc') return '#';
        if (SUPABASE_URL !== '' && in_array($bucket, ['avatars', 'evidence', 'games'], true)) {
            return SUPABASE_URL . '/storage/v1/object/public/' . rawurlencode($bucket) . '/' . $encoded;
        }
        return '#';
    }
    return BASE_URL . '/' . ltrim($path, '/');
}
function asset(string $path): string { return url('assets/' . ltrim($path, '/')); }
function redirect(string $path): never { header('Location: ' . (preg_match('#^(https?://|/)#', $path) ? $path : url($path))); exit; }
function money($n): string { return APP_CURRENCY . number_format((float)$n, 2); }
function money0($n): string { $n = (float)$n; return APP_CURRENCY . (fmod($n, 1.0) == 0.0 ? number_format($n) : number_format($n, 2)); }
function now(): string { return date('Y-m-d H:i:s'); }
function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function input(string $k, $default = '') { return isset($_POST[$k]) ? (is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k]) : $default; }
function qs(string $k, $default = '') { return isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $default; }
function rand_code(int $len = 10, string $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'): string
{
    $s = ''; $max = strlen($chars) - 1;
    for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, $max)];
    return $s;
}
function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function fmt_date(?string $d, string $f = 'D, M j · g:i A'): string { return $d ? date($f, strtotime($d)) : '—'; }
function time_ago(?string $d): string
{
    if (!$d) return '—';
    $s = time() - strtotime($d);
    if ($s < 0) { $s = -$s; $suffix = ' from now'; } else $suffix = ' ago';
    foreach ([['year', 31536000], ['month', 2592000], ['day', 86400], ['hour', 3600], ['min', 60]] as [$n, $v]) {
        if ($s >= $v) { $c = intdiv($s, $v); return $c . ' ' . $n . ($c > 1 ? 's' : '') . $suffix; }
    }
    return 'just now';
}
function label(string $s): string { return ucwords(str_replace('_', ' ', $s)); }

// ------------------------------------------------------------------ settings
function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach (rows('SELECT skey, svalue FROM platform_settings') as $r) $cache[$r['skey']] = $r['svalue']; }
        catch (Throwable $e) { $cache = []; }
    }
    if ($key === '__flush') { $cache = null; return null; }
    return $cache[$key] ?? $default;
}
function set_setting(string $key, $value, ?int $adminId = null): void
{
    q('INSERT INTO platform_settings (skey, svalue, updated_by) VALUES (?,?,?)
       ON DUPLICATE KEY UPDATE svalue = VALUES(svalue), updated_by = VALUES(updated_by)', [$key, (string)$value, $adminId]);
    setting('__flush');
}
function real_money_enabled(): bool { return setting('real_money_enabled', '0') === '1' && compliance_missing() === []; }
function compliance_missing(): array
{
    $m = [];
    if (trim((string)setting('regulator_name', '')) === '')           $m[] = 'Regulator / authority name';
    if (trim((string)setting('license_reference', '')) === '')        $m[] = 'Licence or regulatory determination reference';
    if (trim((string)setting('license_approved_on', '')) === '')      $m[] = 'Approval date';
    if (trim((string)setting('payment_provider_approval', '')) === '') $m[] = 'Payment-provider approval reference';
    if (HUBTEL_CLIENT_ID === '' || HUBTEL_CLIENT_SECRET === '' || HUBTEL_RECEIVE_URL === '') $m[] = 'Live payment credentials in config/config.php';
    if (setting('kyc_required_for_withdrawal', '1') !== '1')            $m[] = 'KYC for withdrawals must be enabled';
    if ((int)setting('min_age', '18') < 18)                             $m[] = 'Minimum age must be 18+';
    return $m;
}

// ------------------------------------------------------------------ flash
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        $icon = ['success' => 'check-circle', 'danger' => 'x-octagon', 'warning' => 'exclamation-triangle', 'info' => 'info-circle'][$t] ?? 'info-circle';
        $out .= '<div class="bb-alert bb-alert-' . e($t) . '"><i class="bi bi-' . $icon . '"></i><span>' . $m . '</span><button class="bb-alert-x" type="button">&times;</button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

// ------------------------------------------------------------------ CSRF
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'json') || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) json_out(['ok' => false, 'error' => 'Session expired. Refresh the page.'], 419);
        exit('Security token expired. Go back, refresh the page and try again.');
    }
}

// ------------------------------------------------------------------ rate limiting
function rate_limited(string $key, int $max, int $windowSec): bool
{
    q('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)');
    $n = (int)val('SELECT COUNT(*) FROM rate_limits WHERE rkey = ? AND created_at > (NOW() - INTERVAL ? SECOND)', [$key, $windowSec]);
    if ($n >= $max) return true;
    q('INSERT INTO rate_limits (rkey) VALUES (?)', [$key]);
    return false;
}

// ------------------------------------------------------------------ player auth
function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = row('SELECT u.*, p.gamer_id, p.avatar, p.level, p.xp FROM users u JOIN gamer_profiles p ON p.user_id = u.id WHERE u.id = ?', [$_SESSION['uid']]);
            if ($u && $u['status'] !== 'active') { unset($_SESSION['uid']); $u = null; }
            if ($u && (strtotime($u['last_seen_at'] ?? '2000-01-01') < time() - 60)) q('UPDATE users SET last_seen_at = NOW(), last_ip = ? WHERE id = ?', [client_ip(), $u['id']]);
        }
    }
    return $u;
}
function uid(): int { return (int)(current_user()['id'] ?? 0); }
function require_login(bool $verified = true): array
{
    $u = current_user();
    if (!$u) { $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? ''; redirect('login.php'); }
    if ($verified && !$u['phone_verified_at']) redirect('verify-otp.php');
    return $u;
}
function login_user(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    q('UPDATE users SET last_login_at = NOW(), last_ip = ? WHERE id = ?', [client_ip(), $id]);
}

// ------------------------------------------------------------------ admin auth & roles
const ADMIN_PERMS = [
    'super_admin' => ['*'],
    'finance'     => ['dashboard', 'players.view', 'payments', 'wallets', 'withdrawals', 'prizes', 'finance', 'audit'],
    'moderator'   => ['dashboard', 'players.view', 'players.manage', 'tournaments', 'matches', 'disputes', 'leaderboard', 'games', 'support'],
    'support'     => ['dashboard', 'players.view', 'support', 'disputes.view', 'promotions'],
];
function current_admin(): ?array
{
    static $a = false;
    if ($a === false) {
        $a = !empty($_SESSION['admin_id']) ? row('SELECT * FROM admin_users WHERE id = ? AND is_active = 1', [$_SESSION['admin_id']]) : null;
    }
    return $a;
}
function admin_can(string $perm): bool
{
    $a = current_admin(); if (!$a) return false;
    $p = ADMIN_PERMS[$a['role']] ?? [];
    if (in_array('*', $p, true) || in_array($perm, $p, true)) return true;
    // "x.view" granted by "x"
    $base = explode('.', $perm)[0];
    return in_array($base, $p, true);
}
function require_admin(?string $perm = null): array
{
    $a = current_admin();
    if (!$a) redirect('admin/login.php');
    if ($perm && !admin_can($perm)) {
        http_response_code(403);
        $GLOBALS['__forbidden'] = true;
        require ROOT_PATH . '/admin/_forbidden.php';
        exit;
    }
    return $a;
}
/** Sensitive operation: admin re-enters password (step-up auth) within the last 10 minutes. */
function admin_sudo_ok(): bool { return !empty($_SESSION['admin_sudo']) && $_SESSION['admin_sudo'] > time() - 600; }
function admin_sudo_verify(string $password, string $otp = ''): bool
{
    $a = current_admin();
    $ok = $a && password_verify($password, $a['password_hash']) && (empty($a['totp_secret']) || totp_verify($a['totp_secret'], $otp));
    if ($ok) { $_SESSION['admin_sudo'] = time(); return true; }
    audit('sudo_failed', 'admin_users', (int)($a['id'] ?? 0));
    return false;
}
/** Call at top of POST handler for sensitive actions. Returns true if allowed. */
function require_sudo(): bool
{
    if (admin_sudo_ok()) return true;
    $pw = (string)($_POST['sudo_password'] ?? '');
    if ($pw !== '' && admin_sudo_verify($pw, (string)($_POST['sudo_otp'] ?? ''))) return true;
    flash('warning', 'Sensitive operation: confirm your admin password' . (!empty(current_admin()['totp_secret']) ? ' and authenticator code' : '') . ' to continue.');
    return false;
}

// ------------------------------------------------------------------ audit & notifications
function audit(string $action, ?string $entity = null, ?int $entityId = null, $details = null): void
{
    $actorType = 'system'; $actorId = null;
    if (!empty($_SESSION['admin_id']) && str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/')) { $actorType = 'admin'; $actorId = (int)$_SESSION['admin_id']; }
    elseif (!empty($_SESSION['uid'])) { $actorType = 'user'; $actorId = (int)$_SESSION['uid']; }
    q('INSERT INTO audit_logs (actor_type, actor_id, action, entity, entity_id, details, ip) VALUES (?,?,?,?,?,?,?)',
      [$actorType, $actorId, $action, $entity, $entityId, is_array($details) ? json_encode($details) : $details, PHP_SAPI === 'cli' ? 'cli' : client_ip()]);
}
function notify(int $userId, string $type, string $title, string $body, ?string $link = null, string $channels = 'app'): void
{
    q('INSERT INTO notifications (user_id, type, title, body, link, channels) VALUES (?,?,?,?,?,?)', [$userId, $type, $title, $body, $link, $channels]);
    // SMS / email dispatch: hand off to a gateway when configured. Stored in-app regardless.
    if (str_contains($channels, 'sms') && SMS_API_URL !== '') send_sms_stub($userId, $title . ': ' . $body);
}
function send_sms_stub(int $userId, string $text): void
{
    // Integrate your SMS gateway here (e.g. Hubtel SMS, mNotify, Arkesel). Intentionally a no-op until configured.
    error_log("[SMS to user $userId] $text");
}

// ------------------------------------------------------------------ gamer helpers
function avatar_url(?array $u): string
{
    if (!empty($u['avatar'])) return url($u['avatar']);
    $name = $u['username'] ?? '?';
    return url('api/avatar.php?n=' . urlencode($name));
}
function add_xp(int $userId, int $xp): void
{
    q('UPDATE gamer_profiles SET xp = xp + ?, level = FLOOR((xp + ?) / 1000) + 1 WHERE user_id = ?', [$xp, $xp, $userId]);
}
function grant_achievement(int $userId, string $code): void
{
    $a = row('SELECT * FROM achievements WHERE code = ?', [$code]);
    if (!$a) return;
    $st = q('INSERT IGNORE INTO user_achievements (user_id, achievement_id) VALUES (?,?)', [$userId, $a['id']]);
    if ($st->rowCount() > 0) {
        add_xp($userId, (int)$a['xp_reward']);
        notify($userId, 'achievement', 'Achievement unlocked: ' . $a['name'], $a['description'], 'profile.php');
    }
}
function online_count(): int
{
    return (int)val('SELECT COUNT(*) FROM users WHERE last_seen_at > (NOW() - INTERVAL 10 MINUTE)');
}
function unread_count(int $uid): int { return (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]); }

function game_art(array $g, string $cls = ''): string
{
    if (!empty($g['artwork'])) return '<div class="game-art ' . $cls . '" style="background-image:url(\'' . e(url($g['artwork'])) . '\')"></div>';
    return '<div class="game-art game-art-gen ' . $cls . '" style="--ga:' . e($g['color_a']) . ';--gb:' . e($g['color_b']) . '">'
         . '<i class="bi bi-' . e($g['icon']) . '"></i><span>' . e($g['short_name']) . '</span></div>';
}
function status_badge(string $s): string
{
    $map = ['open' => 'green', 'live' => 'red', 'completed' => 'blue', 'closed' => 'gray', 'cancelled' => 'gray', 'draft' => 'gray',
        'pending_approval' => 'gold', 'pending' => 'gold', 'success' => 'green', 'failed' => 'red', 'reversed' => 'gray',
        'confirmed' => 'green', 'pending_payment' => 'gold', 'refunded' => 'gray', 'approved' => 'blue', 'rejected' => 'red',
        'paid' => 'green', 'withheld' => 'red', 'scheduled' => 'blue', 'awaiting_confirmation' => 'gold', 'awaiting_verification' => 'purple',
        'disputed' => 'red', 'walkover' => 'gray', 'active' => 'green', 'suspended' => 'gold', 'banned' => 'red', 'verified' => 'green',
        'none' => 'gray', 'resolved' => 'green', 'under_review' => 'purple', 'answered' => 'blue', 'eliminated' => 'gray', 'winner' => 'gold'];
    return '<span class="badge-st st-' . ($map[$s] ?? 'gray') . '">' . e(label($s)) . '</span>';
}
const FORMAT_LABELS = [
    'single_elimination' => 'Single Elimination', 'double_elimination' => 'Double Elimination',
    'round_robin' => 'Round Robin', 'swiss' => 'Swiss System', 'league' => 'League',
];
const MODE_LABELS = ['1v1' => '1 vs 1', '2v2' => '2 vs 2', 'team' => 'Team vs Team'];
const PAY_METHODS = ['mtn_momo' => 'MTN Mobile Money', 'telecel_cash' => 'Telecel Cash', 'at_money' => 'AT Money', 'card' => 'Bank Card', 'wallet' => 'BABAYAGA Wallet'];

/** Prize maths for a tournament at a given participant count. */
function prize_breakdown(array $t, ?int $participants = null): array
{
    $n = $participants ?? (int)$t['max_participants'];
    $gross = round($n * (float)$t['entry_fee'], 2);
    $pool = round($gross * (float)$t['prize_pct'] / 100, 2) + (float)$t['sponsor_prize'];
    $platform = round($gross * (float)$t['platform_pct'] / 100, 2);
    $reserve = round($gross - round($gross * (float)$t['prize_pct'] / 100, 2) - $platform, 2);
    $splits = array_values(array_filter(array_map('floatval', explode(',', $t['prize_split'])), fn($x) => $x > 0));
    $places = []; $allocated = 0.0;
    foreach ($splits as $i => $pct) {
        $amt = ($i === count($splits) - 1) ? round($pool - $allocated, 2) : round($pool * $pct / 100, 2);
        $allocated += $amt; $places[$i + 1] = $amt;
    }
    return ['participants' => $n, 'gross' => $gross, 'pool' => $pool, 'platform' => $platform, 'reserve' => $reserve, 'places' => $places, 'splits' => $splits];
}
function confirmed_count(int $tid): int { return (int)val("SELECT COUNT(*) FROM tournament_registrations WHERE tournament_id = ? AND status = 'confirmed'", [$tid]); }
function ordinal(int $n): string { $s = ['th', 'st', 'nd', 'rd']; $v = $n % 100; return $n . ($s[($v - 20) % 10] ?? $s[$v] ?? $s[0]); }

/** Send an object to Supabase Storage using a server-only service key. */
function supabase_storage_request(string $method, string $bucket, string $object, ?string $body = null, ?string $contentType = null): array
{
    if (SUPABASE_URL === '' || SUPABASE_SERVICE_ROLE_KEY === '') {
        throw new RuntimeException('Persistent upload storage is not configured.');
    }
    $encoded = implode('/', array_map('rawurlencode', explode('/', ltrim($object, '/'))));
    $endpoint = SUPABASE_URL . '/storage/v1/object/' . rawurlencode($bucket) . '/' . $encoded;
    $headers = ['Authorization: Bearer ' . SUPABASE_SERVICE_ROLE_KEY, 'apikey: ' . SUPABASE_SERVICE_ROLE_KEY];
    if ($contentType !== null) $headers[] = 'Content-Type: ' . $contentType;
    if ($method === 'POST' || $method === 'PUT') $headers[] = 'x-upsert: false';
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 45]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false) throw new RuntimeException('Storage request failed: ' . $error);
    return [$status, (string)$response];
}

function supabase_storage_download(string $bucket, string $object): string
{
    [$status, $body] = supabase_storage_request('GET', $bucket, $object);
    if ($status !== 200) throw new RuntimeException('Stored file could not be retrieved.');
    return $body;
}

/** Safe upload: validate the actual MIME, then store durably in Supabase Storage in production. */
function save_upload(array $file, string $folder, array $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], int $maxMb = 5): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
    if (($file['size'] ?? 0) > $maxMb * 1024 * 1024) throw new RuntimeException("File too large (max {$maxMb}MB).");
    if (!in_array($folder, ['avatars', 'evidence', 'games', 'kyc'], true)) throw new RuntimeException('Upload destination is not allowed.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) throw new RuntimeException('File type not allowed.');
    $name = date('Ymd') . '_' . bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
    if (db_driver() === 'pgsql') {
        $body = file_get_contents($file['tmp_name']);
        if ($body === false) throw new RuntimeException('Could not read uploaded file.');
        [$status] = supabase_storage_request('POST', $folder, $name, $body, $mime);
        if (!in_array($status, [200, 201], true)) throw new RuntimeException('Could not store file in Supabase Storage (HTTP ' . $status . ').');
        return 'storage://' . $folder . '/' . $name;
    }
    $dir = ROOT_PATH . '/uploads/' . $folder;
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not store file.');
    return 'uploads/' . $folder . '/' . $name;
}

/** Default rule text per game (used when creating tournaments). */
function default_rules(string $game): string
{
    $common = "1. Players must use the in-game ID registered on their BABAYAGA profile.\n2. Join the match lobby within 10 minutes of the scheduled time or forfeit.\n3. Both players submit the final score with a clear screenshot or video of the final result screen.\n4. Mismatched results go to dispute review; admins decide using submitted evidence.\n5. Disconnections: the match is replayed for the remaining time unless the score difference is 3+ goals/rounds.\n6. Any cheating, account sharing, multiple accounts or result manipulation leads to disqualification and forfeiture of prizes.\n7. Prizes are credited only after results are verified and any disputes are resolved.";
    $extra = [
        'ea-sports-fc' => "\n8. Online friendlies, 6-minute halves, Legendary difficulty, no custom tactics restrictions.",
        'efootball' => "\n8. Friend match, 10-minute match time, extra time & penalties ON for knockout games.",
        'chess' => "\n8. 5+3 blitz on the agreed platform. Draws count as 1 point in league formats.",
    ];
    return $common . ($extra[$game] ?? '');
}

// ------------------------------------------------------------------ OTP & phone
function normalize_phone(string $p): ?string
{
    $p = preg_replace('/[\s\-()]/', '', $p);
    if (preg_match('/^\+?233(\d{9})$/', $p, $m)) $p = '0' . $m[1];
    return preg_match('/^0[235]\d{8}$/', $p) ? $p : null;
}
/** Creates a 6-digit OTP. Returns the code (shown on screen only in demo mode, when no SMS gateway is set). */
function otp_issue(int $userId, string $purpose = 'phone_verify'): ?string
{
    if (rate_limited("otp:$userId", 4, 600)) return null;
    $code = (string)random_int(100000, 999999);
    q('UPDATE otp_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [$userId, $purpose]);
    q('INSERT INTO otp_codes (user_id, purpose, code_hash, expires_at) VALUES (?,?,?,NOW() + INTERVAL 10 MINUTE)', [$userId, $purpose, password_hash($code, PASSWORD_DEFAULT)]);
    $phone = val('SELECT phone FROM users WHERE id = ?', [$userId]);
    send_sms_stub($userId, "Your BABAYAGA E-GAMES code is $code. It expires in 10 minutes. Never share it.");
    if (SMS_API_URL === '') $_SESSION['demo_otp'] = $code; // demo: show on screen
    return $code;
}
function otp_verify(int $userId, string $code, string $purpose = 'phone_verify'): bool
{
    $o = row('SELECT * FROM otp_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$userId, $purpose]);
    if (!$o || $o['attempts'] >= 5) return false;
    if (!password_verify($code, $o['code_hash'])) { q('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [$o['id']]); return false; }
    q('UPDATE otp_codes SET used_at = NOW() WHERE id = ?', [$o['id']]);
    unset($_SESSION['demo_otp']);
    return true;
}
function password_problem(string $pw): ?string
{
    if (strlen($pw) < 8) return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Password must contain letters and numbers.';
    return null;
}

// ------------------------------------------------------------------ TOTP 2FA (RFC 6238, works with Google Authenticator / Authy)
function base32_decode_str(string $b32): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $b32 = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));
    $bits = ''; foreach (str_split($b32) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    $out = ''; foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}
function totp_new_secret(): string { return rand_code(32, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'); }
function totp_code(string $secret, ?int $slice = null): string
{
    $slice ??= intdiv(time(), 30);
    $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $slice), base32_decode_str($secret), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
function totp_verify(string $secret, string $code): bool
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) return false;
    $now = intdiv(time(), 30);
    for ($i = -1; $i <= 1; $i++) if (hash_equals(totp_code($secret, $now + $i), $code)) return true;
    return false;
}
