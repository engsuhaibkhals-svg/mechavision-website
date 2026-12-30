<?php
/**
 * Mechavision System — admin panel. * Roles + permission matrix, feature flags, translations manager,
 * media/file registries, scheduler + queue, webhooks + deliveries, * API keys (hash-only, shown once), extended audit viewer, backup
 * registry, health checks and notifications centre. * Auth: $_SESSION['admin_id'] (core admin login). CSRF on every POST.
 * Permission checks via sys_can() with owner lockout guard. */
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$lang = current_lang();
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$t = static fn(string $key): string => sys_t($key, $lang);
$tabs = [
    'dashboard', 'health', 'roles', 'matrix', 'flags', 'translations', 'media', 'files', 'schedules', 'queue', 'webhooks', 'apikeys',
    'audit', 'backups', 'notifications',
];
$tab = in_array($_GET['tab'] ?? '', $tabs, true) ? (string)$_GET['tab'] : 'dashboard';
$dbReady = sys_db_ready();
function sys_admin_redirect(string $tab, string $type, string $message): void
{
    $_SESSION['sys_flash'] = ['type' => $type, 'msg' => $message];
    header('Location: admin.php?tab=' . urlencode($tab) . '&lang=' . urlencode(current_lang()));
    exit;
}
function sys_admin_require(string $permission, string $tab): void
{
    if (!sys_can($permission)) {
        sys_admin_redirect($tab, 'bad', sys_t('permission_denied'));
    }
}
function sys_post_str(string $name, int $max = 500): string
{
    return substr(trim((string)($_POST[$name] ?? '')), 0, $max);
}
function sys_post_int(string $name, int $default = 0): int
{
    return is_numeric($_POST[$name] ?? null) ? (int)$_POST[$name] : $default;
}
function sys_post_bool(string $name): int
{
    return !empty($_POST[$name]) ? 1 : 0;
}
function sys_post_datetime(string $name): ?string
{
    $value = sys_post_str($name, 30);
    if ($value === '') {
        return null;
    }
    $ts = strtotime($value);
    return $ts === false ? null : date('Y-m-d H:i:s', $ts);
}
/* ================================================================== */
/* POST actions                                                        */
/* ================================================================== */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (function_exists('csrf_check')) {
        csrf_check();
    } elseif (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
    $action = sys_post_str('action', 60);
    $id = sys_post_int('id');
    if (!$dbReady && !in_array($action, ['health_run'], true)) {
        sys_admin_redirect($tab, 'warn', $t('missing_tables'));
    }
    switch ($action) {
        /* ---------- Roles & permissions ---------- */
        case 'role_save':
            sys_admin_require('roles.manage', 'roles');
            $slug = strtolower(sys_post_str('slug', 60));
            if (!sys_valid_slug($slug)) {
                sys_admin_redirect('roles', 'bad', $t('invalid_key_format'));
            }
            $params = [$slug, sys_post_str('name_ku', 120), sys_post_str('name_ar', 120), sys_post_str('name_en', 120),
                sys_post_str('desc_ku', 255), sys_post_str('desc_ar', 255), sys_post_str('desc_en', 255), sys_post_bool('is_active')];
            if ($id > 0) {
                $existing = sys_fetch_one('SELECT slug, is_system FROM mv_sys_roles WHERE id = ?', [$id]);
                if ($existing !== null && (int)$existing['is_system'] === 1) {
                    $params[0] = (string)$existing['slug']; // system slugs are immutable
                }
                sys_exec('UPDATE mv_sys_roles SET slug=?, name_ku=?, name_ar=?, name_en=?, desc_ku=?, desc_ar=?, desc_en=?, is_active=? WHERE id=?',
                    [...$params, $id]);
                sys_audit('role.updated', 'role', (string)$id);
            } else {
                sys_exec('INSERT INTO mv_sys_roles (slug, name_ku, name_ar, name_en, desc_ku, desc_ar, desc_en, is_active) VALUES (?,?,?,?,?,?,?,?)', $params);
                sys_audit('role.created', 'role', $slug);
            }
            sys_fire_event('role.changed', ['slug' => $slug]);
            sys_admin_redirect('roles', 'ok', $t('success_saved'));
        case 'role_delete':
            sys_admin_require('roles.manage', 'roles');
            $role = sys_fetch_one('SELECT slug, is_system FROM mv_sys_roles WHERE id = ?', [$id]);
            if ($role === null || (int)$role['is_system'] === 1) {
                sys_admin_redirect('roles', 'bad', $t('error_invalid'));
            }
            sys_exec('DELETE FROM mv_sys_roles WHERE id = ?', [$id]);
            sys_audit('role.deleted', 'role', (string)$role['slug'], [], 'warning');
            sys_admin_redirect('roles', 'ok', $t('success_deleted'));
        case 'permission_save':
            sys_admin_require('permissions.manage', 'roles');
            $permKey = strtolower(sys_post_str('perm_key', 100));
            if (!sys_valid_permission($permKey) || $permKey === '*') {
                sys_admin_redirect('roles', 'bad', $t('invalid_key_format'));
            }
            $group = strtolower(sys_post_str('group_name', 60)) ?: explode('.', $permKey)[0];
            if ($id > 0) {
                sys_exec('UPDATE mv_sys_permissions SET perm_key=?, group_name=?, name_ku=?, name_ar=?, name_en=? WHERE id=?',
                    [$permKey, $group, sys_post_str('name_ku', 120), sys_post_str('name_ar', 120), sys_post_str('name_en', 120), $id]);
            } else {
                sys_exec('INSERT INTO mv_sys_permissions (perm_key, group_name, name_ku, name_ar, name_en) VALUES (?,?,?,?,?)',
                    [$permKey, $group, sys_post_str('name_ku', 120), sys_post_str('name_ar', 120), sys_post_str('name_en', 120)]);
            }
            sys_audit('permission.saved', 'permission', $permKey);
            sys_admin_redirect('roles', 'ok', $t('success_saved'));
        case 'permission_delete':
            sys_admin_require('permissions.manage', 'roles');
            $perm = sys_fetch_one('SELECT perm_key, is_system FROM mv_sys_permissions WHERE id = ?', [$id]);
            if ($perm === null || (int)$perm['is_system'] === 1) {
                sys_admin_redirect('roles', 'bad', $t('error_invalid'));
            }
            sys_exec('DELETE FROM mv_sys_permissions WHERE id = ?', [$id]);
            sys_audit('permission.deleted', 'permission', (string)$perm['perm_key'], [], 'warning');
            sys_admin_redirect('roles', 'ok', $t('success_deleted'));
        case 'matrix_save':
            sys_admin_require('permissions.manage', 'matrix');
            $grants = is_array($_POST['grant'] ?? null) ? $_POST['grant'] : [];
            $roles = sys_fetch_all("SELECT id, slug FROM mv_sys_roles WHERE slug <> 'owner'");
            $validPermIds = array_map('intval', array_column(sys_fetch_all('SELECT id FROM mv_sys_permissions'), 'id'));
            foreach ($roles as $role) {
                $roleId = (int)$role['id'];
                $wanted = [];
                foreach ((array)($grants[$roleId] ?? []) as $permId) {
                    if (in_array((int)$permId, $validPermIds, true)) {
                        $wanted[] = (int)$permId;
                    }
                }
                sys_exec('DELETE FROM mv_sys_role_permissions WHERE role_id = ?', [$roleId]);
                foreach (array_unique($wanted) as $permId) {
                    sys_exec('INSERT IGNORE INTO mv_sys_role_permissions (role_id, permission_id) VALUES (?,?)', [$roleId, $permId]);
                }
            }
            sys_audit('matrix.updated', 'role_permissions', '', ['roles' => count($roles)]);
            sys_fire_event('role.changed', ['matrix' => true]);
            sys_admin_redirect('matrix', 'ok', $t('success_saved'));
        case 'admin_role_assign':
            sys_admin_require('roles.manage', 'roles');
            $adminId = sys_post_int('admin_id');
            $roleId = sys_post_int('role_id');
            if ($adminId <= 0 || $roleId <= 0) {
                sys_admin_redirect('roles', 'bad', $t('error_invalid'));
            }
            sys_exec('INSERT IGNORE INTO mv_sys_admin_roles (admin_id, role_id, assigned_by) VALUES (?,?,?)', [$adminId, $roleId, (int)$_SESSION['admin_id']]);
            sys_audit('admin_role.assigned', 'admin', (string)$adminId, ['role_id' => $roleId]);
            sys_admin_redirect('roles', 'ok', $t('success_saved'));
        case 'admin_role_unassign':
            sys_admin_require('roles.manage', 'roles');
            sys_exec('DELETE FROM mv_sys_admin_roles WHERE admin_id = ? AND role_id = ?', [sys_post_int('admin_id'), sys_post_int('role_id')]);
            sys_audit('admin_role.unassigned', 'admin', (string)sys_post_int('admin_id'), [], 'warning');
            sys_admin_redirect('roles', 'ok', $t('success_deleted'));
        /* ---------- Feature flags ---------- */
        case 'flag_save':
            sys_admin_require('flags.manage', 'flags');
            $flagKey = strtolower(sys_post_str('flag_key', 80));
            if (!sys_valid_key($flagKey)) {
                sys_admin_redirect('flags', 'bad', $t('invalid_key_format'));
            }
            $params = [$flagKey, sys_post_str('name_ku', 140), sys_post_str('name_ar', 140), sys_post_str('name_en', 140),
                sys_post_str('desc_ku', 255), sys_post_str('desc_ar', 255), sys_post_str('desc_en', 255), sys_post_bool('is_enabled'), sys_post_bool('is_public'),
                sys_clamp_int($_POST['rollout_percent'] ?? 100, 0, 100, 100), sys_post_str('environment', 30) ?: 'all',
                implode(',', sys_parse_list(sys_post_str('allow_roles', 255))), implode(',', sys_parse_list(sys_post_str('deny_roles', 255))),
                sys_post_datetime('starts_at'), sys_post_datetime('ends_at')];
            if ($id > 0) {
                sys_exec('UPDATE mv_sys_flags SET flag_key=?, name_ku=?, name_ar=?, name_en=?, desc_ku=?, desc_ar=?, desc_en=?,
                          is_enabled=?, is_public=?, rollout_percent=?, environment=?, allow_roles=?, deny_roles=?, starts_at=?, ends_at=? WHERE id=?',
                    [...$params, $id]);
            } else {
                sys_exec('INSERT INTO mv_sys_flags (flag_key, name_ku, name_ar, name_en, desc_ku, desc_ar, desc_en,
                          is_enabled, is_public, rollout_percent, environment, allow_roles, deny_roles, starts_at, ends_at)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $params);
            }
            sys_audit('flag.saved', 'flag', $flagKey, ['enabled' => $params[7]]);
            sys_fire_event('flag.changed', ['flag' => $flagKey, 'enabled' => (bool)$params[7]]);
            sys_admin_redirect('flags', 'ok', $t('success_saved'));
        case 'flag_toggle':
            sys_admin_require('flags.manage', 'flags');
            sys_exec('UPDATE mv_sys_flags SET is_enabled = 1 - is_enabled WHERE id = ?', [$id]);
            $flag = sys_fetch_one('SELECT flag_key, is_enabled FROM mv_sys_flags WHERE id = ?', [$id]);
            sys_audit('flag.toggled', 'flag', (string)($flag['flag_key'] ?? $id));
            sys_fire_event('flag.changed', ['flag' => (string)($flag['flag_key'] ?? ''), 'enabled' => (bool)($flag['is_enabled'] ?? false)]);
            sys_admin_redirect('flags', 'ok', $t('success_saved'));
        case 'flag_delete':
            sys_admin_require('flags.manage', 'flags');
            sys_exec('DELETE FROM mv_sys_flags WHERE id = ?', [$id]);
            sys_audit('flag.deleted', 'flag', (string)$id, [], 'warning');
            sys_admin_redirect('flags', 'ok', $t('success_deleted'));
        /* ---------- Translations ---------- */
        case 'trans_save':
            sys_admin_require('translations.manage', 'translations');
            $transKey = strtolower(sys_post_str('trans_key', 120));
            if (!sys_valid_key($transKey)) {
                sys_admin_redirect('translations', 'bad', $t('invalid_key_format'));
            }
            $group = strtolower(sys_post_str('group_name', 60)) ?: 'system';
            $values = [sys_post_str('value_ku', 5000), sys_post_str('value_ar', 5000), sys_post_str('value_en', 5000)];
            if ($id > 0) {
                sys_exec('UPDATE mv_sys_translations SET trans_key=?, group_name=?, value_ku=?, value_ar=?, value_en=?, note=?, updated_by=? WHERE id=?',
                    [$transKey, $group, ...$values, sys_post_str('note', 255), (int)$_SESSION['admin_id'], $id]);
            } else {
                sys_exec('INSERT INTO mv_sys_translations (trans_key, group_name, value_ku, value_ar, value_en, note, updated_by)
                          VALUES (?,?,?,?,?,?,?)
                          ON DUPLICATE KEY UPDATE group_name=VALUES(group_name), value_ku=VALUES(value_ku),
                            value_ar=VALUES(value_ar), value_en=VALUES(value_en), note=VALUES(note), updated_by=VALUES(updated_by)',
                    [$transKey, $group, ...$values, sys_post_str('note', 255), (int)$_SESSION['admin_id']]);
            }
            sys_audit('translation.saved', 'translation', $transKey);
            sys_fire_event('translation.changed', ['key' => $transKey]);
            sys_admin_redirect('translations', 'ok', $t('success_saved'));
        case 'trans_delete':
            sys_admin_require('translations.manage', 'translations');
            sys_exec('DELETE FROM mv_sys_translations WHERE id = ?', [$id]);
            sys_audit('translation.deleted', 'translation', (string)$id, [], 'warning');
            sys_admin_redirect('translations', 'ok', $t('success_deleted'));
        case 'trans_seed':
            sys_admin_require('translations.manage', 'translations');
            $all = sys_lang_all();
            $keys = array_keys($all['en'] ?? []);
            $imported = 0;
            foreach ($keys as $key) {
                $ok = sys_exec( 'INSERT IGNORE INTO mv_sys_translations (trans_key, group_name, value_ku, value_ar, value_en, updated_by)
                     VALUES (?,?,?,?,?,?)', ['system.' . $key, 'system', $all['ku'][$key] ?? '', $all['ar'][$key] ?? '', $all['en'][$key] ?? '',
                     (int)$_SESSION['admin_id']]
                );
                if ($ok) {
                    $imported++;
                }
            }
            sys_audit('translation.seeded', 'translation', '', ['keys' => $imported]);
            sys_admin_redirect('translations', 'ok', $t('success_saved') . ' (' . $imported . ')');
        /* ---------- Media / files registries ---------- */
        case 'media_scan':
            sys_admin_require('media.manage', 'media');
            $count = sys_register_scan(sys_scan_assets('assets/uploads'), 'mv_sys_media');
            sys_audit('media.scanned', 'media', '', ['registered' => $count]);
            sys_fire_event('media.registered', ['count' => $count]);
            sys_admin_redirect('media', 'ok', $t('success_saved') . ' (' . $count . ')');
        case 'media_alt_save':
            sys_admin_require('media.manage', 'media');
            sys_exec('UPDATE mv_sys_media SET alt_ku=?, alt_ar=?, alt_en=? WHERE id=?',
                [sys_post_str('alt_ku', 190), sys_post_str('alt_ar', 190), sys_post_str('alt_en', 190), $id]);
            sys_admin_redirect('media', 'ok', $t('success_saved'));
        case 'media_delete':
            sys_admin_require('media.manage', 'media');
            // Registry row only — the file on disk is never deleted here.
            sys_exec('DELETE FROM mv_sys_media WHERE id = ?', [$id]);
            sys_audit('media.registry_deleted', 'media', (string)$id, [], 'warning');
            sys_admin_redirect('media', 'ok', $t('success_deleted'));
        case 'files_scan':
            sys_admin_require('files.manage', 'files');
            $count = sys_register_scan(sys_scan_assets('assets'), 'mv_sys_files');
            sys_audit('files.scanned', 'files', '', ['registered' => $count]);
            sys_admin_redirect('files', 'ok', $t('success_saved') . ' (' . $count . ')');
        case 'files_delete':
            sys_admin_require('files.manage', 'files');
            sys_exec('DELETE FROM mv_sys_files WHERE id = ?', [$id]);
            sys_audit('files.registry_deleted', 'files', (string)$id, [], 'warning');
            sys_admin_redirect('files', 'ok', $t('success_deleted'));
        /* ---------- Scheduler + queue ---------- */
        case 'schedule_save':
            sys_admin_require('schedules.manage', 'schedules');
            $cron = sys_post_str('cron_expr', 80);
            $handler = sys_post_str('handler', 60);
            $payload = sys_post_str('payload_json', 5000);
            if (!sys_cron_valid($cron)) {
                sys_admin_redirect('schedules', 'bad', $t('invalid_cron'));
            }
            if (!in_array($handler, sys_job_handlers(), true) || !sys_json_valid($payload)) {
                sys_admin_redirect('schedules', 'bad', $t('error_invalid'));
            }
            $nextTs = sys_cron_next($cron);
            $params = [sys_post_str('name', 140), $cron, $handler, $payload !== '' ? $payload : '{}',
                sys_clamp_int($_POST['max_attempts'] ?? 3, 1, 10, 3), sys_post_bool('is_active'), $nextTs ? date('Y-m-d H:i:s', $nextTs) : null];
            if ($id > 0) {
                sys_exec('UPDATE mv_sys_schedules SET name=?, cron_expr=?, handler=?, payload_json=?, max_attempts=?, is_active=?, next_run_at=? WHERE id=?',
                    [...$params, $id]);
            } else {
                sys_exec('INSERT INTO mv_sys_schedules (name, cron_expr, handler, payload_json, max_attempts, is_active, next_run_at)
                          VALUES (?,?,?,?,?,?,?)', $params);
            }
            sys_audit('schedule.saved', 'schedule', $params[0]);
            sys_admin_redirect('schedules', 'ok', $t('success_saved'));
        case 'schedule_delete':
            sys_admin_require('schedules.manage', 'schedules');
            sys_exec('DELETE FROM mv_sys_schedules WHERE id = ?', [$id]);
            sys_audit('schedule.deleted', 'schedule', (string)$id, [], 'warning');
            sys_admin_redirect('schedules', 'ok', $t('success_deleted'));
        case 'schedule_run_due':
            sys_admin_require('jobs.run', 'schedules');
            $fired = sys_run_due_schedules();
            $processed = sys_process_queue(20);
            sys_audit('schedule.run_due', 'schedule', '', ['fired' => $fired, 'processed' => $processed]);
            sys_admin_redirect('schedules', 'ok', $t('success_saved') . " ($fired / {$processed['done']})");
        case 'job_enqueue':
            sys_admin_require('jobs.manage', 'queue');
            $type = sys_post_str('job_type', 60);
            $payloadRaw = sys_post_str('payload_json', 5000);
            if (!in_array($type, sys_job_handlers(), true) || !sys_json_valid($payloadRaw)) {
                sys_admin_redirect('queue', 'bad', $t('error_invalid'));
            }
            $jobId = sys_enqueue($type, sys_json_decode_safe($payloadRaw), sys_post_datetime('run_at'), sys_clamp_int($_POST['max_attempts'] ?? 3, 1, 10, 3),
                sys_clamp_int($_POST['priority'] ?? 5, 1, 10, 5));
            sys_audit('job.enqueued', 'job', (string)$jobId, ['type' => $type]);
            sys_admin_redirect('queue', $jobId ? 'ok' : 'bad', $jobId ? $t('success_saved') . ' #' . $jobId : $t('error_invalid'));
        case 'job_process':
            sys_admin_require('jobs.run', 'queue');
            $result = sys_process_queue(sys_clamp_int($_POST['limit'] ?? 10, 1, 100, 10));
            sys_audit('queue.processed', 'job', '', $result);
            sys_admin_redirect('queue', 'ok',
                $t('process_queue') . ": {$result['processed']} · done {$result['done']} · failed {$result['failed']} · retried {$result['retried']}");
        case 'job_cancel':
            sys_admin_require('jobs.manage', 'queue');
            sys_exec("UPDATE mv_sys_jobs SET status='cancelled', finished_at=NOW() WHERE id=? AND status='pending'", [$id]);
            sys_audit('job.cancelled', 'job', (string)$id, [], 'warning');
            sys_admin_redirect('queue', 'ok', $t('success_saved'));
        case 'job_retry':
            sys_admin_require('jobs.manage', 'queue');
            sys_exec("UPDATE mv_sys_jobs SET status='pending', attempts=0, run_at=NOW(), error='' WHERE id=? AND status IN ('failed','cancelled')", [$id]);
            sys_audit('job.retried', 'job', (string)$id);
            sys_admin_redirect('queue', 'ok', $t('success_saved'));
        case 'job_delete':
            sys_admin_require('jobs.manage', 'queue');
            sys_exec('DELETE FROM mv_sys_jobs WHERE id = ?', [$id]);
            sys_audit('job.deleted', 'job', (string)$id, [], 'warning');
            sys_admin_redirect('queue', 'ok', $t('success_deleted'));
        /* ---------- Webhooks ---------- */
        case 'webhook_save':
            sys_admin_require('webhooks.manage', 'webhooks');
            $url = sys_post_str('url', 500);
            if (!sys_valid_url($url)) {
                sys_admin_redirect('webhooks', 'bad', $t('invalid_url'));
            }
            $events = array_values(array_intersect(sys_parse_list(sys_post_str('events', 500)), [...sys_webhook_events(), '*']));
            if ($events === []) {
                $events = ['test.ping'];
            }
            if ($id > 0) {
                sys_exec('UPDATE mv_sys_webhooks SET name=?, url=?, events=?, is_active=? WHERE id=?',
                    [sys_post_str('name', 140), $url, implode(',', $events), sys_post_bool('is_active'), $id]);
                sys_audit('webhook.updated', 'webhook', (string)$id);
            } else {
                [$secretPlain, $secretHash] = sys_webhook_secret_generate();
                sys_exec('INSERT INTO mv_sys_webhooks (name, url, events, secret_hash, is_active) VALUES (?,?,?,?,?)',
                    [sys_post_str('name', 140), $url, implode(',', $events), $secretHash, sys_post_bool('is_active')]);
                $_SESSION['sys_secret_once'] = ['kind' => 'webhook', 'value' => $secretPlain];
                sys_audit('webhook.created', 'webhook', sys_post_str('name', 140));
            }
            sys_admin_redirect('webhooks', 'ok', $t('success_saved'));
        case 'webhook_rotate':
            sys_admin_require('webhooks.manage', 'webhooks');
            [$secretPlain, $secretHash] = sys_webhook_secret_generate();
            sys_exec('UPDATE mv_sys_webhooks SET secret_hash = ? WHERE id = ?', [$secretHash, $id]);
            $_SESSION['sys_secret_once'] = ['kind' => 'webhook', 'value' => $secretPlain];
            sys_audit('webhook.secret_rotated', 'webhook', (string)$id, [], 'warning');
            sys_admin_redirect('webhooks', 'ok', $t('success_saved'));
        case 'webhook_test':
            sys_admin_require('webhooks.test', 'webhooks');
            $result = sys_deliver_webhook($id, 'test.ping', ['from' => 'admin', 'at' => date('c')]);
            sys_audit('webhook.tested', 'webhook', (string)$id, ['status' => $result['status_code']]);
            sys_admin_redirect('webhooks', $result['ok'] ? 'ok' : 'warn',
                $t('test_ping') . ': HTTP ' . $result['status_code'] . ' (' . $result['duration_ms'] . ' ms)');
        case 'webhook_delete':
            sys_admin_require('webhooks.manage', 'webhooks');
            sys_exec('DELETE FROM mv_sys_webhooks WHERE id = ?', [$id]);
            sys_audit('webhook.deleted', 'webhook', (string)$id, [], 'warning');
            sys_admin_redirect('webhooks', 'ok', $t('success_deleted'));
        /* ---------- API keys ---------- */
        case 'apikey_generate':
            sys_admin_require('api.keys', 'apikeys');
            $scopes = array_values(array_intersect(sys_parse_list(sys_post_str('scopes', 500)), sys_api_scopes()));
            if ($scopes === []) {
                $scopes = ['projects.read'];
            }
            [$plain, $prefix, $hash] = sys_api_key_generate();
            $ok = sys_exec( 'INSERT INTO mv_sys_api_keys (name, key_prefix, key_hash, scopes, rate_per_minute, expires_at, created_by)
                 VALUES (?,?,?,?,?,?,?)', [sys_post_str('name', 140) ?: 'API key', $prefix, $hash, implode(',', $scopes),
                 sys_clamp_int($_POST['rate_per_minute'] ?? 60, 1, 10000, 60), sys_post_datetime('expires_at'), (int)$_SESSION['admin_id']]
            );
            if (!$ok) {
                sys_admin_redirect('apikeys', 'bad', $t('error_invalid'));
            }
            $_SESSION['sys_secret_once'] = ['kind' => 'apikey', 'value' => $plain];
            sys_audit('api.key_created', 'api_key', $prefix, ['scopes' => $scopes]);
            sys_fire_event('api.key_created', ['prefix' => $prefix]);
            sys_admin_redirect('apikeys', 'ok', $t('success_saved'));
        case 'apikey_toggle':
            sys_admin_require('api.keys', 'apikeys');
            sys_exec('UPDATE mv_sys_api_keys SET is_active = 1 - is_active WHERE id = ?', [$id]);
            sys_audit('api.key_toggled', 'api_key', (string)$id, [], 'warning');
            sys_fire_event('api.key_revoked', ['id' => $id]);
            sys_admin_redirect('apikeys', 'ok', $t('success_saved'));
        case 'apikey_delete':
            sys_admin_require('api.keys', 'apikeys');
            sys_exec('DELETE FROM mv_sys_api_keys WHERE id = ?', [$id]);
            sys_audit('api.key_deleted', 'api_key', (string)$id, [], 'warning');
            sys_admin_redirect('apikeys', 'ok', $t('success_deleted'));
        /* ---------- Audit / backups / notifications / health ---------- */
        case 'audit_purge':
            sys_admin_require('system.audit', 'audit');
            $days = sys_clamp_int($_POST['days'] ?? 90, 7, 3650, 90);
            try {
                $st = db()->prepare('DELETE FROM mv_sys_audit WHERE created_at < (NOW() - INTERVAL ? DAY)');
                $st->bindValue(1, $days, PDO::PARAM_INT);
                $st->execute();
                $purged = $st->rowCount();
            } catch (Throwable $ex) {
                $purged = 0;
            }
            sys_audit('audit.purged', 'audit', '', ['days' => $days, 'rows' => $purged], 'warning');
            sys_admin_redirect('audit', 'ok', $t('success_deleted') . ' (' . $purged . ')');
        case 'backup_create':
            sys_admin_require('system.backup', 'backups');
            $backup = sys_backup_create(sys_post_str('note', 255));
            sys_admin_redirect('backups', $backup ? 'ok' : 'bad', $backup ? $t('success_saved') . ' ' . $backup['name'] : $t('error_invalid'));
        case 'backup_delete':
            sys_admin_require('system.backup', 'backups');
            sys_exec('DELETE FROM mv_sys_backups WHERE id = ?', [$id]);
            sys_audit('backup.deleted', 'backup', (string)$id, [], 'warning');
            sys_admin_redirect('backups', 'ok', $t('success_deleted'));
        case 'notif_create':
            sys_admin_require('notifications.manage', 'notifications');
            $level = in_array($_POST['level'] ?? '', ['info', 'warning', 'critical'], true) ? (string)$_POST['level'] : 'info';
            sys_notify(sys_post_str('title', 190), sys_post_str('message', 1000), $level, sys_post_str('target', 60) ?: 'admins', sys_post_str('link', 255));
            sys_audit('notification.created', 'notification', sys_post_str('title', 190));
            sys_admin_redirect('notifications', 'ok', $t('success_saved'));
        case 'notif_read':
            sys_admin_require('notifications.view', 'notifications');
            sys_exec('UPDATE mv_sys_notifications SET is_read = 1, read_at = NOW() WHERE id = ?', [$id]);
            sys_admin_redirect('notifications', 'ok', $t('success_saved'));
        case 'notif_read_all':
            sys_admin_require('notifications.view', 'notifications');
            sys_exec("UPDATE mv_sys_notifications SET is_read = 1, read_at = NOW() WHERE target = 'admins' AND is_read = 0");
            sys_admin_redirect('notifications', 'ok', $t('success_saved'));
        case 'notif_delete':
            sys_admin_require('notifications.manage', 'notifications');
            sys_exec('DELETE FROM mv_sys_notifications WHERE id = ?', [$id]);
            sys_admin_redirect('notifications', 'ok', $t('success_deleted'));
        case 'health_run':
            sys_admin_require('system.health', 'health');
            $checks = sys_health_checks(true);
            $summary = sys_health_summary($checks);
            sys_audit('health.run', 'health', $summary['status'], $summary);
            if ($summary['status'] !== 'operational') {
                sys_notify('Health: ' . $summary['status'], $summary['ok'] . '/' . $summary['total'] . ' checks ok',
                    $summary['status'] === 'down' ? 'critical' : 'warning');
                sys_fire_event('system.health_changed', $summary);
            }
            sys_admin_redirect('health', $summary['status'] === 'operational' ? 'ok' : 'warn', $t('health') . ': ' . $summary['status']);
        default:
            sys_admin_redirect($tab, 'bad', $t('error_invalid'));
    }
}
/* ================================================================== */
/* View helpers                                                        */
/* ================================================================== */
$flash = $_SESSION['sys_flash'] ?? null;
unset($_SESSION['sys_flash']);
$secretOnce = $_SESSION['sys_secret_once'] ?? null;
unset($_SESSION['sys_secret_once']);
$stats = sys_stats();
$unread = $stats['notifications_unread'];
function sys_csrf(): string
{
    return function_exists('csrf_field')
        ? csrf_field()
        : '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf'] ?? '') . '">';
}
function sys_field(string $label, string $name, string $value = '', string $type = 'text', bool $required = false): void
{
    echo '<div class="sys-field"><label for="f-' . e($name) . '">' . e($label) . ($required ? ' *' : '') . '</label>';
    echo '<input id="f-' . e($name) . '" type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"'
        . ($required ? ' required' : '') . '></div>';
}
function sys_textarea(string $label, string $name, string $value = ''): void
{
    echo '<div class="sys-field"><label for="f-' . e($name) . '">' . e($label) . '</label>';
    echo '<textarea id="f-' . e($name) . '" name="' . e($name) . '">' . e($value) . '</textarea></div>';
}
function sys_select(string $label, string $name, array $options, string $selected = ''): void
{
    echo '<div class="sys-field"><label for="f-' . e($name) . '">' . e($label) . '</label>';
    echo '<select id="f-' . e($name) . '" name="' . e($name) . '">';
    foreach ($options as $value => $text) {
        echo '<option value="' . e((string)$value) . '"' . ((string)$value === $selected ? ' selected' : '') . '>' . e((string)$text) . '</option>';
    }
    echo '</select></div>';
}
function sys_checkbox(string $label, string $name, bool $checked): void
{
    echo '<label class="sys-check"><input type="checkbox" name="' . e($name) . '" value="1"'
        . ($checked ? ' checked' : '') . '> ' . e($label) . '</label>';
}
function sys_delete_form(string $action, int $id, string $confirm): void
{
    echo '<form class="sys-inline" method="post" data-confirm="' . e($confirm) . '">';
    echo sys_csrf();
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
    echo '<input type="hidden" name="id" value="' . $id . '">';
    echo '<button class="sys-btn sys-btn-sm sys-btn-danger" type="submit">' . e(sys_t('delete')) . '</button></form>';
}
function sys_action_form(string $action, int $id, string $label, string $class = ''): void
{
    echo '<form class="sys-inline" method="post">';
    echo sys_csrf();
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
    echo '<input type="hidden" name="id" value="' . $id . '">';
    echo '<button class="sys-btn sys-btn-sm ' . e($class) . '" type="submit">' . e($label) . '</button></form> ';
}
function sys_status_pill(string $status): string
{
    $map = [
        'operational' => 'sys-pill-ok', 'ok' => 'sys-pill-ok', 'done' => 'sys-pill-ok',
        'degraded' => 'sys-pill-warn', 'warn' => 'sys-pill-warn', 'pending' => 'sys-pill-warn',
        'running' => 'sys-pill-warn', 'down' => 'sys-pill-bad', 'fail' => 'sys-pill-bad', 'failed' => 'sys-pill-bad', 'cancelled' => 'sys-pill-bad',
    ];
    $labelKey = 'st_' . $status;
    $label = sys_t($labelKey) !== $labelKey ? sys_t($labelKey) : $status;
    return '<span class="sys-pill ' . e($map[$status] ?? '') . '">' . e($label) . '</span>';
}
function sys_local_name(array $row, string $lang): string
{
    $value = trim((string)($row['name_' . $lang] ?? ''));
    return $value !== '' ? $value : (string)($row['name_en'] ?? '');
}
$tabLabels = [
    'dashboard' => $t('dashboard'), 'health' => $t('health'), 'roles' => $t('roles'),
    'matrix' => $t('matrix'), 'flags' => $t('flags'), 'translations' => $t('translations'),
    'media' => $t('media'), 'files' => $t('files'), 'schedules' => $t('schedules'),
    'queue' => $t('queue'), 'webhooks' => $t('webhooks'), 'apikeys' => $t('api_keys'),
    'audit' => $t('audit'), 'backups' => $t('backups'), 'notifications' => $t('notifications'),
];
$editId = sys_clamp_int($_GET['edit'] ?? 0, 0, PHP_INT_MAX, 0);
$search = substr(trim((string)($_GET['q'] ?? '')), 0, 120);
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head> <meta charset="UTF-8"> <meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t('title')) ?> — <?= e($t('admin_panel')) ?></title>
<link rel="stylesheet" href="module.css"> </head> <body class="sys-body"> <div class="sys-wrap"> <header class="sys-top"> <div class="sys-brand">
      <div class="sys-eye" aria-hidden="true"></div> <div>
        <h1><?= e($t('title')) ?></h1>
        <p><?= e($t('subtitle')) ?></p>
      </div> </div> <div class="sys-actions">
      <nav class="sys-lang" aria-label="<?= e($t('language')) ?>">
        <?php foreach (sys_langs() as $code): ?>
          <a href="?tab=<?= e($tab) ?>&lang=<?= e($code) ?>" class="<?= $code === $lang ? 'on' : '' ?>"><?= e(strtoupper($code)) ?></a>
        <?php endforeach; ?>
      </nav>
      <a class="sys-btn" href="index.php?lang=<?= e($lang) ?>"><?= e($t('status')) ?></a>
      <a class="sys-btn" href="../../admin/index.php"><?= e($t('admin_panel')) ?></a>
    </div> </header> <nav class="sys-tabs">
    <?php foreach ($tabLabels as $key => $label): ?>
      <a href="?tab=<?= e($key) ?>&lang=<?= e($lang) ?>" class="<?= $key === $tab ? 'on' : '' ?>">
        <?= e($label) ?><?php if ($key === 'notifications' && $unread > 0): ?><span class="sys-badge"><?= e((string)$unread) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <?php if ($flash): ?>
    <div class="sys-alert sys-alert-<?= e($flash['type'] === 'ok' ? 'ok' : ($flash['type'] === 'warn' ? 'warn' : 'bad')) ?>"><?= e($flash['msg']) ?></div>
  <?php endif; ?>
  <?php if ($secretOnce): ?>
    <div class="sys-alert sys-alert-warn">
      <strong><?= e($secretOnce['kind'] === 'apikey' ? $t('key_once') : $t('new_secret_once')) ?></strong>
      <div class="sys-secret" id="sys-secret-once"><?= e($secretOnce['value']) ?></div>
      <p><button class="sys-btn sys-btn-sm" type="button" data-copy-target="#sys-secret-once" data-copied="<?= e($t('copied')) ?>"><?= e($t('copy')) ?></button></p>
    </div>
  <?php endif; ?>
  <?php if (!$dbReady): ?>
    <div class="sys-alert sys-alert-warn">
      <?= e($t('missing_tables')) ?>
      <span class="sys-mono">modules/system/schema.sql</span> </div>
  <?php endif; ?>
<?php if ($tab === 'dashboard'): ?>
  <?php $checks = sys_health_checks(false); $summary = sys_health_summary($checks); ?>
  <section class="sys-panel" data-health-hero
           data-label-operational="<?= e($t('operational')) ?>"
           data-label-degraded="<?= e($t('degraded')) ?>"
           data-label-down="<?= e($t('down')) ?>">
    <div class="sys-status-hero"> <div>
        <div class="sys-muted sys-small"><?= e($t('health')) ?></div>
        <div class="sys-status-big">
          <span class="sys-dot <?= e(['operational' => 'sys-dot-ok', 'degraded' => 'sys-dot-warn', 'down' => 'sys-dot-bad'][$summary['status']]) ?>" data-health-dot></span>
          <span data-health-status><?= e($t($summary['status'])) ?></span>
        </div>
        <div class="sys-muted sys-small"><?= e($summary['ok'] . '/' . $summary['total']) ?> · <?= e($t('checked_at')) ?> <span class="sys-mono" data-health-checked><?= e(date('Y-m-d H:i:s')) ?></span></div>
      </div> <div style="margin-inline-start:auto" class="sys-actions">
        <button class="sys-btn" type="button" data-health-refresh><?= e($t('refresh')) ?></button>
        <form class="sys-inline" method="post"><?= sys_csrf() ?>
          <input type="hidden" name="action" value="health_run">
          <button class="sys-btn sys-btn-red" type="submit"><?= e($t('health_run')) ?></button>
        </form> </div> </div> </section> <div class="sys-grid">
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['roles']) ?></div><div class="sys-stat-label"><?= e($t('roles_count')) ?></div><div class="sys-stat-sub"><?= e((string)$stats['permissions']) ?> <?= e($t('permissions')) ?></div></div>
    <div class="sys-card"><div class="sys-stat"><?= e($stats['flags_enabled'] . '/' . $stats['flags_total']) ?></div><div class="sys-stat-label"><?= e($t('flags_enabled')) ?></div></div>
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['translations']) ?></div><div class="sys-stat-label"><?= e($t('translations')) ?></div></div>
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['media']) ?></div><div class="sys-stat-label"><?= e($t('media_count')) ?></div><div class="sys-stat-sub"><?= e((string)$stats['files']) ?> <?= e($t('files')) ?></div></div>
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['queue_pending']) ?></div><div class="sys-stat-label"><?= e($t('queue_depth')) ?></div><div class="sys-stat-sub"><?= e((string)$stats['queue_failed']) ?> <?= e($t('failed_jobs')) ?></div></div>
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['webhooks']) ?></div><div class="sys-stat-label"><?= e($t('webhooks')) ?></div><div class="sys-stat-sub"><?= e((string)$stats['webhook_failures_24h']) ?> <?= e($t('webhook_failures')) ?> (24h)</div></div>
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['api_keys_active']) ?></div><div class="sys-stat-label"><?= e($t('keys_active')) ?></div></div>
    <div class="sys-card"><div class="sys-stat"><?= e((string)$stats['backups']) ?></div><div class="sys-stat-label"><?= e($t('backups')) ?></div><div class="sys-stat-sub"><?= e($t('last_backup')) ?>: <?= e($stats['last_backup'] ? (string)$stats['last_backup'] : $t('never')) ?></div></div>
  </div> <div class="sys-grid-2"> <section class="sys-panel">
      <h2><?= e($t('recent_notifications')) ?></h2>
      <?php $recent = sys_table_ready('mv_sys_notifications')
          ? sys_fetch_all("SELECT * FROM mv_sys_notifications WHERE target='admins' ORDER BY id DESC LIMIT 6") : []; ?>
      <?php if ($recent === []): ?><p class="sys-muted"><?= e($t('none')) ?></p><?php endif; ?>
      <?php foreach ($recent as $note): ?>
        <div class="<?= empty($note['is_read']) ? 'sys-unread' : '' ?>" style="padding:8px 10px">
          <strong><?= e($note['title']) ?></strong>
          <span class="sys-pill <?= $note['level'] === 'critical' ? 'sys-pill-bad' : ($note['level'] === 'warning' ? 'sys-pill-warn' : 'sys-pill-ok') ?>"><?= e($t('level_' . $note['level'])) ?></span>
          <div class="sys-muted sys-small"><?= e($note['message']) ?> · <?= e(sys_time_ago((string)$note['created_at'])) ?></div>
        </div>
      <?php endforeach; ?>
    </section> <section class="sys-panel">
      <h2><?= e($t('recent_audit')) ?></h2>
      <?php $recentAudit = sys_table_ready('mv_sys_audit')
          ? sys_fetch_all('SELECT * FROM mv_sys_audit ORDER BY id DESC LIMIT 8') : []; ?>
      <?php if ($recentAudit === []): ?><p class="sys-muted"><?= e($t('none')) ?></p><?php endif; ?>
      <table class="sys-table" style="min-width:0"> <tbody>
        <?php foreach ($recentAudit as $row): ?>
          <tr><td class="sys-mono"><?= e($row['action']) ?></td><td><?= e($row['actor']) ?></td>
              <td class="sys-muted"><?= e(sys_time_ago((string)$row['created_at'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody> </table> </section> </div>
<?php elseif ($tab === 'health'): ?>
  <?php $checks = sys_health_checks(false); $summary = sys_health_summary($checks); ?>
  <section class="sys-panel"> <div class="sys-toolbar">
      <h2 style="margin:0"><?= e($t('health')) ?> — <?= sys_status_pill($summary['status']) ?></h2>
      <form method="post"><?= sys_csrf() ?>
        <input type="hidden" name="action" value="health_run">
        <button class="sys-btn sys-btn-red" type="submit"><?= e($t('health_run')) ?></button>
      </form> </div> <table class="sys-table">
      <thead><tr><th><?= e($t('check')) ?></th><th><?= e($t('result')) ?></th><th><?= e($t('details')) ?></th><th><?= e($t('latency')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($checks as $check): ?>
        <tr>
          <td><?= e($check['label']) ?> <span class="sys-mono sys-muted"><?= e($check['key']) ?></span></td>
          <td><?= sys_status_pill($check['status']) ?></td>
          <td><?= e($check['detail']) ?></td>
          <td class="sys-mono"><?= e(sys_format_ms((float)$check['duration_ms'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody> </table>
    <h3><?= e($t('last_run')) ?></h3>
    <?php $runs = sys_table_ready('mv_sys_health_runs')
        ? sys_fetch_all('SELECT * FROM mv_sys_health_runs ORDER BY id DESC LIMIT 10') : []; ?>
    <?php if ($runs === []): ?><p class="sys-muted"><?= e($t('none')) ?></p><?php endif; ?>
    <table class="sys-table">
      <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('status')) ?></th><th>OK / Warn / Fail</th></tr></thead>
      <tbody>
      <?php foreach ($runs as $run): ?>
        <tr><td class="sys-mono"><?= e($run['created_at']) ?></td><td><?= sys_status_pill((string)$run['status']) ?></td>
            <td class="sys-mono"><?= e($run['ok_count'] . ' / ' . $run['warn_count'] . ' / ' . $run['fail_count']) ?></td></tr>
      <?php endforeach; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'roles'): ?>
  <?php
    $roles = sys_table_ready('mv_sys_roles') ? sys_fetch_all('SELECT * FROM mv_sys_roles ORDER BY id') : [];
    $permissions = sys_table_ready('mv_sys_permissions')
        ? sys_fetch_all('SELECT * FROM mv_sys_permissions ORDER BY group_name, perm_key') : [];
    $editRole = $editId ? sys_fetch_one('SELECT * FROM mv_sys_roles WHERE id = ?', [$editId]) : null;
    $editPerm = isset($_GET['edit_perm']) ? sys_fetch_one('SELECT * FROM mv_sys_permissions WHERE id = ?', [(int)$_GET['edit_perm']]) : null;
    $assignments = sys_table_ready('mv_sys_admin_roles')
        ? sys_fetch_all('SELECT ar.admin_id, ar.role_id, r.slug FROM mv_sys_admin_roles ar JOIN mv_sys_roles r ON r.id = ar.role_id ORDER BY ar.admin_id') : [];
    $admins = sys_table_ready('admins') ? sys_fetch_all('SELECT id, username, role FROM admins ORDER BY id') : [];
  ?>
  <section class="sys-panel">
    <h2><?= e($editRole ? $t('edit') : $t('add')) ?> — <?= e($t('role')) ?></h2>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="role_save">
      <input type="hidden" name="id" value="<?= e((string)($editRole['id'] ?? 0)) ?>">
      <?php sys_field($t('key') . ' (slug)', 'slug', (string)($editRole['slug'] ?? ''), 'text', true); ?>
      <?php sys_field($t('name_ku'), 'name_ku', (string)($editRole['name_ku'] ?? '')); ?>
      <?php sys_field($t('name_ar'), 'name_ar', (string)($editRole['name_ar'] ?? '')); ?>
      <?php sys_field($t('name_en'), 'name_en', (string)($editRole['name_en'] ?? '')); ?>
      <?php sys_field($t('desc_ku'), 'desc_ku', (string)($editRole['desc_ku'] ?? '')); ?>
      <?php sys_field($t('desc_ar'), 'desc_ar', (string)($editRole['desc_ar'] ?? '')); ?>
      <?php sys_field($t('desc_en'), 'desc_en', (string)($editRole['desc_en'] ?? '')); ?>
      <?php sys_checkbox($t('active'), 'is_active', $editRole === null || !empty($editRole['is_active'])); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button>
      <?php if ($editRole): ?><a class="sys-btn" href="?tab=roles&lang=<?= e($lang) ?>"><?= e($t('cancel')) ?></a><?php endif; ?></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('key')) ?></th><th><?= e($t('name')) ?></th><th><?= e($t('description')) ?></th><th><?= e($t('status')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($roles as $role): ?>
        <tr>
          <td class="sys-mono"><?= e($role['slug']) ?><?= (int)$role['is_system'] ? ' <span class="sys-pill">' . e($t('is_system')) . '</span>' : '' ?></td>
          <td><?= e(sys_local_name($role, $lang)) ?></td>
          <td class="sys-muted"><?= e(trim((string)($role['desc_' . $lang] ?? '')) ?: (string)$role['desc_en']) ?></td>
          <td><span class="sys-pill <?= $role['is_active'] ? 'sys-pill-ok' : 'sys-pill-warn' ?>"><?= e($role['is_active'] ? $t('active') : $t('inactive')) ?></span></td>
          <td>
            <a class="sys-btn sys-btn-sm" href="?tab=roles&edit=<?= e((string)$role['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('edit')) ?></a>
            <?php if (!(int)$role['is_system']): sys_delete_form('role_delete', (int)$role['id'], $t('confirm_delete')); endif; ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($roles === []): ?><tr><td colspan="5" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section> <section class="sys-panel">
    <h2><?= e($t('assign')) ?> — <?= e($t('admin_id')) ?> → <?= e($t('role')) ?></h2>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="admin_role_assign">
      <?php
        $adminOptions = [];
        foreach ($admins as $admin) { $adminOptions[$admin['id']] = '#' . $admin['id'] . ' ' . $admin['username'] . ' (' . $admin['role'] . ')'; }
        if ($adminOptions === []) { $adminOptions = [(string)($_SESSION['admin_id'] ?? 1) => '#' . (string)($_SESSION['admin_id'] ?? 1)]; }
        sys_select($t('admin_id'), 'admin_id', $adminOptions);
        $roleOptions = [];
        foreach ($roles as $role) { $roleOptions[$role['id']] = $role['slug'] . ' — ' . sys_local_name($role, $lang); }
        sys_select($t('role'), 'role_id', $roleOptions);
      ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('assign')) ?></button></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('admin_id')) ?></th><th><?= e($t('role')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($assignments as $assignment): ?>
        <tr><td class="sys-mono">#<?= e((string)$assignment['admin_id']) ?></td><td class="sys-mono"><?= e($assignment['slug']) ?></td>
        <td><form class="sys-inline" method="post"><?= sys_csrf() ?>
          <input type="hidden" name="action" value="admin_role_unassign">
          <input type="hidden" name="admin_id" value="<?= e((string)$assignment['admin_id']) ?>">
          <input type="hidden" name="role_id" value="<?= e((string)$assignment['role_id']) ?>">
          <button class="sys-btn sys-btn-sm sys-btn-danger" type="submit"><?= e($t('delete')) ?></button></form></td></tr>
      <?php endforeach; ?>
      <?php if ($assignments === []): ?><tr><td colspan="3" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section> <section class="sys-panel">
    <h2><?= e($editPerm ? $t('edit') : $t('add')) ?> — <?= e($t('permission')) ?></h2>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="permission_save">
      <input type="hidden" name="id" value="<?= e((string)($editPerm['id'] ?? 0)) ?>">
      <?php sys_field($t('key'), 'perm_key', (string)($editPerm['perm_key'] ?? ''), 'text', true); ?>
      <?php sys_field($t('group'), 'group_name', (string)($editPerm['group_name'] ?? '')); ?>
      <?php sys_field($t('name_ku'), 'name_ku', (string)($editPerm['name_ku'] ?? '')); ?>
      <?php sys_field($t('name_ar'), 'name_ar', (string)($editPerm['name_ar'] ?? '')); ?>
      <?php sys_field($t('name_en'), 'name_en', (string)($editPerm['name_en'] ?? '')); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('group')) ?></th><th><?= e($t('key')) ?></th><th><?= e($t('name')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($permissions as $perm): ?>
        <tr><td class="sys-mono"><?= e($perm['group_name']) ?></td><td class="sys-mono"><?= e($perm['perm_key']) ?></td>
            <td><?= e(sys_local_name($perm, $lang)) ?></td>
            <td><a class="sys-btn sys-btn-sm" href="?tab=roles&edit_perm=<?= e((string)$perm['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('edit')) ?></a>
            <?php if (!(int)$perm['is_system']): sys_delete_form('permission_delete', (int)$perm['id'], $t('confirm_delete')); endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if ($permissions === []): ?><tr><td colspan="4" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'matrix'): ?>
  <?php
    $roles = sys_table_ready('mv_sys_roles') ? sys_fetch_all('SELECT * FROM mv_sys_roles ORDER BY id') : [];
    $permissions = sys_table_ready('mv_sys_permissions')
        ? sys_fetch_all('SELECT * FROM mv_sys_permissions ORDER BY group_name, perm_key') : [];
    $granted = [];
    if (sys_table_ready('mv_sys_role_permissions')) {
        foreach (sys_fetch_all('SELECT role_id, permission_id FROM mv_sys_role_permissions') as $row) {
            $granted[(int)$row['role_id']][(int)$row['permission_id']] = true;
        }
    }
  ?>
  <section class="sys-panel">
    <h2><?= e($t('matrix')) ?></h2>
    <p class="sys-muted sys-small"><?= e($t('owner_only_note')) ?></p>
    <form method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="matrix_save">
      <div class="sys-toolbar"> <span class="sys-alert sys-alert-warn" data-matrix-dirty hidden style="margin:0">
          <?= e($t('unsaved')) ?>: <strong data-dirty-count>0</strong>
        </span>
        <button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button>
      </div> <table class="sys-table sys-matrix" data-matrix> <thead> <tr>
            <th><?= e($t('permission')) ?></th>
            <?php foreach ($roles as $role): ?>
              <th style="text-align:center">
                <?= e(sys_local_name($role, $lang)) ?><br>
                <span class="sys-mono sys-muted"><?= e($role['slug']) ?></span><br>
                <?php if ($role['slug'] !== 'owner'): ?>
                  <label class="sys-small"><input type="checkbox" data-toggle-role="<?= e((string)$role['id']) ?>"> <?= e($t('toggle_all')) ?></label>
                <?php endif; ?>
              </th>
            <?php endforeach; ?>
            <th></th> </tr> </thead> <tbody>
        <?php $lastGroup = null; foreach ($permissions as $perm): ?>
          <?php if ($perm['group_name'] !== $lastGroup): $lastGroup = $perm['group_name']; ?>
            <tr class="sys-group-row"><td colspan="<?= e((string)(count($roles) + 2)) ?>"><?= e($lastGroup) ?></td></tr>
          <?php endif; ?>
          <tr>
            <td><span class="sys-mono"><?= e($perm['perm_key']) ?></span><br>
                <span class="sys-muted sys-small"><?= e(sys_local_name($perm, $lang)) ?></span></td>
            <?php foreach ($roles as $role): ?>
              <td class="sys-matrix-cell">
                <?php if ($role['slug'] === 'owner'): ?>
                  <input type="checkbox" checked disabled aria-label="owner">
                <?php else: ?>
                  <input type="checkbox" name="grant[<?= e((string)$role['id']) ?>][]" value="<?= e((string)$perm['id']) ?>"
                         data-role="<?= e((string)$role['id']) ?>" data-perm="<?= e((string)$perm['id']) ?>"
                         <?= !empty($granted[(int)$role['id']][(int)$perm['id']]) ? 'checked' : '' ?>>
                <?php endif; ?>
              </td>
            <?php endforeach; ?>
            <td><button class="sys-btn sys-btn-sm" type="button" data-toggle-row="<?= e((string)$perm['id']) ?>"><?= e($t('toggle_all')) ?></button></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($permissions === []): ?><tr><td class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
        </tbody> </table>
      <p><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button></p>
    </form> </section>
<?php elseif ($tab === 'flags'): ?>
  <?php
    $flags = sys_table_ready('mv_sys_flags')
        ? sys_fetch_all('SELECT * FROM mv_sys_flags WHERE flag_key LIKE ? ORDER BY flag_key', ['%' . $search . '%']) : [];
    $edit = $editId ? sys_fetch_one('SELECT * FROM mv_sys_flags WHERE id = ?', [$editId]) : null;
  ?>
  <section class="sys-panel">
    <h2><?= e($edit ? $t('edit') : $t('add')) ?> — <?= e($t('flags')) ?></h2>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="flag_save">
      <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? 0)) ?>">
      <?php sys_field($t('key'), 'flag_key', (string)($edit['flag_key'] ?? ''), 'text', true); ?>
      <?php sys_field($t('name_ku'), 'name_ku', (string)($edit['name_ku'] ?? '')); ?>
      <?php sys_field($t('name_ar'), 'name_ar', (string)($edit['name_ar'] ?? '')); ?>
      <?php sys_field($t('name_en'), 'name_en', (string)($edit['name_en'] ?? '')); ?>
      <?php sys_field($t('desc_ku'), 'desc_ku', (string)($edit['desc_ku'] ?? '')); ?>
      <?php sys_field($t('desc_ar'), 'desc_ar', (string)($edit['desc_ar'] ?? '')); ?>
      <?php sys_field($t('desc_en'), 'desc_en', (string)($edit['desc_en'] ?? '')); ?>
      <div class="sys-field">
        <label for="f-rollout"><?= e($t('rollout')) ?></label>
        <input id="f-rollout" type="number" name="rollout_percent" min="0" max="100"
               value="<?= e((string)($edit['rollout_percent'] ?? 100)) ?>">
        <input type="range" min="0" max="100" value="<?= e((string)($edit['rollout_percent'] ?? 100)) ?>"
               data-rollout-range="#f-rollout" aria-label="<?= e($t('rollout')) ?>">
      </div>
      <?php sys_select($t('environment'), 'environment', ['all' => 'all', 'production' => 'production', 'staging' => 'staging', 'development' => 'development'],
          (string)($edit['environment'] ?? 'all')); ?>
      <?php sys_field('allow_roles', 'allow_roles', (string)($edit['allow_roles'] ?? '')); ?>
      <?php sys_field('deny_roles', 'deny_roles', (string)($edit['deny_roles'] ?? '')); ?>
      <?php sys_field($t('run_at') . ' ≥', 'starts_at', $edit['starts_at'] ? date('Y-m-d\TH:i', strtotime((string)$edit['starts_at'])) : '', 'datetime-local'); ?>
      <?php sys_field($t('expires'), 'ends_at', $edit['ends_at'] ? date('Y-m-d\TH:i', strtotime((string)$edit['ends_at'])) : '', 'datetime-local'); ?>
      <?php sys_checkbox($t('enabled'), 'is_enabled', $edit !== null && !empty($edit['is_enabled'])); ?>
      <?php sys_checkbox($t('is_public'), 'is_public', $edit !== null && !empty($edit['is_public'])); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button>
      <?php if ($edit): ?><a class="sys-btn" href="?tab=flags&lang=<?= e($lang) ?>"><?= e($t('cancel')) ?></a><?php endif; ?></div>
    </form> <div class="sys-toolbar"> <form method="get">
        <input type="hidden" name="tab" value="flags"><input type="hidden" name="lang" value="<?= e($lang) ?>">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e($t('search_placeholder')) ?>">
        <button class="sys-btn" type="submit"><?= e($t('search')) ?></button>
      </form>
      <span class="sys-muted"><?= e($t('total')) ?>: <?= e((string)count($flags)) ?></span>
    </div> <table class="sys-table">
      <thead><tr><th><?= e($t('key')) ?></th><th><?= e($t('name')) ?></th><th><?= e($t('status')) ?></th>
      <th><?= e($t('rollout')) ?></th><th><?= e($t('environment')) ?></th><th><?= e($t('is_public')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($flags as $flag): ?>
        <tr>
          <td class="sys-mono"><?= e($flag['flag_key']) ?></td>
          <td><?= e(sys_local_name($flag, $lang)) ?><div class="sys-muted sys-small"><?= e(trim((string)($flag['desc_' . $lang] ?? '')) ?: (string)$flag['desc_en']) ?></div></td>
          <td><span class="sys-pill <?= $flag['is_enabled'] ? 'sys-pill-ok' : 'sys-pill-warn' ?>"><?= e($flag['is_enabled'] ? $t('enabled') : $t('disabled')) ?></span></td>
          <td><div class="sys-progress"><span style="width:<?= e((string)(int)$flag['rollout_percent']) ?>%"></span></div>
              <span class="sys-small sys-muted"><?= e((string)(int)$flag['rollout_percent']) ?>%</span></td>
          <td class="sys-mono"><?= e($flag['environment']) ?></td>
          <td><?= e($flag['is_public'] ? $t('yes') : $t('no')) ?></td>
          <td>
            <?php sys_action_form('flag_toggle', (int)$flag['id'], $flag['is_enabled'] ? $t('disabled') : $t('enabled')); ?>
            <a class="sys-btn sys-btn-sm" href="?tab=flags&edit=<?= e((string)$flag['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('edit')) ?></a>
            <?php sys_delete_form('flag_delete', (int)$flag['id'], $t('confirm_delete')); ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($flags === []): ?><tr><td colspan="7" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'translations'): ?>
  <?php
    $groupFilter = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($_GET['group'] ?? '')));
    $where = 'WHERE (trans_key LIKE ? OR value_ku LIKE ? OR value_ar LIKE ? OR value_en LIKE ?)';
    $params = array_fill(0, 4, '%' . $search . '%');
    if ($groupFilter !== '') { $where .= ' AND group_name = ?'; $params[] = $groupFilter; }
    $rows = sys_table_ready('mv_sys_translations')
        ? sys_fetch_all("SELECT * FROM mv_sys_translations $where ORDER BY group_name, trans_key LIMIT 200", $params) : [];
    $groups = sys_table_ready('mv_sys_translations')
        ? array_column(sys_fetch_all('SELECT DISTINCT group_name FROM mv_sys_translations ORDER BY group_name'), 'group_name') : [];
    $edit = $editId ? sys_fetch_one('SELECT * FROM mv_sys_translations WHERE id = ?', [$editId]) : null;
    $coverage = sys_translation_coverage();
  ?>
  <section class="sys-panel">
    <h2><?= e($t('translations')) ?> — <?= e($t('coverage')) ?></h2>
    <div class="sys-grid">
      <?php foreach (sys_langs() as $code): ?>
        <div class="sys-card">
          <div class="sys-stat"><?= e((string)$coverage[$code]) ?>%</div>
          <div class="sys-stat-label"><?= e(strtoupper($code)) ?> · <?= e((string)$coverage['total']) ?> <?= e($t('total')) ?></div>
          <div class="sys-progress"><span style="width:<?= e((string)$coverage[$code]) ?>%"></span></div>
        </div>
      <?php endforeach; ?>
    </div>
    <form class="sys-inline" method="post"><?= sys_csrf() ?>
      <input type="hidden" name="action" value="trans_seed">
      <button class="sys-btn" type="submit"><?= e($t('scan')) ?>: lang.php → DB</button>
    </form> </section> <section class="sys-panel">
    <h2><?= e($edit ? $t('edit') : $t('add')) ?> — <?= e($t('translation_key')) ?></h2>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="trans_save">
      <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? 0)) ?>">
      <?php sys_field($t('translation_key'), 'trans_key', (string)($edit['trans_key'] ?? ''), 'text', true); ?>
      <?php sys_field($t('group'), 'group_name', (string)($edit['group_name'] ?? 'system')); ?>
      <?php sys_textarea($t('value_ku'), 'value_ku', (string)($edit['value_ku'] ?? '')); ?>
      <?php sys_textarea($t('value_ar'), 'value_ar', (string)($edit['value_ar'] ?? '')); ?>
      <?php sys_textarea($t('value_en'), 'value_en', (string)($edit['value_en'] ?? '')); ?>
      <?php sys_field($t('note'), 'note', (string)($edit['note'] ?? '')); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button>
      <?php if ($edit): ?><a class="sys-btn" href="?tab=translations&lang=<?= e($lang) ?>"><?= e($t('cancel')) ?></a><?php endif; ?></div>
    </form> <div class="sys-toolbar"> <form method="get">
        <input type="hidden" name="tab" value="translations"><input type="hidden" name="lang" value="<?= e($lang) ?>">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e($t('search_placeholder')) ?>">
        <select name="group">
          <option value=""><?= e($t('all')) ?> — <?= e($t('group')) ?></option>
          <?php foreach ($groups as $group): ?>
            <option value="<?= e($group) ?>" <?= $group === $groupFilter ? 'selected' : '' ?>><?= e($group) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="sys-btn" type="submit"><?= e($t('filter')) ?></button>
      </form>
      <span class="sys-muted"><?= e($t('total')) ?>: <?= e((string)count($rows)) ?></span>
    </div> <table class="sys-table">
      <thead><tr><th><?= e($t('group')) ?></th><th><?= e($t('translation_key')) ?></th><th>KU</th><th>AR</th><th>EN</th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td class="sys-mono"><?= e($row['group_name']) ?></td>
          <td class="sys-mono"><?= e($row['trans_key']) ?></td>
          <td><?= e(mb_strimwidth((string)$row['value_ku'], 0, 60, '…')) ?></td>
          <td><?= e(mb_strimwidth((string)$row['value_ar'], 0, 60, '…')) ?></td>
          <td><?= e(mb_strimwidth((string)$row['value_en'], 0, 60, '…')) ?></td>
          <td><a class="sys-btn sys-btn-sm" href="?tab=translations&edit=<?= e((string)$row['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('edit')) ?></a>
          <?php sys_delete_form('trans_delete', (int)$row['id'], $t('confirm_delete')); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($rows === []): ?><tr><td colspan="6" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'media' || $tab === 'files'): ?>
  <?php
    $isMedia = $tab === 'media';
    $table = $isMedia ? 'mv_sys_media' : 'mv_sys_files';
    $rows = sys_table_ready($table)
        ? sys_fetch_all("SELECT * FROM `$table` WHERE path LIKE ? ORDER BY path LIMIT 300", ['%' . $search . '%']) : [];
    $liveScan = $isMedia ? sys_scan_assets('assets/uploads', 100) : [];
    $totalBytes = 0;
    foreach ($rows as $row) { $totalBytes += (int)$row['size_bytes']; }
  ?>
  <section class="sys-panel"> <div class="sys-toolbar">
      <h2 style="margin:0"><?= e($isMedia ? $t('media') : $t('files')) ?>
        <span class="sys-muted sys-small">(<?= e((string)count($rows)) ?> · <?= e(sys_format_bytes($totalBytes)) ?>)</span></h2>
      <form method="post"><?= sys_csrf() ?>
        <input type="hidden" name="action" value="<?= e($isMedia ? 'media_scan' : 'files_scan') ?>">
        <button class="sys-btn sys-btn-red" type="submit"><?= e($t('scan')) ?></button>
      </form> </div>
    <p class="sys-muted sys-small"><?= e($t('file_manager_note')) ?></p>
    <div class="sys-toolbar"> <form method="get">
        <input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="lang" value="<?= e($lang) ?>">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e($t('search_placeholder')) ?>"
               data-filter-table="#sys-files-table">
        <button class="sys-btn" type="submit"><?= e($t('search')) ?></button>
      </form> </div> <table class="sys-table" id="sys-files-table">
      <thead><tr><?php if ($isMedia): ?><th></th><?php endif; ?><th><?= e($t('path')) ?></th><th><?= e($t('kind')) ?></th>
      <th><?= e($t('mime')) ?></th><th><?= e($t('size')) ?></th><th><?= e($t('updated')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <?php if ($isMedia): ?>
            <td><?php if ($row['kind'] === 'image' && sys_safe_relative_path((string)$row['path'])): ?>
              <img class="sys-media-thumb" src="../../<?= e($row['path']) ?>" alt="<?= e(trim((string)($row['alt_' . $lang] ?? '')) ?: (string)$row['filename']) ?>" loading="lazy">
            <?php endif; ?></td>
          <?php endif; ?>
          <td class="sys-mono"><?= e($row['path']) ?>
            <?php if (!empty($row['width'])): ?><div class="sys-muted sys-small"><?= e($row['width'] . '×' . $row['height']) ?></div><?php endif; ?>
            <div class="sys-muted sys-small sys-mono"><?= e(substr((string)$row['checksum'], 0, 12)) ?>…</div>
          </td>
          <td><?= e($row['kind']) ?></td>
          <td class="sys-mono"><?= e($row['mime']) ?></td>
          <td><?= e(sys_format_bytes((int)$row['size_bytes'])) ?></td>
          <td class="sys-muted"><?= e($row['modified_at'] ? sys_time_ago((string)$row['modified_at']) : '—') ?></td>
          <td><?php sys_delete_form($isMedia ? 'media_delete' : 'files_delete', (int)$row['id'], $t('confirm_delete')); ?></td>
        </tr>
        <?php if ($isMedia): ?>
        <tr><td></td><td colspan="6"> <form class="sys-form" method="post" style="margin:0">
            <?= sys_csrf() ?><input type="hidden" name="action" value="media_alt_save">
            <input type="hidden" name="id" value="<?= e((string)$row['id']) ?>">
            <?php sys_field('alt KU', 'alt_ku', (string)$row['alt_ku']); ?>
            <?php sys_field('alt AR', 'alt_ar', (string)$row['alt_ar']); ?>
            <?php sys_field('alt EN', 'alt_en', (string)$row['alt_en']); ?>
            <div class="sys-form-actions"><button class="sys-btn sys-btn-sm" type="submit"><?= e($t('save')) ?></button></div>
          </form> </td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if ($rows === []): ?>
        <tr><td colspan="7" class="sys-muted"><?= e($t('none')) ?>
          <?php if ($isMedia && $liveScan !== []): ?>(<?= e((string)count($liveScan)) ?> <?= e($t('files')) ?> — <?= e($t('scan')) ?>)<?php endif; ?>
        </td></tr>
      <?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'schedules'): ?>
  <?php
    $schedules = sys_table_ready('mv_sys_schedules')
        ? sys_fetch_all('SELECT * FROM mv_sys_schedules ORDER BY is_active DESC, next_run_at ASC, id') : [];
    $edit = $editId ? sys_fetch_one('SELECT * FROM mv_sys_schedules WHERE id = ?', [$editId]) : null;
    $runs = sys_table_ready('mv_sys_job_runs')
        ? sys_fetch_all('SELECT r.*, s.name AS schedule_name FROM mv_sys_job_runs r LEFT JOIN mv_sys_schedules s ON s.id = r.schedule_id ORDER BY r.id DESC LIMIT 20') : [];
    $handlerOptions = array_combine(sys_job_handlers(), sys_job_handlers());
  ?>
  <section class="sys-panel"> <div class="sys-toolbar">
      <h2 style="margin:0"><?= e($edit ? $t('edit') : $t('add')) ?> — <?= e($t('schedules')) ?></h2>
      <form method="post"><?= sys_csrf() ?>
        <input type="hidden" name="action" value="schedule_run_due">
        <button class="sys-btn sys-btn-red" type="submit"><?= e($t('run_now')) ?> (due)</button>
      </form> </div> <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="schedule_save">
      <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? 0)) ?>">
      <?php sys_field($t('name'), 'name', (string)($edit['name'] ?? ''), 'text', true); ?>
      <?php sys_field($t('cron') . ' (min hour dom mon dow)', 'cron_expr', (string)($edit['cron_expr'] ?? '0 * * * *'), 'text', true); ?>
      <?php sys_select($t('handler'), 'handler', $handlerOptions, (string)($edit['handler'] ?? 'noop')); ?>
      <?php sys_field($t('attempts') . ' max', 'max_attempts', (string)($edit['max_attempts'] ?? 3), 'number'); ?>
      <?php sys_textarea($t('payload'), 'payload_json', (string)($edit['payload_json'] ?? '{}')); ?>
      <?php sys_checkbox($t('active'), 'is_active', $edit === null || !empty($edit['is_active'])); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button>
      <?php if ($edit): ?><a class="sys-btn" href="?tab=schedules&lang=<?= e($lang) ?>"><?= e($t('cancel')) ?></a><?php endif; ?></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('name')) ?></th><th><?= e($t('cron')) ?></th><th><?= e($t('handler')) ?></th>
      <th><?= e($t('status')) ?></th><th><?= e($t('last_run')) ?></th><th><?= e($t('next_run')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($schedules as $schedule): ?>
        <tr>
          <td><?= e($schedule['name']) ?></td>
          <td class="sys-mono"><?= e($schedule['cron_expr']) ?></td>
          <td class="sys-mono"><?= e($schedule['handler']) ?></td>
          <td><span class="sys-pill <?= $schedule['is_active'] ? 'sys-pill-ok' : 'sys-pill-warn' ?>"><?= e($schedule['is_active'] ? $t('active') : $t('inactive')) ?></span></td>
          <td class="sys-muted"><?= e($schedule['last_run_at'] ?: $t('never')) ?></td>
          <td class="sys-mono"><?= e($schedule['next_run_at'] ?: '—') ?></td>
          <td><a class="sys-btn sys-btn-sm" href="?tab=schedules&edit=<?= e((string)$schedule['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('edit')) ?></a>
          <?php sys_delete_form('schedule_delete', (int)$schedule['id'], $t('confirm_delete')); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($schedules === []): ?><tr><td colspan="7" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table>
    <h3><?= e($t('deliveries')) ?> / runs</h3>
    <table class="sys-table">
      <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('name')) ?></th><th>Job</th><th><?= e($t('status')) ?></th><th><?= e($t('output')) ?></th><th><?= e($t('duration')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($runs as $run): ?>
        <tr><td class="sys-mono"><?= e($run['created_at']) ?></td><td><?= e($run['schedule_name'] ?? '—') ?></td>
            <td class="sys-mono"><?= e($run['job_id'] ? '#' . $run['job_id'] : '—') ?></td>
            <td><?= sys_status_pill((string)$run['status']) ?></td><td><?= e($run['output']) ?></td>
            <td class="sys-mono"><?= e($run['duration_ms'] !== null ? sys_format_ms((float)$run['duration_ms']) : '—') ?></td></tr>
      <?php endforeach; ?>
      <?php if ($runs === []): ?><tr><td colspan="6" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'queue'): ?>
  <?php
    $statusFilter = in_array($_GET['status'] ?? '', ['pending', 'running', 'done', 'failed', 'cancelled'], true)
        ? (string)$_GET['status'] : '';
    $jobs = [];
    if (sys_table_ready('mv_sys_jobs')) {
        $jobs = $statusFilter !== ''
            ? sys_fetch_all('SELECT * FROM mv_sys_jobs WHERE status = ? ORDER BY id DESC LIMIT 100', [$statusFilter])
            : sys_fetch_all('SELECT * FROM mv_sys_jobs ORDER BY id DESC LIMIT 100');
    }
    $handlerOptions = array_combine(sys_job_handlers(), sys_job_handlers());
  ?>
  <section class="sys-panel"> <div class="sys-toolbar">
      <h2 style="margin:0"><?= e($t('queue')) ?></h2>
      <form method="post"><?= sys_csrf() ?>
        <input type="hidden" name="action" value="job_process"> <input type="number" name="limit" value="10" min="1" max="100" style="width:80px"
               aria-label="<?= e($t('total')) ?>">
        <button class="sys-btn sys-btn-red" type="submit"><?= e($t('process_queue')) ?></button>
      </form> </div> <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="job_enqueue">
      <?php sys_select($t('job_type'), 'job_type', $handlerOptions, 'noop'); ?>
      <?php sys_textarea($t('payload'), 'payload_json', '{"message":"hello"}'); ?>
      <?php sys_field($t('run_at'), 'run_at', '', 'datetime-local'); ?>
      <?php sys_field('priority 1-10', 'priority', '5', 'number'); ?>
      <?php sys_field($t('attempts') . ' max', 'max_attempts', '3', 'number'); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('enqueue')) ?></button></div>
    </form> <div class="sys-toolbar"> <form method="get">
        <input type="hidden" name="tab" value="queue"><input type="hidden" name="lang" value="<?= e($lang) ?>">
        <select name="status">
          <option value=""><?= e($t('all')) ?></option>
          <?php foreach (['pending', 'running', 'done', 'failed', 'cancelled'] as $status): ?>
            <option value="<?= e($status) ?>" <?= $status === $statusFilter ? 'selected' : '' ?>><?= e($t('st_' . $status)) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="sys-btn" type="submit"><?= e($t('filter')) ?></button>
      </form>
      <span class="sys-muted"><?= e($t('queue_depth')) ?>: <?= e((string)$stats['queue_pending']) ?> ·
        <?= e($t('failed_jobs')) ?>: <?= e((string)$stats['queue_failed']) ?></span>
    </div> <table class="sys-table">
      <thead><tr><th>#</th><th><?= e($t('job_type')) ?></th><th><?= e($t('status')) ?></th><th><?= e($t('attempts')) ?></th>
      <th><?= e($t('run_at')) ?></th><th><?= e($t('output')) ?> / <?= e($t('error')) ?></th><th><?= e($t('duration')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($jobs as $job): ?>
        <tr>
          <td class="sys-mono"><?= e((string)$job['id']) ?></td>
          <td class="sys-mono"><?= e($job['job_type']) ?><div class="sys-muted sys-small sys-mono"><?= e(mb_strimwidth((string)$job['payload_json'], 0, 70, '…')) ?></div></td>
          <td><?= sys_status_pill((string)$job['status']) ?></td>
          <td class="sys-mono"><?= e($job['attempts'] . '/' . $job['max_attempts']) ?></td>
          <td class="sys-mono"><?= e($job['run_at']) ?></td>
          <td><?= e(mb_strimwidth((string)($job['error'] ?: $job['output']), 0, 120, '…')) ?></td>
          <td class="sys-mono"><?= e($job['duration_ms'] !== null ? sys_format_ms((float)$job['duration_ms']) : '—') ?></td>
          <td>
            <?php if ($job['status'] === 'pending') sys_action_form('job_cancel', (int)$job['id'], $t('cancel')); ?>
            <?php if (in_array($job['status'], ['failed', 'cancelled'], true)) sys_action_form('job_retry', (int)$job['id'], $t('refresh')); ?>
            <?php sys_delete_form('job_delete', (int)$job['id'], $t('confirm_delete')); ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($jobs === []): ?><tr><td colspan="8" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'webhooks'): ?>
  <?php
    $hooks = sys_table_ready('mv_sys_webhooks') ? sys_fetch_all('SELECT * FROM mv_sys_webhooks ORDER BY id DESC') : [];
    $edit = $editId ? sys_fetch_one('SELECT * FROM mv_sys_webhooks WHERE id = ?', [$editId]) : null;
    $deliveries = sys_table_ready('mv_sys_webhook_deliveries')
        ? sys_fetch_all('SELECT d.*, w.name AS hook_name FROM mv_sys_webhook_deliveries d LEFT JOIN mv_sys_webhooks w ON w.id = d.webhook_id ORDER BY d.id DESC LIMIT 30') : [];
  ?>
  <section class="sys-panel">
    <h2><?= e($edit ? $t('edit') : $t('add')) ?> — <?= e($t('webhooks')) ?></h2>
    <p class="sys-muted sys-small"><?= e($t('secret_note')) ?> <?= e(implode(', ', sys_webhook_events())) ?>, *</p>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="webhook_save">
      <input type="hidden" name="id" value="<?= e((string)($edit['id'] ?? 0)) ?>">
      <?php sys_field($t('name'), 'name', (string)($edit['name'] ?? ''), 'text', true); ?>
      <?php sys_field($t('url'), 'url', (string)($edit['url'] ?? ''), 'url', true); ?>
      <?php sys_field($t('events'), 'events', (string)($edit['events'] ?? 'test.ping')); ?>
      <?php sys_checkbox($t('active'), 'is_active', $edit === null || !empty($edit['is_active'])); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('save')) ?></button>
      <?php if ($edit): ?><a class="sys-btn" href="?tab=webhooks&lang=<?= e($lang) ?>"><?= e($t('cancel')) ?></a><?php endif; ?></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('name')) ?></th><th><?= e($t('url')) ?></th><th><?= e($t('events')) ?></th>
      <th><?= e($t('status')) ?></th><th><?= e($t('last_run')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($hooks as $hook): ?>
        <tr>
          <td><?= e($hook['name']) ?><div class="sys-muted sys-small sys-mono">secret <?= e(sys_mask_secret((string)$hook['secret_hash'])) ?></div></td>
          <td class="sys-mono"><?= e(mb_strimwidth((string)$hook['url'], 0, 55, '…')) ?></td>
          <td class="sys-mono sys-small"><?= e($hook['events']) ?></td>
          <td><span class="sys-pill <?= $hook['is_active'] ? 'sys-pill-ok' : 'sys-pill-warn' ?>"><?= e($hook['is_active'] ? $t('active') : $t('inactive')) ?></span>
              <?php if ((int)$hook['failure_count'] > 0): ?><div class="sys-muted sys-small"><?= e((string)$hook['failure_count']) ?> <?= e($t('webhook_failures')) ?></div><?php endif; ?></td>
          <td class="sys-muted"><?= e($hook['last_delivered_at'] ?: $t('never')) ?>
              <?php if ($hook['last_status'] !== null): ?><div class="sys-mono sys-small">HTTP <?= e((string)$hook['last_status']) ?></div><?php endif; ?></td>
          <td>
            <?php sys_action_form('webhook_test', (int)$hook['id'], $t('test_ping')); ?>
            <?php sys_action_form('webhook_rotate', (int)$hook['id'], $t('rotate_secret')); ?>
            <a class="sys-btn sys-btn-sm" href="?tab=webhooks&edit=<?= e((string)$hook['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('edit')) ?></a>
            <?php sys_delete_form('webhook_delete', (int)$hook['id'], $t('confirm_delete')); ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($hooks === []): ?><tr><td colspan="6" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table>
    <h3><?= e($t('deliveries')) ?></h3>
    <table class="sys-table">
      <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('name')) ?></th><th><?= e($t('events')) ?></th>
      <th><?= e($t('status_code')) ?></th><th><?= e($t('duration')) ?></th><th><?= e($t('details')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($deliveries as $delivery): ?>
        <tr>
          <td class="sys-mono"><?= e($delivery['created_at']) ?></td>
          <td><?= e($delivery['hook_name'] ?? '—') ?></td>
          <td class="sys-mono"><?= e($delivery['event']) ?></td>
          <td><span class="sys-pill <?= $delivery['status_code'] >= 200 && $delivery['status_code'] < 300 ? 'sys-pill-ok' : 'sys-pill-bad' ?>"><?= e((string)$delivery['status_code']) ?></span></td>
          <td class="sys-mono"><?= e($delivery['duration_ms'] !== null ? sys_format_ms((float)$delivery['duration_ms']) : '—') ?></td>
          <td class="sys-muted sys-small"><?= e(mb_strimwidth((string)$delivery['response'], 0, 90, '…')) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($deliveries === []): ?><tr><td colspan="6" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'apikeys'): ?>
  <?php
    $keys = sys_table_ready('mv_sys_api_keys') ? sys_fetch_all('SELECT * FROM mv_sys_api_keys ORDER BY id DESC') : [];
    $apiLog = sys_table_ready('mv_sys_api_log')
        ? sys_fetch_all('SELECT l.*, k.name AS key_name, k.key_prefix FROM mv_sys_api_log l LEFT JOIN mv_sys_api_keys k ON k.id = l.api_key_id ORDER BY l.id DESC LIMIT 25') : [];
  ?>
  <section class="sys-panel">
    <h2><?= e($t('generate_key')) ?></h2>
    <p class="sys-muted sys-small"><?= e($t('docs_auth_note')) ?> <?= e($t('docs_rate_note')) ?><br>
      <span class="sys-mono"><?= e(implode(', ', sys_api_scopes())) ?></span></p>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="apikey_generate">
      <?php sys_field($t('name'), 'name', '', 'text', true); ?>
      <?php sys_field($t('scope'), 'scopes', 'projects.read,services.read,stats.read'); ?>
      <?php sys_field($t('rate_limit') . ' / ' . $t('per_minute'), 'rate_per_minute', '60', 'number'); ?>
      <?php sys_field($t('expires') . ' (' . $t('optional') . ')', 'expires_at', '', 'datetime-local'); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('generate_key')) ?></button></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('name')) ?></th><th><?= e($t('prefix')) ?></th><th><?= e($t('scope')) ?></th>
      <th><?= e($t('rate_limit')) ?></th><th><?= e($t('status')) ?></th><th><?= e($t('last_used')) ?></th><th><?= e($t('expires')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($keys as $key): ?>
        <?php $expired = $key['expires_at'] && strtotime((string)$key['expires_at']) < time(); ?>
        <tr>
          <td><?= e($key['name']) ?><div class="sys-muted sys-small"><?= e((string)$key['use_count']) ?> ×</div></td>
          <td class="sys-mono">mvk_<?= e($key['key_prefix']) ?>_…</td>
          <td class="sys-mono sys-small"><?= e($key['scopes']) ?></td>
          <td class="sys-mono"><?= e((string)$key['rate_per_minute']) ?>/min</td>
          <td><span class="sys-pill <?= $key['is_active'] && !$expired ? 'sys-pill-ok' : 'sys-pill-bad' ?>">
            <?= e($expired ? $t('expires') : ($key['is_active'] ? $t('active') : $t('revoke'))) ?></span></td>
          <td class="sys-muted"><?= e($key['last_used_at'] ? sys_time_ago((string)$key['last_used_at']) : $t('never')) ?></td>
          <td class="sys-mono"><?= e($key['expires_at'] ?: '—') ?></td>
          <td>
            <?php sys_action_form('apikey_toggle', (int)$key['id'], $key['is_active'] ? $t('revoke') : $t('active')); ?>
            <?php sys_delete_form('apikey_delete', (int)$key['id'], $t('confirm_delete')); ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($keys === []): ?><tr><td colspan="8" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> <h3>API log</h3> <table class="sys-table">
      <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('endpoint')) ?></th><th><?= e($t('name')) ?></th>
      <th><?= e($t('status_code')) ?></th><th><?= e($t('ip')) ?></th><th><?= e($t('duration')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($apiLog as $log): ?>
        <tr><td class="sys-mono"><?= e($log['created_at']) ?></td><td class="sys-mono"><?= e($log['endpoint']) ?></td>
            <td><?= e($log['key_name'] ?? '—') ?></td>
            <td><span class="sys-pill <?= $log['status_code'] < 400 ? 'sys-pill-ok' : 'sys-pill-bad' ?>"><?= e((string)$log['status_code']) ?></span></td>
            <td class="sys-mono"><?= e($log['ip']) ?></td>
            <td class="sys-mono"><?= e($log['duration_ms'] !== null ? sys_format_ms((float)$log['duration_ms']) : '—') ?></td></tr>
      <?php endforeach; ?>
      <?php if ($apiLog === []): ?><tr><td colspan="6" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php elseif ($tab === 'audit'): ?>
  <?php
    $levelFilter = in_array($_GET['level'] ?? '', ['info', 'warning', 'critical'], true) ? (string)$_GET['level'] : '';
    $where = 'WHERE (action LIKE ? OR actor LIKE ? OR entity LIKE ?)';
    $params = array_fill(0, 3, '%' . $search . '%');
    if ($levelFilter !== '') { $where .= ' AND level = ?'; $params[] = $levelFilter; }
    $page = sys_clamp_int($_GET['page'] ?? 1, 1, 10000, 1);
    $total = sys_table_ready('mv_sys_audit')
        ? (int)sys_scalar("SELECT COUNT(*) FROM mv_sys_audit $where", $params, 0) : 0;
    $pager = sys_pagination($total, $page, 40);
    $rows = sys_table_ready('mv_sys_audit')
        ? sys_fetch_all("SELECT * FROM mv_sys_audit $where ORDER BY id DESC LIMIT {$pager['per_page']} OFFSET {$pager['offset']}", $params) : [];
    $legacy = sys_table_ready('activity_log')
        ? sys_fetch_all('SELECT * FROM activity_log ORDER BY id DESC LIMIT 10') : [];
  ?>
  <section class="sys-panel"> <div class="sys-toolbar">
      <h2 style="margin:0"><?= e($t('audit')) ?> <span class="sys-muted sys-small">(<?= e((string)$total) ?>)</span></h2>
      <form method="post" data-confirm="<?= e($t('confirm_delete')) ?>"><?= sys_csrf() ?>
        <input type="hidden" name="action" value="audit_purge"> <input type="number" name="days" value="90" min="7" max="3650" style="width:90px" aria-label="days">
        <button class="sys-btn sys-btn-danger" type="submit"><?= e($t('delete')) ?> &gt; days</button>
      </form> </div> <div class="sys-toolbar"> <form method="get">
        <input type="hidden" name="tab" value="audit"><input type="hidden" name="lang" value="<?= e($lang) ?>">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e($t('search_placeholder')) ?>">
        <select name="level">
          <option value=""><?= e($t('all')) ?></option>
          <?php foreach (['info', 'warning', 'critical'] as $level): ?>
            <option value="<?= e($level) ?>" <?= $level === $levelFilter ? 'selected' : '' ?>><?= e($t('level_' . $level)) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="sys-btn" type="submit"><?= e($t('filter')) ?></button>
      </form> </div> <table class="sys-table">
      <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('actor')) ?></th><th><?= e($t('action_label')) ?></th>
      <th><?= e($t('entity')) ?></th><th><?= e($t('level_info')) ?></th><th><?= e($t('ip')) ?></th><th><?= e($t('details')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td class="sys-mono"><?= e($row['created_at']) ?><div class="sys-muted sys-small"><?= e(sys_time_ago((string)$row['created_at'])) ?></div></td>
          <td><?= e($row['actor']) ?><?= $row['admin_id'] ? ' <span class="sys-muted">#' . e((string)$row['admin_id']) . '</span>' : '' ?></td>
          <td class="sys-mono"><?= e($row['action']) ?></td>
          <td><?= e($row['entity']) ?> <span class="sys-mono sys-muted"><?= e($row['entity_id']) ?></span></td>
          <td><span class="sys-pill <?= $row['level'] === 'critical' ? 'sys-pill-bad' : ($row['level'] === 'warning' ? 'sys-pill-warn' : 'sys-pill-ok') ?>"><?= e($t('level_' . $row['level'])) ?></span></td>
          <td class="sys-mono"><?= e($row['ip']) ?></td>
          <td class="sys-muted sys-small sys-mono"><?= e(mb_strimwidth((string)$row['meta_json'], 0, 90, '…')) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($rows === []): ?><tr><td colspan="7" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> <div class="sys-pager">
      <?php if ($pager['has_prev']): ?>
        <a class="sys-btn sys-btn-sm" href="?tab=audit&lang=<?= e($lang) ?>&q=<?= e(urlencode($search)) ?>&level=<?= e($levelFilter) ?>&page=<?= e((string)($pager['page'] - 1)) ?>"><?= e($t('previous')) ?></a>
      <?php endif; ?>
      <span class="sys-muted"><?= e($pager['page'] . ' / ' . $pager['pages']) ?></span>
      <?php if ($pager['has_next']): ?>
        <a class="sys-btn sys-btn-sm" href="?tab=audit&lang=<?= e($lang) ?>&q=<?= e(urlencode($search)) ?>&level=<?= e($levelFilter) ?>&page=<?= e((string)($pager['page'] + 1)) ?>"><?= e($t('next')) ?></a>
      <?php endif; ?>
    </div>
    <?php if ($legacy !== []): ?>
      <h3>activity_log</h3> <table class="sys-table">
        <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('actor')) ?></th><th><?= e($t('action_label')) ?></th><th><?= e($t('details')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($legacy as $row): ?>
          <tr><td class="sys-mono"><?= e($row['created_at'] ?? '') ?></td><td><?= e($row['admin_name'] ?? '') ?></td>
              <td class="sys-mono"><?= e($row['action'] ?? '') ?></td><td class="sys-muted"><?= e($row['details'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody> </table>
    <?php endif; ?>
  </section>
<?php elseif ($tab === 'backups'): ?>
  <?php
    $backups = sys_table_ready('mv_sys_backups') ? sys_fetch_all('SELECT * FROM mv_sys_backups ORDER BY id DESC LIMIT 50') : [];
    $viewId = sys_clamp_int($_GET['view'] ?? 0, 0, PHP_INT_MAX, 0);
    $view = $viewId ? sys_fetch_one('SELECT * FROM mv_sys_backups WHERE id = ?', [$viewId]) : null;
  ?>
  <section class="sys-panel">
    <h2><?= e($t('backups')) ?></h2>
    <p class="sys-muted sys-small"><?= e($t('restore_note')) ?></p>
    <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="backup_create">
      <?php sys_field($t('note'), 'note', ''); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('backup_create')) ?></button></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('name')) ?></th><th><?= e($t('kind')) ?></th><th><?= e($t('status')) ?></th>
      <th><?= e($t('size')) ?></th><th><?= e($t('checksum')) ?></th><th><?= e($t('created')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($backups as $backup): ?>
        <tr>
          <td class="sys-mono"><?= e($backup['name']) ?><div class="sys-muted sys-small"><?= e($backup['note']) ?></div></td>
          <td><?= e($backup['kind']) ?></td>
          <td><?= sys_status_pill((string)$backup['status']) ?></td>
          <td><?= e(sys_format_bytes((int)$backup['size_bytes'])) ?></td>
          <td class="sys-mono sys-small"><?= e(substr((string)$backup['checksum'], 0, 16)) ?>…</td>
          <td class="sys-mono"><?= e($backup['created_at']) ?></td>
          <td><a class="sys-btn sys-btn-sm" href="?tab=backups&view=<?= e((string)$backup['id']) ?>&lang=<?= e($lang) ?>"><?= e($t('view')) ?></a>
          <?php sys_delete_form('backup_delete', (int)$backup['id'], $t('confirm_delete')); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($backups === []): ?><tr><td colspan="7" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table>
    <?php if ($view): ?>
      <h3><?= e($t('manifest')) ?> — <?= e($view['name']) ?></h3>
      <dl class="sys-kv">
        <dt><?= e($t('checksum')) ?></dt><dd class="sys-mono"><?= e($view['checksum']) ?></dd>
        <dt><?= e($t('created')) ?></dt><dd class="sys-mono"><?= e($view['created_at']) ?></dd>
        <dt><?= e($t('note')) ?></dt><dd><?= e($view['note']) ?></dd>
      </dl>
      <div class="sys-code"><?= e((string)$view['manifest_json']) ?></div>
    <?php endif; ?>
  </section>
<?php elseif ($tab === 'notifications'): ?>
  <?php
    $rows = sys_table_ready('mv_sys_notifications')
        ? sys_fetch_all("SELECT * FROM mv_sys_notifications WHERE target = 'admins' ORDER BY is_read ASC, id DESC LIMIT 100") : [];
  ?>
  <section class="sys-panel">
    <div class="sys-toolbar">
      <h2 style="margin:0"><?= e($t('notifications')) ?>
        <?php if ($unread > 0): ?><span class="sys-badge"><?= e((string)$unread) ?> <?= e($t('unread')) ?></span><?php endif; ?></h2>
      <form method="post"><?= sys_csrf() ?>
        <input type="hidden" name="action" value="notif_read_all">
        <button class="sys-btn" type="submit"><?= e($t('mark_all_read')) ?></button>
      </form> </div> <form class="sys-form" method="post">
      <?= sys_csrf() ?><input type="hidden" name="action" value="notif_create">
      <?php sys_field($t('title_label'), 'title', '', 'text', true); ?>
      <?php sys_textarea($t('message'), 'message', ''); ?>
      <?php sys_select($t('level_info'), 'level', ['info' => $t('level_info'), 'warning' => $t('level_warning'), 'critical' => $t('level_critical')], 'info'); ?>
      <?php sys_field($t('target'), 'target', 'admins'); ?>
      <?php sys_field($t('url'), 'link', ''); ?>
      <div class="sys-form-actions"><button class="sys-btn sys-btn-red" type="submit"><?= e($t('add')) ?></button></div>
    </form> <table class="sys-table">
      <thead><tr><th><?= e($t('created')) ?></th><th><?= e($t('level_info')) ?></th><th><?= e($t('title_label')) ?></th>
      <th><?= e($t('message')) ?></th><th><?= e($t('status')) ?></th><th><?= e($t('actions')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr class="<?= empty($row['is_read']) ? 'sys-unread' : '' ?>">
          <td class="sys-mono"><?= e($row['created_at']) ?><div class="sys-muted sys-small"><?= e(sys_time_ago((string)$row['created_at'])) ?></div></td>
          <td><span class="sys-pill <?= $row['level'] === 'critical' ? 'sys-pill-bad' : ($row['level'] === 'warning' ? 'sys-pill-warn' : 'sys-pill-ok') ?>"><?= e($t('level_' . $row['level'])) ?></span></td>
          <td><strong><?= e($row['title']) ?></strong>
            <?php if ($row['link']): ?><div><a href="<?= e($row['link']) ?>"><?= e(mb_strimwidth((string)$row['link'], 0, 50, '…')) ?></a></div><?php endif; ?></td>
          <td><?= e($row['message']) ?></td>
          <td><?= e($row['is_read'] ? $t('mark_read') : $t('unread')) ?></td>
          <td>
            <?php if (empty($row['is_read'])) sys_action_form('notif_read', (int)$row['id'], $t('mark_read')); ?>
            <?php sys_delete_form('notif_delete', (int)$row['id'], $t('confirm_delete')); ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($rows === []): ?><tr><td colspan="6" class="sys-muted"><?= e($t('none')) ?></td></tr><?php endif; ?>
      </tbody> </table> </section>
<?php endif; ?>
  <footer class="sys-footer">◉ Mechavision — <?= e($t('title')) ?></footer>
</div> <script src="module.js"></script> </body> </html>
