<?php
/**
 * Mechavision System — API v2 (JSON). *
 *   GET api.php?resource=health        public, IP rate-limited
 *   GET api.php?resource=flags         public flags, IP rate-limited
 *   GET api.php?resource=projects      X-API-Key, scope projects.read
 *   GET api.php?resource=services      X-API-Key, scope services.read
 *   GET api.php?resource=stats         X-API-Key, scope stats.read
 *   GET api.php?resource=translations  X-API-Key, scope translations.read
 *
 * Keys are verified against SHA-256 hashes (mv_sys_api_keys), never
 * stored in plaintext. Fixed-window per-minute rate limiting is kept
 * in mv_sys_api_rate; every request is logged in mv_sys_api_log. * Query params: lang=ku|ar|en, limit (1-100), offset. */
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
$sysApiStarted = microtime(true);
$sysRequestId = bin2hex(random_bytes(8));
header('Content-Type: application/json; charset=UTF-8');
header('X-Request-Id: ' . $sysRequestId);
header('Cache-Control: no-store');
function sys_api_respond(int $status, array $payload, ?int $keyId, string $resource, float $started, ?array $rate = null): void
{
    http_response_code($status);
    if ($rate !== null) {
        header('X-RateLimit-Limit: ' . (int)$rate['limit']);
        header('X-RateLimit-Remaining: ' . (int)$rate['remaining']);
        header('X-RateLimit-Reset: ' . (int)$rate['reset_at']);
        if (!$rate['allowed']) {
            header('Retry-After: ' . (int)$rate['retry_after']);
        }
    }
    $payload['request_id'] = $GLOBALS['sysRequestId'];
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    sys_api_log($keyId, $resource, $status, (microtime(true) - $started) * 1000);
    exit;
}
$resource = preg_replace('/[^a-z_]/', '', strtolower((string)($_GET['resource'] ?? 'health')));
$lang = in_array($_GET['lang'] ?? '', sys_langs(), true) ? (string)$_GET['lang'] : 'en';
$limit = sys_clamp_int($_GET['limit'] ?? 20, 1, 100, 20);
$offset = sys_clamp_int($_GET['offset'] ?? 0, 0, 100000, 0);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    header('Allow: GET');
    sys_api_respond(405, ['error' => 'method_not_allowed', 'message' => 'Only GET is supported.'], null, $resource, $sysApiStarted);
}
$publicResources = ['health', 'flags'];
$scopedResources = [
    'projects' => 'projects.read', 'services' => 'services.read', 'stats' => 'stats.read', 'translations' => 'translations.read',
];
if (!in_array($resource, $publicResources, true) && !isset($scopedResources[$resource])) {
    sys_api_respond(404, [
        'error' => 'unknown_resource', 'resources' => array_merge($publicResources, array_keys($scopedResources)),
    ], null, $resource, $sysApiStarted);
}
/* ---- Authentication + rate limiting ------------------------------- */
$apiKeyRow = null;
$rate = null;
if (in_array($resource, $publicResources, true)) {
    $identity = 'ip:' . substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    $rate = sys_rate_limit_hit($identity, $resource, 120, 60);
    if (!$rate['allowed']) {
        sys_api_respond(429, ['error' => 'rate_limited', 'retry_after' => $rate['retry_after']], null, $resource, $sysApiStarted, $rate);
    }
} else {
    $given = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
    if ($given === '') {
        sys_api_respond(401, [
            'error' => 'api_key_required', 'message' => 'Send your key in the X-API-Key header. Create one in System admin > API keys.',
        ], null, $resource, $sysApiStarted);
    }
    $apiKeyRow = sys_api_authenticate($given);
    if ($apiKeyRow === null) {
        // Rate-limit failed auth attempts per IP to slow guessing.
        $rate = sys_rate_limit_hit('ip:' . substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45), 'auth_fail', 20, 60);
        sys_audit('api.auth_failed', 'api', $resource, [], 'warning');
        sys_api_respond(401, ['error' => 'api_key_invalid', 'message' => 'Invalid, expired or revoked API key.'], null, $resource, $sysApiStarted, $rate);
    }
    $neededScope = $scopedResources[$resource];
    if (!sys_scope_allowed($apiKeyRow['scopes_list'] ?? [], $neededScope)) {
        sys_api_respond(403, [
            'error' => 'scope_denied', 'message' => 'This key lacks the ' . $neededScope . ' scope.', 'scopes' => $apiKeyRow['scopes_list'] ?? [],
        ], (int)$apiKeyRow['id'], $resource, $sysApiStarted);
    }
    $rate = sys_rate_limit_hit( 'key:' . (int)$apiKeyRow['id'], $resource, sys_clamp_int($apiKeyRow['rate_per_minute'] ?? 60, 1, 10000, 60), 60
    );
    if (!$rate['allowed']) {
        sys_api_respond(429, ['error' => 'rate_limited', 'retry_after' => $rate['retry_after']], (int)$apiKeyRow['id'], $resource, $sysApiStarted, $rate);
    }
}
$keyId = $apiKeyRow !== null ? (int)$apiKeyRow['id'] : null;
/* ---- Resource handlers -------------------------------------------- */
/** Project a trilingual row to the requested language, public fields only. */
function sys_api_localise(array $row, string $lang, array $textBases, array $plainFields): array
{
    $out = ['id' => (int)($row['id'] ?? 0)];
    foreach ($textBases as $base) {
        $value = trim((string)($row[$base . '_' . $lang] ?? ''));
        if ($value === '') {
            $value = trim((string)($row[$base . '_en'] ?? ''));
        }
        if ($value === '') {
            $value = trim((string)($row[$base . '_ku'] ?? ''));
        }
        $out[$base] = $value;
    }
    foreach ($plainFields as $fieldName) {
        if (array_key_exists($fieldName, $row)) {
            $out[$fieldName] = is_numeric($row[$fieldName]) ? $row[$fieldName] + 0 : (string)$row[$fieldName];
        }
    }
    return $out;
}
function sys_api_list(string $table, string $lang, int $limit, int $offset, array $textBases, array $plainFields): array
{
    if (!sys_table_ready($table)) {
        return ['data' => [], 'total' => 0, 'note' => 'table not present yet'];
    }
    $where = '1=1';
    if (function_exists('column_exists')) {
        if (column_exists($table, 'deleted_at')) {
            $where .= ' AND deleted_at IS NULL';
        }
        if (column_exists($table, 'is_active')) {
            $where .= ' AND is_active = 1';
        }
    }
    $total = (int)sys_scalar("SELECT COUNT(*) FROM `$table` WHERE $where", [], 0);
    $order = function_exists('column_exists') && column_exists($table, 'sort_order')
        ? 'sort_order ASC, id DESC' : 'id DESC';
    $rows = sys_fetch_all("SELECT * FROM `$table` WHERE $where ORDER BY $order LIMIT $limit OFFSET $offset");
    return [
        'data' => array_map(static fn($row) => sys_api_localise($row, $lang, $textBases, $plainFields), $rows), 'total' => $total,
    ];
}
switch ($resource) {
    case 'health':
        $public = sys_public_health();
        sys_api_respond(200, [
            'resource' => 'health', 'data' => [
                'status' => $public['summary'], 'components' => $public['components'], 'checked_at' => date('c'),
            ],
        ], $keyId, $resource, $sysApiStarted, $rate);
        break;
    case 'flags':
        $flags = [];
        foreach (sys_public_flags() as $flag) {
            $flags[] = [
                'key' => (string)$flag['flag_key'], 'name' => trim((string)($flag['name_' . $lang] ?? '')) ?: (string)$flag['name_en'],
                'enabled' => sys_flag_eval($flag + ['flag_key' => $flag['flag_key']], ['subject' => 'api']), 'rollout_percent' => (int)$flag['rollout_percent'],
            ];
        }
        sys_api_respond(200, ['resource' => 'flags', 'count' => count($flags), 'data' => $flags], $keyId, $resource, $sysApiStarted, $rate);
        break;
    case 'projects':
        $result = sys_api_list('projects', $lang, $limit, $offset, ['title', 'desc', 'challenge', 'solution', 'result'],
            ['category', 'image', 'status', 'sort_order']);
        sys_api_respond(200, [
            'resource' => 'projects', 'lang' => $lang, 'count' => count($result['data']), 'total' => $result['total'],
            'limit' => $limit, 'offset' => $offset, 'data' => $result['data'],
        ], $keyId, $resource, $sysApiStarted, $rate);
        break;
    case 'services':
        $result = sys_api_list('services', $lang, $limit, $offset, ['title', 'desc'], ['icon', 'image', 'sort_order']);
        sys_api_respond(200, [
            'resource' => 'services', 'lang' => $lang, 'count' => count($result['data']), 'total' => $result['total'],
            'limit' => $limit, 'offset' => $offset, 'data' => $result['data'],
        ], $keyId, $resource, $sysApiStarted, $rate);
        break;
    case 'stats':
        $stats = sys_stats();
        sys_api_respond(200, [
            'resource' => 'stats', 'data' => [
                'projects' => $stats['projects'], 'services' => $stats['services'], 'flags_enabled' => $stats['flags_enabled'],
                'queue_pending' => $stats['queue_pending'], 'health' => sys_public_health()['summary'], 'generated_at' => date('c'),
            ],
        ], $keyId, $resource, $sysApiStarted, $rate);
        break;
    case 'translations':
        $group = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($_GET['group'] ?? '')));
        $rows = [];
        $total = 0;
        if (sys_table_ready('mv_sys_translations')) {
            $where = $group !== '' ? 'WHERE group_name = ?' : '';
            $params = $group !== '' ? [$group] : [];
            $total = (int)sys_scalar("SELECT COUNT(*) FROM mv_sys_translations $where", $params, 0);
            $fetched = sys_fetch_all(
                "SELECT trans_key, group_name, value_ku, value_ar, value_en FROM mv_sys_translations $where ORDER BY trans_key LIMIT $limit OFFSET $offset", $params
            );
            foreach ($fetched as $row) {
                $value = trim((string)($row['value_' . $lang] ?? ''));
                if ($value === '') {
                    $value = trim((string)($row['value_en'] ?? ''));
                }
                $rows[] = ['key' => (string)$row['trans_key'], 'group' => (string)$row['group_name'], 'value' => $value];
            }
        }
        sys_api_respond(200, [
            'resource' => 'translations', 'lang' => $lang, 'count' => count($rows), 'total' => $total, 'limit' => $limit, 'offset' => $offset, 'data' => $rows,
        ], $keyId, $resource, $sysApiStarted, $rate);
        break;
}
