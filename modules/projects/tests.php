<?php
declare(strict_types=1);

/**
 * CLI tests for the pure layer of lib.php — no database needed.
 * Run:  php modules/projects/tests.php
 * Exit code 0 = all pass, 1 = at least one failure.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/lib.php';

$passed = 0;
$failed = 0;
function check(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ok   {$name}\n";
    } else {
        $failed++;
        echo "  FAIL {$name}\n";
    }
}
function eq(string $name, mixed $actual, mixed $expected): void
{
    $shown = is_array($actual) ? 'array(' . count($actual) . ')' : var_export($actual, true);
    check($name . ' (got ' . $shown . ')', $actual === $expected);
}
function near(string $name, float $actual, float $expected, float $eps = 0.11): void
{
    check($name . " (got {$actual}, want ~{$expected})", abs($actual - $expected) <= $eps);
}

$today = '2027-01-15';
$task = static fn(array $over = []): array => array_merge([
    'id' => 1, 'project_id' => 1, 'parent_id' => null, 'milestone_id' => null,
    'title_ku' => 'ئەرک', 'title_ar' => 'مهمة', 'title_en' => 'Task',
    'status' => 'todo', 'priority' => 'normal', 'assignee' => 'Shada',
    'estimate_hours' => 0, 'progress_pct' => 0,
    'start_date' => null, 'due_date' => null,
    'created_at' => '2027-01-01 09:00:00', 'completed_at' => null,
    'sort_order' => 0,
], $over);

echo "== language ==\n";
$langs = require __DIR__ . '/lang.php';
eq('three languages', array_keys($langs), ['ku', 'ar', 'en']);
check('at least 80 keys', count($langs['en']) >= 80);
eq('ku/en key parity', array_keys($langs['ku']), array_keys($langs['en']));
eq('ar/en key parity', array_keys($langs['ar']), array_keys($langs['en']));
check('no empty ku strings', !in_array('', $langs['ku'], true));
check('no empty ar strings', !in_array('', $langs['ar'], true));
eq('pm_t known key', pm_t(pm_strings('en'), 'kanban'), 'Kanban board');
eq('pm_t unknown key echoes key', pm_t([], 'nope'), 'nope');
eq('pm_field fallback to ku', pm_field(['title_ku' => 'ک', 'title_en' => ''], 'title', 'en'), 'ک');

echo "== dates & overdue ==\n";
eq('days_left future', pm_days_left(['due_date' => '2027-01-20'], $today), 5);
eq('days_left overdue', pm_days_left(['due_date' => '2027-01-10'], $today), -5);
eq('days_left none', pm_days_left(['due_date' => null], $today), null);
check('overdue open task', pm_is_overdue($task(['due_date' => '2027-01-14']), $today));
check('done task never overdue', !pm_is_overdue(
    $task(['status' => 'done', 'due_date' => '2027-01-01']), $today));
check('due soon within 3', pm_is_due_soon($task(['due_date' => '2027-01-17']), $today));
check('not due soon at 10', !pm_is_due_soon($task(['due_date' => '2027-01-25']), $today));
eq('due_state overdue', pm_due_state($task(['due_date' => '2027-01-12']), $today), ['overdue', 3]);
eq('due_state today', pm_due_state($task(['due_date' => $today]), $today), ['today', 0]);
eq('invalid date rejected', pm_date('2027-13-40'), null);
eq('datetime trimmed to day', pm_date('2027-01-15 23:59:00')?->format('Y-m-d'), '2027-01-15');

echo "== progress ==\n";
near('empty progress', pm_progress_pct([]), 0.0);
near('all done', pm_progress_pct([$task(['status' => 'done'])]), 100.0);
near('half by count', pm_progress_pct([
    $task(['id' => 1, 'status' => 'done']), $task(['id' => 2]),
]), 50.0);
near('weighted by estimate', pm_progress_pct([
    $task(['id' => 1, 'status' => 'done', 'estimate_hours' => 9]),
    $task(['id' => 2, 'estimate_hours' => 1]),
]), 90.0);
near('in_progress defaults 50%', pm_task_fraction($task(['status' => 'in_progress'])), 0.5);
near('review defaults 80%', pm_task_fraction($task(['status' => 'review'])), 0.8);
near('explicit pct wins', pm_task_fraction(
    $task(['status' => 'in_progress', 'progress_pct' => 30])), 0.3);
near('pct clamped', pm_task_fraction($task(['progress_pct' => 250])), 1.0);
// Parent with subtasks is excluded to avoid double counting.
near('parent excluded when subtasks exist', pm_progress_pct([
    $task(['id' => 1, 'status' => 'done', 'estimate_hours' => 100]),
    $task(['id' => 2, 'parent_id' => 1, 'status' => 'done', 'estimate_hours' => 1]),
    $task(['id' => 3, 'parent_id' => 1, 'estimate_hours' => 1]),
]), 50.0);
near('subtask progress', pm_subtask_progress([
    $task(['id' => 2, 'parent_id' => 1, 'status' => 'done']),
    $task(['id' => 3, 'parent_id' => 1]),
], 1) ?? -1, 50.0);
eq('no subtasks -> null', pm_subtask_progress([$task()], 99), null);
eq('status counts include zeros', pm_status_counts([$task()]),
    ['todo' => 1, 'in_progress' => 0, 'review' => 0, 'blocked' => 0, 'done' => 0]);

echo "== health ==\n";
$project = ['status' => 'active', 'start_date' => '2027-01-01', 'due_date' => '2027-01-31'];
eq('healthy project', pm_project_health($project, [
    $task(['status' => 'done']), $task(['id' => 2, 'status' => 'done']),
], $today), 'on_track');
eq('past due project is late', pm_project_health(
    ['status' => 'active', 'start_date' => '2026-12-01', 'due_date' => '2027-01-01'],
    [], $today), 'late');
eq('overdue task puts at risk', pm_project_health($project, [
    $task(['due_date' => '2027-01-10']),
], $today), 'at_risk');
eq('time ahead of work at risk', pm_project_health($project, [
    $task(), $task(['id' => 2]),
], '2027-01-29'), 'at_risk');
eq('done project', pm_project_health(['status' => 'done'], [], $today), 'done');

echo "== urgency & filters ==\n";
$sorted = pm_sort_by_urgency([
    $task(['id' => 1, 'priority' => 'low']),
    $task(['id' => 2, 'priority' => 'urgent', 'due_date' => '2027-01-01']),
    $task(['id' => 3, 'status' => 'done', 'priority' => 'urgent']),
], $today);
eq('most urgent first', (int)$sorted[0]['id'], 2);
eq('done sinks last', (int)$sorted[2]['id'], 3);
check('blocked sinks', pm_urgency_score($task(['status' => 'blocked']), $today)
    < pm_urgency_score($task(), $today));
eq('filter by status', count(pm_filter_tasks(
    [$task(), $task(['id' => 2, 'status' => 'done'])], ['status' => 'done'])), 1);
eq('filter by search en title', count(pm_filter_tasks(
    [$task(['title_en' => 'Camera scan'])], ['q' => 'camera'])), 1);
eq('filter assignee case-insensitive', count(pm_filter_tasks(
    [$task(['assignee' => 'Ariva'])], ['assignee' => 'ariva'])), 1);
eq('distinct values', pm_distinct(
    [['a' => 'x'], ['a' => 'y'], ['a' => 'x'], ['a' => '']], 'a'), ['x', 'y']);

echo "== burndown / velocity / forecast ==\n";
$burnTasks = [
    $task(['id' => 1, 'status' => 'done', 'created_at' => '2027-01-01 09:00:00',
           'completed_at' => '2027-01-03 10:00:00']),
    $task(['id' => 2, 'created_at' => '2027-01-01 09:00:00']),
    $task(['id' => 3, 'created_at' => '2027-01-05 09:00:00']),
];
$series = pm_burndown($burnTasks, '2027-01-01', '2027-01-07');
eq('burndown days', count($series), 7);
eq('burndown starts at scope', $series[0]['remaining'], 2);
eq('burndown drops after completion', $series[2]['remaining'], 1);
eq('burndown scope grows with new task', $series[4]['remaining'], 2);
near('ideal ends at zero', (float)$series[6]['ideal'], 0.0);
eq('burndown bad range', pm_burndown($burnTasks, '2027-01-07', '2027-01-01'), []);
$velTasks = [
    $task(['id' => 1, 'status' => 'done', 'completed_at' => '2027-01-14 10:00:00']),
    $task(['id' => 2, 'status' => 'done', 'completed_at' => '2027-01-10 10:00:00']),
    $task(['id' => 3, 'status' => 'done', 'completed_at' => '2026-11-01 10:00:00']),
    $task(['id' => 4]),
];
near('velocity 2 in 4 weeks', pm_velocity($velTasks, $today), 0.5);
eq('forecast null without velocity', pm_forecast_finish([$task()], $today), null);
check('forecast is a future date',
    (pm_forecast_finish($velTasks, $today) ?? '') > $today);
eq('forecast done = today', pm_forecast_finish(
    [$task(['status' => 'done', 'completed_at' => '2027-01-14 10:00:00'])], $today), $today);

echo "== workload & time ==\n";
$load = pm_workload([
    $task(['id' => 1, 'assignee' => 'Shada', 'estimate_hours' => 10]),
    $task(['id' => 2, 'assignee' => 'Shada', 'status' => 'done', 'estimate_hours' => 5]),
    $task(['id' => 3, 'assignee' => 'Ariva', 'estimate_hours' => 4,
           'status' => 'in_progress', 'due_date' => '2027-01-01']),
    $task(['id' => 4, 'assignee' => '', 'estimate_hours' => 2]),
], [1 => 90, 3 => 30], $today);
eq('workload sorted by hours left', $load[0]['assignee'], 'Shada');
near('shada hours left', (float)$load[0]['hours_left'], 10.0);
eq('shada tracked minutes', $load[0]['minutes_tracked'], 90);
$ariva = array_values(array_filter($load, static fn($w) => $w['assignee'] === 'Ariva'))[0];
near('ariva half of 4h left', (float)$ariva['hours_left'], 2.0);
eq('ariva overdue counted', $ariva['overdue'], 1);
eq('entry minutes closed', pm_entry_minutes([
    'started_at' => '2027-01-15 09:00:00', 'ended_at' => '2027-01-15 10:30:00',
    'minutes' => 0]), 90);
eq('entry minutes open counts to now', pm_entry_minutes([
    'started_at' => '2027-01-15 09:00:00', 'ended_at' => null, 'minutes' => 0],
    '2027-01-15 09:45:00'), 45);
eq('format minutes', pm_format_minutes(135), '2h 15m');
eq('format minutes under hour', pm_format_minutes(45), '45m');
eq('format exact hours', pm_format_minutes(120), '2h');
near('budget burn', pm_budget_burn(['budget_hours' => 10], 300) ?? -1, 50.0);
eq('budget burn no budget', pm_budget_burn(['budget_hours' => 0], 300), null);
$weekly = pm_minutes_by_week([
    ['started_at' => '2027-01-13 09:00:00', 'ended_at' => '2027-01-13 10:00:00', 'minutes' => 60],
], 2, $today);
eq('weekly buckets', count($weekly), 2);
eq('weekly minutes land in current week', $weekly[1]['minutes'], 60);

echo "== gantt & critical path ==\n";
$gantt = pm_gantt([
    $task(['id' => 1, 'start_date' => '2027-01-01', 'due_date' => '2027-01-10']),
    $task(['id' => 2, 'start_date' => '2027-01-05', 'due_date' => '2027-01-20']),
    $task(['id' => 3]),
], $today);
eq('gantt dated rows', count($gantt['rows']), 2);
eq('gantt undated rows', count($gantt['undated']), 1);
check('gantt left within range', $gantt['rows'][0]['left_pct'] >= 0
    && $gantt['rows'][0]['left_pct'] < 100);
check('gantt width positive', $gantt['rows'][1]['width_pct'] > 0);
check('today marker present', $gantt['today_pct'] !== null);
eq('gantt empty', pm_gantt([])['rows'], []);
$chain = [
    $task(['id' => 1, 'estimate_hours' => 4]),
    $task(['id' => 2, 'estimate_hours' => 6]),
    $task(['id' => 3, 'estimate_hours' => 2]),
    $task(['id' => 4, 'estimate_hours' => 1]),
];
$deps = [
    ['task_id' => 2, 'depends_on_id' => 1],
    ['task_id' => 3, 'depends_on_id' => 2],
    ['task_id' => 4, 'depends_on_id' => 1],
];
$critical = pm_critical_path($chain, $deps);
eq('critical path chain', $critical['path'], [1, 2, 3]);
near('critical path hours', (float)$critical['hours'], 12.0);
check('no cycle reported', $critical['cycle'] === false);
check('would-cycle detected', pm_would_cycle($deps, 1, 3));
check('self dependency is a cycle', pm_would_cycle($deps, 2, 2));
check('safe dependency allowed', !pm_would_cycle($deps, 4, 2));
$cyclic = pm_critical_path($chain, [...$deps, ['task_id' => 1, 'depends_on_id' => 3]]);
check('cycle flagged, no infinite loop', $cyclic['cycle'] === true);

echo "== validation & helpers ==\n";
[$clean, $errors] = pm_validate_project(['title_en' => 'Lens', 'status' => 'bogus',
    'start_date' => '2027-02-01', 'due_date' => '2027-01-01', 'color' => 'red']);
eq('project slug from title', $clean['slug'], 'lens');
eq('bad status falls back', $clean['status'], 'planning');
eq('bad color falls back', $clean['color'], '#e8102e');
check('date order error', in_array('date_order', $errors, true));
[, $errors] = pm_validate_project([]);
check('title required', in_array('required_title', $errors, true));
[$cleanTask, $taskErrors] = pm_validate_task([
    'project_id' => 3, 'title_ku' => 'کار', 'status' => 'done', 'progress_pct' => 40]);
eq('done forces 100%', $cleanTask['progress_pct'], 100);
eq('valid task no errors', $taskErrors, []);
[, $taskErrors] = pm_validate_task(['title_en' => 'x']);
check('task needs project', in_array('project', $taskErrors, true));
eq('slugify', pm_slug('LENS / Shidat AI!'), 'lens-shidat-ai');
check('file ref https ok', pm_valid_file_ref('https://example.com/a.pdf'));
check('file ref relative ok', pm_valid_file_ref('assets/uploads/a.pdf'));
check('file ref javascript refused', !pm_valid_file_ref('javascript:alert(1)'));
check('file ref traversal refused', !pm_valid_file_ref('../config.php'));
check('file ref protocol-relative refused', !pm_valid_file_ref('//evil.example/x'));
$summary = pm_summary(
    [['status' => 'active']],
    [$task(['status' => 'done', 'completed_at' => '2027-01-14 10:00:00']),
     $task(['id' => 2, 'due_date' => '2027-01-01'])],
    $today);
eq('summary open tasks', $summary['open_tasks'], 1);
eq('summary overdue', $summary['overdue_tasks'], 1);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
