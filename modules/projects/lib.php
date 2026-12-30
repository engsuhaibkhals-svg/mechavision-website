<?php
declare(strict_types=1);

/**
 * Mechavision — projects module library.
 *
 * Two layers, deliberately separated:
 *  1. Pure functions (pm_* without a PDO argument) — progress, overdue,
 *     burndown, workload, Gantt geometry, critical-path-lite, validation.
 *     They take plain arrays and never touch the database, so tests.php
 *     can assert them on the CLI with no MySQL running.
 *  2. DB functions — prepared statements only, every read guarded by
 *     table_exists() so the module degrades gracefully before schema.sql
 *     has been imported.
 *
 * Task row shape used by the pure layer (extra keys are ignored):
 *   id, project_id, parent_id, milestone_id, status, priority,
 *   assignee, estimate_hours, progress_pct, start_date, due_date,
 *   created_at, completed_at, title_ku/ar/en
 */

const PM_PROJECT_STATUSES = ['planning', 'active', 'on_hold', 'done', 'archived'];
const PM_TASK_STATUSES    = ['todo', 'in_progress', 'review', 'blocked', 'done'];
const PM_PRIORITIES       = ['low', 'normal', 'high', 'urgent'];
const PM_MILESTONE_STATUSES = ['pending', 'reached', 'missed'];
const PM_TABLES = [
    'mv_pm_projects', 'mv_pm_tasks', 'mv_pm_milestones', 'mv_pm_labels', 'mv_pm_task_labels', 'mv_pm_time_entries', 'mv_pm_files',
    'mv_pm_comments', 'mv_pm_dependencies', ];

/* ------------------------------------------------------------------ */
/* Language                                                            */
/* ------------------------------------------------------------------ */

/** All module strings for a language, English fallback per key. */
function pm_strings(string $lang): array
{
    static $all = null;
    if ($all === null) {
        $all = require __DIR__ . '/lang.php';
    }
    $base = $all['en'] ?? [];
    $mine = $all[$lang] ?? [];
    return array_merge($base, array_filter($mine, static fn($v) => $v !== ''));
}

/** Translate one key; unknown keys return the key itself (visible, not silent). */
function pm_t(array $t, string $key): string
{
    return (string)($t[$key] ?? $key);
}

/** Pick title_ku / title_ar / title_en with sensible fallbacks. */
function pm_field(array $row, string $base, string $lang): string
{
    foreach ([$lang, 'ku', 'en', 'ar'] as $try) {
        $v = trim((string)($row[$base . '_' . $try] ?? ''));
        if ($v !== '') {
            return $v;
        }
    }
    return '';
}

/* ------------------------------------------------------------------ */
/* Dates                                                               */
/* ------------------------------------------------------------------ */

/** Parse Y-m-d (or a datetime) to a DateTimeImmutable at midnight, or null. */
function pm_date(?string $value): ?DateTimeImmutable
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') {
        return null;
    }
    $day = substr($value, 0, 10);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
    // createFromFormat rolls 2027-13-40 over instead of failing;
    // the round-trip check is what makes the date actually valid.
    return ($dt === false || $dt->format('Y-m-d') !== $day) ? null : $dt;
}

function pm_today(?string $today = null): DateTimeImmutable
{
    return pm_date($today) ?? new DateTimeImmutable('today');
}

/** Signed whole days from $from to $to (positive when $to is later). */
function pm_days_between(?string $from, ?string $to): ?int
{
    $a = pm_date($from);
    $b = pm_date($to);
    if ($a === null || $b === null) {
        return null;
    }
    return (int)$a->diff($b)->format('%r%a');
}

/** Days until due date; negative means overdue by that many days. */
function pm_days_left(array $row, ?string $today = null): ?int
{
    $due = pm_date($row['due_date'] ?? null);
    if ($due === null) {
        return null;
    }
    return (int)pm_today($today)->diff($due)->format('%r%a');
}

function pm_is_overdue(array $row, ?string $today = null): bool
{
    if (($row['status'] ?? '') === 'done' || ($row['status'] ?? '') === 'archived') {
        return false;
    }
    $left = pm_days_left($row, $today);
    return $left !== null && $left < 0;
}

function pm_is_due_soon(array $row, ?string $today = null, int $within = 3): bool
{
    if (($row['status'] ?? '') === 'done') {
        return false;
    }
    $left = pm_days_left($row, $today);
    return $left !== null && $left >= 0 && $left <= $within;
}

/** Human due label key + number, e.g. ['overdue', 4] / ['due_soon', 1]. */
function pm_due_state(array $row, ?string $today = null): array
{
    if (($row['status'] ?? '') === 'done') {
        return ['done', 0];
    }
    $left = pm_days_left($row, $today);
    if ($left === null) {
        return ['none', 0];
    }
    if ($left < 0) {
        return ['overdue', -$left];
    }
    if ($left === 0) {
        return ['today', 0];
    }
    if ($left <= 3) {
        return ['due_soon', $left];
    }
    return ['days_left', $left];
}

/* ------------------------------------------------------------------ */
/* Progress                                                            */
/* ------------------------------------------------------------------ */

/** Weight of a task in progress maths: its estimate, else 1 hour. */
function pm_task_weight(array $task): float
{
    $est = (float)($task['estimate_hours'] ?? 0);
    return $est > 0 ? $est : 1.0;
}

/**
 * Effective completion fraction 0..1 of one task.
 * done = 1, todo/blocked = stored progress_pct (usually 0),
 * in_progress/review fall back to 50/80 when no explicit pct is set,
 * because a board card in Review with 0% would lie about the work.
 */
function pm_task_fraction(array $task): float
{
    $status = (string)($task['status'] ?? 'todo');
    if ($status === 'done') {
        return 1.0;
    }
    $pct = $task['progress_pct'] ?? null;
    if ($pct !== null && $pct !== '' && (float)$pct > 0) {
        return max(0.0, min(1.0, (float)$pct / 100.0));
    }
    return match ($status) {
        'in_progress' => 0.5, 'review'      => 0.8, default       => 0.0, };
}

/**
 * Weighted progress percent (0..100, 1 decimal) over a task list.
 * Subtasks count toward their project exactly like top-level tasks —
 * they are real work with their own estimates — but a parent that has
 * subtasks is excluded to avoid double-counting the same work twice.
 */
function pm_progress_pct(array $tasks): float
{
    if ($tasks === []) {
        return 0.0;
    }
    $hasChildren = [];
    foreach ($tasks as $task) {
        $parent = (int)($task['parent_id'] ?? 0);
        if ($parent > 0) {
            $hasChildren[$parent] = true;
        }
    }
    $total = 0.0;
    $earned = 0.0;
    foreach ($tasks as $task) {
        if (isset($hasChildren[(int)($task['id'] ?? 0)])) {
            continue;
        }
        $w = pm_task_weight($task);
        $total += $w;
        $earned += $w * pm_task_fraction($task);
    }
    if ($total <= 0) {
        return 0.0;
    }
    return round(100.0 * $earned / $total, 1);
}

/** Progress of one parent from its subtasks alone (for the task row UI). */
function pm_subtask_progress(array $tasks, int $parentId): ?float
{
    $kids = array_values(array_filter( $tasks, static fn(array $t): bool => (int)($t['parent_id'] ?? 0) === $parentId
    ));
    return $kids === [] ? null : pm_progress_pct($kids);
}

/** Counts per status, always with every status key present. */
function pm_status_counts(array $tasks): array
{
    $counts = array_fill_keys(PM_TASK_STATUSES, 0);
    foreach ($tasks as $task) {
        $s = (string)($task['status'] ?? 'todo');
        if (isset($counts[$s])) {
            $counts[$s]++;
        }
    }
    return $counts;
}

function pm_open_tasks(array $tasks): array
{
    return array_values(array_filter( $tasks, static fn(array $t): bool => ($t['status'] ?? '') !== 'done'
    ));
}

function pm_overdue_tasks(array $tasks, ?string $today = null): array
{
    $late = array_values(array_filter( $tasks, static fn(array $t): bool => pm_is_overdue($t, $today)
    ));
    usort($late, static fn(array $a, array $b): int => (pm_days_left($a, $today) ?? 0) <=> (pm_days_left($b, $today) ?? 0));
    return $late;
}

/**
 * Project health: done / late / at_risk / on_track.
 * at_risk = an overdue open task, or time elapsed through the schedule
 * is more than 25 points ahead of work progress.
 */
function pm_project_health(array $project, array $tasks, ?string $today = null): string
{
    $status = (string)($project['status'] ?? 'planning');
    if ($status === 'done') {
        return 'done';
    }
    if ($status === 'archived' || $status === 'on_hold') {
        return 'on_track';
    }
    if (pm_is_overdue($project, $today)) {
        return 'late';
    }
    if (pm_overdue_tasks($tasks, $today) !== []) {
        return 'at_risk';
    }
    $start = pm_date($project['start_date'] ?? null);
    $due = pm_date($project['due_date'] ?? null);
    $now = pm_today($today);
    if ($start !== null && $due !== null && $due > $start && $now > $start) {
        $span = (int)$start->diff($due)->format('%a');
        $gone = min($span, (int)$start->diff($now)->format('%a'));
        $timePct = $span > 0 ? 100.0 * $gone / $span : 0.0;
        if ($timePct - pm_progress_pct($tasks) > 25.0) {
            return 'at_risk';
        }
    }
    return 'on_track';
}

/** Milestone progress: reached / total, plus its tasks' progress. */
function pm_milestone_summary(array $milestones, array $tasks): array
{
    $out = [];
    foreach ($milestones as $m) {
        $own = array_values(array_filter( $tasks, static fn(array $t): bool => (int)($t['milestone_id'] ?? 0) === (int)$m['id']
        ));
        $out[] = [
            'milestone' => $m, 'tasks' => count($own), 'done' => count(array_filter($own, static fn(array $t): bool => ($t['status'] ?? '') === 'done')),
            'progress' => pm_progress_pct($own), ];
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Sorting, filtering, priority                                        */
/* ------------------------------------------------------------------ */

function pm_priority_rank(string $priority): int
{
    $rank = array_search($priority, PM_PRIORITIES, true);
    return $rank === false ? 1 : (int)$rank;
}

/**
 * Urgency score for "what should I do next" ordering:
 * priority dominates, overdue adds heavily, due-soon adds a little,
 * blocked work sinks because it cannot be started anyway.
 */
function pm_urgency_score(array $task, ?string $today = null): float
{
    if (($task['status'] ?? '') === 'done') {
        return -1000.0;
    }
    $score = pm_priority_rank((string)($task['priority'] ?? 'normal')) * 10.0;
    $left = pm_days_left($task, $today);
    if ($left !== null) {
        if ($left < 0) {
            $score += 40.0 + min(30.0, -$left * 2.0);
        } elseif ($left <= 3) {
            $score += (4 - $left) * 5.0;
        }
    }
    if (($task['status'] ?? '') === 'blocked') {
        $score -= 15.0;
    }
    if (($task['status'] ?? '') === 'review') {
        $score += 5.0;
    }
    return $score;
}

function pm_sort_by_urgency(array $tasks, ?string $today = null): array
{
    usort($tasks, static function (array $a, array $b) use ($today): int {
        $byScore = pm_urgency_score($b, $today) <=> pm_urgency_score($a, $today);
        if ($byScore !== 0) {
            return $byScore;
        }
        return (int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0);
    });
    return $tasks;
}

/** Free-text + status/priority/assignee filter over an in-memory list. */
function pm_filter_tasks(array $tasks, array $filters, string $lang = 'ku'): array
{
    $q = mb_strtolower(trim((string)($filters['q'] ?? '')));
    return array_values(array_filter($tasks, static function (array $t) use ($filters, $q, $lang): bool {
        foreach (['status', 'priority'] as $key) {
            if (!empty($filters[$key]) && ($t[$key] ?? '') !== $filters[$key]) {
                return false;
            }
        }
        if (!empty($filters['assignee'])
            && mb_strtolower((string)($t['assignee'] ?? '')) !== mb_strtolower((string)$filters['assignee'])) {
            return false;
        }
        if (!empty($filters['project_id'])
            && (int)($t['project_id'] ?? 0) !== (int)$filters['project_id']) {
            return false;
        }
        if ($q !== '') {
            $hay = mb_strtolower(implode(' ', [
                pm_field($t, 'title', $lang), (string)($t['assignee'] ?? ''), (string)($t['title_en'] ?? ''), ]));
            if (!str_contains($hay, $q)) {
                return false;
            }
        }
        return true;
    }));
}

function pm_filter_projects(array $projects, array $filters, string $lang = 'ku'): array
{
    $q = mb_strtolower(trim((string)($filters['q'] ?? '')));
    return array_values(array_filter($projects, static function (array $p) use ($filters, $q, $lang): bool {
        if (!empty($filters['status']) && ($p['status'] ?? '') !== $filters['status']) {
            return false;
        }
        if (!empty($filters['category']) && ($p['category'] ?? '') !== $filters['category']) {
            return false;
        }
        if ($q !== '') {
            $hay = mb_strtolower(implode(' ', [
                pm_field($p, 'title', $lang), (string)($p['client'] ?? ''), (string)($p['category'] ?? ''), (string)($p['title_en'] ?? ''), ]));
            if (!str_contains($hay, $q)) {
                return false;
            }
        }
        return true;
    }));
}

/** Distinct non-empty values of a column, sorted — for filter dropdowns. */
function pm_distinct(array $rows, string $column): array
{
    $seen = [];
    foreach ($rows as $row) {
        $v = trim((string)($row[$column] ?? ''));
        if ($v !== '') {
            $seen[$v] = true;
        }
    }
    $values = array_keys($seen);
    sort($values, SORT_NATURAL | SORT_FLAG_CASE);
    return $values;
}

/* ------------------------------------------------------------------ */
/* Burndown, velocity, forecast                                        */
/* ------------------------------------------------------------------ */

/**
 * Daily burndown series between two dates (inclusive).
 * A task counts toward the scope from its created date (or the window
 * start when created earlier / unknown) and leaves the remaining line
 * on its completed date. Ideal line burns the starting scope evenly.
 * Returns list of ['date','remaining','ideal','done'] rows.
 */
function pm_burndown(array $tasks, string $from, string $to): array
{
    $start = pm_date($from);
    $end = pm_date($to);
    if ($start === null || $end === null || $end < $start) {
        return [];
    }
    $days = (int)$start->diff($end)->format('%a');
    if ($days > 366) {           // keep the chart (and the page) sane
        $end = $start->modify('+366 days');
        $days = 366;
    }
    $scopeAtStart = 0;
    foreach ($tasks as $task) {
        $created = pm_date(substr((string)($task['created_at'] ?? ''), 0, 10));
        if ($created === null || $created <= $start) {
            $scopeAtStart++;
        }
    }
    $series = [];
    for ($i = 0; $i <= $days; $i++) {
        $day = $start->modify("+{$i} days");
        $remaining = 0;
        $done = 0;
        foreach ($tasks as $task) {
            $created = pm_date(substr((string)($task['created_at'] ?? ''), 0, 10));
            if ($created !== null && $created > $day) {
                continue;        // not in scope yet on this day
            }
            $completed = pm_date(substr((string)($task['completed_at'] ?? ''), 0, 10));
            if ($completed !== null && $completed <= $day) {
                $done++;
            } elseif (($task['status'] ?? '') === 'done' && $completed === null && $i === $days) {
                $done++;         // legacy done rows without a timestamp
            } else {
                $remaining++;
            }
        }
        $ideal = $days > 0
            ? round($scopeAtStart * (1 - $i / $days), 2)
            : 0.0;
        $series[] = [
            'date' => $day->format('Y-m-d'), 'remaining' => $remaining, 'ideal' => $ideal, 'done' => $done, ];
    }
    return $series;
}

/** Tasks completed per week over the trailing $weeks weeks. */
function pm_velocity(array $tasks, ?string $today = null, int $weeks = 4): float
{
    $weeks = max(1, $weeks);
    $since = pm_today($today)->modify('-' . ($weeks * 7) . ' days');
    $count = 0;
    foreach ($tasks as $task) {
        $completed = pm_date(substr((string)($task['completed_at'] ?? ''), 0, 10));
        if ($completed !== null && $completed >= $since) {
            $count++;
        }
    }
    return round($count / $weeks, 2);
}

/**
 * Forecast finish date from remaining open tasks and velocity.
 * Null when there is no velocity signal — better silent than invented.
 */
function pm_forecast_finish(array $tasks, ?string $today = null): ?string
{
    $open = count(pm_open_tasks($tasks));
    if ($open === 0) {
        return pm_today($today)->format('Y-m-d');
    }
    $perWeek = pm_velocity($tasks, $today);
    if ($perWeek <= 0) {
        return null;
    }
    $daysNeeded = (int)ceil($open / $perWeek * 7);
    return pm_today($today)->modify("+{$daysNeeded} days")->format('Y-m-d');
}

/* ------------------------------------------------------------------ */
/* Workload & time                                                     */
/* ------------------------------------------------------------------ */

/**
 * Per-assignee workload: open/done/overdue counts, estimated hours
 * still ahead (estimate × unfinished fraction), tracked minutes.
 * $minutesByTask maps task id => tracked minutes.
 */
function pm_workload(array $tasks, array $minutesByTask = [], ?string $today = null): array
{
    $people = [];
    foreach ($tasks as $task) {
        $name = trim((string)($task['assignee'] ?? ''));
        if ($name === '') {
            $name = '—';
        }
        $people[$name] ??= [
            'assignee' => $name, 'open' => 0, 'done' => 0, 'overdue' => 0, 'hours_left' => 0.0, 'minutes_tracked' => 0, 'urgent_open' => 0, ];
        if (($task['status'] ?? '') === 'done') {
            $people[$name]['done']++;
        } else {
            $people[$name]['open']++;
            $people[$name]['hours_left'] +=
                pm_task_weight($task) * (1.0 - pm_task_fraction($task));
            if (pm_is_overdue($task, $today)) {
                $people[$name]['overdue']++;
            }
            if (($task['priority'] ?? '') === 'urgent') {
                $people[$name]['urgent_open']++;
            }
        }
        $people[$name]['minutes_tracked'] += (int)($minutesByTask[(int)($task['id'] ?? 0)] ?? 0);
    }
    foreach ($people as &$person) {
        $person['hours_left'] = round($person['hours_left'], 1);
    }
    unset($person);
    $list = array_values($people);
    usort($list, static fn(array $a, array $b): int => $b['hours_left'] <=> $a['hours_left']);
    return $list;
}

/** Minutes between two datetimes; open entries count up to $now. */
function pm_entry_minutes(array $entry, ?string $now = null): int
{
    if (!empty($entry['minutes']) && (int)$entry['minutes'] > 0 && empty($entry['started_at'])) {
        return (int)$entry['minutes'];
    }
    $start = strtotime((string)($entry['started_at'] ?? ''));
    if ($start === false) {
        return max(0, (int)($entry['minutes'] ?? 0));
    }
    $endRaw = trim((string)($entry['ended_at'] ?? ''));
    $end = $endRaw !== '' ? strtotime($endRaw) : strtotime($now ?? 'now');
    if ($end === false || $end <= $start) {
        return max(0, (int)($entry['minutes'] ?? 0));
    }
    return (int)round(($end - $start) / 60);
}

/** "2h 15m" / "45m" / "0m" — language-neutral, used in both layouts. */
function pm_format_minutes(int $minutes): string
{
    $minutes = max(0, $minutes);
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    if ($h === 0) {
        return $m . 'm';
    }
    return $m === 0 ? $h . 'h' : $h . 'h ' . $m . 'm';
}

/** Total tracked minutes grouped by a key column (task_id/project_id/user_name). */
function pm_minutes_by(array $entries, string $column, ?string $now = null): array
{
    $out = [];
    foreach ($entries as $entry) {
        $key = $entry[$column] ?? '';
        $out[$key] = ($out[$key] ?? 0) + pm_entry_minutes($entry, $now);
    }
    return $out;
}

/** Tracked minutes per ISO week (Y-W) for the reports chart. */
function pm_minutes_by_week(array $entries, int $weeks = 8, ?string $today = null): array
{
    $cursor = pm_today($today)->modify('monday this week');
    $buckets = [];
    for ($i = $weeks - 1; $i >= 0; $i--) {
        $monday = $cursor->modify("-{$i} weeks");
        $buckets[$monday->format('Y-m-d')] = 0;
    }
    foreach ($entries as $entry) {
        $when = pm_date(substr((string)($entry['started_at'] ?? ''), 0, 10));
        if ($when === null) {
            continue;
        }
        $monday = $when->modify('monday this week')->format('Y-m-d');
        if (isset($buckets[$monday])) {
            $buckets[$monday] += pm_entry_minutes($entry);
        }
    }
    $out = [];
    foreach ($buckets as $monday => $minutes) {
        $out[] = ['week_start' => $monday, 'minutes' => $minutes];
    }
    return $out;
}

/** Estimate vs tracked for one project: budget burn percentage. */
function pm_budget_burn(array $project, int $trackedMinutes): ?float
{
    $budget = (float)($project['budget_hours'] ?? 0);
    if ($budget <= 0) {
        return null;
    }
    return round(100.0 * ($trackedMinutes / 60.0) / $budget, 1);
}

/* ------------------------------------------------------------------ */
/* Gantt geometry & critical path (lite)                               */
/* ------------------------------------------------------------------ */

/**
 * Normalise tasks/projects into Gantt rows over their shared window.
 * Each row gains left_pct / width_pct (0..100) for CSS positioning,
 * so the same geometry serves the server-rendered bars and the JS
 * re-render. Rows without any date are returned in 'undated'.
 */
function pm_gantt(array $rows, ?string $today = null): array
{
    $dated = [];
    $undated = [];
    $min = null;
    $max = null;
    foreach ($rows as $row) {
        $start = pm_date($row['start_date'] ?? null) ?? pm_date($row['due_date'] ?? null);
        $end = pm_date($row['due_date'] ?? null) ?? $start;
        if ($start === null || $end === null) {
            $undated[] = $row;
            continue;
        }
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }
        $row['_start'] = $start->format('Y-m-d');
        $row['_end'] = $end->format('Y-m-d');
        $dated[] = $row;
        $min = $min === null || $start < $min ? $start : $min;
        $max = $max === null || $end > $max ? $end : $max;
    }
    if ($dated === [] || $min === null || $max === null) {
        return ['rows' => [], 'undated' => $undated, 'from' => null, 'to' => null, 'today_pct' => null];
    }
    // Pad the window by two days each side so bars never touch the edge.
    $min = $min->modify('-2 days');
    $max = $max->modify('+2 days');
    $span = max(1, (int)$min->diff($max)->format('%a'));
    foreach ($dated as &$row) {
        $offset = (int)$min->diff(pm_date($row['_start']))->format('%a');
        $length = max(1, (int)pm_date($row['_start'])->diff(pm_date($row['_end']))->format('%a') + 1);
        $row['left_pct'] = round(100.0 * $offset / $span, 2);
        $row['width_pct'] = max(1.5, round(100.0 * $length / $span, 2));
        $row['overdue'] = pm_is_overdue($row, $today);
    }
    unset($row);
    $now = pm_today($today);
    $todayPct = null;
    if ($now >= $min && $now <= $max) {
        $todayPct = round(100.0 * (int)$min->diff($now)->format('%a') / $span, 2);
    }
    return [
        'rows' => $dated, 'undated' => $undated, 'from' => $min->format('Y-m-d'), 'to' => $max->format('Y-m-d'), 'today_pct' => $todayPct, ];
}

/**
 * Critical-path-lite: longest chain through the dependency graph,
 * weighted by estimate_hours. "Lite" because it ignores calendars,
 * weekends and resource levelling — it answers "which chain decides
 * the finish date if everything runs back-to-back", nothing more.
 * Cycles are detected and reported instead of looping forever.
 *
 * $dependencies: list of ['task_id'=>X, 'depends_on_id'=>Y]
 * Returns ['path'=>[ids...], 'hours'=>float, 'cycle'=>bool]
 */
function pm_critical_path(array $tasks, array $dependencies): array
{
    $byId = [];
    foreach ($tasks as $task) {
        $byId[(int)$task['id']] = $task;
    }
    $needs = [];   // task id => list of prerequisite ids (that exist)
    foreach ($dependencies as $dep) {
        $taskId = (int)($dep['task_id'] ?? 0);
        $onId = (int)($dep['depends_on_id'] ?? 0);
        if (isset($byId[$taskId], $byId[$onId]) && $taskId !== $onId) {
            $needs[$taskId][] = $onId;
        }
    }
    $memo = [];
    $visiting = [];
    $cycle = false;
    $solve = function (int $id) use (&$solve, &$memo, &$visiting, &$cycle, $needs, $byId): array {
        if (isset($memo[$id])) {
            return $memo[$id];
        }
        if (!empty($visiting[$id])) {
            $cycle = true;
            return ['path' => [], 'hours' => 0.0];
        }
        $visiting[$id] = true;
        $best = ['path' => [], 'hours' => 0.0];
        foreach ($needs[$id] ?? [] as $pre) {
            $candidate = $solve($pre);
            if ($candidate['hours'] > $best['hours']) {
                $best = $candidate;
            }
        }
        $visiting[$id] = false;
        $own = pm_task_weight($byId[$id]) * (1.0 - pm_task_fraction($byId[$id]));
        return $memo[$id] = [
            'path' => [...$best['path'], $id], 'hours' => round($best['hours'] + $own, 2), ];
    };
    $winner = ['path' => [], 'hours' => 0.0];
    foreach (array_keys($byId) as $id) {
        $result = $solve((int)$id);
        if ($result['hours'] > $winner['hours']) {
            $winner = $result;
        }
    }
    return ['path' => $winner['path'], 'hours' => $winner['hours'], 'cycle' => $cycle];
}

/** Would adding task -> depends_on create a cycle? (checked before insert) */
function pm_would_cycle(array $dependencies, int $taskId, int $dependsOnId): bool
{
    if ($taskId === $dependsOnId) {
        return true;
    }
    $needs = [];
    foreach ($dependencies as $dep) {
        $needs[(int)$dep['task_id']][] = (int)$dep['depends_on_id'];
    }
    $needs[$taskId][] = $dependsOnId;
    $stack = [$dependsOnId];
    $seen = [];
    while ($stack !== []) {
        $current = array_pop($stack);
        if ($current === $taskId) {
            return true;
        }
        if (isset($seen[$current])) {
            continue;
        }
        $seen[$current] = true;
        foreach ($needs[$current] ?? [] as $next) {
            $stack[] = $next;
        }
    }
    return false;
}

/* ------------------------------------------------------------------ */
/* Validation & small pure helpers                                     */
/* ------------------------------------------------------------------ */

function pm_slug(string $text, string $fallback = 'project'): string
{
    $slug = strtolower(trim($text));
    $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? substr($slug, 0, 120) : $fallback . '-' . date('YmdHis');
}

function pm_valid_color(string $color): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', trim($color)) === 1
        ? strtolower(trim($color))
        : '#e8102e';
}

/** Only http(s) and site-relative file references may be registered. */
function pm_valid_file_ref(string $ref): bool
{
    $ref = trim($ref);
    if ($ref === '' || strlen($ref) > 500) {
        return false;
    }
    if (preg_match('#^https?://#i', $ref) === 1) {
        return filter_var($ref, FILTER_VALIDATE_URL) !== false;
    }
    // Relative path: no scheme, no protocol-relative //, no traversal.
    return !str_contains($ref, ':')
        && !str_starts_with($ref, '//')
        && !str_contains($ref, '..');
}

/**
 * Validate project input from a form. Returns [clean, errorKeys].
 * Clean values are typed; unknown enum values fall back, never pass.
 */
function pm_validate_project(array $in): array
{
    $errors = [];
    $clean = [
        'title_ku' => trim((string)($in['title_ku'] ?? '')), 'title_ar' => trim((string)($in['title_ar'] ?? '')),
        'title_en' => trim((string)($in['title_en'] ?? '')), 'desc_ku' => trim((string)($in['desc_ku'] ?? '')),
        'desc_ar' => trim((string)($in['desc_ar'] ?? '')), 'desc_en' => trim((string)($in['desc_en'] ?? '')),
        'client' => trim((string)($in['client'] ?? '')), 'category' => trim((string)($in['category'] ?? '')),
        'owner_name' => trim((string)($in['owner_name'] ?? '')),
        'status' => in_array($in['status'] ?? '', PM_PROJECT_STATUSES, true) ? $in['status'] : 'planning',
        'priority' => in_array($in['priority'] ?? '', PM_PRIORITIES, true) ? $in['priority'] : 'normal',
        'color' => pm_valid_color((string)($in['color'] ?? '')), 'budget_hours' => max(0.0, (float)($in['budget_hours'] ?? 0)),
        'start_date' => trim((string)($in['start_date'] ?? '')) ?: null, 'due_date' => trim((string)($in['due_date'] ?? '')) ?: null,
        'is_public' => !empty($in['is_public']) ? 1 : 0, 'sort_order' => (int)($in['sort_order'] ?? 0), ];
    if ($clean['title_ku'] === '' && $clean['title_en'] === '' && $clean['title_ar'] === '') {
        $errors[] = 'required_title';
    }
    foreach (['start_date', 'due_date'] as $key) {
        if ($clean[$key] !== null && pm_date($clean[$key]) === null) {
            $errors[] = 'invalid_date';
            $clean[$key] = null;
        }
    }
    if ($clean['start_date'] !== null && $clean['due_date'] !== null
        && $clean['due_date'] < $clean['start_date']) {
        $errors[] = 'date_order';
    }
    $clean['slug'] = pm_slug((string)($in['slug'] ?? '') !== ''
        ? (string)$in['slug']
        : ($clean['title_en'] !== '' ? $clean['title_en'] : $clean['title_ku']));
    return [$clean, array_values(array_unique($errors))];
}

function pm_validate_task(array $in): array
{
    $errors = [];
    $clean = [
        'project_id' => (int)($in['project_id'] ?? 0), 'parent_id' => (int)($in['parent_id'] ?? 0) ?: null,
        'milestone_id' => (int)($in['milestone_id'] ?? 0) ?: null, 'title_ku' => trim((string)($in['title_ku'] ?? '')),
        'title_ar' => trim((string)($in['title_ar'] ?? '')), 'title_en' => trim((string)($in['title_en'] ?? '')),
        'desc_ku' => trim((string)($in['desc_ku'] ?? '')), 'desc_ar' => trim((string)($in['desc_ar'] ?? '')),
        'desc_en' => trim((string)($in['desc_en'] ?? '')), 'status' => in_array($in['status'] ?? '', PM_TASK_STATUSES, true) ? $in['status'] : 'todo',
        'priority' => in_array($in['priority'] ?? '', PM_PRIORITIES, true) ? $in['priority'] : 'normal',
        'assignee' => trim((string)($in['assignee'] ?? '')), 'estimate_hours' => max(0.0, (float)($in['estimate_hours'] ?? 0)),
        'progress_pct' => max(0, min(100, (int)($in['progress_pct'] ?? 0))), 'start_date' => trim((string)($in['start_date'] ?? '')) ?: null,
        'due_date' => trim((string)($in['due_date'] ?? '')) ?: null, 'sort_order' => (int)($in['sort_order'] ?? 0), ];
    if ($clean['title_ku'] === '' && $clean['title_en'] === '' && $clean['title_ar'] === '') {
        $errors[] = 'required_title';
    }
    if ($clean['project_id'] <= 0) {
        $errors[] = 'project';
    }
    foreach (['start_date', 'due_date'] as $key) {
        if ($clean[$key] !== null && pm_date($clean[$key]) === null) {
            $errors[] = 'invalid_date';
            $clean[$key] = null;
        }
    }
    if ($clean['start_date'] !== null && $clean['due_date'] !== null
        && $clean['due_date'] < $clean['start_date']) {
        $errors[] = 'date_order';
    }
    if ($clean['status'] === 'done') {
        $clean['progress_pct'] = 100;
    }
    return [$clean, array_values(array_unique($errors))];
}

function pm_validate_milestone(array $in): array
{
    $errors = [];
    $clean = [
        'project_id' => (int)($in['project_id'] ?? 0), 'title_ku' => trim((string)($in['title_ku'] ?? '')),
        'title_ar' => trim((string)($in['title_ar'] ?? '')), 'title_en' => trim((string)($in['title_en'] ?? '')),
        'desc_ku' => trim((string)($in['desc_ku'] ?? '')), 'desc_ar' => trim((string)($in['desc_ar'] ?? '')),
        'desc_en' => trim((string)($in['desc_en'] ?? '')), 'due_date' => trim((string)($in['due_date'] ?? '')) ?: null,
        'status' => in_array($in['status'] ?? '', PM_MILESTONE_STATUSES, true) ? $in['status'] : 'pending', 'sort_order' => (int)($in['sort_order'] ?? 0),
    ];
    if ($clean['title_ku'] === '' && $clean['title_en'] === '' && $clean['title_ar'] === '') {
        $errors[] = 'required_title';
    }
    if ($clean['due_date'] !== null && pm_date($clean['due_date']) === null) {
        $errors[] = 'invalid_date';
        $clean['due_date'] = null;
    }
    return [$clean, $errors];
}

/** One-line summary numbers for dashboards / report headers. */
function pm_summary(array $projects, array $tasks, ?string $today = null): array
{
    return [
        'projects' => count($projects), 'active_projects' => count(array_filter( $projects, static fn(array $p): bool => ($p['status'] ?? '') === 'active'
        )), 'tasks' => count($tasks), 'open_tasks' => count(pm_open_tasks($tasks)), 'done_tasks' => count($tasks) - count(pm_open_tasks($tasks)),
        'overdue_tasks' => count(pm_overdue_tasks($tasks, $today)), 'progress' => pm_progress_pct($tasks), 'velocity' => pm_velocity($tasks, $today),
        'forecast' => pm_forecast_finish($tasks, $today), ];
}

/* ------------------------------------------------------------------ */
/* DB layer — prepared statements, graceful when tables are missing   */
/* ------------------------------------------------------------------ */

/** True only when every module table exists (schema.sql imported). */
function pm_ready(): bool
{
    if (!function_exists('table_exists')) {
        return false;
    }
    foreach (PM_TABLES as $table) {
        if (!table_exists($table)) {
            return false;
        }
    }
    return true;
}

/** Run a prepared SELECT; returns [] instead of dying on missing tables. */
function pm_query(string $sql, array $params = []): array
{
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable) {
        return [];
    }
}

function pm_query_one(string $sql, array $params = []): ?array
{
    $rows = pm_query($sql, $params);
    return $rows[0] ?? null;
}

/** Prepared write; returns affected rows, -1 on failure. */
function pm_exec(string $sql, array $params = []): int
{
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    } catch (Throwable) {
        return -1;
    }
}

function pm_projects(bool $publicOnly = false): array
{
    if (!table_exists('mv_pm_projects')) {
        return [];
    }
    $sql = 'SELECT * FROM mv_pm_projects';
    if ($publicOnly) {
        $sql .= ' WHERE is_public = 1 AND status <> \'archived\'';
    }
    return pm_query($sql . ' ORDER BY sort_order, due_date IS NULL, due_date, id');
}

function pm_project(int $id): ?array
{
    if (!table_exists('mv_pm_projects')) {
        return null;
    }
    return pm_query_one('SELECT * FROM mv_pm_projects WHERE id = ?', [$id]);
}

function pm_project_by_slug(string $slug): ?array
{
    if (!table_exists('mv_pm_projects')) {
        return null;
    }
    return pm_query_one('SELECT * FROM mv_pm_projects WHERE slug = ?', [$slug]);
}

function pm_tasks(?int $projectId = null): array
{
    if (!table_exists('mv_pm_tasks')) {
        return [];
    }
    if ($projectId !== null) {
        return pm_query( 'SELECT * FROM mv_pm_tasks WHERE project_id = ? ORDER BY sort_order, due_date IS NULL, due_date, id', [$projectId]
        );
    }
    return pm_query('SELECT * FROM mv_pm_tasks ORDER BY project_id, sort_order, id');
}

function pm_task(int $id): ?array
{
    if (!table_exists('mv_pm_tasks')) {
        return null;
    }
    return pm_query_one('SELECT * FROM mv_pm_tasks WHERE id = ?', [$id]);
}

/** Tasks grouped by project id — one query for the public showcase. */
function pm_tasks_by_project(): array
{
    $grouped = [];
    foreach (pm_tasks() as $task) {
        $grouped[(int)$task['project_id']][] = $task;
    }
    return $grouped;
}

function pm_milestones(?int $projectId = null): array
{
    if (!table_exists('mv_pm_milestones')) {
        return [];
    }
    if ($projectId !== null) {
        return pm_query( 'SELECT * FROM mv_pm_milestones WHERE project_id = ? ORDER BY sort_order, due_date IS NULL, due_date, id', [$projectId]
        );
    }
    return pm_query('SELECT * FROM mv_pm_milestones ORDER BY project_id, sort_order, id');
}

function pm_labels(): array
{
    if (!table_exists('mv_pm_labels')) {
        return [];
    }
    return pm_query('SELECT * FROM mv_pm_labels ORDER BY sort_order, id');
}

/** Map task id => list of label rows. */
function pm_task_labels(): array
{
    if (!table_exists('mv_pm_task_labels') || !table_exists('mv_pm_labels')) {
        return [];
    }
    $rows = pm_query( 'SELECT tl.task_id, l.* FROM mv_pm_task_labels tl
         JOIN mv_pm_labels l ON l.id = tl.label_id ORDER BY l.sort_order, l.id'
    );
    $map = [];
    foreach ($rows as $row) {
        $map[(int)$row['task_id']][] = $row;
    }
    return $map;
}

function pm_time_entries(?int $projectId = null, int $limit = 200): array
{
    if (!table_exists('mv_pm_time_entries')) {
        return [];
    }
    $limit = max(1, min(1000, $limit));
    if ($projectId !== null) {
        return pm_query( "SELECT * FROM mv_pm_time_entries WHERE project_id = ? ORDER BY started_at DESC, id DESC LIMIT {$limit}", [$projectId]
        );
    }
    return pm_query("SELECT * FROM mv_pm_time_entries ORDER BY started_at DESC, id DESC LIMIT {$limit}");
}

/** The currently running timer for a user, if any (ended_at IS NULL). */
function pm_running_timer(string $userName): ?array
{
    if (!table_exists('mv_pm_time_entries')) {
        return null;
    }
    return pm_query_one( 'SELECT * FROM mv_pm_time_entries WHERE user_name = ? AND ended_at IS NULL ORDER BY id DESC LIMIT 1', [$userName]
    );
}

function pm_files(?int $projectId = null): array
{
    if (!table_exists('mv_pm_files')) {
        return [];
    }
    if ($projectId !== null) {
        return pm_query('SELECT * FROM mv_pm_files WHERE project_id = ? ORDER BY id DESC', [$projectId]);
    }
    return pm_query('SELECT * FROM mv_pm_files ORDER BY id DESC');
}

function pm_comments(?int $projectId = null, bool $includeInternal = true): array
{
    if (!table_exists('mv_pm_comments')) {
        return [];
    }
    $where = [];
    $params = [];
    if ($projectId !== null) {
        $where[] = 'project_id = ?';
        $params[] = $projectId;
    }
    if (!$includeInternal) {
        $where[] = 'is_internal = 0';
    }
    $sql = 'SELECT * FROM mv_pm_comments'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY id DESC LIMIT 300';
    return pm_query($sql, $params);
}

function pm_dependencies(?int $projectId = null): array
{
    if (!table_exists('mv_pm_dependencies')) {
        return [];
    }
    if ($projectId !== null && table_exists('mv_pm_tasks')) {
        return pm_query( 'SELECT d.* FROM mv_pm_dependencies d
             JOIN mv_pm_tasks t ON t.id = d.task_id WHERE t.project_id = ?', [$projectId]
        );
    }
    return pm_query('SELECT * FROM mv_pm_dependencies');
}

/* ---- writes ------------------------------------------------------ */

/** Insert or update a project from validated data; returns its id. */
function pm_save_project(array $clean, int $id = 0): int
{
    $cols = [
        'slug', 'title_ku', 'title_ar', 'title_en', 'desc_ku', 'desc_ar', 'desc_en', 'client', 'category', 'owner_name', 'status', 'priority', 'color',
        'budget_hours', 'start_date', 'due_date', 'is_public', 'sort_order', ];
    $values = array_map(static fn(string $c) => $clean[$c] ?? null, $cols);
    if ($id > 0) {
        $set = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", $cols));
        return pm_exec("UPDATE mv_pm_projects SET {$set} WHERE id = ?", [...$values, $id]) >= 0 ? $id : 0;
    }
    // Keep slugs unique without failing the save.
    $base = (string)$clean['slug'];
    $slug = $base;
    $n = 2;
    while (pm_project_by_slug($slug) !== null) {
        $slug = $base . '-' . $n++;
    }
    $values[0] = $slug;
    $marks = implode(', ', array_fill(0, count($cols), '?'));
    $ok = pm_exec( 'INSERT INTO mv_pm_projects (' . implode(', ', $cols) . ") VALUES ({$marks})", $values
    );
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

function pm_save_task(array $clean, int $id = 0): int
{
    $cols = [
        'project_id', 'parent_id', 'milestone_id', 'title_ku', 'title_ar', 'title_en', 'desc_ku', 'desc_ar', 'desc_en', 'status', 'priority', 'assignee',
        'estimate_hours', 'progress_pct', 'start_date', 'due_date', 'sort_order', ];
    $values = array_map(static fn(string $c) => $clean[$c] ?? null, $cols);
    if ($id > 0) {
        $set = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", $cols));
        $ok = pm_exec("UPDATE mv_pm_tasks SET {$set} WHERE id = ?", [...$values, $id]);
        if ($ok >= 0) {
            pm_sync_completed_at($id, (string)$clean['status']);
        }
        return $ok >= 0 ? $id : 0;
    }
    $marks = implode(', ', array_fill(0, count($cols), '?'));
    $ok = pm_exec('INSERT INTO mv_pm_tasks (' . implode(', ', $cols) . ") VALUES ({$marks})", $values);
    if ($ok < 0) {
        return 0;
    }
    $newId = (int)db()->lastInsertId();
    pm_sync_completed_at($newId, (string)$clean['status']);
    return $newId;
}

/** completed_at follows status: set when done, cleared when reopened. */
function pm_sync_completed_at(int $taskId, string $status): void
{
    if ($status === 'done') {
        pm_exec( 'UPDATE mv_pm_tasks SET completed_at = COALESCE(completed_at, NOW()), progress_pct = 100 WHERE id = ?', [$taskId]
        );
    } else {
        pm_exec('UPDATE mv_pm_tasks SET completed_at = NULL WHERE id = ?', [$taskId]);
    }
}

/** Kanban move: status + position in one prepared update. */
function pm_move_task(int $taskId, string $status, int $sortOrder): bool
{
    if (!in_array($status, PM_TASK_STATUSES, true)) {
        return false;
    }
    $ok = pm_exec( 'UPDATE mv_pm_tasks SET status = ?, sort_order = ? WHERE id = ?', [$status, $sortOrder, $taskId]
    );
    if ($ok >= 0) {
        pm_sync_completed_at($taskId, $status);
        return true;
    }
    return false;
}

function pm_save_milestone(array $clean, int $id = 0): int
{
    $cols = [
        'project_id', 'title_ku', 'title_ar', 'title_en', 'desc_ku', 'desc_ar', 'desc_en', 'due_date', 'status', 'sort_order', ];
    $values = array_map(static fn(string $c) => $clean[$c] ?? null, $cols);
    if ($id > 0) {
        $set = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", $cols));
        return pm_exec("UPDATE mv_pm_milestones SET {$set} WHERE id = ?", [...$values, $id]) >= 0 ? $id : 0;
    }
    $marks = implode(', ', array_fill(0, count($cols), '?'));
    $ok = pm_exec('INSERT INTO mv_pm_milestones (' . implode(', ', $cols) . ") VALUES ({$marks})", $values);
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

function pm_delete(string $table, int $id): bool
{
    // Whitelist: the table name is interpolated, so it must never be input.
    if (!in_array($table, PM_TABLES, true)) {
        return false;
    }
    return pm_exec("DELETE FROM {$table} WHERE id = ?", [$id]) >= 0;
}

/** Replace a task's labels with the given label ids. */
function pm_set_task_labels(int $taskId, array $labelIds): void
{
    pm_exec('DELETE FROM mv_pm_task_labels WHERE task_id = ?', [$taskId]);
    foreach (array_unique(array_map('intval', $labelIds)) as $labelId) {
        if ($labelId > 0) {
            pm_exec( 'INSERT IGNORE INTO mv_pm_task_labels (task_id, label_id) VALUES (?, ?)', [$taskId, $labelId]
            );
        }
    }
}

function pm_add_label(array $in): int
{
    $nameKu = trim((string)($in['name_ku'] ?? ''));
    $nameAr = trim((string)($in['name_ar'] ?? ''));
    $nameEn = trim((string)($in['name_en'] ?? ''));
    if ($nameKu === '' && $nameAr === '' && $nameEn === '') {
        return 0;
    }
    $slug = pm_slug($nameEn !== '' ? $nameEn : $nameKu, 'label');
    $ok = pm_exec( 'INSERT INTO mv_pm_labels (slug, name_ku, name_ar, name_en, color, sort_order)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE name_ku = VALUES(name_ku), name_ar = VALUES(name_ar), name_en = VALUES(name_en), color = VALUES(color)',
        [$slug, $nameKu, $nameAr, $nameEn, pm_valid_color((string)($in['color'] ?? '')), (int)($in['sort_order'] ?? 0)]
    );
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

/** Start a timer; any already-running timer for the user is stopped first. */
function pm_timer_start(int $taskId, string $userName): int
{
    $task = pm_task($taskId);
    if ($task === null) {
        return 0;
    }
    pm_timer_stop($userName);
    $ok = pm_exec( 'INSERT INTO mv_pm_time_entries (task_id, project_id, user_name, started_at, minutes, note, billable)
         VALUES (?, ?, ?, NOW(), 0, \'\', 1)', [$taskId, (int)$task['project_id'], $userName]
    );
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

/** Stop the user's running timer and store its rounded minutes. */
function pm_timer_stop(string $userName): ?array
{
    $running = pm_running_timer($userName);
    if ($running === null) {
        return null;
    }
    $minutes = max(1, pm_entry_minutes($running, date('Y-m-d H:i:s')));
    pm_exec( 'UPDATE mv_pm_time_entries SET ended_at = NOW(), minutes = ? WHERE id = ?', [$minutes, (int)$running['id']]
    );
    $running['minutes'] = $minutes;
    return $running;
}

/** Manual time log (minutes entered directly, no live timer). */
function pm_log_time(int $taskId, string $userName, int $minutes, string $note, bool $billable): int
{
    $task = pm_task($taskId);
    if ($task === null || $minutes <= 0) {
        return 0;
    }
    $ok = pm_exec( 'INSERT INTO mv_pm_time_entries
            (task_id, project_id, user_name, started_at, ended_at, minutes, note, billable)
         VALUES (?, ?, ?, NOW() - INTERVAL ? MINUTE, NOW(), ?, ?, ?)', [$taskId, (int)$task['project_id'], $userName, $minutes, $minutes,
         substr($note, 0, 500), $billable ? 1 : 0]
    );
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

function pm_add_file(array $in): int
{
    $name = trim((string)($in['name'] ?? ''));
    $ref = trim((string)($in['path'] ?? ''));
    $projectId = (int)($in['project_id'] ?? 0);
    if ($name === '' || $projectId <= 0 || !pm_valid_file_ref($ref)) {
        return 0;
    }
    $ok = pm_exec( 'INSERT INTO mv_pm_files (project_id, task_id, name, path, mime, size_bytes, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $projectId, (int)($in['task_id'] ?? 0) ?: null, substr($name, 0, 200), $ref, substr(trim((string)($in['mime'] ?? '')), 0, 100),
            max(0, (int)($in['size_bytes'] ?? 0)), substr(trim((string)($in['uploaded_by'] ?? '')), 0, 120), ]
    );
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

function pm_add_comment(array $in): int
{
    $body = trim((string)($in['body'] ?? ''));
    $projectId = (int)($in['project_id'] ?? 0);
    if ($body === '' || $projectId <= 0) {
        return 0;
    }
    $ok = pm_exec( 'INSERT INTO mv_pm_comments (project_id, task_id, author, body, is_internal)
         VALUES (?, ?, ?, ?, ?)', [
            $projectId, (int)($in['task_id'] ?? 0) ?: null, substr(trim((string)($in['author'] ?? '')), 0, 120), substr($body, 0, 5000),
            !empty($in['is_internal']) ? 1 : 0, ]
    );
    return $ok >= 0 ? (int)db()->lastInsertId() : 0;
}

/** Add a dependency after the cycle check; false when refused. */
function pm_add_dependency(int $taskId, int $dependsOnId): bool
{
    if ($taskId <= 0 || $dependsOnId <= 0) {
        return false;
    }
    if (pm_would_cycle(pm_dependencies(), $taskId, $dependsOnId)) {
        return false;
    }
    return pm_exec( 'INSERT IGNORE INTO mv_pm_dependencies (task_id, depends_on_id) VALUES (?, ?)', [$taskId, $dependsOnId]
    ) >= 0;
}

function pm_remove_dependency(int $taskId, int $dependsOnId): bool
{
    return pm_exec( 'DELETE FROM mv_pm_dependencies WHERE task_id = ? AND depends_on_id = ?', [$taskId, $dependsOnId]
    ) >= 0;
}
