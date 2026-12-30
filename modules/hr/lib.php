<?php
/* Mechavision HR module — lib.php */
declare(strict_types=1);
/* ==========================================================================
 * Constants / vocabularies
 * ======================================================================== */
/* ISO-8601 weekday numbers treated as weekend (5 = Fri, 6 = Sat). */
const HR_WEEKEND_DAYS = [5, 6];
/* Default paid hours in a standard work day. */
const HR_STANDARD_DAY_HOURS = 8.0;
/* Check-in after this local time counts as late (HH:MM, 24h). */
const HR_WORK_START = '09:00';
/* Grace period before a check-in is flagged late, in minutes. */
const HR_LATE_GRACE_MINUTES = 15;
/* All mv_hr_* tables, used by hr_ready() / hr_missing_tables(). */
const HR_TABLES = [ 'mv_hr_departments', 'mv_hr_positions', 'mv_hr_employees', 'mv_hr_attendance', 'mv_hr_leave_types', 'mv_hr_leave_balances',
    'mv_hr_leave_requests', 'mv_hr_pay_components', 'mv_hr_payroll_runs', 'mv_hr_payroll_items', 'mv_hr_openings', 'mv_hr_candidates', 'mv_hr_interviews', 'mv_hr_reviews', 'mv_hr_goals',
    'mv_hr_announcements', ];
function hr_employee_statuses(): array
{
    return [ 'active'    => 'Active', 'probation' => 'Probation', 'on_leave'  => 'On leave', 'suspended' => 'Suspended', 'left'      => 'Left', ];
}
function hr_employment_types(): array
{
    return [ 'full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract'  => 'Contract', 'intern'    => 'Intern', 'freelance' => 'Freelance', ];
}
function hr_attendance_statuses(): array
{
    return [ 'present'  => 'Present', 'late'     => 'Late', 'absent'   => 'Absent', 'leave'    => 'Leave', 'holiday'  => 'Holiday', 'remote'   => 'Remote', 'half_day' => 'Half day', ];
}
function hr_candidate_stages(): array
{
    return [ 'new'       => 'New', 'screening' => 'Screening', 'interview' => 'Interview', 'technical' => 'Technical', 'offer'     => 'Offer', 'hired'     => 'Hired',
        'rejected'  => 'Rejected', 'withdrawn' => 'Withdrawn', ];
}
function hr_leave_statuses(): array
{
    return [ 'pending'   => 'Pending', 'approved'  => 'Approved', 'rejected'  => 'Rejected', 'cancelled' => 'Cancelled', ];
}
function hr_goal_statuses(): array
{
    return [ 'not_started' => 'Not started', 'in_progress' => 'In progress', 'done'        => 'Done', 'missed'      => 'Missed', 'cancelled'   => 'Cancelled', ];
}
function hr_review_criteria(): array
{
    return [ 'quality'       => 'Quality', 'productivity'  => 'Productivity', 'teamwork'      => 'Teamwork', 'communication' => 'Communication',
        'initiative'    => 'Initiative', 'punctuality'   => 'Punctuality', ];
}
/* ==========================================================================
 * Formatting helpers (pure)
 * ======================================================================== */
/* Format money with thousands separators; IQD has no minor unit in practice. */
function hr_money(float $amount, string $currency = 'IQD'): string
{
    $decimals = ($currency === 'IQD') ? 0 : 2;
    return number_format($amount, $decimals, '.', ',') . ' ' . $currency;
}
/* Round to 2dp the way payroll expects (half up, never negative zero). */
function hr_round_money(float $amount): float
{
    $r = round($amount, 2, PHP_ROUND_HALF_UP);
    return $r == 0.0 ? 0.0 : $r;
}
/* Initials for avatar circles: "Suhaib Kh Shakir" -> "SK". */
function hr_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));
    if ($parts === []) { return '◉'; }
    $first = mb_substr($parts[0], 0, 1);
    $second = isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '';
    return mb_strtoupper($first . $second);
}
/* Next employee code from the highest existing numeric suffix: MV-007. */
function hr_next_employee_code(array $existingCodes, string $prefix = 'MV-'): string
{
    $max = 0;
    foreach ($existingCodes as $code) {
        if (preg_match('/(\d+)\s*$/', (string) $code, $m)) { $max = max($max, (int) $m[1]); }
    }
    return $prefix . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
}
/* Whole years between two dates (age / tenure); 0 when invalid or future. */
function hr_years_between(?string $from, ?string $to = null): int
{
    if (!$from) { return 0; }
    try {
        $a = new DateTimeImmutable($from);
        $b = new DateTimeImmutable($to ?? 'today');
    } catch (Throwable) {
        return 0;
    }
    if ($b < $a) { return 0; }
    return (int) $a->diff($b)->y;
}
/* Human tenure label, e.g. "2y 3m" / "5m" / "<1m". */
function hr_tenure_label(?string $hireDate, ?string $to = null): string
{
    if (!$hireDate) { return '—'; }
    try {
        $a = new DateTimeImmutable($hireDate);
        $b = new DateTimeImmutable($to ?? 'today');
    } catch (Throwable) {
        return '—';
    }
    if ($b < $a) { return '—'; }
    $d = $a->diff($b);
    if ($d->y > 0) { return $d->y . 'y' . ($d->m > 0 ? ' ' . $d->m . 'm' : ''); }
    return $d->m > 0 ? $d->m . 'm' : '<1m';
}
/* ==========================================================================
 * Calendar maths (pure)
 * ======================================================================== */
/* Is $date (Y-m-d) a weekend day under the given ISO weekday list? */
function hr_is_weekend(string $date, array $weekend = HR_WEEKEND_DAYS): bool
{
    $ts = strtotime($date);
    if ($ts === false) { return false; }
    return in_array((int) date('N', $ts), $weekend, true);
}
/* Count leave days between two dates inclusive. */
function hr_leave_days( string $start, string $end, bool $halfDay = false, bool $countWeekends = false, array $weekend = HR_WEEKEND_DAYS ): float {
    try {
        $a = new DateTimeImmutable($start);
        $b = new DateTimeImmutable($end);
    } catch (Throwable) {
        return 0.0;
    }
    if ($b < $a) { return 0.0; }
    if ($halfDay && $a->format('Y-m-d') === $b->format('Y-m-d')) { return (!$countWeekends && hr_is_weekend($start, $weekend)) ? 0.0 : 0.5; }
    $days = 0.0;
    for ($d = $a; $d <= $b; $d = $d->modify('+1 day')) {
        if (!$countWeekends && in_array((int) $d->format('N'), $weekend, true)) { continue; }
        $days += 1.0;
    }
    return $halfDay ? max(0.0, $days - 0.5) : $days;
}
/* Working days in a calendar month (weekends excluded). */
function hr_working_days_in_month( int $year, int $month, array $weekend = HR_WEEKEND_DAYS ): int {
    if ($month < 1 || $month > 12) { return 0; }
    $first = sprintf('%04d-%02d-01', $year, $month);
    $last = date('Y-m-t', strtotime($first));
    return (int) hr_leave_days($first, $last, false, false, $weekend);
}
/* Do two inclusive date ranges overlap? Invalid input never overlaps. */
function hr_dates_overlap( string $aStart, string $aEnd, string $bStart, string $bEnd ): bool {
    $as = strtotime($aStart);
    $ae = strtotime($aEnd);
    $bs = strtotime($bStart);
    $be = strtotime($bEnd);
    if ($as === false || $ae === false || $bs === false || $be === false) { return false; }
    return $as <= $be && $bs <= $ae;
}
/* Leave balance snapshot. */
function hr_leave_balance( float $entitled, float $carried, float $used, float $pending = 0.0, float $adjustment = 0.0 ): array {
    $available = $entitled + $carried + $adjustment - $used;
    return [ 'entitled'              => $entitled, 'carried'               => $carried, 'adjustment'            => $adjustment, 'used'                  => $used,
        'pending'               => $pending, 'available'             => round($available, 1), 'available_if_approved' => round($available - $pending, 1), ];
}
/* Can a request of $days be approved against this balance? */
function hr_leave_can_approve(array $balance, float $days): bool
{
    return $days > 0 && $days <= (float) ($balance['available'] ?? 0);
}
/* ==========================================================================
 * Attendance maths (pure)
 * ======================================================================== */
/* Worked hours between check-in and check-out minus break. */
function hr_attendance_hours( ?string $checkIn, ?string $checkOut, int $breakMinutes = 0 ): float {
    if (!$checkIn || !$checkOut) { return 0.0; }
    $in = strtotime($checkIn);
    $out = strtotime($checkOut);
    if ($in === false || $out === false || $out <= $in) { return 0.0; }
    $minutes = ($out - $in) / 60 - max(0, $breakMinutes);
    return round(max(0.0, $minutes) / 60, 2);
}
/* Overtime hours beyond the standard day (never negative). */
function hr_overtime_hours( float $workedHours, float $standardHours = HR_STANDARD_DAY_HOURS ): float {
    return round(max(0.0, $workedHours - $standardHours), 2);
}
/* Regular (non-overtime) portion of worked hours. */
function hr_regular_hours( float $workedHours, float $standardHours = HR_STANDARD_DAY_HOURS ): float {
    return round(min(max(0.0, $workedHours), $standardHours), 2);
}
/* Minutes late for a check-in datetime against work start + grace. */
function hr_late_minutes( ?string $checkIn, string $workStart = HR_WORK_START, int $graceMinutes = HR_LATE_GRACE_MINUTES ): int {
    if (!$checkIn) { return 0; }
    $in = strtotime($checkIn);
    if ($in === false) { return 0; }
    $start = strtotime(date('Y-m-d', $in) . ' ' . $workStart);
    if ($start === false) { return 0; }
    $late = intdiv($in - $start, 60) - max(0, $graceMinutes);
    return max(0, $late);
}
/* Suggested attendance status for a check-in time: present | late. */
function hr_status_for_checkin(?string $checkIn): string
{
    return hr_late_minutes($checkIn) > 0 ? 'late' : 'present';
}
/* Summarise attendance rows (each: status, check_in, check_out, */
function hr_attendance_summary( array $rows, float $standardHours = HR_STANDARD_DAY_HOURS ): array {
    $s = [ 'present' => 0.0, 'absent' => 0, 'late' => 0, 'leave' => 0, 'remote' => 0, 'half_day' => 0, 'hours' => 0.0, 'overtime' => 0.0, ];
    foreach ($rows as $r) {
        $status = (string) ($r['status'] ?? 'present');
        $hours = hr_attendance_hours( $r['check_in'] ?? null, $r['check_out'] ?? null, (int) ($r['break_minutes'] ?? 0) );
        switch ($status) {
            case 'present':
                $s['present'] += 1.0;
                break;
            case 'late':
                $s['present'] += 1.0;
                $s['late'] += 1;
                break;
            case 'remote':
                $s['present'] += 1.0;
                $s['remote'] += 1;
                break;
            case 'half_day':
                $s['present'] += 0.5;
                $s['half_day'] += 1;
                break;
            case 'absent':
                $s['absent'] += 1;
                break;
            case 'leave':
                $s['leave'] += 1;
                break;
            default:
                break; // holiday etc. counts neither way
        }
        if (!in_array($status, ['absent', 'leave', 'holiday'], true)) {
            $s['hours'] += $hours;
            $s['overtime'] += hr_overtime_hours($hours, $standardHours);
        }
    }
    $s['hours'] = round($s['hours'], 2);
    $s['overtime'] = round($s['overtime'], 2);
    return $s;
}
/* ==========================================================================
 * Payroll maths (pure)
 * ======================================================================== */
/* Resolve one salary component to an amount. Percent components are a */
function hr_component_amount(float $amount, bool $isPercent, float $baseSalary): float
{
    $amount = max(0.0, $amount);
    if ($isPercent) { return hr_round_money(max(0.0, $baseSalary) * $amount / 100); }
    return hr_round_money($amount);
}
/* Hourly rate from a monthly salary. 0 when inputs are not positive. */
function hr_hourly_rate( float $baseSalary, int $workingDays, float $hoursPerDay = HR_STANDARD_DAY_HOURS ): float {
    if ($baseSalary <= 0 || $workingDays <= 0 || $hoursPerDay <= 0) { return 0.0; }
    return $baseSalary / ($workingDays * $hoursPerDay);
}
/* Daily rate from a monthly salary. */
function hr_daily_rate(float $baseSalary, int $workingDays): float
{
    if ($baseSalary <= 0 || $workingDays <= 0) { return 0.0; }
    return $baseSalary / $workingDays;
}
/* Full payroll calculation for one employee for one month. */
function hr_payroll_calc( float $baseSalary, array $allowances = [], array $deductions = [], float $overtimeHours = 0.0, float $overtimeRate = 1.5, float $bonus = 0.0, float $absentDays = 0.0,
    int $workingDays = 22, float $hoursPerDay = HR_STANDARD_DAY_HOURS, float $taxPercent = 0.0 ): array {
    $baseSalary = max(0.0, $baseSalary);
    $workingDays = max(1, $workingDays);
    $allowanceRows = [];
    $allowancesTotal = 0.0;
    foreach ($allowances as $a) {
        $amt = hr_component_amount( (float) ($a['amount'] ?? 0), !empty($a['is_percent']), $baseSalary );
        $allowancesTotal += $amt;
        $allowanceRows[] = ['name' => (string) ($a['name'] ?? ''), 'amount' => $amt];
    }
    $deductionRows = [];
    $deductionsTotal = 0.0;
    foreach ($deductions as $d) {
        $amt = hr_component_amount( (float) ($d['amount'] ?? 0), !empty($d['is_percent']), $baseSalary );
        $deductionsTotal += $amt;
        $deductionRows[] = ['name' => (string) ($d['name'] ?? ''), 'amount' => $amt];
    }
    $hourly = hr_hourly_rate($baseSalary, $workingDays, $hoursPerDay);
    $overtimeAmount = hr_round_money( max(0.0, $overtimeHours) * $hourly * max(0.0, $overtimeRate) );
    $absentDeduction = hr_round_money( max(0.0, $absentDays) * hr_daily_rate($baseSalary, $workingDays) );
    $bonus = hr_round_money(max(0.0, $bonus));
    $gross = hr_round_money($baseSalary + $allowancesTotal + $overtimeAmount + $bonus);
    $taxable = max(0.0, $gross - $absentDeduction - $deductionsTotal);
    $taxAmount = hr_round_money($taxable * max(0.0, $taxPercent) / 100);
    $netRaw = $gross - $absentDeduction - $deductionsTotal - $taxAmount;
    return [ 'base_salary'       => hr_round_money($baseSalary), 'allowances_total'  => hr_round_money($allowancesTotal), 'overtime_hours'    => round(max(0.0, $overtimeHours), 2),
        'overtime_amount'   => $overtimeAmount, 'bonus'             => $bonus, 'absent_days'       => round(max(0.0, $absentDays), 1), 'absent_deduction'  => $absentDeduction,
        'deductions_total'  => hr_round_money($deductionsTotal), 'tax_amount'        => $taxAmount, 'gross'             => $gross, 'net'               => hr_round_money(max(0.0, $netRaw)),
        'shortfall'         => hr_round_money(max(0.0, -$netRaw)), 'working_days'      => $workingDays, 'hourly_rate'       => hr_round_money($hourly),
        'daily_rate'        => hr_round_money(hr_daily_rate($baseSalary, $workingDays)), 'detail'            => [ 'allowances' => $allowanceRows, 'deductions' => $deductionRows, ], ];
}
/* Pro-rate a monthly salary for a partial month (joined/left mid-month). */
function hr_prorated_salary(float $baseSalary, float $daysWorked, int $workingDays): float
{
    if ($baseSalary <= 0 || $workingDays <= 0) { return 0.0; }
    $daysWorked = max(0.0, min((float) $workingDays, $daysWorked));
    return hr_round_money($baseSalary * $daysWorked / $workingDays);
}
/* ==========================================================================
 * Performance / goals / candidates (pure)
 * ======================================================================== */
/* Clamp a 0–5 rating; null/invalid becomes 0. */
function hr_clamp_rating(mixed $value): float
{
    if (!is_numeric($value)) { return 0.0; }
    return round(max(0.0, min(5.0, (float) $value)), 1);
}
/* Average of the six review criteria (only criteria present in the row */
function hr_rating_average(array $review): float
{
    $sum = 0.0;
    $n = 0;
    foreach (array_keys(hr_review_criteria()) as $key) {
        if (array_key_exists($key, $review) && is_numeric($review[$key])) {
            $sum += hr_clamp_rating($review[$key]);
            $n++;
        }
    }
    return $n === 0 ? 0.0 : round($sum / $n, 2);
}
/* Star string for a 0–5 rating, e.g. 3.5 -> "★★★◐☆" (text only, no emoji). */
function hr_rating_stars(float $rating): string
{
    $rating = max(0.0, min(5.0, $rating));
    $full = (int) floor($rating);
    $half = ($rating - $full) >= 0.25 && $full < 5;
    $stars = str_repeat('★', $full) . ($half ? '◐' : '');
    $shown = $full + ($half ? 1 : 0);
    return $stars . str_repeat('☆', max(0, 5 - $shown));
}
/* Goal progress percent 0–100; a zero/negative target reads as 0 or 100. */
function hr_goal_progress(float $current, float $target): float
{
    if ($target <= 0) { return $current > 0 ? 100.0 : 0.0; }
    return round(max(0.0, min(100.0, $current / $target * 100)), 1);
}
/* Is a goal overdue (due date passed and not done/cancelled)? */
function hr_goal_overdue(?string $dueDate, string $status, ?string $today = null): bool
{
    if (!$dueDate || in_array($status, ['done', 'cancelled'], true)) { return false; }
    $due = strtotime($dueDate);
    $now = strtotime($today ?? 'today');
    return $due !== false && $now !== false && $due < $now;
}
/* Weighted candidate score 0–100 from rating (0–5), experience years and */
function hr_candidate_score( float $rating, float $yearsExperience, array $interviewScores = [] ): float {
    $parts = [];
    if ($rating > 0) { $parts[] = [hr_clamp_rating($rating) / 5 * 100, 0.4]; }
    if ($yearsExperience > 0) { $parts[] = [min(100.0, $yearsExperience / 10 * 100), 0.2]; }
    $scores = array_filter($interviewScores, fn ($s) => is_numeric($s));
    if ($scores !== []) {
        $avg = array_sum($scores) / count($scores);
        $parts[] = [max(0.0, min(100.0, $avg * 10)), 0.4];
    }
    if ($parts === []) { return 0.0; }
    $weighted = 0.0;
    $weights = 0.0;
    foreach ($parts as [$value, $weight]) {
        $weighted += $value * $weight;
        $weights += $weight;
    }
    return round($weighted / $weights, 1);
}
/* Pipeline order index for sorting candidates; unknown stages sort last. */
function hr_stage_order(string $stage): int
{
    $order = array_flip(array_keys(hr_candidate_stages()));
    return $order[$stage] ?? 99;
}
/* ==========================================================================
 * Org chart (pure)
 * ======================================================================== */
/* Build a nested org tree from flat employee rows (id, manager_id, ...). */
function hr_org_tree(array $employees): array
{
    $byId = [];
    foreach ($employees as $e) {
        $id = (int) ($e['id'] ?? 0);
        if ($id > 0) {
            $e['children'] = [];
            $byId[$id] = $e;
        }
    }
    $roots = [];
    foreach ($byId as $id => $e) {
        $managerId = (int) ($e['manager_id'] ?? 0);
        if ($managerId > 0 && $managerId !== $id && isset($byId[$managerId])) {
            $byId[$managerId]['children'][] = &$byId[$id];
        } else {
            $roots[] = &$byId[$id];
        }
    }
    // Break reference cycles for JSON encoding: rebuild without references,
    // dropping any node already seen on the current path.
    $clean = function (array $nodes, array $path) use (&$clean): array {
        $out = [];
        foreach ($nodes as $node) {
            $id = (int) $node['id'];
            if (isset($path[$id])) { continue; }
            $path[$id] = true;
            $node['children'] = $clean($node['children'] ?? [], $path);
            unset($path[$id]);
            $out[] = $node;
        }
        return $out;
    };
    // Nodes trapped in a pure cycle never became roots; surface them once.
    $seen = [];
    $mark = function (array $nodes) use (&$mark, &$seen): void {
        foreach ($nodes as $node) {
            $seen[(int) $node['id']] = true;
            $mark($node['children'] ?? []);
        }
    };
    $tree = $clean($roots, []);
    $mark($tree);
    foreach ($byId as $id => $e) {
        if (!isset($seen[$id])) {
            $e['children'] = [];
            $tree[] = $e;
        }
    }
    return $tree;
}
/* Flatten an org tree back to rows with a 'depth' field (for selects). */
function hr_org_flatten(array $tree, int $depth = 0): array
{
    $out = [];
    foreach ($tree as $node) {
        $children = $node['children'] ?? [];
        unset($node['children']);
        $node['depth'] = $depth;
        $out[] = $node;
        $out = array_merge($out, hr_org_flatten($children, $depth + 1));
    }
    return $out;
}
/* All descendant ids of an employee (cycle-safe) — used to block self-management. */
function hr_descendant_ids(array $employees, int $rootId): array
{
    $childrenOf = [];
    foreach ($employees as $e) {
        $childrenOf[(int) ($e['manager_id'] ?? 0)][] = (int) ($e['id'] ?? 0);
    }
    $found = [];
    $stack = [$rootId];
    while ($stack !== []) {
        $id = array_pop($stack);
        foreach ($childrenOf[$id] ?? [] as $child) {
            if ($child > 0 && !isset($found[$child]) && $child !== $rootId) {
                $found[$child] = true;
                $stack[] = $child;
            }
        }
    }
    return array_keys($found);
}
/* ==========================================================================
 * Validation (pure)
 * ======================================================================== */
/* Valid Y-m-d date string? */
function hr_valid_date(?string $date): bool
{
    if (!$date) { return false; }
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}
/* Trim + length-cap a text input. */
function hr_clean_text(mixed $value, int $maxLength = 500): string
{
    $s = trim((string) ($value ?? ''));
    return mb_strlen($s) > $maxLength ? mb_substr($s, 0, $maxLength) : $s;
}
/* Pick a value from an allow-list, else the default. */
function hr_pick(mixed $value, array $allowed, string $default): string
{
    return in_array($value, $allowed, true) ? (string) $value : $default;
}
/* Localised field from a row: hr_field($row,'title',$lang) with en fallback. */
function hr_field(array $row, string $base, string $lang): string
{
    $v = trim((string) ($row[$base . '_' . $lang] ?? ''));
    if ($v === '') { $v = trim((string) ($row[$base . '_en'] ?? '')); }
    if ($v === '') { $v = trim((string) ($row[$base . '_ku'] ?? '')); }
    return $v;
}
/* Employee display name in the current language when translated. */
function hr_employee_name(array $employee, string $lang): string
{
    $local = trim((string) ($employee['name_' . $lang] ?? ''));
    return $local !== '' ? $local : (string) ($employee['full_name'] ?? '');
}
/* ==========================================================================
 * DB layer — prepared statements, graceful when tables are missing. * Requires includes/functions.php (db(), table_exists()) to be loaded.
 * ======================================================================== */
/* True when the core HR tables exist. */
function hr_ready(): bool
{
    return function_exists('table_exists')
        && table_exists('mv_hr_employees')
        && table_exists('mv_hr_departments');
}
function hr_missing_tables(): array
{
    if (!function_exists('table_exists')) { return HR_TABLES; }
    return array_values(array_filter( HR_TABLES, fn ($t) => !table_exists($t) ));
}
/* Run a prepared SELECT and return all rows; [] on missing table / error. */
function hr_query(string $table, string $sql, array $params = []): array
{
    if (!function_exists('table_exists') || !table_exists($table)) { return []; }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable) {
        return [];
    }
}
/* Single-row variant of hr_query(). */
function hr_query_one(string $table, string $sql, array $params = []): ?array
{
    $rows = hr_query($table, $sql, $params);
    return $rows[0] ?? null;
}
/* Scalar variant of hr_query(). */
function hr_scalar(string $table, string $sql, array $params = []): mixed
{
    if (!function_exists('table_exists') || !table_exists($table)) { return null; }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    } catch (Throwable) {
        return null;
    }
}
/* All departments with live headcount. */
function hr_departments(bool $activeOnly = false): array
{
    $where = $activeOnly ? 'WHERE d.is_active = 1' : '';
    return hr_query('mv_hr_departments', "
        SELECT d.*, COUNT(e.id) AS headcount, m.full_name AS manager_name
        FROM mv_hr_departments d
        LEFT JOIN mv_hr_employees e
               ON e.department_id = d.id AND e.status <> 'left'
        LEFT JOIN mv_hr_employees m ON m.id = d.manager_id
        $where
        GROUP BY d.id
        ORDER BY d.sort_order, d.id");
}
/* All positions with department + filled headcount. */
function hr_positions(bool $activeOnly = false): array
{
    $where = $activeOnly ? 'WHERE p.is_active = 1' : '';
    return hr_query('mv_hr_positions', "
        SELECT p.*, d.name_en AS dept_name_en, d.name_ku AS dept_name_ku, d.name_ar AS dept_name_ar, COUNT(e.id) AS filled
        FROM mv_hr_positions p
        LEFT JOIN mv_hr_departments d ON d.id = p.department_id
        LEFT JOIN mv_hr_employees e
               ON e.position_id = p.id AND e.status <> 'left'
        $where
        GROUP BY p.id
        ORDER BY p.id");
}
/* Employees joined with department / position / manager names. */
function hr_employees(array $filters = []): array
{
    $where = ['1=1'];
    $params = [];
    if (!empty($filters['dept'])) {
        $where[] = 'e.department_id = ?';
        $params[] = (int) $filters['dept'];
    }
    if (!empty($filters['status'])) {
        $where[] = 'e.status = ?';
        $params[] = (string) $filters['status'];
    }
    if (!empty($filters['public'])) { $where[] = 'e.is_public = 1 AND e.status <> \'left\''; }
    if (!empty($filters['search'])) {
        $where[] = '(e.full_name LIKE ? OR e.skills LIKE ? OR e.code LIKE ?)';
        $like = '%' . $filters['search'] . '%';
        array_push($params, $like, $like, $like);
    }
    return hr_query('mv_hr_employees', '
        SELECT e.*, d.name_ku AS dept_ku, d.name_ar AS dept_ar, d.name_en AS dept_en, d.color AS dept_color, p.title_ku AS pos_ku, p.title_ar AS pos_ar, p.title_en AS pos_en,
               m.full_name AS manager_name
        FROM mv_hr_employees e
        LEFT JOIN mv_hr_departments d ON d.id = e.department_id
        LEFT JOIN mv_hr_positions p ON p.id = e.position_id
        LEFT JOIN mv_hr_employees m ON m.id = e.manager_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY e.sort_order, e.full_name', $params);
}
/* One employee (joined) or null. */
function hr_employee(int $id): ?array
{
    $rows = hr_employees();
    foreach ($rows as $r) {
        if ((int) $r['id'] === $id) { return $r; }
    }
    return null;
}
/* Announcements currently live for an audience ('public' also sees pinned). */
function hr_announcements(string $audience = 'public', int $limit = 20): array
{
    return hr_query('mv_hr_announcements', '
        SELECT a.*, d.name_en AS dept_name_en
        FROM mv_hr_announcements a
        LEFT JOIN mv_hr_departments d ON d.id = a.department_id
        WHERE a.is_active = 1 AND a.audience = ?
          AND (a.publish_at IS NULL OR a.publish_at <= NOW())
          AND (a.expires_at IS NULL OR a.expires_at >= NOW())
        ORDER BY a.is_pinned DESC, a.created_at DESC
        LIMIT ' . max(1, min(100, $limit)), [$audience]);
}
/* Open, public recruitment openings (deadline not passed). */
function hr_open_openings(): array
{
    return hr_query('mv_hr_openings', "
        SELECT o.*, d.name_ku AS dept_ku, d.name_ar AS dept_ar, d.name_en AS dept_en, (SELECT COUNT(*) FROM mv_hr_candidates c
                 WHERE c.opening_id = o.id) AS applicants
        FROM mv_hr_openings o
        LEFT JOIN mv_hr_departments d ON d.id = o.department_id
        WHERE o.status = 'open' AND o.is_public = 1
          AND (o.deadline IS NULL OR o.deadline >= CURDATE())
        ORDER BY o.created_at DESC");
}
/* Dashboard counters; every value degrades to 0 without the schema. */
function hr_dashboard_stats(): array
{
    $today = date('Y-m-d');
    return [ 'employees'    => (int) hr_scalar('mv_hr_employees', "SELECT COUNT(*) FROM mv_hr_employees WHERE status <> 'left'"),
        'departments'  => (int) hr_scalar('mv_hr_departments', 'SELECT COUNT(*) FROM mv_hr_departments WHERE is_active = 1'), 'present_today' => (int) hr_scalar('mv_hr_attendance',
            "SELECT COUNT(*) FROM mv_hr_attendance
             WHERE work_date = ? AND status IN ('present','late','remote','half_day')", [$today]), 'on_leave_today' => (int) hr_scalar('mv_hr_leave_requests',
            "SELECT COUNT(*) FROM mv_hr_leave_requests
             WHERE status = 'approved' AND start_date <= ? AND end_date >= ?", [$today, $today]), 'pending_leaves' => (int) hr_scalar('mv_hr_leave_requests',
            "SELECT COUNT(*) FROM mv_hr_leave_requests WHERE status = 'pending'"), 'new_candidates' => (int) hr_scalar('mv_hr_candidates',
            "SELECT COUNT(*) FROM mv_hr_candidates WHERE stage = 'new'"), 'upcoming_interviews' => (int) hr_scalar('mv_hr_interviews', "SELECT COUNT(*) FROM mv_hr_interviews
             WHERE status = 'scheduled' AND scheduled_at >= NOW()"), 'open_positions' => (int) hr_scalar('mv_hr_openings', "SELECT COUNT(*) FROM mv_hr_openings WHERE status = 'open'"),
        'avg_rating'   => round((float) hr_scalar('mv_hr_reviews', 'SELECT AVG(overall) FROM mv_hr_reviews WHERE overall > 0'), 2), 'goals_done'   => (int) hr_scalar('mv_hr_goals',
            "SELECT COUNT(*) FROM mv_hr_goals WHERE status = 'done'"), 'goals_total'  => (int) hr_scalar('mv_hr_goals', 'SELECT COUNT(*) FROM mv_hr_goals'),
        'last_payroll_net' => (float) hr_scalar('mv_hr_payroll_runs', "SELECT total_net FROM mv_hr_payroll_runs
             WHERE status <> 'cancelled'
             ORDER BY period_year DESC, period_month DESC LIMIT 1"), ];
}
/* Attendance rows for one employee in one month (Y-m). */
function hr_attendance_month(int $employeeId, string $yearMonth): array
{
    return hr_query('mv_hr_attendance', '
        SELECT * FROM mv_hr_attendance
        WHERE employee_id = ? AND DATE_FORMAT(work_date, \'%Y-%m\') = ?
        ORDER BY work_date', [$employeeId, $yearMonth]);
}
/* Attendance rows for everyone in one month, with employee names. */
function hr_attendance_report(string $yearMonth): array
{
    return hr_query('mv_hr_attendance', '
        SELECT a.*, e.full_name, e.code AS emp_code, e.work_hours_day
        FROM mv_hr_attendance a
        JOIN mv_hr_employees e ON e.id = a.employee_id
        WHERE DATE_FORMAT(a.work_date, \'%Y-%m\') = ?
        ORDER BY e.full_name, a.work_date', [$yearMonth]);
}
/* Present counts per day for the last N days (dashboard chart). */
function hr_attendance_last_days(int $days = 14): array
{
    $rows = hr_query('mv_hr_attendance', "
        SELECT work_date, SUM(status IN ('present','late','remote','half_day')) AS present, SUM(status = 'absent') AS absent, SUM(status = 'leave') AS on_leave
        FROM mv_hr_attendance
        WHERE work_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
        GROUP BY work_date ORDER BY work_date", [max(1, $days - 1)]);
    $byDate = [];
    foreach ($rows as $r) {
        $byDate[$r['work_date']] = $r;
    }
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $r = $byDate[$date] ?? null;
        $out[] = [ 'date'     => $date, 'present'  => (int) ($r['present'] ?? 0), 'absent'   => (int) ($r['absent'] ?? 0), 'on_leave' => (int) ($r['on_leave'] ?? 0), ];
    }
    return $out;
}
/* Leave types (active first). */
function hr_leave_types(bool $activeOnly = false): array
{
    $where = $activeOnly ? 'WHERE is_active = 1' : '';
    return hr_query('mv_hr_leave_types', "SELECT * FROM mv_hr_leave_types $where ORDER BY id");
}
/* Balance rows for an employee/year joined with type names, plus the */
function hr_leave_balances(int $employeeId, int $year): array
{
    $rows = hr_query('mv_hr_leave_balances', '
        SELECT b.*, lt.code AS type_code, lt.name_ku, lt.name_ar, lt.name_en, lt.color, lt.is_paid
        FROM mv_hr_leave_balances b
        JOIN mv_hr_leave_types lt ON lt.id = b.leave_type_id
        WHERE b.employee_id = ? AND b.year = ?
        ORDER BY lt.id', [$employeeId, $year]);
    foreach ($rows as &$r) {
        $pending = (float) hr_scalar('mv_hr_leave_requests', '
            SELECT COALESCE(SUM(days),0) FROM mv_hr_leave_requests
            WHERE employee_id = ? AND leave_type_id = ? AND status = \'pending\'
              AND YEAR(start_date) = ?', [$employeeId, (int) $r['leave_type_id'], $year]);
        $r['balance'] = hr_leave_balance( (float) $r['entitled_days'], (float) $r['carried_days'], (float) $r['used_days'], $pending, (float) $r['adjustment_days'] );
    }
    unset($r);
    return $rows;
}
/* Ensure balance rows exist for an employee/year from type defaults. */
function hr_ensure_balances(int $employeeId, int $year): void
{
    if (!hr_ready() || !table_exists('mv_hr_leave_balances')) { return; }
    try {
        db()->prepare('
            INSERT IGNORE INTO mv_hr_leave_balances
                (employee_id, leave_type_id, year, entitled_days)
            SELECT ?, id, ?, default_days FROM mv_hr_leave_types
            WHERE is_active = 1') ->execute([$employeeId, $year]);
    } catch (Throwable) {
        // Non-fatal: balances can be created manually in admin.
    }
}
/* Active salary components for an employee, split by kind, name localised. */
function hr_pay_components(int $employeeId, string $lang = 'en'): array
{
    $rows = hr_query('mv_hr_pay_components', '
        SELECT * FROM mv_hr_pay_components
        WHERE employee_id = ? AND is_active = 1
          AND (starts_on IS NULL OR starts_on <= CURDATE())
          AND (ends_on IS NULL OR ends_on >= CURDATE())
        ORDER BY kind, id', [$employeeId]);
    $out = ['allowance' => [], 'deduction' => []];
    foreach ($rows as $r) {
        $r['name'] = hr_field($r, 'name', $lang);
        $out[$r['kind'] === 'deduction' ? 'deduction' : 'allowance'][] = $r;
    }
    return $out;
}
/* Compute (but do not store) one employee's payslip for a month from live */
function hr_preview_payslip( array $employee, int $year, int $month, float $taxPercent = 0.0, float $overtimeRate = 1.5, float $bonus = 0.0, string $lang = 'en' ): array {
    $yearMonth = sprintf('%04d-%02d', $year, $month);
    $rows = hr_attendance_month((int) $employee['id'], $yearMonth);
    $standard = (float) ($employee['work_hours_day'] ?? HR_STANDARD_DAY_HOURS);
    $summary = hr_attendance_summary($rows, $standard > 0 ? $standard : 8.0);
    $components = hr_pay_components((int) $employee['id'], $lang);
    $workingDays = hr_working_days_in_month($year, $month);
    $calc = hr_payroll_calc( (float) ($employee['base_salary'] ?? 0), $components['allowance'], $components['deduction'], $summary['overtime'], $overtimeRate, $bonus, (float) $summary['absent'],
        $workingDays, $standard > 0 ? $standard : 8.0, $taxPercent );
    $calc['present_days'] = $summary['present'];
    $calc['attendance'] = $summary;
    return $calc;
}
/* Org-chart data: nested tree of active employees with display fields. */
function hr_org_data(string $lang = 'en'): array
{
    $employees = hr_employees(['status' => '']);
    $employees = array_values(array_filter( $employees, fn ($e) => ($e['status'] ?? '') !== 'left' ));
    $nodes = [];
    foreach ($employees as $e) {
        $nodes[] = [ 'id'         => (int) $e['id'], 'manager_id' => $e['manager_id'] !== null ? (int) $e['manager_id'] : 0, 'name'       => hr_employee_name($e, $lang),
            'initials'   => hr_initials((string) $e['full_name']), 'position'   => hr_field( ['title_ku' => $e['pos_ku'] ?? '', 'title_ar' => $e['pos_ar'] ?? '',
                 'title_en' => $e['pos_en'] ?? ''], 'title', $lang ), 'department' => hr_field( ['name_ku' => $e['dept_ku'] ?? '', 'name_ar' => $e['dept_ar'] ?? '',
                 'name_en' => $e['dept_en'] ?? ''], 'name', $lang ), 'color'      => (string) ($e['dept_color'] ?? '#e8102e'), 'status'     => (string) $e['status'], ];
    }
    return hr_org_tree($nodes);
}
/* Candidate counts per pipeline stage (recruitment chart). */
function hr_pipeline_counts(): array
{
    $rows = hr_query('mv_hr_candidates', 'SELECT stage, COUNT(*) AS n FROM mv_hr_candidates GROUP BY stage');
    $counts = array_fill_keys(array_keys(hr_candidate_stages()), 0);
    foreach ($rows as $r) {
        if (isset($counts[$r['stage']])) { $counts[$r['stage']] = (int) $r['n']; }
    }
    return $counts;
}
