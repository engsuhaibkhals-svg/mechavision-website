<?php
declare(strict_types=1);

/**
 * Mechavision projects — public showcase.
 * Lists public projects with real progress (weighted by task estimates),
 * and a detail view (?slug=…) with tasks, milestones and public comments.
 * Internal comments, time entries and files never leave the admin.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$t = pm_strings($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = pm_ready();
$slug = trim((string)($_GET['slug'] ?? ''));
$statusFilter = in_array($_GET['status'] ?? '', PM_PROJECT_STATUSES, true) ? $_GET['status'] : '';
$query = trim((string)($_GET['q'] ?? ''));

$project = null;
$projectTasks = [];
$milestones = [];
$publicComments = [];
if ($ready && $slug !== '') {
    $found = pm_project_by_slug($slug);
    if ($found !== null && (int)$found['is_public'] === 1 && $found['status'] !== 'archived') {
        $project = $found;
        $projectTasks = pm_tasks((int)$project['id']);
        $milestones = pm_milestones((int)$project['id']);
        $publicComments = pm_comments((int)$project['id'], false);
    }
}

$projects = [];
$tasksByProject = [];
$labelsByTask = [];
$summary = pm_summary([], []);
if ($ready && $project === null) {
    $all = pm_projects(true);
    $projects = pm_filter_projects($all, ['status' => $statusFilter, 'q' => $query], $lang);
    $tasksByProject = pm_tasks_by_project();
    $labelsByTask = pm_task_labels();
    $publicIds = array_map(static fn(array $p): int => (int)$p['id'], $all);
    $publicTasks = array_values(array_filter( pm_tasks(), static fn(array $task): bool => in_array((int)$task['project_id'], $publicIds, true)
    ));
    $summary = pm_summary($all, $publicTasks);
}

function pm_badge(array $t, string $value): string
{
    return '<span class="pm-badge ' . e($value) . '">' . e(pm_t($t, $value)) . '</span>';
}

function pm_progress_block(array $t, float $pct, string $caption): string
{
    $width = max(0.0, min(100.0, $pct));
    return '<div class="pm-progress"><i data-w="' . e((string)$width) . '%" style="width:'
        . e((string)$width) . '%"></i></div>'
        . '<div class="pm-progress-row"><span>' . e($caption) . '</span><b>'
        . e(rtrim(rtrim(number_format($pct, 1), '0'), '.')) . '%</b></div>';
}
?>
<!DOCTYPE html><html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($project !== null ? pm_field($project, 'title', $lang) : pm_t($t, 'title')) ?> — Mechavision</title>
<meta name="description" content="<?= e(pm_t($t, 'subtitle')) ?>"><link rel="stylesheet" href="../../assets/css/style.css"><link rel="stylesheet" href="module.css">
</head><body><main class="pm"><div class="pm-wrap">

  <header class="pm-head"><div><p class="pm-kicker">◉ Mechavision</p><h1><?= e(pm_t($t, 'title')) ?></h1><p><?= e(pm_t($t, 'subtitle')) ?></p></div>
    <div class="pm-tools"><nav class="pm-lang" aria-label="Language">
        <?php foreach (['ku', 'ar', 'en'] as $code): ?>
          <a class="<?= $code === $lang ? 'on' : '' ?>"
             href="?<?= e(http_build_query(array_filter(['slug' => $slug, 'lang' => $code]))) ?>">
            <?= e(strtoupper($code)) ?></a>
        <?php endforeach; ?>
      </nav><a class="pm-btn ghost small" href="../../index.php"><?= e(pm_t($t, 'home')) ?></a>
      <a class="pm-btn ghost small" href="admin.php"><?= e(pm_t($t, 'admin')) ?></a></div></header>

  <?php if (!$ready): ?>
    <div class="pm-alert warn"><strong><?= e(pm_t($t, 'tables_missing')) ?></strong><br><?= e(pm_t($t, 'setup_hint')) ?> (<code>modules/projects/schema.sql</code>)
    </div>
  <?php elseif ($project !== null): ?>
    <?php
      $pct = pm_progress_pct($projectTasks);
      $health = pm_project_health($project, $projectTasks);
      [$dueKey, $dueNum] = pm_due_state($project);
      $counts = pm_status_counts($projectTasks);
      $color = pm_valid_color((string)$project['color']);
      $childrenOf = [];
      foreach ($projectTasks as $task) {
          $childrenOf[(int)($task['parent_id'] ?? 0)][] = $task;
      }
      $renderTask = static function (array $task, bool $child) use ($t, $lang): void {
          [$k, $n] = pm_due_state($task);
          echo '<div class="pm-task' . ($child ? ' child' : '')
              . (($task['status'] ?? '') === 'done' ? ' done' : '') . '">';
          echo '<span class="pm-dot ' . e((string)$task['status']) . '"></span>';
          echo '<div class="grow"><div class="t">' . e(pm_field($task, 'title', $lang)) . '</div>';
          echo '<div class="sub">' . pm_badge($t, (string)$task['status'])
              . pm_badge($t, (string)$task['priority']);
          if (trim((string)$task['assignee']) !== '') {
              echo '<span>👤 ' . e((string)$task['assignee']) . '</span>';
          }
          if (!empty($task['due_date'])) {
              echo '<span>📅 ' . e((string)$task['due_date']) . '</span>';
          }
          if ($k === 'overdue') {
              echo '<span class="pm-badge overdue">' . e($n . ' ' . pm_t($t, 'days_overdue')) . '</span>';
          }
          echo '</div></div></div>';
      };
    ?>
    <p class="pm-crumbs"><a href="index.php?lang=<?= e($lang) ?>"><?= e(pm_t($t, 'all_projects')) ?></a>
      &nbsp;/&nbsp; <?= e(pm_field($project, 'title', $lang)) ?>
    </p>

    <article class="pm-panel" style="--pm-card:<?= e($color) ?>"><p class="pm-cat"><?= e((string)$project['category']) ?></p>
      <h2 style="font-size:1.7rem"><?= e(pm_field($project, 'title', $lang)) ?></h2><p style="color:var(--pm-muted)"><?= e(pm_field($project, 'desc', $lang)) ?></p>
      <div class="pm-meta"><?= pm_badge($t, (string)$project['status']) ?>
        <?= pm_badge($t, (string)$project['priority']) ?>
        <?= pm_badge($t, $health) ?>
        <?php if (trim((string)$project['client']) !== ''): ?>
          <span><?= e(pm_t($t, 'client')) ?>: <b><?= e((string)$project['client']) ?></b></span>
        <?php endif; ?>
        <?php if (!empty($project['start_date'])): ?>
          <span><?= e(pm_t($t, 'start_date')) ?>: <b><?= e((string)$project['start_date']) ?></b></span>
        <?php endif; ?>
        <?php if (!empty($project['due_date'])): ?>
          <span><?= e(pm_t($t, 'due_date')) ?>: <b><?= e((string)$project['due_date']) ?></b></span>
        <?php endif; ?>
        <?php if ($dueKey === 'overdue'): ?>
          <span class="pm-badge overdue"><?= e($dueNum . ' ' . pm_t($t, 'days_overdue')) ?></span>
        <?php elseif ($dueKey === 'days_left' || $dueKey === 'due_soon'): ?>
          <span class="pm-badge due_soon"><?= e($dueNum . ' ' . pm_t($t, 'days_left')) ?></span>
        <?php endif; ?>
      </div><?= pm_progress_block($t, $pct, pm_t($t, 'progress') . ' · '
          . $counts['done'] . '/' . count($projectTasks) . ' ' . pm_t($t, 'tasks')) ?>
    </article>

    <div class="pm-detail"><section class="pm-panel"><h2><?= e(pm_t($t, 'tasks')) ?> (<?= count($projectTasks) ?>)</h2>
        <?php if ($projectTasks === []): ?>
          <p class="pm-empty"><?= e(pm_t($t, 'no_tasks')) ?></p>
        <?php else: ?>
          <?php foreach ($childrenOf[0] ?? [] as $task): ?>
            <?php $renderTask($task, false); ?>
            <?php foreach ($childrenOf[(int)$task['id']] ?? [] as $childTask): ?>
              <?php $renderTask($childTask, true); ?>
            <?php endforeach; ?>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <div><section class="pm-panel"><h2><?= e(pm_t($t, 'milestones')) ?></h2>
          <?php if ($milestones === []): ?>
            <p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p>
          <?php else: ?>
            <?php foreach (pm_milestone_summary($milestones, $projectTasks) as $row): ?>
              <?php $m = $row['milestone']; ?>
              <div class="pm-mile <?= e((string)$m['status']) ?>"><span class="flag">⚑</span><div class="grow">
                  <strong><?= e(pm_field($m, 'title', $lang)) ?></strong><?= pm_badge($t, (string)$m['status']) ?>
                  <div class="pm-meta">
                    <?php if (!empty($m['due_date'])): ?>
                      <span>📅 <?= e((string)$m['due_date']) ?></span>
                    <?php endif; ?>
                    <span><?= e($row['done'] . '/' . $row['tasks'] . ' ' . pm_t($t, 'tasks')) ?></span></div>
                  <?= pm_progress_block($t, (float)$row['progress'], pm_t($t, 'progress')) ?>
                </div></div>
            <?php endforeach; ?>
          <?php endif; ?>
        </section>

        <?php if ($publicComments !== []): ?>
          <section class="pm-panel"><h2><?= e(pm_t($t, 'comments')) ?></h2>
            <?php foreach ($publicComments as $comment): ?>
              <div class="pm-comment"><span class="who"><?= e((string)$comment['author']) ?></span>
                <span class="when"><?= e(substr((string)$comment['created_at'], 0, 16)) ?></span><p><?= e((string)$comment['body']) ?></p></div>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>
      </div></div>

  <?php else: ?>
    <div class="pm-stats"><div class="pm-stat"><b><?= (int)$summary['projects'] ?></b><span><?= e(pm_t($t, 'all_projects')) ?></span></div>
      <div class="pm-stat"><b><?= (int)$summary['active_projects'] ?></b><span><?= e(pm_t($t, 'active')) ?></span></div>
      <div class="pm-stat"><b><?= (int)$summary['open_tasks'] ?></b><span><?= e(pm_t($t, 'open_tasks')) ?></span></div>
      <div class="pm-stat ok"><b><?= (int)$summary['done_tasks'] ?></b><span><?= e(pm_t($t, 'done')) ?></span></div>
      <div class="pm-stat <?= $summary['overdue_tasks'] > 0 ? 'bad' : '' ?>">
        <b><?= (int)$summary['overdue_tasks'] ?></b><span><?= e(pm_t($t, 'overdue')) ?></span></div>
      <div class="pm-stat"><b><?= e((string)$summary['progress']) ?>%</b><span><?= e(pm_t($t, 'progress')) ?></span></div></div>

    <form class="pm-filters" method="get" role="search"><input type="hidden" name="lang" value="<?= e($lang) ?>"><div class="grow">
        <input type="search" name="q" value="<?= e($query) ?>" data-pm-search
               placeholder="<?= e(pm_t($t, 'search_ph')) ?>" aria-label="<?= e(pm_t($t, 'search')) ?>">
      </div><div><select name="status" aria-label="<?= e(pm_t($t, 'status')) ?>"><option value=""><?= e(pm_t($t, 'all')) ?> · <?= e(pm_t($t, 'status')) ?></option>
          <?php foreach (PM_PROJECT_STATUSES as $status): ?>
            <?php if ($status === 'archived') continue; ?>
            <option value="<?= e($status) ?>" <?= $status === $statusFilter ? 'selected' : '' ?>><?= e(pm_t($t, $status)) ?></option>
          <?php endforeach; ?>
        </select></div><button class="pm-btn" type="submit"><?= e(pm_t($t, 'filter')) ?></button></form>

    <?php if ($projects === []): ?>
      <p class="pm-empty"><?= e(pm_t($t, 'no_projects')) ?></p>
    <?php else: ?>
      <div class="pm-grid">
        <?php foreach ($projects as $p): ?>
          <?php
            $tasks = $tasksByProject[(int)$p['id']] ?? [];
            $pct = pm_progress_pct($tasks);
            $health = pm_project_health($p, $tasks);
            [$dueKey, $dueNum] = pm_due_state($p);
            $counts = pm_status_counts($tasks);
            $searchBlob = pm_field($p, 'title', $lang) . ' ' . $p['title_en']
                . ' ' . $p['client'] . ' ' . $p['category'];
          ?>
          <article class="pm-card" data-pm-card="<?= e($searchBlob) ?>"
                   style="--pm-card:<?= e(pm_valid_color((string)$p['color'])) ?>">
            <p class="pm-cat"><?= e((string)$p['category']) ?></p><h3><a href="?slug=<?= e((string)$p['slug']) ?>&amp;lang=<?= e($lang) ?>">
              <?= e(pm_field($p, 'title', $lang)) ?></a></h3><p><?= e(excerpt(pm_field($p, 'desc', $lang), 150)) ?></p><div class="pm-meta">
              <?= pm_badge($t, (string)$p['status']) ?>
              <?= pm_badge($t, $health) ?>
              <?php if ($dueKey === 'overdue'): ?>
                <span class="pm-badge overdue"><?= e($dueNum . ' ' . pm_t($t, 'days_overdue')) ?></span>
              <?php elseif (!empty($p['due_date'])): ?>
                <span>📅 <b><?= e((string)$p['due_date']) ?></b></span>
              <?php endif; ?>
            </div><?= pm_progress_block($t, $pct, $counts['done'] . '/' . count($tasks)
                . ' ' . pm_t($t, 'tasks')) ?>
            <div class="pm-meta"><a class="pm-btn ghost small"
                 href="?slug=<?= e((string)$p['slug']) ?>&amp;lang=<?= e($lang) ?>">
                <?= e(pm_t($t, 'view_project')) ?></a></div></article>
        <?php endforeach; ?>
      </div><p class="pm-empty" data-pm-empty style="display:none"><?= e(pm_t($t, 'no_projects')) ?></p>
    <?php endif; ?>
  <?php endif; ?>

  <footer class="pm-foot">◉ <b>MECHAVISION</b> — We build machines that see</footer></div></main><script src="module.js" defer></script></body></html>
