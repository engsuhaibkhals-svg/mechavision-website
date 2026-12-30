<?php
/**
 * Mechavision System module — CLI tests (pure logic, no DB needed).
 * Run: php modules/system/tests.php   (exit 0 = all pass)
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/lib.php';
$pass = 0; $fail = 0; $failures = [];
function sys_assert($condition, string $name): void {
    global $pass, $fail, $failures;
    if ($condition) { $pass++; } else { $fail++; $failures[] = $name; echo "FAIL: $name\n"; }
}
function sys_assert_eq($expected, $actual, string $name): void {
    sys_assert($expected === $actual, $name . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}
/* --- Validation --- */
sys_assert(sys_valid_key('system.api_v2'), 'valid flag key');
sys_assert(!sys_valid_key('System.API'), 'uppercase key rejected');
sys_assert(!sys_valid_key('a'), 'too-short key rejected');
sys_assert(!sys_valid_key('../etc'), 'traversal key rejected');
sys_assert(sys_valid_permission('system.view'), 'valid permission');
sys_assert(sys_valid_permission('system.*'), 'wildcard permission valid');
sys_assert(sys_valid_permission('*'), 'star permission valid');
sys_assert(!sys_valid_permission('system'), 'single-segment permission rejected');
sys_assert(!sys_valid_permission('*.view'), 'leading wildcard rejected');
sys_assert(sys_valid_slug('support-team'), 'valid slug');
sys_assert(!sys_valid_slug('-bad'), 'leading dash slug rejected');
sys_assert(sys_valid_url('https://example.com/hook'), 'valid https url');
sys_assert(!sys_valid_url('ftp://example.com'), 'ftp url rejected');
sys_assert(!sys_valid_url('http://localhost/hook'), 'localhost webhook rejected');
sys_assert(!sys_valid_url('http://127.0.0.1/hook'), 'loopback webhook rejected');
sys_assert(!sys_valid_url('not a url'), 'garbage url rejected');
sys_assert_eq(5, sys_clamp_int('99', 1, 5, 3), 'clamp high');
sys_assert_eq(3, sys_clamp_int('x', 1, 5, 3), 'clamp default');
sys_assert_eq('512 B', sys_format_bytes(512), 'format bytes B');
sys_assert_eq('1.0 KB', sys_format_bytes(1024), 'format bytes KB');
sys_assert(str_contains(sys_format_bytes(5 * 1024 * 1024), 'MB'), 'format bytes MB');
sys_assert_eq('250.0 ms', sys_format_ms(250), 'format ms');
sys_assert_eq('2.50 s', sys_format_ms(2500), 'format seconds');
sys_assert(!str_contains(sys_mask_secret('mvk_abcd_secretvalue'), 'secretvalue'), 'mask hides secret');
sys_assert_eq(['a' => 1], sys_json_decode_safe('{"a":1}'), 'json decode ok');
sys_assert_eq([], sys_json_decode_safe('{broken'), 'json decode safe fallback');
sys_assert(sys_json_valid('{"a":1}') && sys_json_valid('') && !sys_json_valid('{x'), 'json valid checks');
sys_assert_eq(['a', 'b', 'c'], sys_parse_list('a, b;c a'), 'parse list dedupes');
$pager = sys_pagination(95, 3, 20);
sys_assert_eq(5, $pager['pages'], 'pagination pages');
sys_assert_eq(40, $pager['offset'], 'pagination offset');
sys_assert($pager['has_prev'] && $pager['has_next'], 'pagination prev/next');
sys_assert_eq(1, sys_pagination(0, 9, 20)['page'], 'pagination clamps empty');
/* --- Permissions --- */
sys_assert(sys_permission_granted(['system.view'], 'system.view'), 'exact permission');
sys_assert(!sys_permission_granted(['system.view'], 'system.manage'), 'missing permission denied');
sys_assert(sys_permission_granted(['*'], 'anything.here'), 'star grants all');
sys_assert(sys_permission_granted(['system.*'], 'system.audit'), 'prefix wildcard grants');
sys_assert(!sys_permission_granted(['system.*'], 'roles.manage'), 'prefix wildcard scoped');
sys_assert(!sys_permission_granted(['system.view'], 'notvalid'), 'invalid permission denied');
$effective = sys_effective_permissions(
    ['editor' => ['media.view', 'translations.manage'], 'viewer' => ['media.view', 'flags.view']],
    ['editor', 'viewer']
);
sys_assert_eq(['flags.view', 'media.view', 'translations.manage'], $effective, 'effective permissions merged+sorted');
sys_assert_eq(['*'], sys_effective_permissions([], ['owner']), 'owner effective is star');
$catalogue = sys_permission_catalogue();
$flat = array_merge(...array_values($catalogue));
sys_assert(count($flat) === count(array_unique($flat)), 'permission catalogue unique');
foreach ($flat as $perm) { sys_assert(sys_valid_permission($perm), "catalogue perm valid: $perm"); }
/* --- Feature flags --- */
$base = ['flag_key' => 'test.flag', 'is_enabled' => 1, 'rollout_percent' => 100, 'environment' => 'all'];
sys_assert(sys_flag_eval($base), 'flag on at 100%');
sys_assert(!sys_flag_eval(['is_enabled' => 0] + $base), 'flag off when disabled');
sys_assert(!sys_flag_eval(['rollout_percent' => 0] + $base), 'flag off at 0% rollout');
sys_assert(sys_flag_bucket('test.flag', 'user-1') === sys_flag_bucket('test.flag', 'user-1'), 'bucket deterministic');
$bucket = sys_flag_bucket('test.flag', 'user-1');
sys_assert($bucket >= 0 && $bucket <= 99, 'bucket in range');
sys_assert(!sys_flag_eval(['starts_at' => '2999-01-01 00:00:00'] + $base), 'flag before start off');
sys_assert(!sys_flag_eval(['ends_at' => '2000-01-01 00:00:00'] + $base), 'flag after end off');
sys_assert(!sys_flag_eval(['environment' => 'staging'] + $base, ['environment' => 'production']), 'flag env mismatch off');
sys_assert(sys_flag_eval(['environment' => 'staging'] + $base, ['environment' => 'staging']), 'flag env match on');
sys_assert(!sys_flag_eval(['allow_roles' => 'admin,owner'] + $base, ['role' => 'editor']), 'allow_roles blocks editor');
sys_assert(sys_flag_eval(['allow_roles' => 'admin,owner'] + $base, ['role' => 'admin']), 'allow_roles allows admin');
sys_assert(!sys_flag_eval(['deny_roles' => ['editor']] + $base, ['role' => 'editor']), 'deny_roles blocks');
$hits = 0;
for ($i = 0; $i < 1000; $i++) {
    if (sys_flag_eval(['rollout_percent' => 25] + $base, ['subject' => 'user-' . $i])) { $hits++; }
}
sys_assert($hits > 180 && $hits < 320, "25% rollout roughly distributes ($hits/1000)");
/* --- Rate limiting --- */
$now = 1700000123;
$windowStart = $now - ($now % 60);
$decision = sys_rate_decide([$windowStart, $windowStart + 1], 3, 60, $now);
sys_assert($decision['allowed'], 'rate allows under limit');
sys_assert_eq(0, $decision['remaining'], 'rate remaining after this hit');
sys_assert_eq($windowStart + 60, $decision['reset_at'], 'rate reset at window end');
$blocked = sys_rate_decide(array_fill(0, 3, $windowStart), 3, 60, $now);
sys_assert(!$blocked['allowed'], 'rate blocks at limit');
sys_assert($blocked['retry_after'] > 0 && $blocked['retry_after'] <= 60, 'rate retry_after sane');
$old = sys_rate_decide([$windowStart - 3600], 1, 60, $now);
sys_assert($old['allowed'], 'old hits outside window ignored');
/* --- Cron --- */
sys_assert(sys_cron_valid('* * * * *'), 'cron every minute valid');
sys_assert(sys_cron_valid('0 3 * * 1'), 'cron weekly valid');
sys_assert(sys_cron_valid('*/15 9-17 * * 1-5'), 'cron step+range valid');
sys_assert(!sys_cron_valid('* * * *'), 'cron 4 fields invalid');
sys_assert(!sys_cron_valid('61 * * * *'), 'cron minute 61 invalid');
sys_assert(!sys_cron_valid('0 25 * * *'), 'cron hour 25 invalid');
sys_assert(!sys_cron_valid('a b c d e'), 'cron letters invalid');
$monday9 = strtotime('2026-12-28 09:00:00'); // a Monday
sys_assert(sys_cron_match('0 9 * * 1', $monday9), 'cron matches Monday 09:00');
sys_assert(!sys_cron_match('0 9 * * 2', $monday9), 'cron rejects Tuesday expr on Monday');
sys_assert(sys_cron_match('0 9 28 * 2', $monday9), 'cron dom/dow OR semantics');
$next = sys_cron_next('0 * * * *', strtotime('2026-12-28 09:30:00'));
sys_assert_eq('2026-12-28 10:00', date('Y-m-d H:i', $next), 'cron next hourly');
$nextDaily = sys_cron_next('15 3 * * *', strtotime('2026-12-28 04:00:00'));
sys_assert_eq('2026-12-29 03:15', date('Y-m-d H:i', $nextDaily), 'cron next daily rolls over');
sys_assert_eq(null, sys_cron_next('bad expr'), 'cron next invalid null');
sys_assert_eq(30, sys_backoff_seconds(1), 'backoff attempt 1');
sys_assert_eq(60, sys_backoff_seconds(2), 'backoff attempt 2');
sys_assert_eq(3600, sys_backoff_seconds(20), 'backoff capped');
/* --- API keys + scopes + webhook signatures --- */
[$plain, $prefix, $hash] = sys_api_key_generate();
sys_assert(str_starts_with($plain, 'mvk_' . $prefix . '_'), 'api key format');
sys_assert_eq($prefix, sys_api_key_prefix($plain), 'api key prefix parse');
sys_assert_eq(hash('sha256', $plain), $hash, 'api key hash is sha256');
sys_assert(sys_api_key_verify($plain, $hash), 'api key verifies');
sys_assert(!sys_api_key_verify($plain . 'x', $hash), 'tampered key rejected');
sys_assert(!sys_api_key_verify('garbage', $hash), 'garbage key rejected');
sys_assert_eq(null, sys_api_key_prefix('mvk_short'), 'bad prefix null');
[$plain2] = sys_api_key_generate();
sys_assert($plain !== $plain2, 'api keys unique');
sys_assert(sys_scope_allowed(['projects.read'], 'projects.read'), 'scope allowed');
sys_assert(!sys_scope_allowed(['projects.read'], 'stats.read'), 'scope denied');
sys_assert(sys_scope_allowed(['*'], 'stats.read'), 'star scope allowed');
[$secretPlain, $secretHash] = sys_webhook_secret_generate();
sys_assert(str_starts_with($secretPlain, 'whsec_'), 'webhook secret format');
$body = '{"event":"test.ping"}';
$ts = 1700000000;
$sig = sys_webhook_signature($secretHash, $body, $ts);
sys_assert(sys_webhook_signature_verify($secretHash, $body, $sig, 300, $ts + 60), 'webhook signature verifies');
sys_assert(!sys_webhook_signature_verify($secretHash, $body . 'x', $sig, 300, $ts), 'webhook tampered body rejected');
sys_assert(!sys_webhook_signature_verify($secretHash, $body, $sig, 300, $ts + 10000), 'webhook stale signature rejected');
sys_assert(!sys_webhook_signature_verify($secretHash, $body, 'garbage', 300, $ts), 'webhook garbage header rejected');
/* --- Safe paths + mime --- */
sys_assert_eq('assets/uploads/a.jpg', sys_safe_relative_path('assets/uploads/a.jpg'), 'safe upload path');
sys_assert_eq('assets/css/style.css', sys_safe_relative_path('/assets/css/style.css'), 'leading slash normalised');
sys_assert_eq(null, sys_safe_relative_path('assets/../config.php'), 'traversal rejected');
sys_assert_eq(null, sys_safe_relative_path('../config.php'), 'parent path rejected');
sys_assert_eq(null, sys_safe_relative_path('config.php'), 'non-assets path rejected');
sys_assert_eq(null, sys_safe_relative_path('assets\\uploads\\a.jpg'), 'backslash rejected');
sys_assert_eq(null, sys_safe_relative_path('assets/.hidden'), 'dotfile rejected');
sys_assert_eq(null, sys_safe_relative_path('C:/xampp/htdocs'), 'windows abs rejected');
sys_assert_eq('image/jpeg', sys_mime_for_ext('JPG'), 'mime jpg');
sys_assert_eq('application/octet-stream', sys_mime_for_ext('xyz'), 'mime fallback');
sys_assert_eq('image', sys_media_kind('image/png'), 'media kind image');
sys_assert_eq('document', sys_media_kind('application/pdf'), 'media kind document');
/* --- Translations --- */
$langAll = sys_lang_all();
foreach (sys_langs() as $code) {
    sys_assert(count($langAll[$code]) >= 80, "lang $code has 80+ keys (" . count($langAll[$code]) . ')');
}
sys_assert_eq(array_keys($langAll['en']), array_keys($langAll['ku']), 'ku keys match en keys');
sys_assert_eq(array_keys($langAll['en']), array_keys($langAll['ar']), 'ar keys match en keys');
sys_assert(sys_t('title', 'en') !== 'title', 'sys_t resolves en');
sys_assert(sys_t('title', 'ku') !== 'title', 'sys_t resolves ku');
sys_assert_eq('no.such.key', sys_t('no.such.key', 'en'), 'sys_t unknown returns key');
/* --- Health summary (pure part) --- */
$summary = sys_health_summary([
    ['status' => 'ok'], ['status' => 'ok'], ['status' => 'warn'],
]);
sys_assert_eq('degraded', $summary['status'], 'health degraded with warn');
sys_assert_eq('down', sys_health_summary([['status' => 'fail']])['status'], 'health down with fail');
sys_assert_eq('operational', sys_health_summary([['status' => 'ok']])['status'], 'health operational');
/* --- Schema + files integrity --- */
$schema = (string)file_get_contents(__DIR__ . '/schema.sql');
foreach (sys_tables() as $table) {
    sys_assert(str_contains($schema, "CREATE TABLE IF NOT EXISTS $table"), "schema creates $table");
}
sys_assert(str_contains($schema, 'utf8mb4_unicode_ci'), 'schema collation');
sys_assert(!preg_match('/password/i', $schema), 'schema has no password column');
foreach (['index.php', 'admin.php', 'api.php', 'lib.php', 'lang.php', 'module.css', 'module.js', 'README.md'] as $file) {
    sys_assert(is_file(__DIR__ . '/' . $file), "file exists: $file");
}
$admin = (string)file_get_contents(__DIR__ . '/admin.php');
sys_assert(str_contains($admin, "empty(\$_SESSION['admin_id'])"), 'admin auth gate present');
sys_assert(str_contains($admin, '../../admin/login.php'), 'admin login redirect present');
sys_assert(str_contains($admin, 'csrf_check'), 'admin CSRF check present');
$api = (string)file_get_contents(__DIR__ . '/api.php');
sys_assert(str_contains($api, 'X-API-Key') || str_contains($api, 'HTTP_X_API_KEY'), 'api key header present');
sys_assert(str_contains($api, 'sys_rate_limit_hit'), 'api rate limit present');
$lib = (string)file_get_contents(__DIR__ . '/lib.php');
sys_assert(!preg_match('/\$_(GET|POST|REQUEST)\[[^\]]+\][^;]*SELECT/i', $lib), 'no raw request input in SQL');
echo "\nSystem module tests: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
