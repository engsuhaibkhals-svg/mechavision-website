<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Escape output */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Current language: ku | ar | en (query > session > cookie > ku) */
function current_lang(): string
{
    $allowed = ['ku', 'ar', 'en'];
    if (isset($_GET['lang']) && in_array($_GET['lang'], $allowed, true)) {
        $_SESSION['lang'] = $_GET['lang'];
        setcookie('lang', $_GET['lang'], time() + 60 * 60 * 24 * 365, '/');
    }
    $lang = $_SESSION['lang'] ?? ($_COOKIE['lang'] ?? null);
    if ($lang === null) { // first visit: auto-detect from browser language
        $accept = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        $lang = str_starts_with($accept, 'ar') ? 'ar' : (str_starts_with($accept, 'en') ? 'en' : 'ku');
        $_SESSION['lang'] = $lang;
    }
    return in_array($lang, $allowed, true) ? $lang : 'ku';
}

function is_rtl(string $lang): bool
{
    return $lang === 'ku' || $lang === 'ar';
}

/** Load translation array for a language */
function load_lang(string $lang): array
{
    $file = __DIR__ . '/../lang/' . $lang . '.php';
    return is_file($file) ? require $file : require __DIR__ . '/../lang/en.php';
}

/** Pick a DB field in current language with English fallback: field($row,'title',$lang) */
function field($row, ?string $base = null, ?string $lang = null): string
{
    // field('hero_title')  -> custom field from Site Editor
    // field($row,'title',$lang) -> DB row field in language
    if (is_string($row)) return cf($row, $base);
    $lang = $lang ?? 'en';
    $v = $row[$base . '_' . $lang] ?? '';
    if (trim((string)$v) === '') $v = $row[$base . '_en'] ?? '';
    return (string)$v;
}
function custom_fields_all(): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        if (table_exists('custom_fields')) {
            try { foreach (db()->query('SELECT * FROM custom_fields ORDER BY group_name, sort_order, id') as $r) $all[$r['field_key']] = $r; } catch (Throwable $ex) {}
        }
    }
    return $all;
}
function cf(string $key, ?string $lang = null, string $default = ''): string
{
    $lang = $lang ?? ($GLOBALS['lang'] ?? 'ku');
    $all = custom_fields_all();
    if (isset($all[$key])) {
        $v = trim((string)($all[$key]['value_' . $lang] ?? ''));
        if ($v !== '') return $v;
        $v = trim((string)($all[$key]['value_en'] ?? ''));
        if ($v !== '') return $v;
        $v = trim((string)($all[$key]['value_ku'] ?? ''));
        if ($v !== '') return $v;
    }
    if ($default !== '') return $default;
    return (string)($GLOBALS['t'][$key] ?? '');
}
function cf_bool(string $key, bool $default = true): bool
{
    $v = cf($key, 'en', '');
    if ($v === '') return $default;
    return in_array(strtolower($v), ['1','true','yes','on'], true);
}
function cf_num(string $key, float $default = 0): float
{
    $v = cf($key, 'en', '');
    return is_numeric($v) ? (float)$v : $default;
}

/** All settings as key => value */
function settings(): array
{
    static $s = null;
    if ($s === null) {
        $s = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $r) {
            $s[$r['setting_key']] = $r['setting_value'];
        }
    }
    return $s;
}

function setting(string $key, string $default = ''): string
{
    $s = settings();
    return $s[$key] ?? $default;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        die('Invalid CSRF token. Go back and try again.');
    }
}

/* ---------- Flash messages ---------- */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Premium upgrade helpers ---------- */
function table_exists(string $table): bool
{
    static $cache = [];
    if (!isset($cache[$table])) {
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $st->execute([$table]);
            $cache[$table] = (int)$st->fetchColumn() > 0;
        } catch (Throwable $ex) { $cache[$table] = false; }
    }
    return $cache[$table];
}
function column_exists(string $table, string $col): bool
{
    static $cache = [];
    $k = $table . '.' . $col;
    if (!isset($cache[$k])) {
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $st->execute([$table, $col]);
            $cache[$k] = (int)$st->fetchColumn() > 0;
        } catch (Throwable $ex) { $cache[$k] = false; }
    }
    return $cache[$k];
}
function excerpt(string $text, int $len = 160): string
{
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
    if (function_exists('mb_strlen') && mb_strlen($text) > $len) return mb_substr($text, 0, $len) . '…';
    return strlen($text) > $len ? substr($text, 0, $len) . '…' : $text;
}
function slugify(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string)$s, '-') ?: 'post-' . date('YmdHis');
}
function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (basename($dir) === 'admin') $dir = dirname($dir);
    return ($https ? 'https' : 'http') . '://' . $host . ($dir === '/' ? '' : $dir);
}
function maintenance_guard(string $lang, array $t): void
{
    if (setting('maintenance_mode', '0') === '1' && empty($_SESSION['admin_id'])) {
        http_response_code(503);
        $dir = is_rtl($lang) ? 'rtl' : 'ltr';
        echo '<!DOCTYPE html><html lang="' . e($lang) . '" dir="' . $dir . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mechavision</title><link rel="stylesheet" href="assets/css/style.css"></head><body><section class="hero"><div class="wrap"><p class="kicker">◉ MECHAVISION</p><h1>' . e($t['maintenance_title'] ?? 'Maintenance') . '</h1><p class="sub">' . e($t['maintenance_text'] ?? '') . '</p><p><a class="btn btn-red" href="admin/login.php">' . e($t['admin'] ?? 'Admin') . '</a></p></div></section></body></html>';
        exit;
    }
}
function track_view(string $path, string $lang): void
{
    if (!table_exists('page_views') || !empty($_SESSION['admin_id'])) return;
    try {
        db()->prepare('INSERT INTO page_views (path, lang, referrer) VALUES (?,?,?)')
            ->execute([substr($path, 0, 190), $lang, substr($_SERVER['HTTP_REFERER'] ?? '', 0, 190)]);
    } catch (Throwable $ex) { /* analytics must never break the site */ }
}
function log_activity(string $action, string $details = ''): void
{
    if (!table_exists('activity_log')) return;
    try {
        db()->prepare('INSERT INTO activity_log (admin_id, admin_name, action, details) VALUES (?,?,?,?)')
            ->execute([$_SESSION['admin_id'] ?? null, $_SESSION['admin_name'] ?? '', substr($action,0,120), substr($details,0,500)]);
    } catch (Throwable $ex) {}
}
/** Validate + store an uploaded image. Returns relative path or '' ; sets $error on failure. */
function handle_image_upload(string $fieldName, string $existing = '', ?string &$error = null): string
{
    if (empty($_FILES[$fieldName]) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return $existing;
    $f = $_FILES[$fieldName];
    if ($f['error'] !== UPLOAD_ERR_OK) { $error = 'هەڵە لە ئاپلۆدکردنی وێنەکەدا.'; return $existing; }
    if ($f['size'] > 3 * 1024 * 1024) { $error = 'وێنەکە زۆر گەورەیە — زۆرترین 3MB.'; return $existing; }
    $mime = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : '';
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($map[$mime]) || @getimagesize($f['tmp_name']) === false) {
        $error = 'تەنها وێنە ڕێگەپێدراوە (JPG, PNG, WEBP, GIF).'; return $existing;
    }
    $dir = __DIR__ . '/../assets/uploads';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $map[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $error = 'نەتوانرا وێنەکە هەڵبگیرێت — دەسەڵاتی فۆڵدەری assets/uploads بپشکنە.'; return $existing; }
    if ($existing !== '' && str_starts_with($existing, 'assets/uploads/')) @unlink(__DIR__ . '/../' . $existing);
    return 'assets/uploads/' . $name;
}
function delete_uploaded_image(string $path): void
{
    if ($path !== '' && str_starts_with($path, 'assets/uploads/')) @unlink(__DIR__ . '/../' . $path);
}
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
function ip_block_guard(): void
{
    if (!table_exists('ip_blocklist')) return;
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM ip_blocklist WHERE ip=?'); $st->execute([client_ip()]);
        if ((int)$st->fetchColumn() > 0) { http_response_code(403); die('403 — Access denied.'); }
    } catch (Throwable $ex) {}
}
function redirect_guard(): void
{
    if (!table_exists('redirects') || PHP_SAPI === 'cli') return;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
    try {
        $st = db()->prepare('SELECT to_path, code FROM redirects WHERE from_path=? AND is_active=1 LIMIT 1');
        $st->execute([$path]); $r = $st->fetch();
        if ($r) { header('Location: ' . $r['to_path'], true, in_array((int)$r['code'], [301,302], true) ? (int)$r['code'] : 302); exit; }
    } catch (Throwable $ex) {}
}
function public_guard(string $lang, array $t, string $path): void
{
    ip_block_guard(); redirect_guard(); maintenance_guard($lang, $t); track_view($path, $lang);
}
function login_locked(string $scope, string $identity): bool
{
    if (!table_exists('login_attempts')) return false;
    try {
        $st = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE scope=? AND identity=? AND success=0 AND created_at > (NOW() - INTERVAL 15 MINUTE)");
        $st->execute([$scope, $identity]);
        return (int)$st->fetchColumn() >= 5;
    } catch (Throwable $ex) { return false; }
}
function record_login_attempt(string $scope, string $identity, bool $success): void
{
    if (!table_exists('login_attempts')) return;
    try { db()->prepare('INSERT INTO login_attempts (scope, identity, ip, success) VALUES (?,?,?,?)')->execute([$scope, substr($identity,0,160), client_ip(), $success ? 1 : 0]); } catch (Throwable $ex) {}
}
/* TOTP (RFC 6238) — pure PHP, no library */
function totp_secret(): string
{
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $s = '';
    for ($i = 0; $i < 16; $i++) $s .= $chars[random_int(0, 31)];
    return $s;
}
function base32_decode_str(string $s): string
{
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = 0; $val = 0; $out = '';
    foreach (str_split(strtoupper(rtrim($s, '='))) as $c) {
        $p = strpos($chars, $c); if ($p === false) continue;
        $val = ($val << 5) | $p; $bits += 5;
        if ($bits >= 8) { $out .= chr(($val >> ($bits - 8)) & 0xFF); $bits -= 8; }
    }
    return $out;
}
function totp_code(string $secret, ?int $time = null): string
{
    $counter = intdiv($time ?? time(), 30);
    $bin = pack('N*', 0) . pack('N*', $counter);
    $hash = hash_hmac('sha1', $bin, base32_decode_str($secret), true);
    $off = ord($hash[19]) & 0x0F;
    $code = ((ord($hash[$off]) & 0x7F) << 24) | (ord($hash[$off+1]) << 16) | (ord($hash[$off+2]) << 8) | ord($hash[$off+3]);
    return str_pad((string)($code % 1000000), 6, '0', STR_PAD_LEFT);
}
function totp_verify(string $secret, string $code): bool
{
    $code = preg_replace('/\D/', '', $code);
    foreach ([-30, 0, 30] as $d) if (hash_equals(totp_code($secret, time() + $d), $code)) return true;
    return false;
}
function fire_webhook(string $event, array $payload): void
{
    $url = setting('webhook_url', '');
    if ($url === '' || !table_exists('webhook_log')) return;
    $body = json_encode(['event' => $event, 'data' => $payload, 'at' => date('c')], JSON_UNESCAPED_UNICODE);
    $status = 0; $resp = '';
    try {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'timeout' => 4, 'ignore_errors' => true]]);
        $resp = (string)@file_get_contents($url, false, $ctx);
        foreach ($http_response_header ?? [] as $h) if (preg_match('#HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
    } catch (Throwable $ex) { $resp = $ex->getMessage(); }
    try { db()->prepare('INSERT INTO webhook_log (event, url, payload, status_code, response) VALUES (?,?,?,?,?)')->execute([$event, $url, $body, $status, substr($resp,0,500)]); } catch (Throwable $ex) {}
}
function progress_for_status(string $status): int
{
    return ['new'=>10,'reviewing'=>30,'accepted'=>50,'in_progress'=>75,'done'=>100,'rejected'=>0][$status] ?? 10;
}
