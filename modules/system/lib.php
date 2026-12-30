<?php
/**
 * Mechavision — System module library. *
 * Platform layer: roles/permissions, feature flags, DB translations, * media/file registries, scheduler + queue, webhooks, API v2 keys +
 * rate limiting, extended audit, backup registry, health checks and
 * the notifications centre. *
 * Design rules:
 *  - Pure helpers first (no DB, unit-tested in tests.php). *  - DB helpers use prepared statements only and degrade gracefully
 *    when mv_sys_* tables (or core tables) do not exist yet. *  - Secrets are never stored in plaintext: API keys and webhook
 *    secrets are stored as SHA-256 hashes and shown exactly once. *  - File listing is confined to assets/ and assets/uploads/. */
declare(strict_types=1);
if (!function_exists('e')) {
    $sysFunctions = __DIR__ . '/../../includes/functions.php';
    if (is_file($sysFunctions)) {
        require_once $sysFunctions;
    }
}
if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('current_lang')) {
    function current_lang(): string { return 'ku'; }
}
if (!function_exists('is_rtl')) {
    function is_rtl(string $lang): bool { return $lang === 'ku' || $lang === 'ar'; }
}
/* ------------------------------------------------------------------ */
/* Constants                                                           */
/* ------------------------------------------------------------------ */
/** All module tables, in dependency order. */
function sys_tables(): array
{
    return [
        'mv_sys_roles', 'mv_sys_permissions', 'mv_sys_role_permissions', 'mv_sys_admin_roles', 'mv_sys_flags', 'mv_sys_translations',
        'mv_sys_media', 'mv_sys_files', 'mv_sys_schedules', 'mv_sys_job_runs', 'mv_sys_jobs', 'mv_sys_webhooks',
        'mv_sys_webhook_deliveries', 'mv_sys_api_keys', 'mv_sys_api_rate', 'mv_sys_api_log', 'mv_sys_audit', 'mv_sys_backups',
        'mv_sys_health_runs', 'mv_sys_notifications',
    ];
}
/** Permission catalogue seeded by schema.sql (group => keys). */
function sys_permission_catalogue(): array
{
    return [
        'system' => ['system.view', 'system.manage', 'system.health', 'system.audit', 'system.backup'],
        'roles' => ['roles.view', 'roles.manage', 'permissions.manage'], 'flags' => ['flags.view', 'flags.manage'],
        'translations' => ['translations.view', 'translations.manage'], 'media' => ['media.view', 'media.manage', 'files.view', 'files.manage'],
        'jobs' => ['jobs.view', 'jobs.manage', 'jobs.run', 'schedules.manage'], 'webhooks' => ['webhooks.view', 'webhooks.manage', 'webhooks.test'],
        'api' => ['api.view', 'api.manage', 'api.keys'], 'notifications' => ['notifications.view', 'notifications.manage'],
    ];
}
/** Demo queue handlers the worker knows how to run. */
function sys_job_handlers(): array
{
    return ['noop', 'notify', 'health_snapshot', 'cleanup_rate', 'translation_coverage', 'webhook_ping', 'fail_demo'];
}
/** Webhook event names offered in the admin UI. */
function sys_webhook_events(): array
{
    return [
        'system.health_changed', 'system.backup_created', 'flag.changed', 'job.failed', 'job.done', 'api.key_created', 'api.key_revoked',
        'role.changed', 'translation.changed', 'media.registered', 'test.ping',
    ];
}
/** API scopes a key may hold. */
function sys_api_scopes(): array
{
    return ['projects.read', 'services.read', 'stats.read', 'flags.read', 'translations.read', 'health.read'];
}
function sys_langs(): array { return ['ku', 'ar', 'en']; }
function sys_lang_all(): array
{
    static $all = null;
    if ($all === null) {
        $all = require __DIR__ . '/lang.php';
    }
    return $all;
}
/** Translate a module key, falling back ku -> en -> key itself. */
function sys_t(string $key, ?string $lang = null): string
{
    $lang = in_array($lang, sys_langs(), true) ? $lang : current_lang();
    $all = sys_lang_all();
    foreach ([$lang, 'ku', 'en'] as $try) {
        if (!empty($all[$try][$key])) {
            return (string)$all[$try][$key];
        }
    }
    return $key;
}
/* ------------------------------------------------------------------ */
/* Pure validation / formatting helpers                                */
/* ------------------------------------------------------------------ */
/** Machine keys: flags, roles, permissions, translations. */
function sys_valid_key(string $key): bool
{
    return (bool)preg_match('/^[a-z][a-z0-9._-]{1,79}$/', $key);
}
function sys_valid_permission(string $perm): bool
{
    if ($perm === '*') {
        return true;
    }
    return (bool)preg_match('/^[a-z][a-z0-9_-]*(\.([a-z][a-z0-9_-]*|\*))+$/', $perm);
}
function sys_valid_slug(string $slug): bool
{
    return (bool)preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug);
}
function sys_valid_url(string $url): bool
{
    if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    $host = (string)parse_url($url, PHP_URL_HOST);
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return false;
    }
    // Block obvious SSRF targets for webhooks (loopback / link-local).
    $lower = strtolower($host);
    if (in_array($lower, ['localhost'], true) || str_starts_with($lower, '127.') || $lower === '::1' || str_starts_with($lower, '169.254.')) {
        return false;
    }
    return true;
}
function sys_clamp_int($value, int $min, int $max, int $default): int
{
    if (!is_numeric($value)) {
        return $default;
    }
    return max($min, min($max, (int)$value));
}
function sys_format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $value = $bytes / 1024;
    foreach ($units as $unit) {
        if ($value < 1024 || $unit === 'TB') {
            return number_format($value, $value >= 100 ? 0 : 1) . ' ' . $unit;
        }
        $value /= 1024;
    }
    return $bytes . ' B';
}
function sys_format_ms(float $ms): string
{
    return $ms < 1000 ? number_format($ms, 1) . ' ms' : number_format($ms / 1000, 2) . ' s';
}
/** Mask a secret for display: first 4 + last 2 chars only. */
function sys_mask_secret(string $secret): string
{
    $len = strlen($secret);
    if ($len <= 6) {
        return str_repeat('•', max(4, $len));
    }
    return substr($secret, 0, 4) . str_repeat('•', 8) . substr($secret, -2);
}
function sys_json_decode_safe(?string $json, $default = []): array
{
    if ($json === null || trim($json) === '') {
        return is_array($default) ? $default : [];
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : (is_array($default) ? $default : []);
}
function sys_json_valid(?string $json): bool
{
    if ($json === null || trim($json) === '') {
        return true; // empty payload is allowed
    }
    json_decode($json, true);
    return json_last_error() === JSON_ERROR_NONE;
}
/** Normalise a comma/space separated list into unique trimmed values. */
function sys_parse_list(string $raw, int $maxItems = 50): array
{
    $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
    $out = [];
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part !== '' && !in_array($part, $out, true)) {
            $out[] = $part;
        }
        if (count($out) >= $maxItems) {
            break;
        }
    }
    return $out;
}
function sys_pagination(int $total, int $page, int $perPage): array
{
    $perPage = max(1, min(200, $perPage));
    $pages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($pages, $page));
    return [
        'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages, 'offset' => ($page - 1) * $perPage,
        'has_prev' => $page > 1, 'has_next' => $page < $pages,
    ];
}
/** Relative "x minutes ago" label without external dependencies. */
function sys_time_ago(?string $datetime, ?int $now = null): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $diff = ($now ?? time()) - $ts;
    if ($diff < 0) {
        return date('Y-m-d H:i', $ts);
    }
    if ($diff < 60) {
        return $diff . 's';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . 'm';
    }
    if ($diff < 86400) {
        return intdiv($diff, 3600) . 'h';
    }
    if ($diff < 86400 * 30) {
        return intdiv($diff, 86400) . 'd';
    }
    return date('Y-m-d', $ts);
}
/* ------------------------------------------------------------------ */
/* Permissions (pure)                                                  */
/* ------------------------------------------------------------------ */
/**
 * Does a granted-permission set allow $permission?
 * Supports exact matches, "*" and prefix wildcards like "system.*"
 * or "*.view" is NOT supported (prefix wildcards only, by design). */
function sys_permission_granted(array $granted, string $permission): bool
{
    if (!sys_valid_permission($permission)) {
        return false;
    }
    foreach ($granted as $grant) {
        $grant = trim((string)$grant);
        if ($grant === '*' || $grant === $permission) {
            return true;
        }
        if (str_ends_with($grant, '.*')) {
            $prefix = substr($grant, 0, -2);
            if (str_starts_with($permission, $prefix . '.')) {
                return true;
            }
        }
    }
    return false;
}
/** Effective permissions for a role slug from a slug => perms map. */
function sys_effective_permissions(array $rolePerms, array $roleSlugs): array
{
    if (in_array('owner', $roleSlugs, true)) {
        return ['*'];
    }
    $out = [];
    foreach ($roleSlugs as $slug) {
        foreach ($rolePerms[$slug] ?? [] as $perm) {
            if (!in_array($perm, $out, true)) {
                $out[] = $perm;
            }
        }
    }
    sort($out);
    return $out;
}
/* ------------------------------------------------------------------ */
/* Feature flags (pure)                                                */
/* ------------------------------------------------------------------ */
/**
 * Deterministic rollout bucket 0-99 for a subject, so the same user
 * consistently sees the same flag state. */
function sys_flag_bucket(string $flagKey, string $subject): int
{
    return (int)(crc32($flagKey . ':' . $subject) % 100 + 100) % 100;
}
/**
 * Evaluate a flag row against a context. * $flag: is_enabled, rollout_percent, environment, starts_at, ends_at, *        allow_roles (array), deny_roles (array)
 * $ctx:  subject (string), role (string), environment (string), now (int)
 */
function sys_flag_eval(array $flag, array $ctx = []): bool
{
    if (empty($flag['is_enabled'])) {
        return false;
    }
    $now = (int)($ctx['now'] ?? time());
    if (!empty($flag['starts_at']) && strtotime((string)$flag['starts_at']) > $now) {
        return false;
    }
    if (!empty($flag['ends_at']) && strtotime((string)$flag['ends_at']) < $now) {
        return false;
    }
    $flagEnv = trim((string)($flag['environment'] ?? 'all'));
    $ctxEnv = trim((string)($ctx['environment'] ?? 'production'));
    if ($flagEnv !== '' && $flagEnv !== 'all' && $flagEnv !== $ctxEnv) {
        return false;
    }
    $role = trim((string)($ctx['role'] ?? ''));
    $deny = $flag['deny_roles'] ?? [];
    if (is_string($deny)) {
        $deny = sys_parse_list($deny);
    }
    if ($role !== '' && in_array($role, $deny, true)) {
        return false;
    }
    $allow = $flag['allow_roles'] ?? [];
    if (is_string($allow)) {
        $allow = sys_parse_list($allow);
    }
    if ($allow !== [] && !in_array($role, $allow, true)) {
        return false;
    }
    $rollout = sys_clamp_int($flag['rollout_percent'] ?? 100, 0, 100, 100);
    if ($rollout >= 100) {
        return true;
    }
    if ($rollout <= 0) {
        return false;
    }
    $subject = (string)($ctx['subject'] ?? 'anonymous');
    return sys_flag_bucket((string)($flag['flag_key'] ?? ''), $subject) < $rollout;
}
/* ------------------------------------------------------------------ */
/* Rate limiting (pure window decision)                                */
/* ------------------------------------------------------------------ */
/**
 * Fixed-window decision. $hits are unix timestamps inside the window. * Returns [allowed, remaining, reset_at, retry_after]. */
function sys_rate_decide(array $hits, int $limit, int $windowSeconds, int $now): array
{
    $limit = max(1, $limit);
    $windowSeconds = max(1, $windowSeconds);
    $windowStart = $now - ($now % $windowSeconds);
    $resetAt = $windowStart + $windowSeconds;
    $inWindow = 0;
    foreach ($hits as $hit) {
        if ((int)$hit >= $windowStart && (int)$hit < $resetAt) {
            $inWindow++;
        }
    }
    $allowed = $inWindow < $limit;
    return [
        'allowed' => $allowed, 'limit' => $limit, 'used' => $inWindow, 'remaining' => max(0, $limit - $inWindow - ($allowed ? 1 : 0)), 'reset_at' => $resetAt,
        'retry_after' => $allowed ? 0 : max(1, $resetAt - $now), 'window_start' => $windowStart,
    ];
}
/* ------------------------------------------------------------------ */
/* Cron (pure, 5-field)                                                */
/* ------------------------------------------------------------------ */
function sys_cron_field_values(string $field, int $min, int $max): ?array
{
    $values = [];
    foreach (explode(',', $field) as $part) {
        $part = trim($part);
        if ($part === '') {
            return null;
        }
        $step = 1;
        if (str_contains($part, '/')) {
            [$range, $stepStr] = explode('/', $part, 2);
            if (!ctype_digit($stepStr) || (int)$stepStr < 1) {
                return null;
            }
            $step = (int)$stepStr;
            $part = $range;
        }
        if ($part === '*') {
            $lo = $min; $hi = $max;
        } elseif (preg_match('/^(\d+)-(\d+)$/', $part, $m)) {
            $lo = (int)$m[1]; $hi = (int)$m[2];
        } elseif (ctype_digit($part)) {
            $lo = $hi = (int)$part;
        } else {
            return null;
        }
        if ($lo < $min || $hi > $max || $lo > $hi) {
            return null;
        }
        for ($v = $lo; $v <= $hi; $v += $step) {
            $values[$v] = true;
        }
    }
    $out = array_keys($values);
    sort($out);
    return $out;
}
function sys_cron_parse(string $expr): ?array
{
    $fields = preg_split('/\s+/', trim($expr)) ?: [];
    if (count($fields) !== 5) {
        return null;
    }
    $ranges = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];
    $parsed = [];
    foreach ($fields as $i => $field) {
        $values = sys_cron_field_values($field, $ranges[$i][0], $ranges[$i][1]);
        if ($values === null) {
            return null;
        }
        $parsed[] = $values;
    }
    // Normalise Sunday 7 -> 0.
    if (in_array(7, $parsed[4], true)) {
        $parsed[4] = array_values(array_unique(array_merge([0], array_diff($parsed[4], [7]))));
        sort($parsed[4]);
    }
    return $parsed;
}
function sys_cron_valid(string $expr): bool
{
    return sys_cron_parse($expr) !== null;
}
function sys_cron_match(string $expr, int $timestamp): bool
{
    $parsed = sys_cron_parse($expr);
    if ($parsed === null) {
        return false;
    }
    $parts = [
        (int)date('i', $timestamp), (int)date('G', $timestamp), (int)date('j', $timestamp), (int)date('n', $timestamp), (int)date('w', $timestamp),
    ];
    // Standard cron: when both dom and dow are restricted, either matches.
    $domRestricted = count($parsed[2]) < 31;
    $dowRestricted = count($parsed[4]) < 7;
    foreach ([0, 1, 3] as $i) {
        if (!in_array($parts[$i], $parsed[$i], true)) {
            return false;
        }
    }
    $domOk = in_array($parts[2], $parsed[2], true);
    $dowOk = in_array($parts[4], $parsed[4], true);
    if ($domRestricted && $dowRestricted) {
        return $domOk || $dowOk;
    }
    return $domOk && $dowOk;
}
/** Next run strictly after $from, searching up to 62 days ahead. */
function sys_cron_next(string $expr, ?int $from = null): ?int
{
    if (!sys_cron_valid($expr)) {
        return null;
    }
    $t = ($from ?? time());
    $t = $t - ($t % 60) + 60; // next whole minute
    $limit = $t + 62 * 86400;
    while ($t <= $limit) {
        if (sys_cron_match($expr, $t)) {
            return $t;
        }
        $t += 60;
    }
    return null;
}
/** Exponential backoff with cap, for queue/webhook retries. */
function sys_backoff_seconds(int $attempt, int $base = 30, int $cap = 3600): int
{
    $attempt = max(1, $attempt);
    $seconds = $base * (2 ** min(10, $attempt - 1));
    return (int)min($cap, $seconds);
}
/* ------------------------------------------------------------------ */
/* Secrets: API keys + webhook signatures (pure)                       */
/* ------------------------------------------------------------------ */
/**
 * Generate an API key. Returns [plaintext, prefix, hash]. * Plaintext format: mvk_<prefix8>_<secret32 hex>. Store hash only. */
function sys_api_key_generate(): array
{
    $prefix = bin2hex(random_bytes(4));
    $secret = bin2hex(random_bytes(16));
    $plain = 'mvk_' . $prefix . '_' . $secret;
    return [$plain, $prefix, hash('sha256', $plain)];
}
function sys_api_key_hash(string $plain): string
{
    return hash('sha256', trim($plain));
}
function sys_api_key_prefix(string $plain): ?string
{
    return preg_match('/^mvk_([a-f0-9]{8})_[a-f0-9]{32}$/', trim($plain), $m) ? $m[1] : null;
}
function sys_api_key_verify(string $plain, string $storedHash): bool
{
    if ($storedHash === '' || sys_api_key_prefix($plain) === null) {
        return false;
    }
    return hash_equals($storedHash, sys_api_key_hash($plain));
}
function sys_scope_allowed(array $grantedScopes, string $needed): bool
{
    return in_array('*', $grantedScopes, true) || in_array($needed, $grantedScopes, true);
}
function sys_webhook_secret_generate(): array
{
    $plain = 'whsec_' . bin2hex(random_bytes(24));
    return [$plain, hash('sha256', $plain)];
}
/** HMAC signature header value: t=<ts>,v1=<hex hmac of "ts.body">. */
function sys_webhook_signature(string $secretHashOrPlain, string $body, int $timestamp): string
{
    $mac = hash_hmac('sha256', $timestamp . '.' . $body, $secretHashOrPlain);
    return 't=' . $timestamp . ',v1=' . $mac;
}
function sys_webhook_signature_verify(string $secretHashOrPlain, string $body, string $header, int $tolerance = 300, ?int $now = null): bool
{
    if (!preg_match('/t=(\d+),v1=([a-f0-9]{64})/', $header, $m)) {
        return false;
    }
    $ts = (int)$m[1];
    if (abs(($now ?? time()) - $ts) > $tolerance) {
        return false;
    }
    $expected = hash_hmac('sha256', $ts . '.' . $body, $secretHashOrPlain);
    return hash_equals($expected, $m[2]);
}
/* ------------------------------------------------------------------ */
/* Safe paths (pure)                                                   */
/* ------------------------------------------------------------------ */
/**
 * Validate a project-relative path for the file/media registries. * Only assets/ and assets/uploads/ are allowed; traversal, absolute
 * paths, backslashes, NUL bytes and dotfiles are rejected. */
function sys_safe_relative_path(string $path): ?string
{
    $path = trim($path);
    if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
        return null;
    }
    $path = ltrim($path, '/');
    if (preg_match('#^[a-zA-Z]:#', $path)) {
        return null;
    }
    $segments = explode('/', $path);
    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
            return null;
        }
    }
    $clean = implode('/', $segments);
    if (!str_starts_with($clean, 'assets/')) {
        return null;
    }
    return $clean;
}
function sys_mime_for_ext(string $ext): string
{
    $map = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml',
        'css' => 'text/css', 'js' => 'text/javascript', 'json' => 'application/json', 'pdf' => 'application/pdf', 'txt' => 'text/plain', 'md' => 'text/markdown',
        'mp4' => 'video/mp4', 'mp3' => 'audio/mpeg', 'zip' => 'application/zip',
        'woff2' => 'font/woff2', 'ico' => 'image/x-icon', 'webmanifest' => 'application/manifest+json',
    ];
    return $map[strtolower($ext)] ?? 'application/octet-stream';
}
function sys_media_kind(string $mime): string
{
    if (str_starts_with($mime, 'image/')) return 'image';
    if (str_starts_with($mime, 'video/')) return 'video';
    if (str_starts_with($mime, 'audio/')) return 'audio';
    if ($mime === 'application/pdf') return 'document';
    return 'other';
}
function sys_project_root(): string
{
    return dirname(__DIR__, 2);
}
/* ------------------------------------------------------------------ */
/* DB plumbing (graceful when tables are missing)                      */
/* ------------------------------------------------------------------ */
/**
 * Safe connection probe. Core db() die()s when MySQL is unreachable,
 * so every DB helper checks this first and degrades gracefully
 * (status page and health checks must render even with DB down).
 */
function sys_db_connection_ok(): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }
    if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER')) {
        return $ok = false;
    }
    try {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . (defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4');
        $pdo = new PDO($dsn, DB_USER, defined('DB_PASS') ? DB_PASS : '', [PDO::ATTR_TIMEOUT => 2]);
        $pdo->query('SELECT 1');
        $ok = true;
    } catch (Throwable $ex) { $ok = false; }
    return $ok;
}
function sys_db_ready(): bool
{
    if (!function_exists('db') || !function_exists('table_exists') || !sys_db_connection_ok()) {
        return false;
    }
    try {
        return table_exists('mv_sys_roles');
    } catch (Throwable $ex) {
        return false;
    }
}
function sys_table_ready(string $table): bool
{
    if (!function_exists('table_exists') || !sys_db_connection_ok()) {
        return false;
    }
    try {
        return table_exists($table);
    } catch (Throwable $ex) {
        return false;
    }
}
/** Prepared SELECT returning rows, or [] on any failure. */
function sys_fetch_all(string $sql, array $params = []): array
{
    if (!sys_db_connection_ok()) { return []; }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $ex) {
        return [];
    }
}
function sys_fetch_one(string $sql, array $params = []): ?array
{
    $rows = sys_fetch_all($sql, $params);
    return $rows[0] ?? null;
}
function sys_scalar(string $sql, array $params = [], $default = 0)
{
    if (!sys_db_connection_ok()) { return $default; }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        $value = $st->fetchColumn();
        return $value === false ? $default : $value;
    } catch (Throwable $ex) {
        return $default;
    }
}
function sys_exec(string $sql, array $params = []): bool
{
    if (!sys_db_connection_ok()) { return false; }
    try {
        return db()->prepare($sql)->execute($params);
    } catch (Throwable $ex) {
        return false;
    }
}
function sys_count_table(string $table, string $where = '1=1', array $params = []): int
{
    if (!preg_match('/^[a-z0-9_]+$/', $table) || !sys_table_ready($table)) {
        return 0;
    }
    return (int)sys_scalar("SELECT COUNT(*) FROM `$table` WHERE $where", $params, 0);
}
/* ------------------------------------------------------------------ */
/* Audit + notifications (DB)                                          */
/* ------------------------------------------------------------------ */
function sys_audit(string $action, string $entity = '', string $entityId = '', array $meta = [], string $level = 'info'): void
{
    if (!sys_table_ready('mv_sys_audit')) {
        return;
    }
    $level = in_array($level, ['info', 'warning', 'critical'], true) ? $level : 'info';
    sys_exec( 'INSERT INTO mv_sys_audit (admin_id, actor, action, entity, entity_id, level, ip, user_agent, meta_json)
         VALUES (?,?,?,?,?,?,?,?,?)', [
            isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, substr((string)($_SESSION['admin_name'] ?? 'system'), 0, 80),
            substr($action, 0, 120), substr($entity, 0, 60), substr($entityId, 0, 60), $level, substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]
    );
    if (function_exists('log_activity')) {
        try { log_activity('system.' . $action, $entity . ' ' . $entityId); } catch (Throwable $ex) {}
    }
}
function sys_notify(string $title, string $message = '', string $level = 'info', string $target = 'admins', string $link = ''): bool
{
    if (!sys_table_ready('mv_sys_notifications')) {
        return false;
    }
    $level = in_array($level, ['info', 'warning', 'critical'], true) ? $level : 'info';
    return sys_exec( 'INSERT INTO mv_sys_notifications (target, level, title, message, link) VALUES (?,?,?,?,?)',
        [substr($target, 0, 60), $level, substr($title, 0, 190), substr($message, 0, 1000), substr($link, 0, 255)]
    );
}
function sys_unread_notifications(string $target = 'admins'): int
{
    return sys_count_table('mv_sys_notifications', 'target = ? AND is_read = 0', [$target]);
}
/* ------------------------------------------------------------------ */
/* Permissions (DB)                                                    */
/* ------------------------------------------------------------------ */
/** Role slugs assigned to an admin (empty when table/assignment missing). */
function sys_admin_role_slugs(int $adminId): array
{
    if (!sys_table_ready('mv_sys_admin_roles') || !sys_table_ready('mv_sys_roles')) {
        return [];
    }
    $rows = sys_fetch_all( 'SELECT r.slug FROM mv_sys_admin_roles ar JOIN mv_sys_roles r ON r.id = ar.role_id
         WHERE ar.admin_id = ? AND r.is_active = 1', [$adminId]
    );
    return array_map(static fn($r) => (string)$r['slug'], $rows);
}
/** Permission keys granted to an admin through assigned roles. */
function sys_admin_permissions(int $adminId): array
{
    if (!sys_table_ready('mv_sys_role_permissions')) {
        return [];
    }
    $rows = sys_fetch_all( 'SELECT DISTINCT p.perm_key FROM mv_sys_admin_roles ar
         JOIN mv_sys_roles r ON r.id = ar.role_id AND r.is_active = 1
         JOIN mv_sys_role_permissions rp ON rp.role_id = r.id
         JOIN mv_sys_permissions p ON p.id = rp.permission_id
         WHERE ar.admin_id = ?', [$adminId]
    );
    return array_map(static fn($r) => (string)$r['perm_key'], $rows);
}
/**
 * Can the current admin do $permission?
 * Fallback policy (before schema import / assignments exist):
 *  - session role 'owner'  => everything
 *  - session role 'editor' => *.view style read permissions only
 * Once roles are assigned in mv_sys_admin_roles they take over, * except owner session role always keeps full access (lockout guard). */
function sys_can(string $permission): bool
{
    if (empty($_SESSION['admin_id'])) {
        return false;
    }
    $sessionRole = (string)($_SESSION['admin_role'] ?? '');
    if ($sessionRole === 'owner') {
        return true;
    }
    $adminId = (int)$_SESSION['admin_id'];
    $slugs = sys_admin_role_slugs($adminId);
    if ($slugs !== []) {
        if (in_array('owner', $slugs, true)) {
            return true;
        }
        return sys_permission_granted(sys_admin_permissions($adminId), $permission);
    }
    if (!sys_db_ready()) {
        // Pre-import: any logged-in admin may view, only owner manages.
        return str_ends_with($permission, '.view') || $permission === 'system.health';
    }
    return str_ends_with($permission, '.view');
}
/* ------------------------------------------------------------------ */
/* Feature flags + translations (DB)                                   */
/* ------------------------------------------------------------------ */
function sys_flag_row(string $key): ?array
{
    if (!sys_table_ready('mv_sys_flags')) {
        return null;
    }
    return sys_fetch_one('SELECT * FROM mv_sys_flags WHERE flag_key = ? LIMIT 1', [$key]);
}
function sys_flag_enabled(string $key, array $ctx = []): bool
{
    $row = sys_flag_row($key);
    if ($row === null) {
        return false;
    }
    $ctx += [
        'subject' => isset($_SESSION['admin_id']) ? 'admin:' . $_SESSION['admin_id'] : (string)($_SERVER['REMOTE_ADDR'] ?? 'anonymous'),
        'role' => (string)($_SESSION['admin_role'] ?? ''), 'environment' => defined('APP_ENV') ? (string)APP_ENV : 'production',
    ];
    return sys_flag_eval($row, $ctx);
}
function sys_public_flags(): array
{
    if (!sys_table_ready('mv_sys_flags')) {
        return [];
    }
    return sys_fetch_all( 'SELECT flag_key, name_ku, name_ar, name_en, is_enabled, rollout_percent
         FROM mv_sys_flags WHERE is_public = 1 ORDER BY flag_key'
    );
}
/** DB translation override, then lang.php, then the key. */
function sys_translation_get(string $key, ?string $lang = null): string
{
    $lang = in_array($lang, sys_langs(), true) ? $lang : current_lang();
    if (sys_table_ready('mv_sys_translations')) {
        $row = sys_fetch_one('SELECT value_ku, value_ar, value_en FROM mv_sys_translations WHERE trans_key = ? LIMIT 1', [$key]);
        if ($row !== null) {
            foreach ([$lang, 'ku', 'en'] as $try) {
                if (!empty($row['value_' . $try])) {
                    return (string)$row['value_' . $try];
                }
            }
        }
    }
    return sys_t($key, $lang);
}
/** Coverage percentages per language across DB translation rows. */
function sys_translation_coverage(): array
{
    $out = ['ku' => 0, 'ar' => 0, 'en' => 0, 'total' => 0];
    if (!sys_table_ready('mv_sys_translations')) {
        return $out;
    }
    $row = sys_fetch_one( "SELECT COUNT(*) AS total, SUM(value_ku <> '') AS ku, SUM(value_ar <> '') AS ar, SUM(value_en <> '') AS en
         FROM mv_sys_translations"
    );
    if ($row === null || (int)$row['total'] === 0) {
        return $out;
    }
    $out['total'] = (int)$row['total'];
    foreach (sys_langs() as $lang) {
        $out[$lang] = (int)round(((int)$row[$lang] / $out['total']) * 100);
    }
    return $out;
}
/* ------------------------------------------------------------------ */
/* Media / file registries (filesystem scan, confined)                 */
/* ------------------------------------------------------------------ */
/**
 * List files under assets/ (optionally a subdir) without following
 * symlinks out of the project. Returns registry-shaped rows. */
function sys_scan_assets(string $subdir = 'assets', int $limit = 500): array
{
    $subdir = sys_safe_relative_path($subdir) ?? 'assets';
    $root = sys_project_root();
    $base = $root . '/' . $subdir;
    $rows = [];
    if (!is_dir($base)) {
        return $rows;
    }
    $realBase = realpath($base);
    if ($realBase === false) {
        return $rows;
    }
    $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $file) {
        if (count($rows) >= $limit) {
            break;
        }
        if (!$file->isFile() || $file->isLink()) {
            continue;
        }
        $real = realpath($file->getPathname());
        if ($real === false || !str_starts_with($real, $realBase)) {
            continue; // symlink escape guard
        }
        $relative = str_replace('\\', '/', substr($real, strlen($root) + 1));
        if (sys_safe_relative_path($relative) === null) {
            continue;
        }
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        $mime = sys_mime_for_ext($ext);
        $width = null; $height = null;
        if (str_starts_with($mime, 'image/') && $ext !== 'svg') {
            $size = @getimagesize($real);
            if ($size !== false) {
                $width = (int)$size[0]; $height = (int)$size[1];
            }
        }
        $rows[] = [
            'path' => $relative, 'filename' => basename($relative), 'ext' => $ext, 'mime' => $mime, 'kind' => sys_media_kind($mime),
            'size_bytes' => (int)$file->getSize(), 'width' => $width, 'height' => $height, 'modified_at' => date('Y-m-d H:i:s', (int)$file->getMTime()),
            'checksum' => hash_file('sha256', $real) ?: '',
        ];
    }
    usort($rows, static fn($a, $b) => strcmp($a['path'], $b['path']));
    return $rows;
}
/** Upsert scanned rows into mv_sys_media (uploads) or mv_sys_files. */
function sys_register_scan(array $rows, string $table): int
{
    if (!in_array($table, ['mv_sys_media', 'mv_sys_files'], true) || !sys_table_ready($table)) {
        return 0;
    }
    $count = 0;
    foreach ($rows as $row) {
        $ok = sys_exec( "INSERT INTO `$table` (path, filename, ext, mime, kind, size_bytes, width, height, checksum, modified_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE filename=VALUES(filename), ext=VALUES(ext), mime=VALUES(mime),
               kind=VALUES(kind), size_bytes=VALUES(size_bytes), width=VALUES(width),
               height=VALUES(height), checksum=VALUES(checksum), modified_at=VALUES(modified_at)",
            [$row['path'], $row['filename'], $row['ext'], $row['mime'], $row['kind'],
             $row['size_bytes'], $row['width'], $row['height'], $row['checksum'], $row['modified_at']]
        );
        if ($ok) {
            $count++;
        }
    }
    return $count;
}
/* ------------------------------------------------------------------ */
/* Queue + scheduler (DB)                                              */
/* ------------------------------------------------------------------ */
function sys_enqueue(string $type, array $payload = [], ?string $runAt = null, int $maxAttempts = 3, int $priority = 5): ?int
{
    if (!in_array($type, sys_job_handlers(), true) || !sys_table_ready('mv_sys_jobs')) {
        return null;
    }
    $ok = sys_exec( 'INSERT INTO mv_sys_jobs (job_type, payload_json, status, priority, attempts, max_attempts, run_at)
         VALUES (?,?,?,?,0,?,?)', [$type, json_encode($payload, JSON_UNESCAPED_UNICODE), 'pending',
         sys_clamp_int($priority, 1, 10, 5), sys_clamp_int($maxAttempts, 1, 10, 3), $runAt ?: date('Y-m-d H:i:s')]
    );
    if (!$ok) {
        return null;
    }
    try {
        return (int)db()->lastInsertId();
    } catch (Throwable $ex) {
        return null;
    }
}
/** Execute one job handler. Returns [ok, output]. Demo-safe handlers. */
function sys_run_handler(string $type, array $payload): array
{
    switch ($type) {
        case 'noop':
            return [true, 'noop ok: ' . substr((string)($payload['message'] ?? 'ping'), 0, 200)];
        case 'notify':
            $title = substr((string)($payload['title'] ?? 'Job notification'), 0, 190);
            $message = substr((string)($payload['message'] ?? ''), 0, 1000);
            return [sys_notify($title, $message, (string)($payload['level'] ?? 'info')), 'notification created'];
        case 'health_snapshot':
            $checks = sys_health_checks(false);
            $summary = sys_health_summary($checks);
            return [true, 'health=' . $summary['status'] . ' ok=' . $summary['ok'] . '/' . $summary['total']];
        case 'cleanup_rate':
            $deleted = 0;
            if (sys_table_ready('mv_sys_api_rate')) {
                try {
                    $st = db()->prepare('DELETE FROM mv_sys_api_rate WHERE window_start < (NOW() - INTERVAL 1 DAY)');
                    $st->execute();
                    $deleted = $st->rowCount();
                } catch (Throwable $ex) {}
            }
            return [true, 'rate rows cleaned: ' . $deleted];
        case 'translation_coverage':
            $cov = sys_translation_coverage();
            return [true, 'coverage ku=' . $cov['ku'] . '% ar=' . $cov['ar'] . '% en=' . $cov['en'] . '% total=' . $cov['total']];
        case 'webhook_ping':
            $id = (int)($payload['webhook_id'] ?? 0);
            if ($id <= 0) {
                return [false, 'webhook_id missing'];
            }
            $result = sys_deliver_webhook($id, 'test.ping', ['source' => 'queue']);
            return [$result['ok'], 'webhook status ' . $result['status_code']];
        case 'fail_demo':
            return [false, 'demo failure (intentional)'];
        default:
            return [false, 'unknown handler: ' . $type];
    }
}
/**
 * Process up to $limit due jobs. Claims rows one by one, records
 * output/error, applies backoff on retryable failure. * Returns ['processed'=>n,'done'=>n,'failed'=>n,'retried'=>n]. */
function sys_process_queue(int $limit = 10): array
{
    $result = ['processed' => 0, 'done' => 0, 'failed' => 0, 'retried' => 0];
    if (!sys_table_ready('mv_sys_jobs')) {
        return $result;
    }
    $limit = sys_clamp_int($limit, 1, 100, 10);
    $jobs = sys_fetch_all( "SELECT * FROM mv_sys_jobs WHERE status = 'pending' AND run_at <= NOW()
         ORDER BY priority ASC, run_at ASC, id ASC LIMIT $limit"
    );
    foreach ($jobs as $job) {
        $id = (int)$job['id'];
        $claimed = sys_exec( "UPDATE mv_sys_jobs SET status='running', started_at=NOW(), attempts=attempts+1 WHERE id=? AND status='pending'", [$id]
        );
        if (!$claimed) {
            continue;
        }
        $result['processed']++;
        $attempt = (int)$job['attempts'] + 1;
        $started = microtime(true);
        try {
            [$ok, $output] = sys_run_handler((string)$job['job_type'], sys_json_decode_safe($job['payload_json'] ?? ''));
        } catch (Throwable $ex) {
            $ok = false;
            $output = $ex->getMessage();
        }
        $durationMs = (int)round((microtime(true) - $started) * 1000);
        if ($ok) {
            sys_exec( "UPDATE mv_sys_jobs SET status='done', finished_at=NOW(), output=?, error='', duration_ms=? WHERE id=?",
                [substr($output, 0, 2000), $durationMs, $id]
            );
            $result['done']++;
            sys_fire_event('job.done', ['job_id' => $id, 'type' => $job['job_type']]);
        } elseif ($attempt < (int)$job['max_attempts']) {
            $next = date('Y-m-d H:i:s', time() + sys_backoff_seconds($attempt));
            sys_exec( "UPDATE mv_sys_jobs SET status='pending', run_at=?, error=?, duration_ms=? WHERE id=?", [$next, substr($output, 0, 2000), $durationMs, $id]
            );
            $result['retried']++;
        } else {
            sys_exec( "UPDATE mv_sys_jobs SET status='failed', finished_at=NOW(), error=?, duration_ms=? WHERE id=?", [substr($output, 0, 2000), $durationMs, $id]
            );
            $result['failed']++;
            sys_notify('Job failed: ' . $job['job_type'], $output, 'warning');
            sys_fire_event('job.failed', ['job_id' => $id, 'type' => $job['job_type'], 'error' => $output]);
        }
    }
    return $result;
}
/**
 * Run due schedules: enqueue their handler and advance next_run_at. * Returns number of schedules fired. */
function sys_run_due_schedules(): int
{
    if (!sys_table_ready('mv_sys_schedules')) {
        return 0;
    }
    $due = sys_fetch_all( "SELECT * FROM mv_sys_schedules WHERE is_active = 1 AND next_run_at IS NOT NULL AND next_run_at <= NOW() ORDER BY next_run_at ASC LIMIT 50"
    );
    $fired = 0;
    foreach ($due as $schedule) {
        $started = microtime(true);
        $jobId = sys_enqueue( (string)$schedule['handler'], sys_json_decode_safe($schedule['payload_json'] ?? ''), null, (int)($schedule['max_attempts'] ?? 3)
        );
        $nextTs = sys_cron_next((string)$schedule['cron_expr']);
        $next = $nextTs ? date('Y-m-d H:i:s', $nextTs) : null;
        sys_exec( 'UPDATE mv_sys_schedules SET last_run_at = NOW(), next_run_at = ? WHERE id = ?', [$next, (int)$schedule['id']]
        );
        if (sys_table_ready('mv_sys_job_runs')) {
            sys_exec( 'INSERT INTO mv_sys_job_runs (schedule_id, job_id, status, output, duration_ms) VALUES (?,?,?,?,?)',
                [(int)$schedule['id'], $jobId, $jobId ? 'enqueued' : 'failed', $jobId ? 'job #' . $jobId . ' enqueued' : 'enqueue failed',
                 (int)round((microtime(true) - $started) * 1000)]
            );
        }
        $fired++;
    }
    return $fired;
}
/* ------------------------------------------------------------------ */
/* Webhooks (DB + delivery)                                            */
/* ------------------------------------------------------------------ */
/**
 * Deliver one webhook. Body is signed with the stored secret HASH as
 * the HMAC key (plaintext is shown once at creation/rotation, the
 * receiver is given that same hash value as its verification key —
 * see README). Logs every attempt in mv_sys_webhook_deliveries. */
function sys_deliver_webhook(int $webhookId, string $event, array $payload): array
{
    $result = ['ok' => false, 'status_code' => 0, 'response' => '', 'duration_ms' => 0];
    if (!sys_table_ready('mv_sys_webhooks')) {
        $result['response'] = 'webhooks table missing';
        return $result;
    }
    $hook = sys_fetch_one('SELECT * FROM mv_sys_webhooks WHERE id = ? LIMIT 1', [$webhookId]);
    if ($hook === null || empty($hook['is_active'])) {
        $result['response'] = 'webhook not found or inactive';
        return $result;
    }
    if (!sys_valid_url((string)$hook['url'])) {
        $result['response'] = 'invalid webhook url';
        return $result;
    }
    $body = json_encode( ['event' => $event, 'data' => $payload, 'at' => date('c'), 'source' => 'mechavision-system'], JSON_UNESCAPED_UNICODE
    );
    $timestamp = time();
    $signature = sys_webhook_signature((string)$hook['secret_hash'], $body, $timestamp);
    $started = microtime(true);
    $responseBody = '';
    $status = 0;
    try {
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\n"
                . 'X-Mechavision-Event: ' . $event . "\r\n"
                . 'X-Mechavision-Signature: ' . $signature . "\r\n", 'content' => $body, 'timeout' => 5, 'ignore_errors' => true,
        ]]);
        $responseBody = (string)@file_get_contents((string)$hook['url'], false, $context);
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('#HTTP/\S+ (\d+)#', $header, $m)) {
                $status = (int)$m[1];
            }
        }
    } catch (Throwable $ex) {
        $responseBody = $ex->getMessage();
    }
    $result['status_code'] = $status;
    $result['response'] = substr($responseBody, 0, 1000);
    $result['duration_ms'] = (int)round((microtime(true) - $started) * 1000);
    $result['ok'] = $status >= 200 && $status < 300;
    if (sys_table_ready('mv_sys_webhook_deliveries')) {
        sys_exec( 'INSERT INTO mv_sys_webhook_deliveries (webhook_id, event, payload_json, status_code, response, duration_ms, attempt)
             VALUES (?,?,?,?,?,?,1)', [$webhookId, substr($event, 0, 80), $body, $status, $result['response'], $result['duration_ms']]
        );
    }
    sys_exec( 'UPDATE mv_sys_webhooks SET last_delivered_at = NOW(), last_status = ?, failure_count = failure_count + ? WHERE id = ?',
        [$status, $result['ok'] ? 0 : 1, $webhookId]
    );
    return $result;
}
/** Fire an event to every active webhook subscribed to it (or '*'). */
function sys_fire_event(string $event, array $payload = []): int
{
    if (!sys_table_ready('mv_sys_webhooks')) {
        return 0;
    }
    $hooks = sys_fetch_all('SELECT id, events FROM mv_sys_webhooks WHERE is_active = 1');
    $sent = 0;
    foreach ($hooks as $hook) {
        $events = sys_parse_list((string)$hook['events']);
        if (in_array('*', $events, true) || in_array($event, $events, true)) {
            sys_deliver_webhook((int)$hook['id'], $event, $payload);
            $sent++;
        }
    }
    return $sent;
}
/* ------------------------------------------------------------------ */
/* API keys + rate limiting (DB)                                       */
/* ------------------------------------------------------------------ */
/**
 * Authenticate an API key plaintext. Returns the key row or null. * Lookup is by prefix, verification by constant-time hash compare. */
function sys_api_authenticate(string $plain): ?array
{
    $prefix = sys_api_key_prefix($plain);
    if ($prefix === null || !sys_table_ready('mv_sys_api_keys')) {
        return null;
    }
    $row = sys_fetch_one('SELECT * FROM mv_sys_api_keys WHERE key_prefix = ? LIMIT 1', [$prefix]);
    if ($row === null || empty($row['is_active'])) {
        return null;
    }
    if (!empty($row['expires_at']) && strtotime((string)$row['expires_at']) < time()) {
        return null;
    }
    if (!sys_api_key_verify($plain, (string)$row['key_hash'])) {
        return null;
    }
    sys_exec('UPDATE mv_sys_api_keys SET last_used_at = NOW(), use_count = use_count + 1 WHERE id = ?', [(int)$row['id']]);
    $row['scopes_list'] = sys_parse_list((string)$row['scopes']);
    return $row;
}
/**
 * Fixed-window rate limit backed by mv_sys_api_rate. * $identity is a key id ("key:12") or "ip:1.2.3.4".
 * Returns the sys_rate_decide() shape; fails open if table missing
 * (availability over strictness before schema import), noted in docs. */
function sys_rate_limit_hit(string $identity, string $endpoint, int $limit, int $windowSeconds = 60): array
{
    $now = time();
    $decision = sys_rate_decide([], $limit, $windowSeconds, $now);
    if (!sys_table_ready('mv_sys_api_rate')) {
        return $decision;
    }
    $windowStart = date('Y-m-d H:i:s', $decision['window_start']);
    $row = sys_fetch_one( 'SELECT hits FROM mv_sys_api_rate WHERE identity = ? AND endpoint = ? AND window_start = ? LIMIT 1', [$identity, $endpoint, $windowStart]
    );
    $hits = (int)($row['hits'] ?? 0);
    $decision = sys_rate_decide(array_fill(0, $hits, $now), $limit, $windowSeconds, $now);
    if ($decision['allowed']) {
        sys_exec( 'INSERT INTO mv_sys_api_rate (identity, endpoint, window_start, hits) VALUES (?,?,?,1)
             ON DUPLICATE KEY UPDATE hits = hits + 1', [$identity, $endpoint, $windowStart]
        );
    }
    return $decision;
}
function sys_api_log(?int $keyId, string $endpoint, int $status, float $durationMs): void
{
    if (!sys_table_ready('mv_sys_api_log')) {
        return;
    }
    sys_exec( 'INSERT INTO mv_sys_api_log (api_key_id, endpoint, method, status_code, ip, duration_ms) VALUES (?,?,?,?,?,?)',
        [$keyId, substr($endpoint, 0, 80), substr((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 10),
         $status, substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), (int)round($durationMs)]
    );
}
/* ------------------------------------------------------------------ */
/* Backups registry (manifest, DB)                                     */
/* ------------------------------------------------------------------ */
/**
 * Create a backup registry record: a verification manifest of core +
 * module table row counts and asset file counts, with a SHA-256
 * checksum. This is deliberately NOT a data dump (no credentials or
 * row contents leave the DB); use mysqldump for real restores. */
function sys_backup_create(string $note = ''): ?array
{
    if (!sys_table_ready('mv_sys_backups')) {
        return null;
    }
    $coreTables = ['admins', 'settings', 'services', 'projects', 'team', 'posts', 'messages', 'users'];
    $manifest = ['created_at' => date('c'), 'tables' => [], 'files' => []];
    foreach (array_merge($coreTables, sys_tables()) as $table) {
        if (sys_table_ready($table)) {
            $manifest['tables'][$table] = sys_count_table($table);
        }
    }
    $assets = sys_scan_assets('assets', 2000);
    $totalBytes = 0;
    foreach ($assets as $asset) {
        $totalBytes += (int)$asset['size_bytes'];
    }
    $manifest['files'] = ['count' => count($assets), 'bytes' => $totalBytes];
    $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $checksum = hash('sha256', (string)$json);
    $name = 'manifest-' . date('Ymd-His');
    $ok = sys_exec( 'INSERT INTO mv_sys_backups (name, kind, status, size_bytes, checksum, manifest_json, note, created_by)
         VALUES (?,?,?,?,?,?,?,?)', [$name, 'manifest', 'done', strlen((string)$json), $checksum, $json,
         substr($note, 0, 255), isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null]
    );
    if (!$ok) {
        return null;
    }
    sys_audit('backup.created', 'backup', $name, ['checksum' => $checksum]);
    sys_fire_event('system.backup_created', ['name' => $name, 'checksum' => $checksum]);
    return ['name' => $name, 'checksum' => $checksum, 'manifest' => $manifest];
}
/* ------------------------------------------------------------------ */
/* Health checks                                                       */
/* ------------------------------------------------------------------ */
/**
 * Run health checks. Each: key, label_en, status ok|warn|fail, * detail (admin-safe, never secrets/paths beyond project-relative),
 * duration_ms. Optionally persists a run row. */
function sys_health_checks(bool $persist = false): array
{
    $checks = [];
    $add = static function (string $key, string $label, string $status, string $detail, float $started) use (&$checks): void {
        $checks[] = [
            'key' => $key, 'label' => $label, 'status' => $status, 'detail' => $detail, 'duration_ms' => round((microtime(true) - $started) * 1000, 1),
        ];
    };
    $t = microtime(true);
    $phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
    $add('php', 'PHP version', $phpOk ? 'ok' : 'warn', PHP_VERSION . ' (need 8.1+)', $t);
    $t = microtime(true);
    $required = ['pdo_mysql', 'mbstring', 'json', 'openssl', 'fileinfo'];
    $missing = array_values(array_filter($required, static fn($ext) => !extension_loaded($ext)));
    $add('extensions', 'PHP extensions', $missing ? 'fail' : 'ok', $missing ? 'missing: ' . implode(', ', $missing) : implode(', ', $required), $t);
    $t = microtime(true);
    $dbOk = false; $dbDetail = 'not connected';
    if (function_exists('db')) {
        try {
            $dbOk = sys_db_connection_ok();
            if (!$dbOk) { throw new RuntimeException('unreachable'); }
            $dbDetail = 'connected' . (defined('DB_NAME') ? ' (' . DB_NAME . ')' : '');
        } catch (Throwable $ex) {
            $dbDetail = 'connection failed';
        }
    }
    $add('database', 'Database', $dbOk ? 'ok' : 'fail', $dbDetail, $t);
    $t = microtime(true);
    $present = 0;
    foreach (sys_tables() as $table) {
        if (sys_table_ready($table)) {
            $present++;
        }
    }
    $totalTables = count(sys_tables());
    $add('module_tables', 'System tables', $present === $totalTables ? 'ok' : ($present > 0 ? 'warn' : 'fail'),
        $present . '/' . $totalTables . ' present' . ($present < $totalTables ? ' — import schema.sql' : ''), $t);
    $t = microtime(true);
    $uploads = sys_project_root() . '/assets/uploads';
    $uploadsOk = is_dir($uploads) && is_writable($uploads);
    $add('uploads', 'Uploads writable', $uploadsOk ? 'ok' : 'warn', $uploadsOk ? 'assets/uploads writable' : 'assets/uploads missing or not writable', $t);
    $t = microtime(true);
    $free = @disk_free_space(sys_project_root());
    $add('disk', 'Disk free', $free === false ? 'warn' : ($free < 100 * 1024 * 1024 ? 'warn' : 'ok'),
        $free === false ? 'unknown' : sys_format_bytes((int)$free) . ' free', $t);
    $t = microtime(true);
    $add('memory', 'Memory usage', 'ok', sys_format_bytes(memory_get_usage(true)) . ' / ' . ini_get('memory_limit'), $t);
    $t = microtime(true);
    $pending = sys_count_table('mv_sys_jobs', "status = 'pending'");
    $failed = sys_count_table('mv_sys_jobs', "status = 'failed'");
    $add('queue', 'Job queue', $failed > 0 ? 'warn' : 'ok', $pending . ' pending, ' . $failed . ' failed', $t);
    $t = microtime(true);
    $hookFails = sys_table_ready('mv_sys_webhook_deliveries')
        ? (int)sys_scalar('SELECT COUNT(*) FROM mv_sys_webhook_deliveries WHERE status_code NOT BETWEEN 200 AND 299 AND created_at > (NOW() - INTERVAL 1 DAY)', [], 0)
        : 0;
    $add('webhooks', 'Webhook deliveries (24h)', $hookFails > 0 ? 'warn' : 'ok', $hookFails . ' failures', $t);
    $t = microtime(true);
    $lastBackup = sys_table_ready('mv_sys_backups')
        ? sys_scalar('SELECT MAX(created_at) FROM mv_sys_backups', [], null)
        : null;
    $backupAgeDays = $lastBackup ? (time() - strtotime((string)$lastBackup)) / 86400 : null;
    $add('backup', 'Last backup record', $lastBackup === null ? 'warn' : ($backupAgeDays > 7 ? 'warn' : 'ok'), $lastBackup ? (string)$lastBackup : 'none yet', $t);
    $t = microtime(true);
    $expiring = sys_table_ready('mv_sys_api_keys')
        ? (int)sys_scalar('SELECT COUNT(*) FROM mv_sys_api_keys WHERE is_active = 1 AND expires_at IS NOT NULL AND expires_at < (NOW() + INTERVAL 7 DAY)', [], 0)
        : 0;
    $add('api_keys', 'API keys expiring (7d)', $expiring > 0 ? 'warn' : 'ok', $expiring . ' keys', $t);
    $t = microtime(true);
    $cov = sys_translation_coverage();
    $add('translations', 'Translation coverage', $cov['total'] === 0 ? 'warn' : (min($cov['ku'], $cov['ar'], $cov['en']) >= 80 ? 'ok' : 'warn'),
        'ku ' . $cov['ku'] . '% · ar ' . $cov['ar'] . '% · en ' . $cov['en'] . '% (' . $cov['total'] . ' keys)', $t);
    if ($persist && sys_table_ready('mv_sys_health_runs')) {
        $summary = sys_health_summary($checks);
        sys_exec( 'INSERT INTO mv_sys_health_runs (status, ok_count, warn_count, fail_count, checks_json) VALUES (?,?,?,?,?)',
            [$summary['status'], $summary['ok'], $summary['warn'], $summary['fail'], json_encode($checks, JSON_UNESCAPED_UNICODE)]
        );
    }
    return $checks;
}
function sys_health_summary(array $checks): array
{
    $ok = $warn = $fail = 0;
    foreach ($checks as $check) {
        if ($check['status'] === 'ok') $ok++;
        elseif ($check['status'] === 'warn') $warn++;
        else $fail++;
    }
    return [
        'status' => $fail > 0 ? 'down' : ($warn > 0 ? 'degraded' : 'operational'), 'ok' => $ok, 'warn' => $warn, 'fail' => $fail, 'total' => count($checks),
    ];
}
/** Public-safe health: component names + status only, no details. */
function sys_public_health(): array
{
    $checks = sys_health_checks(false);
    $public = [];
    foreach ($checks as $check) {
        if (in_array($check['key'], ['database', 'module_tables', 'queue', 'webhooks'], true)) {
            $public[] = [
                'component' => $check['label'], 'status' => $check['status'] === 'ok' ? 'operational' : ($check['status'] === 'warn' ? 'degraded' : 'down'),
            ];
        }
    }
    return ['summary' => sys_health_summary($checks)['status'], 'components' => $public];
}
/* ------------------------------------------------------------------ */
/* Dashboard stats                                                     */
/* ------------------------------------------------------------------ */
function sys_stats(): array
{
    return [
        'roles' => sys_count_table('mv_sys_roles'), 'permissions' => sys_count_table('mv_sys_permissions'),
        'flags_enabled' => sys_count_table('mv_sys_flags', 'is_enabled = 1'), 'flags_total' => sys_count_table('mv_sys_flags'),
        'translations' => sys_count_table('mv_sys_translations'), 'media' => sys_count_table('mv_sys_media'), 'files' => sys_count_table('mv_sys_files'),
        'queue_pending' => sys_count_table('mv_sys_jobs', "status = 'pending'"), 'queue_failed' => sys_count_table('mv_sys_jobs', "status = 'failed'"),
        'schedules' => sys_count_table('mv_sys_schedules', 'is_active = 1'), 'webhooks' => sys_count_table('mv_sys_webhooks', 'is_active = 1'),
        'webhook_failures_24h' => sys_table_ready('mv_sys_webhook_deliveries')
            ? (int)sys_scalar('SELECT COUNT(*) FROM mv_sys_webhook_deliveries WHERE status_code NOT BETWEEN 200 AND 299 AND created_at > (NOW() - INTERVAL 1 DAY)', [], 0) : 0,
        'api_keys_active' => sys_count_table('mv_sys_api_keys', 'is_active = 1'), 'audit_total' => sys_count_table('mv_sys_audit'),
        'backups' => sys_count_table('mv_sys_backups'),
        'last_backup' => sys_table_ready('mv_sys_backups') ? sys_scalar('SELECT MAX(created_at) FROM mv_sys_backups', [], null) : null,
        'notifications_unread' => sys_unread_notifications(), 'projects' => sys_count_table('projects'), 'services' => sys_count_table('services'),
    ];
}
