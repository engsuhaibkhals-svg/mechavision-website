<?php
declare(strict_types=1);

/**
 * Mechavision projects — admin.
 * Auth: the platform session ($_SESSION['admin_id']); every write is
 * CSRF-checked and goes through lib.php prepared statements.
 * Views: overview | projects | project (detail) | tasks | kanban |
 *        gantt | time | reports.  CSV export: ?export=csv
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}

$lang = current_lang();
$t = pm_strings($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = pm_ready();
$adminName = trim((string)($_SESSION['admin_name'] ?? '')) ?: 'Admin';
$view = (string)($_GET['view'] ?? 'overview');
if (!in_array($view, ['overview', 'projects', 'project', 'tasks', 'kanban', 'gantt', 'time', 'reports'], true)) {
    $view = 'overview';
}
$projectId = (int)($_GET['id'] ?? $_GET['project_id'] ?? 0);
$flash = null;

/* ------------------------------------------------------------------ */
/* CSV export (before any HTML)                                        */
/* ------------------------------------------------------------------ */
if ($ready && ($_GET['export'] ?? '') === 'csv') {
    $projectsById = [];
    foreach (pm_projects() as $p) {
        $projectsById[(int)$p['id']] = pm_field($p, 'title', 'en');
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="mechavision-tasks.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel + Kurdish/Arabic friendly
    fputcsv($out, ['id', 'project', 'title_ku', 'title_en', 'status', 'priority',
        'assignee', 'estimate_hours', 'progress_pct', 'start_date', 'due_date', 'completed_at']);
    foreach (pm_tasks() as $task) {
        fputcsv($out, [
            $task['id'], $projectsById[(int)$task['project_id']] ?? '', $task['title_ku'], $task['title_en'], $task['status'], $task['priority'],
            $task['assignee'], $task['estimate_hours'], $task['progress_pct'], $task['start_date'], $task['due_date'], $task['completed_at'], ]);
    }
    fclose($out);
    exit;
}

/* ------------------------------------------------------------------ */
/* Writes                                                              */
/* ------------------------------------------------------------------ */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $back = 'admin.php?view=' . urlencode($view) . '&lang=' . $lang
        . ($projectId > 0 ? '&id=' . $projectId : '');

    if (!$ready) {
        $flash = ['err', pm_t($t, 'tables_missing')];
    } else {
        switch ($action) {
            case 'save_project': [$clean, $errors] = pm_validate_project($_POST);
                if ($errors !== []) {
                    $flash = ['err', implode(' · ', array_map( static fn(string $k): string => pm_t($t, $k), $errors))];
                    break;
                }
                $id = pm_save_project($clean, (int)($_POST['id'] ?? 0));
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                if ($id > 0) {
                    $back = 'admin.php?view=project&id=' . $id . '&lang=' . $lang;
                }
                break;

            case 'delete_project': pm_delete('mv_pm_projects', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                $back = 'admin.php?view=projects&lang=' . $lang;
                break;

            case 'save_task': [$clean, $errors] = pm_validate_task($_POST);
                if ($errors !== []) {
                    $flash = ['err', implode(' · ', array_map( static fn(string $k): string => pm_t($t, $k), $errors))];
                    break;
                }
                $id = pm_save_task($clean, (int)($_POST['id'] ?? 0));
                if ($id > 0 && isset($_POST['labels'])) {
                    pm_set_task_labels($id, (array)$_POST['labels']);
                }
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                break;

            case 'delete_task': pm_delete('mv_pm_tasks', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            case 'kanban_move':
                // Whole-column order from module.js (or a plain form post).
                $status = (string)($_POST['status'] ?? '');
                $ids = array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))));
                if ($ids === [] && (int)($_POST['id'] ?? 0) > 0) {
                    $ids = [(int)$_POST['id']];
                }
                $okAll = true;
                foreach (array_values($ids) as $position => $taskId) {
                    $okAll = pm_move_task($taskId, $status, $position) && $okAll;
                }
                if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'
                    || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
                    || isset($_POST['ids'])) {
                    header('Content-Type: application/json');
                    echo json_encode(['ok' => $okAll, 'status' => $status, 'count' => count($ids)]);
                    exit;
                }
                $flash = [$okAll ? 'ok' : 'err', pm_t($t, $okAll ? 'saved' : 'error')];
                break;

            case 'save_milestone': [$clean, $errors] = pm_validate_milestone($_POST);
                if ($errors !== []) {
                    $flash = ['err', implode(' · ', array_map( static fn(string $k): string => pm_t($t, $k), $errors))];
                    break;
                }
                $id = pm_save_milestone($clean, (int)($_POST['id'] ?? 0));
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                break;

            case 'delete_milestone': pm_delete('mv_pm_milestones', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            case 'timer_start': $id = pm_timer_start((int)($_POST['task_id'] ?? 0), $adminName);
                $flash = $id > 0
                    ? ['ok', pm_t($t, 'timer_running')]
                    : ['err', pm_t($t, 'error')];
                $back = 'admin.php?view=time&lang=' . $lang;
                break;

            case 'timer_stop': $stopped = pm_timer_stop($adminName);
                $flash = $stopped !== null
                    ? ['ok', pm_t($t, 'saved') . ' · ' . pm_format_minutes((int)$stopped['minutes'])]
                    : ['err', pm_t($t, 'error')];
                $back = 'admin.php?view=time&lang=' . $lang;
                break;

            case 'log_time': $id = pm_log_time( (int)($_POST['task_id'] ?? 0), $adminName, (int)($_POST['minutes'] ?? 0), (string)($_POST['note'] ?? ''),
                    !empty($_POST['billable'])
                );
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                $back = 'admin.php?view=time&lang=' . $lang;
                break;

            case 'delete_time': pm_delete('mv_pm_time_entries', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            case 'add_file': $id = pm_add_file($_POST + ['uploaded_by' => $adminName]);
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                break;

            case 'delete_file': pm_delete('mv_pm_files', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            case 'add_comment': $id = pm_add_comment($_POST + ['author' => $adminName]);
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                break;

            case 'delete_comment': pm_delete('mv_pm_comments', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            case 'add_label': $id = pm_add_label($_POST);
                $flash = $id > 0 ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                break;

            case 'delete_label': pm_delete('mv_pm_labels', (int)($_POST['id'] ?? 0));
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            case 'add_dependency': $ok = pm_add_dependency( (int)($_POST['task_id'] ?? 0), (int)($_POST['depends_on_id'] ?? 0)
                );
                $flash = $ok ? ['ok', pm_t($t, 'saved')] : ['err', pm_t($t, 'error')];
                break;

            case 'delete_dependency': pm_remove_dependency( (int)($_POST['task_id'] ?? 0), (int)($_POST['depends_on_id'] ?? 0)
                );
                $flash = ['ok', pm_t($t, 'deleted')];
                break;

            default: $flash = ['err', pm_t($t, 'error')];
        }
    }
    if (function_exists('flash') && $flash !== null) {
        flash($flash[0] === 'ok' ? 'ok' : 'err', $flash[1]);
    }
    header('Location: ' . $back);
    exit;
}

$sessionFlash = function_exists('take_flash') ? take_flash() : null;
if ($sessionFlash !== null) {
    $flash = [($sessionFlash['type'] ?? '') === 'ok' ? 'ok' : 'err', (string)($sessionFlash['msg'] ?? '')];
}

/* ------------------------------------------------------------------ */
/* Data for the views                                                  */
/* ------------------------------------------------------------------ */
$projects = $ready ? pm_projects() : [];
$allTasks = $ready ? pm_tasks() : [];
$tasksByProject = $ready ? pm_tasks_by_project() : [];
$labels = $ready ? pm_labels() : [];
$labelsByTask = $ready ? pm_task_labels() : [];
$summary = pm_summary($projects, $allTasks);
$running = $ready ? pm_running_timer($adminName) : null;
$project = ($ready && $projectId > 0) ? pm_project($projectId) : null;
$editProject = null;
$editTask = null;
if ($ready && (int)($_GET['edit_project'] ?? 0) > 0) {
    $editProject = pm_project((int)$_GET['edit_project']);
}
if ($ready && (int)($_GET['edit_task'] ?? 0) > 0) {
    $editTask = pm_task((int)$_GET['edit_task']);
}
$kanbanProjectId = (int)($_GET['project_id'] ?? 0);
$ganttProjectId = (int)($_GET['project_id'] ?? 0);

function pm_badge(array $t, string $value): string
{
    return '<span class="pm-badge ' . e($value) . '">' . e(pm_t($t, $value)) . '</span>';
}

function pm_options(array $values, array $t, string $selected): string
{
    $html = '';
    foreach ($values as $value) {
        $html .= '<option value="' . e($value) . '"'
            . ($value === $selected ? ' selected' : '') . '>'
            . e(pm_t($t, $value)) . '</option>';
    }
    return $html;
}

function pm_tri_fields(array $t, array $row, string $base, bool $textarea = false): string
{
    $html = '<div class="pm-tri">';
    foreach (['ku', 'ar', 'en'] as $code) {
        $value = (string)($row[$base . '_' . $code] ?? '');
        $label = pm_t($t, ($textarea ? 'desc_' : 'title_') . $code);
        $html .= '<div><label>' . e($label) . '</label>';
        if ($textarea) {
            $html .= '<textarea name="' . $base . '_' . $code . '" rows="3">'
                . e($value) . '</textarea>';
        } else {
            $html .= '<input name="' . $base . '_' . $code . '" value="' . e($value) . '">';
        }
        $html .= '</div>';
    }
    return $html . '</div>';
}

function pm_delete_form(array $t, string $action, int $id, array $extra = []): string
{
    $html = '<form method="post" data-confirm="' . e(pm_t($t, 'confirm_delete')) . '">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
    foreach ($extra as $key => $value) {
        $html .= '<input type="hidden" name="' . e((string)$key)
            . '" value="' . e((string)$value) . '">';
    }
    return $html . '<button class="pm-btn danger small" type="submit">'
        . e(pm_t($t, 'delete')) . '</button></form>';
}

function pm_progress_bar(float $pct): string
{
    $width = max(0.0, min(100.0, $pct));
    return '<div class="pm-progress"><i data-w="' . e((string)$width)
        . '%" style="width:' . e((string)$width) . '%"></i></div>';
}
?>
<!DOCTYPE html><html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(pm_t($t, 'admin_title')) ?> — Mechavision</title><link rel="stylesheet" href="../../assets/css/style.css"><link rel="stylesheet" href="module.css">
</head><body><main class="pm" data-csrf="<?= e(csrf_token()) ?>"><div class="pm-wrap">

  <header class="pm-head"><div><p class="pm-kicker">◉ Mechavision · <?= e(pm_t($t, 'admin')) ?></p><h1><?= e(pm_t($t, 'admin_title')) ?></h1>
      <p><?= e($adminName) ?></p></div><div class="pm-tools"><nav class="pm-lang" aria-label="Language">
        <?php foreach (['ku', 'ar', 'en'] as $code): ?>
          <a class="<?= $code === $lang ? 'on' : '' ?>"
             href="?view=<?= e($view) ?>&amp;lang=<?= e($code) ?><?= $projectId > 0 ? '&amp;id=' . $projectId : '' ?>">
            <?= e(strtoupper($code)) ?></a>
        <?php endforeach; ?>
      </nav><a class="pm-btn ghost small" href="index.php?lang=<?= e($lang) ?>"><?= e(pm_t($t, 'public_projects')) ?></a>
      <a class="pm-btn ghost small" href="../../admin/index.php"><?= e(pm_t($t, 'admin')) ?></a></div></header>

  <?php if ($flash !== null): ?>
    <div class="pm-alert <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div>
  <?php endif; ?>

  <?php if (!$ready): ?>
    <div class="pm-alert warn"><strong><?= e(pm_t($t, 'tables_missing')) ?></strong><br><?= e(pm_t($t, 'setup_hint')) ?> (<code>modules/projects/schema.sql</code>)
    </div>
  <?php endif; ?>

  <?php if ($running !== null): ?>
    <?php $runningTask = pm_task((int)$running['task_id']); ?>
    <div class="pm-timer" data-pm-timer
         data-started="<?= (int)strtotime((string)$running['started_at']) ?>">
      <span class="pm-pulse"></span><span class="clock">00:00:00</span><span class="what"><?= e(pm_t($t, 'timer_running')) ?>:
        <strong><?= e($runningTask !== null ? pm_field($runningTask, 'title', $lang) : '') ?></strong></span><form method="post"><?= csrf_field() ?>
        <input type="hidden" name="action" value="timer_stop"><button class="pm-btn small" type="submit">■ <?= e(pm_t($t, 'stop_timer')) ?></button></form></div>
  <?php endif; ?>

  <nav class="pm-tabs"><?php
      $tabs = [
          'overview' => 'overview', 'projects' => 'all_projects', 'tasks' => 'tasks', 'kanban' => 'kanban', 'gantt' => 'gantt',
          'time' => 'time_tracking', 'reports' => 'reports', ];
      foreach ($tabs as $key => $labelKey): ?>
      <a class="<?= $view === $key || ($view === 'project' && $key === 'projects') ? 'on' : '' ?>"
         href="?view=<?= e($key) ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, $labelKey)) ?></a>
    <?php endforeach; ?>
    <a href="?export=csv&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'export_csv')) ?></a></nav>

<?php if ($view === 'overview'): ?>
  <div class="pm-stats"><div class="pm-stat"><b><?= (int)$summary['projects'] ?></b><span><?= e(pm_t($t, 'all_projects')) ?></span></div>
    <div class="pm-stat"><b><?= (int)$summary['active_projects'] ?></b><span><?= e(pm_t($t, 'active')) ?></span></div>
    <div class="pm-stat"><b><?= (int)$summary['open_tasks'] ?></b><span><?= e(pm_t($t, 'open_tasks')) ?></span></div>
    <div class="pm-stat ok"><b><?= (int)$summary['done_tasks'] ?></b><span><?= e(pm_t($t, 'done')) ?></span></div>
    <div class="pm-stat <?= $summary['overdue_tasks'] > 0 ? 'bad' : '' ?>">
      <b><?= (int)$summary['overdue_tasks'] ?></b><span><?= e(pm_t($t, 'overdue')) ?></span></div>
    <div class="pm-stat"><b><?= e((string)$summary['progress']) ?>%</b><span><?= e(pm_t($t, 'progress')) ?></span></div>
    <div class="pm-stat"><b><?= e((string)$summary['velocity']) ?></b><span><?= e(pm_t($t, 'velocity') . ' ' . pm_t($t, 'per_week')) ?></span></div>
    <div class="pm-stat"><b><?= e($summary['forecast'] ?? '—') ?></b><span><?= e(pm_t($t, 'forecast')) ?></span></div></div>

  <div class="pm-detail"><section class="pm-panel"><h2><?= e(pm_t($t, 'all_projects')) ?></h2>
      <?php if ($projects === []): ?>
        <p class="pm-empty"><?= e(pm_t($t, 'no_projects')) ?></p>
      <?php endif; ?>
      <?php foreach ($projects as $p): ?>
        <?php $tasks = $tasksByProject[(int)$p['id']] ?? []; ?>
        <div class="pm-task">
          <span class="pm-dot <?= e((string)$p['status'] === 'active' ? 'in_progress' : ((string)$p['status'] === 'done' ? 'done' : '')) ?>"></span>
          <div class="grow"><div class="t"><a href="?view=project&amp;id=<?= (int)$p['id'] ?>&amp;lang=<?= e($lang) ?>"
              style="color:inherit"><?= e(pm_field($p, 'title', $lang)) ?></a></div>
            <div class="sub"><?= pm_badge($t, (string)$p['status']) ?>
              <?= pm_badge($t, pm_project_health($p, $tasks)) ?>
              <span><?= e(pm_t($t, 'progress')) ?>: <?= e((string)pm_progress_pct($tasks)) ?>%</span>
              <?php if (!empty($p['due_date'])): ?><span>📅 <?= e((string)$p['due_date']) ?></span><?php endif; ?>
            </div><?= pm_progress_bar(pm_progress_pct($tasks)) ?>
          </div></div>
      <?php endforeach; ?>
    </section>

    <section class="pm-panel"><h2><?= e(pm_t($t, 'overdue')) ?> + <?= e(pm_t($t, 'due_soon')) ?></h2><?php
        $attention = pm_sort_by_urgency(array_values(array_filter( $allTasks, static fn(array $task): bool => pm_is_overdue($task) || pm_is_due_soon($task)
        )));
      ?>
      <?php if ($attention === []): ?>
        <p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p>
      <?php endif; ?>
      <?php foreach (array_slice($attention, 0, 12) as $task): ?>
        <?php [$dueKey, $dueNum] = pm_due_state($task); ?>
        <div class="pm-task"><span class="pm-dot <?= e((string)$task['status']) ?>"></span><div class="grow">
            <div class="t"><?= e(pm_field($task, 'title', $lang)) ?></div><div class="sub"><?= pm_badge($t, (string)$task['priority']) ?>
              <?php if ($dueKey === 'overdue'): ?>
                <span class="pm-badge overdue"><?= e($dueNum . ' ' . pm_t($t, 'days_overdue')) ?></span>
              <?php else: ?>
                <span class="pm-badge due_soon"><?= e($dueNum . ' ' . pm_t($t, 'days_left')) ?></span>
              <?php endif; ?>
              <span><?= e((string)$task['assignee']) ?></span></div></div></div>
      <?php endforeach; ?>
    </section></div>

<?php elseif ($view === 'projects'): ?>
  <section class="pm-panel"><h2><?= e($editProject !== null ? pm_t($t, 'edit_project') : pm_t($t, 'new_project')) ?></h2><form class="pm-form" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_project"><input type="hidden" name="id" value="<?= (int)($editProject['id'] ?? 0) ?>">
      <?= pm_tri_fields($t, $editProject ?? [], 'title') ?>
      <?= pm_tri_fields($t, $editProject ?? [], 'desc', true) ?>
      <div><label><?= e(pm_t($t, 'client')) ?></label><input name="client" value="<?= e((string)($editProject['client'] ?? '')) ?>"></div>
      <div><label><?= e(pm_t($t, 'category')) ?></label><input name="category" value="<?= e((string)($editProject['category'] ?? '')) ?>"></div>
      <div><label><?= e(pm_t($t, 'owner')) ?></label><input name="owner_name" value="<?= e((string)($editProject['owner_name'] ?? $adminName)) ?>"></div>
      <div><label><?= e(pm_t($t, 'slug')) ?></label><input name="slug" value="<?= e((string)($editProject['slug'] ?? '')) ?>"></div>
      <div><label><?= e(pm_t($t, 'status')) ?></label>
        <select name="status"><?= pm_options(PM_PROJECT_STATUSES, $t, (string)($editProject['status'] ?? 'planning')) ?></select></div>
      <div><label><?= e(pm_t($t, 'priority')) ?></label>
        <select name="priority"><?= pm_options(PM_PRIORITIES, $t, (string)($editProject['priority'] ?? 'normal')) ?></select></div>
      <div><label><?= e(pm_t($t, 'start_date')) ?></label><input type="date" name="start_date" value="<?= e((string)($editProject['start_date'] ?? '')) ?>"></div>
      <div><label><?= e(pm_t($t, 'due_date')) ?></label><input type="date" name="due_date" value="<?= e((string)($editProject['due_date'] ?? '')) ?>"></div>
      <div><label><?= e(pm_t($t, 'budget_hours')) ?></label><input type="number" step="0.5" min="0" name="budget_hours"
               value="<?= e((string)($editProject['budget_hours'] ?? 0)) ?>"></div>
      <div><label><?= e(pm_t($t, 'color')) ?></label>
        <input type="color" name="color" value="<?= e(pm_valid_color((string)($editProject['color'] ?? '#e8102e'))) ?>"></div>
      <div><label><?= e(pm_t($t, 'sort_order')) ?></label><input type="number" name="sort_order" value="<?= (int)($editProject['sort_order'] ?? 0) ?>"></div>
      <div><label class="check"><input type="checkbox" name="is_public" value="1"<?= !empty($editProject['is_public']) ? 'checked' : '' ?>>
        <?= e(pm_t($t, 'is_public')) ?></label></div><div class="actions"><button class="pm-btn" type="submit"><?= e(pm_t($t, 'save')) ?></button>
        <?php if ($editProject !== null): ?>
          <a class="pm-btn ghost" href="?view=projects&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'cancel')) ?></a>
        <?php endif; ?>
      </div></form></section>

  <section class="pm-panel"><h2><?= e(pm_t($t, 'all_projects')) ?> (<?= count($projects) ?>)</h2><div class="pm-table-wrap"><table class="pm-table"><thead><tr>
        <th><?= e(pm_t($t, 'project')) ?></th><th><?= e(pm_t($t, 'status')) ?></th><th><?= e(pm_t($t, 'health')) ?></th><th><?= e(pm_t($t, 'progress')) ?></th>
        <th><?= e(pm_t($t, 'tasks')) ?></th><th><?= e(pm_t($t, 'due_date')) ?></th><th><?= e(pm_t($t, 'is_public')) ?></th><th></th></tr></thead><tbody>
      <?php foreach ($projects as $p): ?>
        <?php $tasks = $tasksByProject[(int)$p['id']] ?? []; ?>
        <tr><td><a href="?view=project&amp;id=<?= (int)$p['id'] ?>&amp;lang=<?= e($lang) ?>"
                 style="color:inherit;font-weight:700"><?= e(pm_field($p, 'title', $lang)) ?></a>
              <br><small style="color:var(--pm-muted)"><?= e((string)$p['client']) ?> · <?= e((string)$p['category']) ?></small></td>
          <td><?= pm_badge($t, (string)$p['status']) ?></td><td><?= pm_badge($t, pm_project_health($p, $tasks)) ?></td>
          <td class="num"><?= e((string)pm_progress_pct($tasks)) ?>%</td><td class="num"><?= count(pm_open_tasks($tasks)) ?>/<?= count($tasks) ?></td>
          <td><?= e((string)($p['due_date'] ?? '—')) ?></td><td><?= !empty($p['is_public']) ? '✓' : '—' ?></td><td><span class="pm-inline">
            <a class="pm-btn ghost small" href="?view=projects&amp;edit_project=<?= (int)$p['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'edit')) ?></a>
            <?= pm_delete_form($t, 'delete_project', (int)$p['id']) ?>
          </span></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php if ($projects === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_projects')) ?></p><?php endif; ?>
  </section>

<?php elseif ($view === 'project'): ?>
  <?php if ($project === null): ?>
    <p class="pm-empty"><?= e(pm_t($t, 'no_projects')) ?></p>
  <?php else: ?>
    <?php
      $tasks = pm_tasks((int)$project['id']);
      $milestoneRows = pm_milestone_summary(pm_milestones((int)$project['id']), $tasks);
      $entries = pm_time_entries((int)$project['id']);
      $tracked = array_sum(array_map( static fn(array $e): int => pm_entry_minutes($e), $entries));
      $burn = pm_budget_burn($project, (int)$tracked);
      $files = pm_files((int)$project['id']);
      $comments = pm_comments((int)$project['id'], true);
      $deps = pm_dependencies((int)$project['id']);
      $critical = pm_critical_path($tasks, $deps);
      $taskTitles = [];
      foreach ($tasks as $task) {
          $taskTitles[(int)$task['id']] = pm_field($task, 'title', $lang);
      }
    ?>
    <p class="pm-crumbs"><a href="?view=projects&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'all_projects')) ?></a> / <?= e(pm_field($project, 'title', $lang)) ?></p>
    <section class="pm-panel"><p class="pm-cat"><?= e((string)$project['category']) ?></p>
      <h2 style="font-size:1.6rem"><?= e(pm_field($project, 'title', $lang)) ?></h2><p style="color:var(--pm-muted)"><?= e(pm_field($project, 'desc', $lang)) ?></p>
      <div class="pm-meta"><?= pm_badge($t, (string)$project['status']) ?>
        <?= pm_badge($t, (string)$project['priority']) ?>
        <?= pm_badge($t, pm_project_health($project, $tasks)) ?>
        <span><?= e(pm_t($t, 'progress')) ?>: <b><?= e((string)pm_progress_pct($tasks)) ?>%</b></span>
        <span><?= e(pm_t($t, 'spent')) ?>: <b><?= e(pm_format_minutes((int)$tracked)) ?></b></span>
        <?php if ($burn !== null): ?>
          <span><?= e(pm_t($t, 'budget_hours')) ?>: <b><?= e((string)$burn) ?>%</b></span>
        <?php endif; ?>
        <?php if ($critical['path'] !== []): ?>
          <span><?= e(pm_t($t, 'critical_path')) ?>: <b><?= e((string)$critical['hours']) ?>h</b></span>
        <?php endif; ?>
      </div><?= pm_progress_bar(pm_progress_pct($tasks)) ?>
      <div class="pm-meta">
        <a class="pm-btn ghost small" href="?view=kanban&amp;project_id=<?= (int)$project['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'kanban')) ?></a>
        <a class="pm-btn ghost small" href="?view=gantt&amp;project_id=<?= (int)$project['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'gantt')) ?></a>
        <a class="pm-btn ghost small" href="?view=tasks&amp;project_id=<?= (int)$project['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'new_task')) ?></a>
        <a class="pm-btn ghost small" href="?view=projects&amp;edit_project=<?= (int)$project['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'edit_project')) ?></a>
      </div></section>

    <div class="pm-detail"><div><section class="pm-panel"><h2><?= e(pm_t($t, 'tasks')) ?> (<?= count($tasks) ?>)</h2>
          <?php foreach (pm_sort_by_urgency($tasks) as $task): ?>
            <?php [$dueKey, $dueNum] = pm_due_state($task); ?>
            <div class="pm-task <?= ($task['parent_id'] ?? null) ? 'child' : '' ?> <?= $task['status'] === 'done' ? 'done' : '' ?>">
              <span class="pm-dot <?= e((string)$task['status']) ?>"></span><div class="grow"><div class="t"><?= e(pm_field($task, 'title', $lang)) ?></div>
                <div class="sub"><?= pm_badge($t, (string)$task['status']) ?>
                  <?= pm_badge($t, (string)$task['priority']) ?>
                  <?php foreach ($labelsByTask[(int)$task['id']] ?? [] as $label): ?>
                    <span class="pm-label" style="--pm-label:<?= e(pm_valid_color((string)$label['color'])) ?>"><?= e(pm_field($label, 'name', $lang)) ?></span>
                  <?php endforeach; ?>
                  <span><?= e((string)$task['assignee']) ?></span>
                  <?php if (!empty($task['due_date'])): ?><span>📅 <?= e((string)$task['due_date']) ?></span><?php endif; ?>
                  <?php if ($dueKey === 'overdue'): ?>
                    <span class="pm-badge overdue"><?= e($dueNum . ' ' . pm_t($t, 'days_overdue')) ?></span>
                  <?php endif; ?>
                  <?php if (in_array((int)$task['id'], $critical['path'], true)): ?>
                    <span class="pm-badge due_soon"><?= e(pm_t($t, 'critical_path')) ?></span>
                  <?php endif; ?>
                </div></div><span class="pm-inline"><form method="post"><?= csrf_field() ?>
                  <input type="hidden" name="action" value="timer_start"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
                  <button class="pm-btn ghost small" type="submit">▶</button></form>
                <a class="pm-btn ghost small" href="?view=tasks&amp;edit_task=<?= (int)$task['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'edit')) ?></a>
                <?= pm_delete_form($t, 'delete_task', (int)$task['id']) ?>
              </span></div>
          <?php endforeach; ?>
          <?php if ($tasks === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_tasks')) ?></p><?php endif; ?>
        </section>

        <section class="pm-panel"><h2><?= e(pm_t($t, 'dependencies')) ?></h2>
          <?php foreach ($deps as $dep): ?>
            <div class="pm-task"><div class="grow"><?= e($taskTitles[(int)$dep['task_id']] ?? ('#' . $dep['task_id'])) ?>
              ← <?= e(pm_t($t, 'depends_on')) ?> ←
              <?= e($taskTitles[(int)$dep['depends_on_id']] ?? ('#' . $dep['depends_on_id'])) ?>
            </div><?= pm_delete_form($t, 'delete_dependency', 0, [
                'task_id' => $dep['task_id'], 'depends_on_id' => $dep['depends_on_id']]) ?>
            </div>
          <?php endforeach; ?>
          <form class="pm-form" method="post"><?= csrf_field() ?>
            <input type="hidden" name="action" value="add_dependency"><div><label><?= e(pm_t($t, 'task')) ?></label><select name="task_id">
              <?php foreach ($tasks as $task): ?>
                <option value="<?= (int)$task['id'] ?>"><?= e(pm_field($task, 'title', $lang)) ?></option>
              <?php endforeach; ?></select></div>
            <div><label><?= e(pm_t($t, 'depends_on')) ?></label><select name="depends_on_id">
              <?php foreach ($tasks as $task): ?>
                <option value="<?= (int)$task['id'] ?>"><?= e(pm_field($task, 'title', $lang)) ?></option>
              <?php endforeach; ?></select></div>
            <div class="actions"><button class="pm-btn small" type="submit"><?= e(pm_t($t, 'save')) ?></button></div></form></section>

        <section class="pm-panel"><h2><?= e(pm_t($t, 'comments')) ?></h2>
          <?php foreach ($comments as $comment): ?>
            <div class="pm-comment"><span class="who"><?= e((string)$comment['author']) ?></span>
              <span class="when"><?= e(substr((string)$comment['created_at'], 0, 16)) ?></span>
              <?php if (!empty($comment['is_internal'])): ?>
                <span class="pm-badge on_hold"><?= e(pm_t($t, 'internal')) ?></span>
              <?php endif; ?>
              <p><?= e((string)$comment['body']) ?></p><?= pm_delete_form($t, 'delete_comment', (int)$comment['id']) ?>
            </div>
          <?php endforeach; ?>
          <form method="post"><?= csrf_field() ?>
            <input type="hidden" name="action" value="add_comment"><input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
            <div class="field"><label><?= e(pm_t($t, 'add_comment')) ?></label>
              <textarea name="body" rows="3" required placeholder="<?= e(pm_t($t, 'comment_ph')) ?>"></textarea></div><div class="pm-meta">
              <label class="check"><input type="checkbox" name="is_internal" value="1" checked><?= e(pm_t($t, 'internal')) ?></label>
              <select name="task_id" style="max-width:280px"><option value="0"><?= e(pm_t($t, 'none')) ?> · <?= e(pm_t($t, 'task')) ?></option>
                <?php foreach ($tasks as $task): ?>
                  <option value="<?= (int)$task['id'] ?>"><?= e(pm_field($task, 'title', $lang)) ?></option>
                <?php endforeach; ?>
              </select><button class="pm-btn small" type="submit"><?= e(pm_t($t, 'save')) ?></button></div></form></section></div>

      <div><section class="pm-panel"><h2><?= e(pm_t($t, 'milestones')) ?></h2>
          <?php foreach ($milestoneRows as $row): ?>
            <?php $m = $row['milestone']; ?>
            <div class="pm-mile <?= e((string)$m['status']) ?>"><span class="flag">⚑</span><div class="grow"><strong><?= e(pm_field($m, 'title', $lang)) ?></strong>
                <?= pm_badge($t, (string)$m['status']) ?>
                <div class="pm-meta">
                  <?php if (!empty($m['due_date'])): ?><span>📅 <?= e((string)$m['due_date']) ?></span><?php endif; ?>
                  <span><?= e($row['done'] . '/' . $row['tasks']) ?> · <?= e((string)$row['progress']) ?>%</span></div>
                <?= pm_progress_bar((float)$row['progress']) ?>
                <?= pm_delete_form($t, 'delete_milestone', (int)$m['id']) ?>
              </div></div>
          <?php endforeach; ?>
          <form method="post" style="margin-top:16px"><?= csrf_field() ?>
            <input type="hidden" name="action" value="save_milestone"><input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
            <?= pm_tri_fields($t, [], 'title') ?>
            <div class="pm-form"><div><label><?= e(pm_t($t, 'due_date')) ?></label><input type="date" name="due_date"></div>
              <div><label><?= e(pm_t($t, 'status')) ?></label><select name="status"><?= pm_options(PM_MILESTONE_STATUSES, $t, 'pending') ?></select></div>
              <div class="actions"><button class="pm-btn small" type="submit"><?= e(pm_t($t, 'new_milestone')) ?></button></div></div></form></section>

        <section class="pm-panel"><h2><?= e(pm_t($t, 'file_registry')) ?></h2>
          <?php foreach ($files as $file): ?>
            <div class="pm-file"><span>📎</span><a href="<?= e((string)$file['path']) ?>" target="_blank" rel="noopener noreferrer">
                <?= e((string)$file['name']) ?></a><span class="size"><?= e((string)$file['uploaded_by']) ?></span>
              <?= pm_delete_form($t, 'delete_file', (int)$file['id']) ?>
            </div>
          <?php endforeach; ?>
          <?php if ($files === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p><?php endif; ?>
          <form method="post" style="margin-top:14px"><?= csrf_field() ?>
            <input type="hidden" name="action" value="add_file"><input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
            <div><label><?= e(pm_t($t, 'file_name')) ?></label><input name="name" required></div><div><label><?= e(pm_t($t, 'file_url')) ?></label>
              <input name="path" required placeholder="https://… / assets/uploads/…"></div><div><label><?= e(pm_t($t, 'task')) ?></label><select name="task_id">
                <option value="0"><?= e(pm_t($t, 'none')) ?></option>
                <?php foreach ($tasks as $task): ?>
                  <option value="<?= (int)$task['id'] ?>"><?= e(pm_field($task, 'title', $lang)) ?></option>
                <?php endforeach; ?>
              </select></div><div class="pm-meta"><button class="pm-btn small" type="submit"><?= e(pm_t($t, 'add_file')) ?></button></div></form></section>

        <section class="pm-panel"><h2><?= e(pm_t($t, 'labels')) ?></h2><div class="pm-meta">
            <?php foreach ($labels as $label): ?>
              <span class="pm-inline"><span class="pm-label" style="--pm-label:<?= e(pm_valid_color((string)$label['color'])) ?>">
                  <?= e(pm_field($label, 'name', $lang)) ?></span><?= pm_delete_form($t, 'delete_label', (int)$label['id']) ?>
              </span>
            <?php endforeach; ?>
          </div><form method="post" style="margin-top:14px"><?= csrf_field() ?>
            <input type="hidden" name="action" value="add_label"><div class="pm-tri">
              <div><label><?= e(pm_t($t, 'label')) ?> (KU)</label><input name="name_ku"></div>
              <div><label><?= e(pm_t($t, 'label')) ?> (AR)</label><input name="name_ar"></div>
              <div><label><?= e(pm_t($t, 'label')) ?> (EN)</label><input name="name_en"></div></div><div class="pm-meta">
              <input type="color" name="color" value="#e8102e" style="max-width:90px">
              <button class="pm-btn small" type="submit"><?= e(pm_t($t, 'add_label')) ?></button></div></form></section></div></div>
  <?php endif; ?>

<?php elseif ($view === 'tasks'): ?>
  <?php
    $filterProject = (int)($_GET['project_id'] ?? ($editTask['project_id'] ?? 0));
    $shown = pm_filter_tasks($allTasks, [
        'q' => (string)($_GET['q'] ?? ''), 'status' => (string)($_GET['status'] ?? ''), 'priority' => (string)($_GET['priority'] ?? ''),
        'assignee' => (string)($_GET['assignee'] ?? ''), 'project_id' => $filterProject ?: null, ], $lang);
    $shown = pm_sort_by_urgency($shown);
    $projectNames = [];
    foreach ($projects as $p) {
        $projectNames[(int)$p['id']] = pm_field($p, 'title', $lang);
    }
    $formProjectId = (int)($editTask['project_id'] ?? $filterProject);
    $parentOptions = array_values(array_filter( $allTasks, static fn(array $task): bool => ($task['parent_id'] ?? null) === null
            && (int)($task['id'] ?? 0) !== (int)($editTask['id'] ?? 0)
    ));
    $editLabelIds = array_map( static fn(array $l): int => (int)$l['id'], $labelsByTask[(int)($editTask['id'] ?? 0)] ?? []
    );
  ?>
  <section class="pm-panel"><h2><?= e($editTask !== null ? pm_t($t, 'edit_task') : pm_t($t, 'new_task')) ?></h2><form class="pm-form" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_task"><input type="hidden" name="id" value="<?= (int)($editTask['id'] ?? 0) ?>">
      <?= pm_tri_fields($t, $editTask ?? [], 'title') ?>
      <?= pm_tri_fields($t, $editTask ?? [], 'desc', true) ?>
      <div><label><?= e(pm_t($t, 'project')) ?></label><select name="project_id" required><option value="0"><?= e(pm_t($t, 'none')) ?></option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $formProjectId ? 'selected' : '' ?>><?= e(pm_field($p, 'title', $lang)) ?></option>
          <?php endforeach; ?>
        </select></div><div><label><?= e(pm_t($t, 'parent_task')) ?> / <?= e(pm_t($t, 'subtasks')) ?></label><select name="parent_id">
          <option value="0"><?= e(pm_t($t, 'none')) ?></option>
          <?php foreach ($parentOptions as $task): ?>
            <option value="<?= (int)$task['id'] ?>"<?= (int)($editTask['parent_id'] ?? 0) === (int)$task['id'] ? 'selected' : '' ?>>
              <?= e(pm_field($task, 'title', $lang)) ?></option>
          <?php endforeach; ?>
        </select></div><div><label><?= e(pm_t($t, 'milestone')) ?></label><select name="milestone_id"><option value="0"><?= e(pm_t($t, 'none')) ?></option>
          <?php foreach (pm_milestones() as $m): ?>
            <option value="<?= (int)$m['id'] ?>"<?= (int)($editTask['milestone_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>>
              <?= e(pm_field($m, 'title', $lang)) ?></option>
          <?php endforeach; ?>
        </select></div><div><label><?= e(pm_t($t, 'assignee')) ?></label><input name="assignee" list="pm-people"
               value="<?= e((string)($editTask['assignee'] ?? $adminName)) ?>">
        <datalist id="pm-people">
          <?php foreach (pm_distinct($allTasks, 'assignee') as $person): ?>
            <option value="<?= e($person) ?>"></option>
          <?php endforeach; ?>
        </datalist></div><div><label><?= e(pm_t($t, 'status')) ?></label>
        <select name="status"><?= pm_options(PM_TASK_STATUSES, $t, (string)($editTask['status'] ?? 'todo')) ?></select></div>
      <div><label><?= e(pm_t($t, 'priority')) ?></label>
        <select name="priority"><?= pm_options(PM_PRIORITIES, $t, (string)($editTask['priority'] ?? 'normal')) ?></select></div>
      <div><label><?= e(pm_t($t, 'estimate')) ?></label><input type="number" step="0.5" min="0" name="estimate_hours"
               value="<?= e((string)($editTask['estimate_hours'] ?? 0)) ?>"></div>
      <div><label><?= e(pm_t($t, 'progress_pct')) ?></label><input type="number" min="0" max="100" name="progress_pct"
               value="<?= (int)($editTask['progress_pct'] ?? 0) ?>"></div>
      <div><label><?= e(pm_t($t, 'start_date')) ?></label><input type="date" name="start_date" value="<?= e((string)($editTask['start_date'] ?? '')) ?>"></div>
      <div><label><?= e(pm_t($t, 'due_date')) ?></label><input type="date" name="due_date" value="<?= e((string)($editTask['due_date'] ?? '')) ?>"></div>
      <div class="full"><label><?= e(pm_t($t, 'labels')) ?></label><div class="pm-checks">
          <?php foreach ($labels as $label): ?>
            <label class="check"><input type="checkbox" name="labels[]" value="<?= (int)$label['id'] ?>"
                     <?= in_array((int)$label['id'], $editLabelIds, true) ? 'checked' : '' ?>>
              <span class="pm-label" style="--pm-label:<?= e(pm_valid_color((string)$label['color'])) ?>"><?= e(pm_field($label, 'name', $lang)) ?></span></label>
          <?php endforeach; ?>
          <?php if ($labels === []): ?><span><?= e(pm_t($t, 'no_data')) ?></span><?php endif; ?>
        </div></div><div class="actions"><button class="pm-btn" type="submit"><?= e(pm_t($t, 'save')) ?></button>
        <?php if ($editTask !== null): ?>
          <a class="pm-btn ghost" href="?view=tasks&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'cancel')) ?></a>
        <?php endif; ?>
      </div></form></section>

  <form class="pm-filters" method="get"><input type="hidden" name="view" value="tasks"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div class="grow"><input type="search" name="q" value="<?= e((string)($_GET['q'] ?? '')) ?>"
      placeholder="<?= e(pm_t($t, 'search_ph')) ?>"></div>
    <div><select name="project_id"><option value="0"><?= e(pm_t($t, 'all_projects')) ?></option>
      <?php foreach ($projects as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $filterProject ? 'selected' : '' ?>><?= e(pm_field($p, 'title', $lang)) ?></option>
      <?php endforeach; ?></select></div>
    <div><select name="status"><option value=""><?= e(pm_t($t, 'all')) ?> · <?= e(pm_t($t, 'status')) ?></option>
      <?= pm_options(PM_TASK_STATUSES, $t, (string)($_GET['status'] ?? '')) ?></select></div><div><select name="priority">
      <option value=""><?= e(pm_t($t, 'all')) ?> · <?= e(pm_t($t, 'priority')) ?></option>
      <?= pm_options(PM_PRIORITIES, $t, (string)($_GET['priority'] ?? '')) ?></select></div>
    <button class="pm-btn" type="submit"><?= e(pm_t($t, 'filter')) ?></button></form>

  <section class="pm-panel"><h2><?= e(pm_t($t, 'tasks')) ?> (<?= count($shown) ?>)</h2><div class="pm-table-wrap"><table class="pm-table"><thead><tr>
        <th><?= e(pm_t($t, 'task')) ?></th><th><?= e(pm_t($t, 'project')) ?></th><th><?= e(pm_t($t, 'status')) ?></th><th><?= e(pm_t($t, 'priority')) ?></th>
        <th><?= e(pm_t($t, 'assignee')) ?></th><th><?= e(pm_t($t, 'estimate')) ?></th><th><?= e(pm_t($t, 'due_date')) ?></th><th></th></tr></thead><tbody>
      <?php foreach ($shown as $task): ?>
        <?php [$dueKey, $dueNum] = pm_due_state($task); ?>
        <tr><td style="font-weight:700"><?= ($task['parent_id'] ?? null) ? '↳ ' : '' ?>
            <?= e(pm_field($task, 'title', $lang)) ?>
            <?php foreach ($labelsByTask[(int)$task['id']] ?? [] as $label): ?>
              <span class="pm-label" style="--pm-label:<?= e(pm_valid_color((string)$label['color'])) ?>"><?= e(pm_field($label, 'name', $lang)) ?></span>
            <?php endforeach; ?></td>
          <td><?= e($projectNames[(int)$task['project_id']] ?? '') ?></td><td><?= pm_badge($t, (string)$task['status']) ?></td>
          <td><?= pm_badge($t, (string)$task['priority']) ?></td><td><?= e((string)$task['assignee']) ?></td>
          <td class="num"><?= e((string)$task['estimate_hours']) ?>h</td><td><?= e((string)($task['due_date'] ?? '—')) ?>
            <?php if ($dueKey === 'overdue'): ?>
              <span class="pm-badge overdue"><?= e($dueNum . ' ' . pm_t($t, 'days_overdue')) ?></span>
            <?php endif; ?></td>
          <td><span class="pm-inline"><form method="post"><?= csrf_field() ?>
              <input type="hidden" name="action" value="timer_start"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
              <button class="pm-btn ghost small" type="submit" title="<?= e(pm_t($t, 'start_timer')) ?>">▶</button></form>
            <a class="pm-btn ghost small" href="?view=tasks&amp;edit_task=<?= (int)$task['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'edit')) ?></a>
            <?= pm_delete_form($t, 'delete_task', (int)$task['id']) ?>
          </span></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php if ($shown === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_tasks')) ?></p><?php endif; ?>
  </section>

<?php elseif ($view === 'kanban'): ?>
  <?php
    $boardTasks = $kanbanProjectId > 0 ? pm_tasks($kanbanProjectId) : $allTasks;
    $byStatus = array_fill_keys(PM_TASK_STATUSES, []);
    foreach ($boardTasks as $task) {
        $byStatus[(string)$task['status']][] = $task;
    }
    foreach ($byStatus as &$column) {
        usort($column, static fn(array $a, array $b): int => (int)$a['sort_order'] <=> (int)$b['sort_order']);
    }
    unset($column);
    $projectColors = [];
    $projectNames = [];
    foreach ($projects as $p) {
        $projectColors[(int)$p['id']] = pm_valid_color((string)$p['color']);
        $projectNames[(int)$p['id']] = pm_field($p, 'title', $lang);
    }
  ?>
  <form class="pm-filters" method="get"><input type="hidden" name="view" value="kanban"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div class="grow"><select name="project_id"><option value="0"><?= e(pm_t($t, 'all_projects')) ?></option>
      <?php foreach ($projects as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $kanbanProjectId ? 'selected' : '' ?>><?= e(pm_field($p, 'title', $lang)) ?></option>
      <?php endforeach; ?></select></div>
    <button class="pm-btn" type="submit"><?= e(pm_t($t, 'filter')) ?></button><span style="color:var(--pm-muted)"><?= e(pm_t($t, 'drag_hint')) ?></span></form>

  <div class="pm-kanban" data-pm-kanban>
    <?php foreach (PM_TASK_STATUSES as $status): ?>
      <section class="pm-col" data-status="<?= e($status) ?>"><h3><?= e(pm_t($t, $status)) ?> <span class="count"><?= count($byStatus[$status]) ?></span></h3>
        <?php foreach ($byStatus[$status] as $task): ?>
          <?php [$dueKey, $dueNum] = pm_due_state($task); ?>
          <article class="pm-kcard" data-task-id="<?= (int)$task['id'] ?>"
                   data-status="<?= e($status) ?>"
                   style="--pm-card:<?= e($projectColors[(int)$task['project_id']] ?? '#e8102e') ?>">
            <div class="t"><?= ($task['parent_id'] ?? null) ? '↳ ' : '' ?>
              <?= e(pm_field($task, 'title', $lang)) ?></div><div class="sub"><span><?= e($projectNames[(int)$task['project_id']] ?? '') ?></span>
              <?= pm_badge($t, (string)$task['priority']) ?>
              <?php foreach ($labelsByTask[(int)$task['id']] ?? [] as $label): ?>
                <span class="pm-label" style="--pm-label:<?= e(pm_valid_color((string)$label['color'])) ?>"><?= e(pm_field($label, 'name', $lang)) ?></span>
              <?php endforeach; ?>
            </div><div class="sub"><span>👤 <?= e((string)$task['assignee']) ?></span>
              <?php if (!empty($task['due_date'])): ?><span>📅 <?= e((string)$task['due_date']) ?></span><?php endif; ?>
              <?php if ($dueKey === 'overdue'): ?>
                <span class="pm-badge overdue"><?= e($dueNum . ' ' . pm_t($t, 'days_overdue')) ?></span>
              <?php endif; ?>
            </div><?= pm_progress_bar(pm_task_fraction($task) * 100) ?>
            <div class="sub"><a href="?view=tasks&amp;edit_task=<?= (int)$task['id'] ?>&amp;lang=<?= e($lang) ?>"
                 style="color:var(--pm-silver)"><?= e(pm_t($t, 'edit')) ?></a>
            </div></article>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </div>

<?php elseif ($view === 'gantt'): ?>
  <?php
    $ganttTasks = $ganttProjectId > 0 ? pm_tasks($ganttProjectId) : $allTasks;
    $gantt = pm_gantt($ganttTasks);
    $deps = pm_dependencies($ganttProjectId > 0 ? $ganttProjectId : null);
    $critical = pm_critical_path($ganttTasks, $deps);
    $ganttJson = [];
    foreach ($gantt['rows'] as $row) {
        $ganttJson[] = [
            'id' => (int)$row['id'], 'critical' => in_array((int)$row['id'], $critical['path'], true), ];
    }
    $projectNames = [];
    foreach ($projects as $p) {
        $projectNames[(int)$p['id']] = pm_field($p, 'title', $lang);
    }
  ?>
  <form class="pm-filters" method="get"><input type="hidden" name="view" value="gantt"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div class="grow"><select name="project_id"><option value="0"><?= e(pm_t($t, 'all_projects')) ?></option>
      <?php foreach ($projects as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $ganttProjectId ? 'selected' : '' ?>><?= e(pm_field($p, 'title', $lang)) ?></option>
      <?php endforeach; ?></select></div>
    <button class="pm-btn" type="submit"><?= e(pm_t($t, 'filter')) ?></button>
    <?php if ($critical['path'] !== []): ?>
      <span class="pm-badge due_soon"><?= e(pm_t($t, 'critical_path')) ?>: <?= e((string)$critical['hours']) ?>h</span>
    <?php endif; ?>
  </form>

  <section class="pm-panel"><h2><?= e(pm_t($t, 'gantt')) ?></h2>
    <?php if ($gantt['rows'] === []): ?>
      <p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p>
    <?php else: ?>
      <div class="pm-gantt" data-pm-gantt="<?= e(json_encode([
          'rows' => $ganttJson, 'today_pct' => $gantt['today_pct'], ], JSON_UNESCAPED_UNICODE)) ?>">
        <?php foreach ($gantt['rows'] as $row): ?>
          <div class="pm-gantt-row"><div class="pm-gantt-name" title="<?= e(pm_field($row, 'title', $lang)) ?>"><?= e(pm_field($row, 'title', $lang)) ?>
              <small><?= e($projectNames[(int)$row['project_id']] ?? '') ?> ·<?= e((string)$row['_start']) ?> → <?= e((string)$row['_end']) ?></small></div>
            <div class="pm-gantt-track"><div class="pm-gantt-bar <?= $row['status'] === 'done' ? 'done' : '' ?>
                          <?= !empty($row['overdue']) ? 'overdue' : '' ?>"
                   style="inset-inline-start:<?= e((string)$row['left_pct']) ?>%;
                          width:<?= e((string)$row['width_pct']) ?>%">
                <i style="width:<?= e((string)round(pm_task_fraction($row) * 100)) ?>%"></i></div></div></div>
        <?php endforeach; ?>
      </div><div class="pm-gantt-axis"><span><?= e((string)$gantt['from']) ?></span><span><?= e(pm_t($t, 'today')) ?>: <?= e(date('Y-m-d')) ?></span>
        <span><?= e((string)$gantt['to']) ?></span></div>
      <?php if ($gantt['undated'] !== []): ?>
        <p class="pm-meta"><?= e(pm_t($t, 'no_data')) ?>: <?= e(implode(' · ', array_map( static fn(array $r): string => pm_field($r, 'title', $lang),
              $gantt['undated']))) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="pm-panel"><h2><?= e(pm_t($t, 'milestones')) ?></h2><?php $allMilestones = pm_milestones($ganttProjectId > 0 ? $ganttProjectId : null); ?>
    <?php foreach (pm_milestone_summary($allMilestones, $ganttTasks) as $row): ?>
      <?php $m = $row['milestone']; ?>
      <div class="pm-mile <?= e((string)$m['status']) ?>"><span class="flag">⚑</span><div class="grow"><strong><?= e(pm_field($m, 'title', $lang)) ?></strong>
          <?= pm_badge($t, (string)$m['status']) ?>
          <div class="pm-meta"><span><?= e($projectNames[(int)$m['project_id']] ?? '') ?></span>
            <?php if (!empty($m['due_date'])): ?><span>📅 <?= e((string)$m['due_date']) ?></span><?php endif; ?>
            <span><?= e($row['done'] . '/' . $row['tasks']) ?> · <?= e((string)$row['progress']) ?>%</span></div><?= pm_progress_bar((float)$row['progress']) ?>
        </div></div>
    <?php endforeach; ?>
    <?php if ($allMilestones === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p><?php endif; ?>
  </section>

<?php elseif ($view === 'time'): ?>
  <?php
    $entries = pm_time_entries();
    $taskTitles = [];
    foreach ($allTasks as $task) {
        $taskTitles[(int)$task['id']] = pm_field($task, 'title', $lang);
    }
    $projectNames = [];
    foreach ($projects as $p) {
        $projectNames[(int)$p['id']] = pm_field($p, 'title', $lang);
    }
    $totalMinutes = array_sum(array_map( static fn(array $e): int => pm_entry_minutes($e), $entries));
    $billableMinutes = array_sum(array_map( static fn(array $e): int => !empty($e['billable']) ? pm_entry_minutes($e) : 0, $entries));
    $weekly = pm_minutes_by_week($entries);
    $maxWeek = max(1, ...array_map(static fn(array $w): int => $w['minutes'], $weekly ?: [['minutes' => 1]]));
  ?>
  <div class="pm-stats"><div class="pm-stat"><b><?= e(pm_format_minutes((int)$totalMinutes)) ?></b>
      <span><?= e(pm_t($t, 'time_tracking')) ?> · <?= e(pm_t($t, 'total')) ?></span></div>
    <div class="pm-stat"><b><?= e(pm_format_minutes((int)$billableMinutes)) ?></b><span><?= e(pm_t($t, 'billable')) ?></span></div>
    <div class="pm-stat"><b><?= count($entries) ?></b><span><?= e(pm_t($t, 'time_entries')) ?></span></div></div>

  <div class="pm-detail"><section class="pm-panel"><h2><?= e(pm_t($t, 'log_time')) ?> / <?= e(pm_t($t, 'start_timer')) ?></h2><form class="pm-form" method="post">
        <?= csrf_field() ?>
        <div class="full"><label><?= e(pm_t($t, 'task')) ?></label><select name="task_id" required>
            <?php foreach (pm_open_tasks($allTasks) as $task): ?>
              <option value="<?= (int)$task['id'] ?>"><?= e(pm_field($task, 'title', $lang)) ?> — <?= e($projectNames[(int)$task['project_id']] ?? '') ?>
              </option>
            <?php endforeach; ?>
          </select></div><div><label><?= e(pm_t($t, 'minutes')) ?></label><input type="number" min="1" name="minutes" value="30"></div>
        <div><label><?= e(pm_t($t, 'note')) ?></label><input name="note"></div><div><label class="check"><input type="checkbox" name="billable" value="1" checked>
          <?= e(pm_t($t, 'billable')) ?></label></div><div class="actions"><button class="pm-btn" type="submit" name="action" value="log_time">
            <?= e(pm_t($t, 'log_time')) ?></button><button class="pm-btn ghost" type="submit" name="action" value="timer_start">
            ▶ <?= e(pm_t($t, 'start_timer')) ?></button>
        </div></form>

      <h2 style="margin-top:26px"><?= e(pm_t($t, 'time_tracking')) ?> · 8 <?= e(pm_t($t, 'per_week')) ?></h2><div class="pm-bars">
        <?php foreach ($weekly as $week): ?>
          <div class="bar"><i data-h="<?= e((string)max(3, round(100 * $week['minutes'] / $maxWeek))) ?>%"
               style="height:<?= e((string)max(3, round(100 * $week['minutes'] / $maxWeek))) ?>%"
               title="<?= e($week['week_start'] . ' · ' . pm_format_minutes($week['minutes'])) ?>"></i>
            <span><?= e(substr($week['week_start'], 5)) ?></span></div>
        <?php endforeach; ?>
      </div></section>

    <section class="pm-panel"><h2><?= e(pm_t($t, 'time_entries')) ?></h2><div class="pm-table-wrap"><table class="pm-table"><thead><tr>
          <th><?= e(pm_t($t, 'task')) ?></th><th><?= e(pm_t($t, 'author')) ?></th>
          <th><?= e(pm_t($t, 'start_date')) ?></th><th class="num"><?= e(pm_t($t, 'minutes')) ?></th><th></th></tr></thead><tbody>
        <?php foreach (array_slice($entries, 0, 60) as $entry): ?>
          <tr><td><?= e($taskTitles[(int)$entry['task_id']] ?? ('#' . $entry['task_id'])) ?>
              <br><small style="color:var(--pm-muted)"><?= e($projectNames[(int)$entry['project_id']] ?? '') ?>
                <?= $entry['note'] !== '' ? '· ' . e((string)$entry['note']) : '' ?></small></td><td><?= e((string)$entry['user_name']) ?></td>
            <td><?= e(substr((string)$entry['started_at'], 0, 16)) ?>
              <?php if (empty($entry['ended_at'])): ?>
                <span class="pm-badge in_progress"><?= e(pm_t($t, 'timer_running')) ?></span>
              <?php endif; ?></td>
            <td class="num"><?= e(pm_format_minutes(pm_entry_minutes($entry))) ?></td><td><?= pm_delete_form($t, 'delete_time', (int)$entry['id']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php if ($entries === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p><?php endif; ?>
    </section></div>

<?php elseif ($view === 'reports'): ?>
  <?php
    $reportProjectId = (int)($_GET['project_id'] ?? 0);
    $reportTasks = $reportProjectId > 0 ? pm_tasks($reportProjectId) : $allTasks;
    $entries = pm_time_entries($reportProjectId > 0 ? $reportProjectId : null, 1000);
    $minutesByTask = pm_minutes_by($entries, 'task_id');
    $workload = pm_workload($reportTasks, $minutesByTask);
    $maxLoad = max(1.0, ...array_map( static fn(array $w): float => (float)$w['hours_left'], $workload ?: [['hours_left' => 1]]));
    $windowEnd = date('Y-m-d');
    $windowStart = date('Y-m-d', strtotime('-27 days'));
    $burndown = pm_burndown($reportTasks, $windowStart, $windowEnd);
    $counts = pm_status_counts($reportTasks);
    $projectNames = [];
    foreach ($projects as $p) {
        $projectNames[(int)$p['id']] = pm_field($p, 'title', $lang);
    }
  ?>
  <form class="pm-filters" method="get"><input type="hidden" name="view" value="reports"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div class="grow"><select name="project_id"><option value="0"><?= e(pm_t($t, 'all_projects')) ?></option>
      <?php foreach ($projects as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $reportProjectId ? 'selected' : '' ?>><?= e(pm_field($p, 'title', $lang)) ?></option>
      <?php endforeach; ?></select></div>
    <button class="pm-btn" type="submit"><?= e(pm_t($t, 'filter')) ?></button>
    <a class="pm-btn ghost" href="?export=csv&amp;lang=<?= e($lang) ?>"><?= e(pm_t($t, 'export_csv')) ?></a></form>

  <div class="pm-stats">
    <?php foreach (PM_TASK_STATUSES as $status): ?>
      <div class="pm-stat"><b><?= (int)$counts[$status] ?></b><span><?= e(pm_t($t, $status)) ?></span></div>
    <?php endforeach; ?>
    <div class="pm-stat"><b><?= e((string)pm_progress_pct($reportTasks)) ?>%</b><span><?= e(pm_t($t, 'progress')) ?></span></div>
    <div class="pm-stat"><b><?= e((string)pm_velocity($reportTasks)) ?></b><span><?= e(pm_t($t, 'velocity') . ' ' . pm_t($t, 'per_week')) ?></span></div>
    <div class="pm-stat"><b><?= e(pm_forecast_finish($reportTasks) ?? '—') ?></b><span><?= e(pm_t($t, 'forecast')) ?></span></div></div>

  <section class="pm-panel"><h2><?= e(pm_t($t, 'burndown')) ?> · <?= e($windowStart) ?> → <?= e($windowEnd) ?></h2>
    <canvas class="pm-chart" data-pm-burndown="<?= e(json_encode($burndown)) ?>"
            role="img" aria-label="<?= e(pm_t($t, 'burndown')) ?>"></canvas>
    <div class="pm-legend"><span><i style="background:#ff2b47"></i><?= e(pm_t($t, 'actual')) ?> · <?= e(pm_t($t, 'remaining')) ?></span>
      <span><i style="background:#9a9da8"></i><?= e(pm_t($t, 'ideal')) ?></span></div><details style="margin-top:14px">
      <summary><?= e(pm_t($t, 'burndown')) ?> · <?= e(pm_t($t, 'total')) ?></summary><div class="pm-table-wrap"><table class="pm-table">
        <thead><tr><th><?= e(pm_t($t, 'start_date')) ?></th><th class="num"><?= e(pm_t($t, 'remaining')) ?></th><th class="num"><?= e(pm_t($t, 'ideal')) ?></th>
          <th class="num"><?= e(pm_t($t, 'done')) ?></th></tr></thead><tbody>
        <?php foreach ($burndown as $point): ?>
          <tr><td><?= e($point['date']) ?></td><td class="num"><?= (int)$point['remaining'] ?></td><td class="num"><?= e((string)$point['ideal']) ?></td>
            <td class="num"><?= (int)$point['done'] ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div></details></section>

  <div class="pm-detail"><section class="pm-panel"><h2><?= e(pm_t($t, 'workload')) ?></h2>
      <?php foreach ($workload as $person): ?>
        <div class="pm-load"><span class="who"><?= e((string)$person['assignee']) ?></span>
          <span><?= pm_progress_bar(100.0 * (float)$person['hours_left'] / $maxLoad) ?></span><span class="nums">
            <b><?= e((string)$person['hours_left']) ?>h</b> <?= e(pm_t($t, 'remaining')) ?> ·<?= (int)$person['open'] ?> <?= e(pm_t($t, 'open_tasks')) ?> ·
            <?= (int)$person['done'] ?> <?= e(pm_t($t, 'done')) ?>
            <?php if ($person['overdue'] > 0): ?>
              · <span class="pm-badge overdue"><?= (int)$person['overdue'] ?> <?= e(pm_t($t, 'overdue')) ?></span>
            <?php endif; ?>
            <br><?= e(pm_t($t, 'spent')) ?>: <?= e(pm_format_minutes((int)$person['minutes_tracked'])) ?>
          </span></div>
      <?php endforeach; ?>
      <?php if ($workload === []): ?><p class="pm-empty"><?= e(pm_t($t, 'no_data')) ?></p><?php endif; ?>
    </section>

    <section class="pm-panel"><h2><?= e(pm_t($t, 'all_projects')) ?></h2><div class="pm-table-wrap"><table class="pm-table">
        <thead><tr><th><?= e(pm_t($t, 'project')) ?></th><th class="num"><?= e(pm_t($t, 'progress')) ?></th><th class="num"><?= e(pm_t($t, 'spent')) ?></th>
          <th class="num"><?= e(pm_t($t, 'budget_hours')) ?></th></tr></thead><tbody>
        <?php foreach ($projects as $p): ?>
          <?php
            $pTasks = $tasksByProject[(int)$p['id']] ?? [];
            $pMinutes = 0;
            foreach ($pTasks as $task) {
                $pMinutes += (int)($minutesByTask[(int)$task['id']] ?? 0);
            }
            $burn = pm_budget_burn($p, $pMinutes);
          ?>
          <tr><td><?= e(pm_field($p, 'title', $lang)) ?><br><?= pm_badge($t, pm_project_health($p, $pTasks)) ?></td>
            <td class="num"><?= e((string)pm_progress_pct($pTasks)) ?>%</td><td class="num"><?= e(pm_format_minutes($pMinutes)) ?></td>
            <td class="num"><?= $burn === null ? '—' : e((string)$burn) . '%' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div></section></div>
<?php endif; ?>

  <footer class="pm-foot">◉ <b>MECHAVISION</b> — We build machines that see</footer></div></main><script src="module.js" defer></script></body></html>
