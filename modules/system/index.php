<?php
/**
 * Mechavision System — public status page + API v2 documentation. * Shows public-safe health (component + status only), public feature
 * flags and API docs. Internal detail lives in admin.php. */
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
$lang = current_lang();
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$t = static fn(string $key): string => sys_t($key, $lang);
$public = sys_public_health();
$flags = sys_public_flags();
$stats = sys_stats();
$statusLabel = [
    'operational' => $t('operational'), 'degraded' => $t('degraded'), 'down' => $t('down'),
];
$dotClass = ['operational' => 'sys-dot-ok', 'degraded' => 'sys-dot-warn', 'down' => 'sys-dot-bad'];
$summary = $public['summary'];
$endpoints = [
    ['GET', 'api.php?resource=health', '—', 'Public system status (components, no internals).'],
    ['GET', 'api.php?resource=flags', '—', 'Public feature flags and rollout state.'],
    ['GET', 'api.php?resource=projects&lang=ku&limit=20&offset=0', 'projects.read', 'Published projects, localised title/desc/challenge/solution/result.'],
    ['GET', 'api.php?resource=services&lang=en', 'services.read', 'Active services, localised title/desc.'],
    ['GET', 'api.php?resource=stats', 'stats.read', 'Counts: projects, services, enabled flags, queue depth, health.'],
    ['GET', 'api.php?resource=translations&lang=ar&group=system', 'translations.read', 'DB translation strings for one language/group.'],
];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head> <meta charset="UTF-8"> <meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t('title')) ?> — Mechavision</title>
<meta name="description" content="<?= e($t('subtitle')) ?>">
<link rel="stylesheet" href="module.css"> </head> <body class="sys-body"> <div class="sys-wrap"> <header class="sys-top"> <div class="sys-brand">
      <div class="sys-eye" aria-hidden="true"></div> <div>
        <h1><?= e($t('title')) ?></h1>
        <p><?= e($t('subtitle')) ?></p>
      </div> </div> <div class="sys-actions">
      <nav class="sys-lang" aria-label="<?= e($t('language')) ?>">
        <?php foreach (sys_langs() as $code): ?>
          <a href="?lang=<?= e($code) ?>" class="<?= $code === $lang ? 'on' : '' ?>"><?= e(strtoupper($code)) ?></a>
        <?php endforeach; ?>
      </nav>
      <a class="sys-btn" href="../../index.php"><?= e($t('home')) ?></a>
      <a class="sys-btn sys-btn-red" href="admin.php"><?= e($t('admin_panel')) ?></a>
    </div> </header>
  <?php if (!sys_db_ready()): ?>
    <div class="sys-alert sys-alert-warn"><?= e($t('missing_tables')) ?></div>
  <?php endif; ?>
  <section class="sys-panel" data-health-hero
           data-label-operational="<?= e($t('operational')) ?>"
           data-label-degraded="<?= e($t('degraded')) ?>"
           data-label-down="<?= e($t('down')) ?>">
    <div class="sys-status-hero"> <div>
        <div class="sys-muted sys-small"><?= e($t('status')) ?></div>
        <div class="sys-status-big">
          <span class="sys-dot <?= e($dotClass[$summary]) ?>" data-health-dot></span>
          <span data-health-status><?= e($statusLabel[$summary]) ?></span>
        </div> <div class="sys-muted sys-small">
          <?= e($t('checked_at')) ?>: <span class="sys-mono" data-health-checked><?= e(date('Y-m-d H:i:s')) ?></span>
        </div> </div> <div style="margin-inline-start:auto">
        <button class="sys-btn" type="button" data-health-refresh><?= e($t('refresh')) ?></button>
      </div> </div>
    <p class="sys-muted sys-small"><?= e($t('public_status_note')) ?></p>
    <table class="sys-table">
      <thead><tr><th><?= e($t('component')) ?></th><th><?= e($t('status')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($public['components'] as $component): ?>
        <tr>
          <td><?= e($component['component']) ?></td>
          <td>
            <span class="sys-dot <?= e($dotClass[$component['status']]) ?>"></span>
            <?= e($statusLabel[$component['status']]) ?>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($public['components'] === []): ?>
        <tr><td colspan="2" class="sys-muted"><?= e($t('none')) ?></td></tr>
      <?php endif; ?>
      </tbody> </table> </section> <div class="sys-grid"> <div class="sys-card">
      <div class="sys-stat"><?= e((string)$stats['projects']) ?></div>
      <div class="sys-stat-label">Projects</div> </div> <div class="sys-card">
      <div class="sys-stat"><?= e((string)$stats['services']) ?></div>
      <div class="sys-stat-label">Services</div> </div> <div class="sys-card">
      <div class="sys-stat"><?= e($stats['flags_enabled'] . '/' . $stats['flags_total']) ?></div>
      <div class="sys-stat-label"><?= e($t('flags_enabled')) ?></div>
    </div> <div class="sys-card">
      <div class="sys-stat"><?= e((string)$stats['queue_pending']) ?></div>
      <div class="sys-stat-label"><?= e($t('queue_depth')) ?></div>
      <div class="sys-stat-sub"><?= e((string)$stats['queue_failed']) ?> <?= e($t('failed_jobs')) ?></div>
    </div> </div> <section class="sys-panel">
    <h2><?= e($t('public_flags')) ?></h2>
    <table class="sys-table"> <thead>
        <tr><th><?= e($t('key')) ?></th><th><?= e($t('name')) ?></th><th><?= e($t('status')) ?></th><th><?= e($t('rollout')) ?></th></tr>
      </thead> <tbody>
      <?php foreach ($flags as $flag): ?>
        <?php $on = sys_flag_eval($flag, ['subject' => 'public']); ?>
        <tr>
          <td class="sys-mono"><?= e($flag['flag_key']) ?></td>
          <td><?= e(trim((string)($flag['name_' . $lang] ?? '')) ?: (string)$flag['name_en']) ?></td>
          <td><span class="sys-pill <?= $on ? 'sys-pill-ok' : 'sys-pill-warn' ?>"><?= e($on ? $t('enabled') : $t('disabled')) ?></span></td>
          <td>
            <div class="sys-progress" aria-hidden="true"><span style="width:<?= e((string)(int)$flag['rollout_percent']) ?>%"></span></div>
            <span class="sys-small sys-muted"><?= e((string)(int)$flag['rollout_percent']) ?>%</span>
          </td> </tr>
      <?php endforeach; ?>
      <?php if ($flags === []): ?>
        <tr><td colspan="4" class="sys-muted"><?= e($t('none')) ?></td></tr>
      <?php endif; ?>
      </tbody> </table> </section> <section class="sys-panel">
    <h2><?= e($t('api_docs')) ?></h2>
    <p class="sys-muted"><?= e($t('docs_auth_note')) ?> <?= e($t('docs_rate_note')) ?></p>
    <table class="sys-table"> <thead> <tr>
          <th><?= e($t('method')) ?></th><th><?= e($t('endpoint')) ?></th>
          <th><?= e($t('scope')) ?></th><th><?= e($t('description')) ?></th>
        </tr> </thead> <tbody>
      <?php foreach ($endpoints as [$method, $path, $scope, $desc]): ?>
        <tr>
          <td><span class="sys-pill sys-pill-red"><?= e($method) ?></span></td>
          <td class="sys-mono"><?= e('modules/system/' . $path) ?></td>
          <td class="sys-mono"><?= e($scope) ?></td>
          <td><?= e($desc) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody> </table>
    <h3><?= e($t('examples')) ?></h3>
    <p class="sys-muted sys-small"><?= e($t('rate_limit')) ?>: <?= e($t('per_minute')) ?> · X-RateLimit-Limit / X-RateLimit-Remaining / X-RateLimit-Reset</p>
    <div class="sys-code"># Public health (no key)
curl "https://YOUR-SITE/modules/system/api.php?resource=health"
# Projects in Kurdish (key required)
curl -H "X-API-Key: mvk_xxxxxxxx_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx" \
  "https://YOUR-SITE/modules/system/api.php?resource=projects&amp;lang=ku&amp;limit=20"
# Response shape
{
  "resource": "projects",
  "lang": "ku",
  "count": 1,
  "total": 1,
  "limit": 20,
  "offset": 0,
  "data": [{ "id": 1, "title": "...", "desc": "...", "status": "live" }],
  "request_id": "..."
}</div> <p class="sys-muted sys-small">
      Errors: <span class="sys-mono">401 api_key_required / api_key_invalid</span> ·
      <span class="sys-mono">403 scope_denied</span> ·
      <span class="sys-mono">429 rate_limited</span> (Retry-After) ·
      <span class="sys-mono">404 unknown_resource</span> ·
      <span class="sys-mono">405 method_not_allowed</span> </p> </section> <footer class="sys-footer">◉ Mechavision — We build machines that see</footer> </div>
<script src="module.js"></script> </body> </html>
