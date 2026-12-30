<?php
/**
 * Mechavision Tools — admin.
 * Usage statistics (from saved history), saved-history management and
 * per-tool enable/disable switches. Requires an admin session; without
 * schema.sql imported the page explains that and tools keep working.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}

$lang = current_lang();
$rtl = is_rtl($lang);
$allStrings = require __DIR__ . '/lang.php';
$t = $allStrings[$lang] ?? $allStrings['en'];

$registryReady = mv_tools_db_ready('mv_tool_registry');
$historyReady = mv_tools_db_ready('mv_tool_history');
$notice = '';

/* ---- Actions (POST + CSRF) ----------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'toggle') {
        $toolId = (string)($_POST['tool_id'] ?? '');
        $enabled = mv_tools_enabled_map();
        if (mv_tool_exists($toolId)) {
            $next = !($enabled[$toolId] ?? true);
            if (mv_tool_set_enabled($toolId, $next)) {
                $notice = ($t['tool_' . $toolId] ?? $toolId) . ' → '
                    . ($next ? $t['enabled'] : $t['disabled']);
                if (function_exists('log_activity')) {
                    log_activity('tools_toggle', $toolId . '=' . ($next ? '1' : '0'));
                }
            }
        }
    } elseif ($action === 'delete_history') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && mv_tool_history_delete($id)) {
            $notice = $t['delete'] . ' ✓';
        }
    } elseif ($action === 'clear_history') {
        if (mv_tool_history_clear()) {
            $notice = $t['clear_history'] . ' ✓';
            if (function_exists('log_activity')) log_activity('tools_clear_history', '');
        }
    }
    // Post/Redirect/Get so a refresh never repeats the action.
    $_SESSION['tools_admin_notice'] = $notice;
    header('Location: admin.php?lang=' . urlencode($lang));
    exit;
}

$notice = (string)($_SESSION['tools_admin_notice'] ?? '');
unset($_SESSION['tools_admin_notice']);

$stats = mv_tool_history_stats();
$enabledMap = mv_tools_enabled_map();
$registry = mv_tools_registry();
$history = mv_tool_history_recent(100);
$maxByTool = $stats['by_tool'] ? max($stats['by_tool']) : 0;
$topTool = $stats['by_tool'] ? array_key_first($stats['by_tool']) : null;
$enabledCount = count(array_filter($enabledMap));
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $rtl ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['admin_title']) ?> — Mechavision</title>
<link rel="stylesheet" href="module.css">
</head>
<body>
<header class="tools-hero">
  <div class="wrap">
    <p class="kicker"><span class="eye" aria-hidden="true"></span> MECHAVISION</p>
    <h1><?= e($t['admin_title']) ?></h1>
    <nav class="hero-nav" aria-label="Language">
      <a href="index.php?lang=<?= e($lang) ?>"><?= e($t['back_tools']) ?></a>
      <a href="../../admin/index.php">Admin</a>
      <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $name): ?>
        <a href="?lang=<?= e($code) ?>"<?= $code === $lang ? ' class="active" aria-current="true"' : '' ?>><?= e($name) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>

<main class="wrap">
  <?php if ($notice !== ''): ?>
    <p class="notice" role="status"><?= e($notice) ?></p>
  <?php endif; ?>

  <?php if (!$registryReady || !$historyReady): ?>
    <p class="notice notice-warn"><?= e($t['schema_missing']) ?></p>
  <?php endif; ?>

  <section class="stat-grid" aria-label="<?= e($t['usage']) ?>">
    <div class="stat">
      <strong><?= e((string)$stats['total']) ?></strong>
      <span><?= e($t['total_saves']) ?></span>
    </div>
    <div class="stat">
      <strong><?= e((string)$stats['today']) ?></strong>
      <span><?= e($t['total_saves']) ?> · <?= e(date('Y-m-d')) ?></span>
    </div>
    <div class="stat">
      <strong><?= $topTool ? e($t['tool_' . $topTool] ?? $topTool) : '—' ?></strong>
      <span><?= e($t['top_tool']) ?><?= $topTool ? ' (' . e((string)$stats['by_tool'][$topTool]) . ')' : '' ?></span>
    </div>
    <div class="stat">
      <strong><?= e($enabledCount . ' / ' . count($registry)) ?></strong>
      <span><?= e($t['enabled']) ?></span>
    </div>
  </section>

  <section class="tool">
    <h2><?= e($t['usage']) ?></h2>
    <?php if ($stats['by_tool']): ?>
      <div class="usage-bars">
        <?php foreach ($stats['by_tool'] as $toolId => $count): ?>
          <div class="usage-row">
            <span><?= e($t['tool_' . $toolId] ?? $toolId) ?></span>
            <span class="usage-bar"><span style="width:<?= e((string)round($count / max(1, $maxByTool) * 100)) ?>%"></span></span>
            <strong dir="ltr"><?= e((string)$count) ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="tool-note">
        <?php foreach ($stats['by_lang'] as $code => $count): ?>
          <span dir="ltr"><?= e(strtoupper($code)) ?>: <?= e((string)$count) ?></span>
        <?php endforeach; ?>
      </p>
    <?php else: ?>
      <p><?= e($t['no_history']) ?></p>
    <?php endif; ?>
  </section>

  <section class="tool">
    <h2><?= e($t['tool']) ?> · <?= e($t['enabled']) ?> / <?= e($t['disabled']) ?></h2>
    <div class="table-wrap">
    <table class="tool-table admin-table">
      <thead>
        <tr>
          <th><?= e($t['tool']) ?></th>
          <th><?= e($t['category']) ?></th>
          <th><?= e($t['usage']) ?></th>
          <th><?= e($t['enabled']) ?></th>
          <th><?= e($t['actions']) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($registry as $toolId => $cat): $on = $enabledMap[$toolId] ?? true; ?>
        <tr>
          <td>
            <strong><?= e($t['tool_' . $toolId]) ?></strong>
            <small dir="ltr"><?= e($toolId) ?></small>
          </td>
          <td><?= e($t['cat_' . $cat]) ?></td>
          <td dir="ltr"><?= e((string)($stats['by_tool'][$toolId] ?? 0)) ?></td>
          <td><span class="badge <?= $on ? 'badge-on' : 'badge-off' ?>"><?= e($on ? $t['enabled'] : $t['disabled']) ?></span></td>
          <td>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="tool_id" value="<?= e($toolId) ?>">
              <button type="submit" class="btn btn-ghost" <?= $registryReady ? '' : 'disabled' ?>>
                <?= e($t['toggle']) ?>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>

  <section class="tool">
    <header class="tool-head">
      <h2><?= e($t['history']) ?></h2>
      <?php if ($history): ?>
      <form method="post" class="inline-form"
            onsubmit="return confirm(<?= e(json_encode($t['confirm_clear'], JSON_UNESCAPED_UNICODE)) ?>)">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear_history">
        <button type="submit" class="btn btn-red"><?= e($t['clear_history']) ?></button>
      </form>
      <?php endif; ?>
    </header>
    <?php if ($history): ?>
    <div class="table-wrap">
    <table class="tool-table admin-table">
      <thead>
        <tr>
          <th><?= e($t['when']) ?></th>
          <th><?= e($t['tool']) ?></th>
          <th><?= e($t['summary']) ?></th>
          <th><?= e($t['actions']) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($history as $row): ?>
        <tr>
          <td dir="ltr"><time><?= e($row['created_at']) ?></time></td>
          <td><?= e($t['tool_' . $row['tool_id']] ?? $row['tool_id']) ?>
              <small dir="ltr">(<?= e(strtoupper((string)$row['lang'])) ?>)</small></td>
          <td dir="auto"><?= e($row['summary']) ?></td>
          <td>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_history">
              <input type="hidden" name="id" value="<?= e((string)$row['id']) ?>">
              <button type="submit" class="btn btn-ghost"><?= e($t['delete']) ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php else: ?>
      <p><?= e($t['no_history']) ?></p>
    <?php endif; ?>
  </section>
</main>

<footer class="tools-footer">
  <div class="wrap"><p>◉ Mechavision — We build machines that see.</p></div>
</footer>
</body>
</html>
