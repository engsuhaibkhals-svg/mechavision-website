<?php
/* Mechavision HR module — admin (modules/hr/admin.php) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$lang = current_lang();
$allLang = require __DIR__ . '/lang.php';
$t = $allLang[$lang] ?? $allLang['en'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = hr_ready();
$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$tabs = [ 'dashboard', 'employees', 'departments', 'positions', 'attendance', 'leave', 'payroll', 'recruitment', 'performance', 'announcements', 'org', ];
$tab = hr_pick($_GET['tab'] ?? 'dashboard', $tabs, 'dashboard');
/* ------------------------------------------------------------- helpers */
function hr_go(string $tab, string $type, string $msg, array $extra = []): never
{
    global $lang;
    flash($type, $msg);
    $qs = array_merge(['tab' => $tab, 'lang' => $lang], $extra);
    header('Location: admin.php?' . http_build_query($qs));
    exit;
}
function hr_in(string $key, int $max = 500): string
{
    return hr_clean_text($_POST[$key] ?? '', $max);
}
function hr_in_int(string $key): int
{
    return (int) ($_POST[$key] ?? 0);
}
function hr_in_float(string $key): float
{
    return (float) ($_POST[$key] ?? 0);
}
function hr_in_date(string $key): ?string
{
    $v = trim((string) ($_POST[$key] ?? ''));
    return hr_valid_date($v) ? $v : null;
}
function hr_in_id_or_null(string $key): ?int
{
    $v = (int) ($_POST[$key] ?? 0);
    return $v > 0 ? $v : null;
}
function hr_badge(string $status): string
{
    $map = [ 'active' => 'green', 'approved' => 'green', 'paid' => 'green', 'hired' => 'green', 'done' => 'green', 'present' => 'green', 'open' => 'green', 'remote' => 'green',
        'pending' => 'amber', 'probation' => 'amber', 'late' => 'amber', 'half_day' => 'amber', 'draft' => 'amber', 'new' => 'amber',
        'scheduled' => 'amber', 'in_progress' => 'amber', 'paused' => 'amber', 'rejected' => 'red', 'absent' => 'red', 'suspended' => 'red',
        'cancelled' => 'red', 'missed' => 'red', 'urgent' => 'red', 'no_show' => 'red', ];
    $class = $map[$status] ?? '';
    return '<span class="hr-badge ' . $class . '">' . e(ucwords(str_replace('_', ' ', $status))) . '</span>';
}
/* <option> list from rows; $labelFn receives the row. */
function hr_options(array $rows, callable $labelFn, mixed $selected = null): string
{
    $html = '';
    foreach ($rows as $r) {
        $sel = ((string) $r['id'] === (string) $selected) ? ' selected' : '';
        $html .= '<option value="' . (int) $r['id'] . '"' . $sel . '>' . e($labelFn($r)) . '</option>';
    }
    return $html;
}
function hr_enum_options(array $values, ?string $selected = null): string
{
    $html = '';
    foreach ($values as $value => $label) {
        $sel = ($value === $selected) ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}
/* Trilingual title inputs (ku/ar/en) for a form, prefilled from $row. */
function hr_title_inputs(array $t, string $base, array $row, string $labelKey): void
{
    foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $name) {
        echo '<div class="field"><label>' . e($t[$labelKey]) . ' (' . e($name) . ')</label>' . '<input name="' . e($base . '_' . $code) . '" maxlength="240" value="'
            . e($row[$base . '_' . $code] ?? '') . '"></div>';
    }
}
function hr_textarea_inputs(array $t, string $base, array $row, string $labelKey, int $rows = 3): void
{
    foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $name) {
        echo '<div class="field wide"><label>' . e($t[$labelKey]) . ' (' . e($name) . ')</label>' . '<textarea name="' . e($base . '_' . $code) . '" rows="' . $rows . '">'
            . e($row[$base . '_' . $code] ?? '') . '</textarea></div>';
    }
}
/* ==========================================================================
 * POST dispatch
 * ======================================================================== */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    if (!$ready) { hr_go($tab, 'err', $t['install_needed']); }
    $action = (string) ($_POST['action'] ?? '');
    $id = hr_in_int('id');
    try {
        switch ($action) {
        /* -------------------------------------------------- departments */
        case 'dept_save':
            $code = strtoupper(hr_in('code', 30));
            if ($code === '' || hr_in('name_en', 140) === '') { hr_go('departments', 'err', $t['apply_err']); }
            $data = [ $code, hr_in('name_ku', 140), hr_in('name_ar', 140), hr_in('name_en', 140), hr_in('desc_ku', 2000), hr_in('desc_ar', 2000), hr_in('desc_en', 2000),
                hr_in_id_or_null('manager_id'), hr_in('location', 140), preg_match('/^#[0-9a-fA-F]{6}$/', hr_in('color', 7)) ? hr_in('color', 7) : '#e8102e',
                hr_in_int('sort_order'), isset($_POST['is_active']) ? 1 : 0, ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_departments SET code=?, name_ku=?, name_ar=?, name_en=?, desc_ku=?, desc_ar=?, desc_en=?, manager_id=?, location=?,
                    color=?, sort_order=?, is_active=? WHERE id=?') ->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_departments (code, name_ku, name_ar, name_en, desc_ku, desc_ar, desc_en, manager_id, location, color, sort_order, is_active)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute($data);
            }
            hr_go('departments', 'ok', $t['saved_ok']);
        case 'dept_delete':
            db()->prepare('DELETE FROM mv_hr_departments WHERE id = ?')->execute([$id]);
            hr_go('departments', 'ok', $t['deleted_ok']);
        /* ---------------------------------------------------- positions */
        case 'position_save':
            $code = strtoupper(hr_in('code', 30));
            if ($code === '' || hr_in('title_en', 160) === '') { hr_go('positions', 'err', $t['apply_err']); }
            $data = [ $code, hr_in_id_or_null('department_id'), hr_in('title_ku', 160), hr_in('title_ar', 160), hr_in('title_en', 160),
                hr_pick(hr_in('level', 40), ['intern', 'junior', 'mid', 'senior', 'lead', 'executive'], 'mid'), max(0.0, hr_in_float('min_salary')), max(0.0, hr_in_float('max_salary')),
                max(1, hr_in_int('headcount')), isset($_POST['is_active']) ? 1 : 0, ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_positions SET code=?, department_id=?, title_ku=?, title_ar=?, title_en=?, level=?, min_salary=?, max_salary=?, headcount=?,
                    is_active=? WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_positions (code, department_id, title_ku, title_ar, title_en, level, min_salary, max_salary, headcount, is_active)
                    VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($data);
            }
            hr_go('positions', 'ok', $t['saved_ok']);
        case 'position_delete':
            db()->prepare('DELETE FROM mv_hr_positions WHERE id = ?')->execute([$id]);
            hr_go('positions', 'ok', $t['deleted_ok']);
        /* ---------------------------------------------------- employees */
        case 'employee_save':
            $name = hr_in('full_name', 160);
            $email = hr_in('email', 180);
            if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) { hr_go('employees', 'err', $t['apply_err']); }
            $code = strtoupper(hr_in('code', 30));
            if ($code === '') {
                $codes = array_column( hr_query('mv_hr_employees', 'SELECT code FROM mv_hr_employees'), 'code');
                $code = hr_next_employee_code($codes);
            }
            $managerId = hr_in_id_or_null('manager_id');
            if ($id > 0 && $managerId !== null) {
                // Never allow self-management or a manager cycle.
                $all = hr_query('mv_hr_employees', 'SELECT id, manager_id FROM mv_hr_employees');
                if ($managerId === $id
                    || in_array($managerId, hr_descendant_ids($all, $id), true)) {
                    $managerId = null;
                }
            }
            $data = [ $code, $name, hr_in('name_ku', 160), hr_in('name_ar', 160), $email, hr_in('phone', 40), hr_in_id_or_null('department_id'), hr_in_id_or_null('position_id'), $managerId,
                hr_pick(hr_in('employment_type', 20), array_keys(hr_employment_types()), 'full_time'), hr_pick(hr_in('status', 20), array_keys(hr_employee_statuses()), 'active'),
                hr_in_date('hire_date'), hr_in_date('end_date'), hr_in_date('birth_date'), hr_pick(hr_in('gender', 10), ['male', 'female', 'other', ''], ''),
                hr_in('city', 100), hr_in('address', 255), hr_in('emergency_name', 140), hr_in('emergency_phone', 40), max(0.0, hr_in_float('base_salary')),
                hr_pick(hr_in('currency', 8), ['IQD', 'USD', 'EUR'], 'IQD'), max(1.0, min(16.0, hr_in_float('work_hours_day') ?: 8.0)), max(1, min(7, hr_in_int('work_days_week') ?: 5)),
                max(0.0, hr_in_float('annual_leave_days')), hr_in('bio_ku', 3000), hr_in('bio_ar', 3000), hr_in('bio_en', 3000), hr_in('skills', 500), hr_in('photo', 255),
                isset($_POST['is_public']) ? 1 : 0, hr_in_int('sort_order'), ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_employees SET code=?, full_name=?, name_ku=?, name_ar=?, email=?, phone=?, department_id=?, position_id=?, manager_id=?,
                    employment_type=?, status=?, hire_date=?, end_date=?, birth_date=?, gender=?, city=?, address=?, emergency_name=?, emergency_phone=?,
                    base_salary=?, currency=?, work_hours_day=?, work_days_week=?, annual_leave_days=?, bio_ku=?, bio_ar=?, bio_en=?, skills=?, photo=?,
                    is_public=?, sort_order=? WHERE id=?')->execute([...$data, $id]);
                $employeeId = $id;
            } else {
                db()->prepare('INSERT INTO mv_hr_employees (code, full_name, name_ku, name_ar, email, phone, department_id, position_id, manager_id, employment_type,
                    status, hire_date, end_date, birth_date, gender, city, address, emergency_name, emergency_phone, base_salary, currency, work_hours_day,
                    work_days_week, annual_leave_days, bio_ku, bio_ar, bio_en, skills, photo, is_public, sort_order)
                    VALUES (' . implode(',', array_fill(0, 31, '?')) . ')')->execute($data);
                $employeeId = (int) db()->lastInsertId();
            }
            hr_ensure_balances($employeeId, (int) date('Y'));
            hr_go('employees', 'ok', $t['saved_ok']);
        case 'employee_delete':
            db()->prepare('DELETE FROM mv_hr_employees WHERE id = ?')->execute([$id]);
            hr_go('employees', 'ok', $t['deleted_ok']);
        /* --------------------------------------------------- attendance */
        case 'check_in':
        case 'check_out':
            $employeeId = hr_in_int('employee_id');
            if ($employeeId <= 0) { hr_go('attendance', 'err', $t['apply_err']); }
            $today = date('Y-m-d');
            $now = date('Y-m-d H:i:s');
            $row = hr_query_one('mv_hr_attendance', 'SELECT * FROM mv_hr_attendance WHERE employee_id = ? AND work_date = ?', [$employeeId, $today]);
            if ($action === 'check_in') {
                if ($row && !empty($row['check_in'])) { hr_go('attendance', 'err', $t['already_checked_in']); }
                $status = hr_status_for_checkin($now);
                if ($row) {
                    db()->prepare('UPDATE mv_hr_attendance SET check_in = ?, status = ?
                        WHERE id = ?')->execute([$now, $status, (int) $row['id']]);
                } else {
                    db()->prepare('INSERT INTO mv_hr_attendance
                        (employee_id, work_date, check_in, status, source)
                        VALUES (?, ?, ?, ?, \'admin\')') ->execute([$employeeId, $today, $now, $status]);
                }
                hr_go('attendance', 'ok', $t['checked_in']);
            }
            if (!$row || empty($row['check_in'])) { hr_go('attendance', 'err', $t['not_checked_in']); }
            db()->prepare('UPDATE mv_hr_attendance SET check_out = ? WHERE id = ?') ->execute([$now, (int) $row['id']]);
            hr_go('attendance', 'ok', $t['checked_out']);
        case 'attendance_save':
            $employeeId = hr_in_int('employee_id');
            $workDate = hr_in_date('work_date');
            if ($employeeId <= 0 || !$workDate) { hr_go('attendance', 'err', $t['invalid_dates']); }
            $checkIn = trim((string) ($_POST['check_in'] ?? ''));
            $checkOut = trim((string) ($_POST['check_out'] ?? ''));
            $toDateTime = fn (string $v) => $v === '' ? null : str_replace('T', ' ', $v) . (strlen($v) === 16 ? ':00' : '');
            $data = [ $employeeId, $workDate, $toDateTime($checkIn), $toDateTime($checkOut), max(0, hr_in_int('break_minutes')),
                hr_pick(hr_in('status', 20), array_keys(hr_attendance_statuses()), 'present'), 'manual', hr_in('note', 255), ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_attendance SET employee_id=?, work_date=?, check_in=?, check_out=?, break_minutes=?, status=?, source=?, note=?
                    WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_attendance (employee_id, work_date, check_in, check_out, break_minutes, status, source, note)
                    VALUES (?,?,?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE check_in=VALUES(check_in), check_out=VALUES(check_out), break_minutes=VALUES(break_minutes),
                    status=VALUES(status), note=VALUES(note)')->execute($data);
            }
            hr_go('attendance', 'ok', $t['saved_ok'], ['month' => substr($workDate, 0, 7)]);
        case 'attendance_delete':
            db()->prepare('DELETE FROM mv_hr_attendance WHERE id = ?')->execute([$id]);
            hr_go('attendance', 'ok', $t['deleted_ok']);
        /* -------------------------------------------------------- leave */
        case 'leave_type_save':
            $code = strtolower(hr_in('code', 30));
            if ($code === '' || hr_in('name_en', 120) === '') { hr_go('leave', 'err', $t['apply_err']); }
            $data = [ $code, hr_in('name_ku', 120), hr_in('name_ar', 120), hr_in('name_en', 120), max(0.0, hr_in_float('default_days')), isset($_POST['is_paid']) ? 1 : 0,
                preg_match('/^#[0-9a-fA-F]{6}$/', hr_in('color', 7)) ? hr_in('color', 7) : '#c9ccd4', isset($_POST['is_active']) ? 1 : 0, ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_leave_types SET code=?, name_ku=?, name_ar=?, name_en=?, default_days=?, is_paid=?, color=?, is_active=? WHERE id=?') ->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_leave_types (code, name_ku, name_ar, name_en, default_days, is_paid, color, is_active) VALUES (?,?,?,?,?,?,?,?)') ->execute($data);
            }
            hr_go('leave', 'ok', $t['saved_ok']);
        case 'leave_type_delete':
            db()->prepare('DELETE FROM mv_hr_leave_types WHERE id = ?')->execute([$id]);
            hr_go('leave', 'ok', $t['deleted_ok']);
        case 'balance_save':
            $employeeId = hr_in_int('employee_id');
            $typeId = hr_in_int('leave_type_id');
            $year = max(2000, min(2100, hr_in_int('year') ?: (int) date('Y')));
            if ($employeeId <= 0 || $typeId <= 0) { hr_go('leave', 'err', $t['apply_err']); }
            db()->prepare('INSERT INTO mv_hr_leave_balances (employee_id, leave_type_id, year, entitled_days, carried_days, used_days, adjustment_days, note)
                VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE entitled_days=VALUES(entitled_days), carried_days=VALUES(carried_days), used_days=VALUES(used_days),
                adjustment_days=VALUES(adjustment_days), note=VALUES(note)') ->execute([ $employeeId, $typeId, $year, max(0.0, hr_in_float('entitled_days')),
                    max(0.0, hr_in_float('carried_days')), max(0.0, hr_in_float('used_days')), hr_in_float('adjustment_days'), hr_in('note', 255), ]);
            hr_go('leave', 'ok', $t['saved_ok'], ['employee' => $employeeId, 'year' => $year]);
        case 'leave_save':
            $employeeId = hr_in_int('employee_id');
            $typeId = hr_in_int('leave_type_id');
            $start = hr_in_date('start_date');
            $end = hr_in_date('end_date');
            if ($employeeId <= 0 || $typeId <= 0 || !$start || !$end || $end < $start) { hr_go('leave', 'err', $t['invalid_dates']); }
            $halfDay = isset($_POST['half_day']);
            $days = hr_leave_days($start, $end, $halfDay);
            if ($days <= 0) { hr_go('leave', 'err', $t['invalid_dates']); }
            $overlap = hr_scalar('mv_hr_leave_requests', '
                SELECT COUNT(*) FROM mv_hr_leave_requests
                WHERE employee_id = ? AND status IN (\'pending\', \'approved\')
                  AND start_date <= ? AND end_date >= ? AND id <> ?', [$employeeId, $end, $start, $id]);
            if ((int) $overlap > 0) { hr_go('leave', 'err', $t['overlap_leave']); }
            $data = [$employeeId, $typeId, $start, $end, $days, $halfDay ? 1 : 0, hr_in('reason', 500)];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_leave_requests SET employee_id=?, leave_type_id=?, start_date=?, end_date=?, days=?, half_day=?, reason=?
                    WHERE id=? AND status = \'pending\'')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_leave_requests (employee_id, leave_type_id, start_date, end_date, days, half_day, reason, status)
                    VALUES (?,?,?,?,?,?,?, \'pending\')')->execute($data);
                hr_ensure_balances($employeeId, (int) substr($start, 0, 4));
            }
            hr_go('leave', 'ok', $t['saved_ok']);
        case 'leave_decide':
            $request = hr_query_one('mv_hr_leave_requests', '
                SELECT r.*, lt.is_paid FROM mv_hr_leave_requests r
                JOIN mv_hr_leave_types lt ON lt.id = r.leave_type_id
                WHERE r.id = ?', [$id]);
            if (!$request) { hr_go('leave', 'err', $t['no_records']); }
            $decision = hr_pick(hr_in('decision', 20), ['approved', 'rejected', 'cancelled', 'pending'], 'pending');
            $oldStatus = (string) $request['status'];
            $days = (float) $request['days'];
            $year = (int) substr((string) $request['start_date'], 0, 4);
            hr_ensure_balances((int) $request['employee_id'], $year);
            if ($decision === 'approved' && $oldStatus !== 'approved'
                && !empty($request['is_paid']) && empty($_POST['force'])) {
                $balances = hr_leave_balances((int) $request['employee_id'], $year);
                foreach ($balances as $b) {
                    if ((int) $b['leave_type_id'] === (int) $request['leave_type_id']
                        && !hr_leave_can_approve($b['balance'], $days)) {
                        hr_go('leave', 'err', $t['insufficient_balance']);
                    }
                }
            }
            // Keep used_days in sync with approval transitions.
            $delta = 0.0;
            if ($decision === 'approved' && $oldStatus !== 'approved') {
                $delta = $days;
            } elseif ($decision !== 'approved' && $oldStatus === 'approved') {
                $delta = -$days;
            }
            if ($delta !== 0.0) {
                db()->prepare('UPDATE mv_hr_leave_balances
                    SET used_days = GREATEST(0, used_days + ?)
                    WHERE employee_id = ? AND leave_type_id = ? AND year = ?') ->execute([$delta, (int) $request['employee_id'], (int) $request['leave_type_id'], $year]);
            }
            db()->prepare('UPDATE mv_hr_leave_requests SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?')
                ->execute([$decision, $adminName, hr_in('decision_note', 500), $id]);
            hr_go('leave', 'ok', $t['saved_ok']);
        case 'leave_delete':
            db()->prepare('DELETE FROM mv_hr_leave_requests WHERE id = ?')->execute([$id]);
            hr_go('leave', 'ok', $t['deleted_ok']);
        /* ------------------------------------------------------ payroll */
        case 'component_save':
            $employeeId = hr_in_int('employee_id');
            if ($employeeId <= 0 || hr_in('name_en', 140) === '') { hr_go('payroll', 'err', $t['apply_err']); }
            $data = [ $employeeId, hr_pick(hr_in('kind', 20), ['allowance', 'deduction'], 'allowance'), hr_in('name_ku', 140), hr_in('name_ar', 140), hr_in('name_en', 140),
                max(0.0, hr_in_float('amount')), isset($_POST['is_percent']) ? 1 : 0, isset($_POST['is_active']) ? 1 : 0, hr_in_date('starts_on'), hr_in_date('ends_on'), ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_pay_components SET employee_id=?, kind=?, name_ku=?, name_ar=?, name_en=?, amount=?, is_percent=?, is_active=?,
                    starts_on=?, ends_on=? WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_pay_components (employee_id, kind, name_ku, name_ar, name_en, amount, is_percent, is_active, starts_on, ends_on)
                    VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($data);
            }
            hr_go('payroll', 'ok', $t['saved_ok'], ['employee' => $employeeId]);
        case 'component_delete':
            db()->prepare('DELETE FROM mv_hr_pay_components WHERE id = ?')->execute([$id]);
            hr_go('payroll', 'ok', $t['deleted_ok']);
        case 'payroll_run_create':
            $year = max(2000, min(2100, hr_in_int('period_year') ?: (int) date('Y')));
            $month = max(1, min(12, hr_in_int('period_month') ?: (int) date('n')));
            $title = hr_in('title', 160) ?: sprintf('%04d-%02d', $year, $month);
            $taxPercent = max(0.0, min(100.0, hr_in_float('tax_percent')));
            $overtimeRate = max(0.0, min(5.0, hr_in_float('overtime_rate') ?: 1.5));
            $exists = hr_scalar('mv_hr_payroll_runs', '
                SELECT COUNT(*) FROM mv_hr_payroll_runs
                WHERE period_year = ? AND period_month = ? AND title = ?', [$year, $month, $title]);
            if ((int) $exists > 0) { hr_go('payroll', 'err', $t['payroll_exists']); }
            $employees = array_filter(hr_employees(), fn ($e) => in_array($e['status'], ['active', 'probation', 'on_leave'], true));
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO mv_hr_payroll_runs (period_year, period_month, title, status, currency, tax_percent, overtime_rate, created_by, note)
                    VALUES (?,?,?, \'draft\', ?, ?, ?, ?, ?)') ->execute([$year, $month, $title, hr_pick(hr_in('currency', 8), ['IQD', 'USD', 'EUR'], 'IQD'),
                               $taxPercent, $overtimeRate, $adminName, hr_in('note', 500)]);
                $runId = (int) $pdo->lastInsertId();
                $totGross = 0.0; $totNet = 0.0; $totDed = 0.0; $count = 0;
                $insert = $pdo->prepare('INSERT INTO mv_hr_payroll_items (run_id, employee_id, base_salary, allowances_total, overtime_hours,
                    overtime_amount, bonus, absent_days, absent_deduction, deductions_total, tax_amount, gross, net, working_days, present_days, detail_json)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                foreach ($employees as $employee) {
                    $bonus = max(0.0, (float) ($_POST['bonus_' . $employee['id']] ?? 0));
                    $calc = hr_preview_payslip($employee, $year, $month, $taxPercent, $overtimeRate, $bonus, $lang);
                    $insert->execute([ $runId, (int) $employee['id'], $calc['base_salary'], $calc['allowances_total'], $calc['overtime_hours'],
                        $calc['overtime_amount'], $calc['bonus'], $calc['absent_days'], $calc['absent_deduction'], $calc['deductions_total'], $calc['tax_amount'], $calc['gross'], $calc['net'],
                        $calc['working_days'], $calc['present_days'], json_encode($calc['detail'], JSON_UNESCAPED_UNICODE), ]);
                    $totGross += $calc['gross'];
                    $totNet += $calc['net'];
                    $totDed += $calc['deductions_total'] + $calc['absent_deduction']
                             + $calc['tax_amount'];
                    $count++;
                }
                $pdo->prepare('UPDATE mv_hr_payroll_runs SET total_gross = ?, total_net = ?, total_deductions = ?, employees_count = ?
                    WHERE id = ?') ->execute([$totGross, $totNet, $totDed, $count, $runId]);
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            hr_go('payroll', 'ok', $t['payroll_done'], ['run' => $runId]);
        case 'payroll_run_status':
            $status = hr_pick(hr_in('status', 20), ['draft', 'approved', 'paid', 'cancelled'], 'draft');
            db()->prepare('UPDATE mv_hr_payroll_runs SET status = ?, paid_at = IF(? = \'paid\', NOW(), paid_at) WHERE id = ?') ->execute([$status, $status, $id]);
            if ($status === 'paid') {
                db()->prepare('UPDATE mv_hr_payroll_items SET status = \'paid\', paid_at = NOW() WHERE run_id = ? AND status = \'pending\'') ->execute([$id]);
            }
            hr_go('payroll', 'ok', $t['saved_ok'], ['run' => $id]);
        case 'payroll_run_delete':
            db()->prepare('DELETE FROM mv_hr_payroll_runs WHERE id = ?')->execute([$id]);
            hr_go('payroll', 'ok', $t['deleted_ok']);
        case 'payslip_status':
            $status = hr_pick(hr_in('status', 20), ['pending', 'paid', 'held'], 'pending');
            db()->prepare('UPDATE mv_hr_payroll_items SET status = ?, paid_at = IF(? = \'paid\', NOW(), paid_at) WHERE id = ?') ->execute([$status, $status, $id]);
            hr_go('payroll', 'ok', $t['saved_ok'], ['run' => hr_in_int('run_id')]);
        /* -------------------------------------------------- recruitment */
        case 'opening_save':
            $code = strtoupper(hr_in('code', 30));
            if ($code === '' || hr_in('title_en', 190) === '') { hr_go('recruitment', 'err', $t['apply_err']); }
            $data = [ $code, hr_in_id_or_null('department_id'), hr_in_id_or_null('position_id'), hr_in('title_ku', 190), hr_in('title_ar', 190), hr_in('title_en', 190),
                hr_in('desc_ku', 4000), hr_in('desc_ar', 4000), hr_in('desc_en', 4000), hr_in('requirements_ku', 4000), hr_in('requirements_ar', 4000), hr_in('requirements_en', 4000),
                hr_in('location', 140) ?: 'Erbil', hr_pick(hr_in('job_type', 20), ['full_time', 'part_time', 'contract', 'intern', 'remote'], 'full_time'), max(1, hr_in_int('openings_count')),
                max(0.0, hr_in_float('salary_min')), max(0.0, hr_in_float('salary_max')), hr_pick(hr_in('currency', 8), ['IQD', 'USD', 'EUR'], 'IQD'), hr_in_date('deadline'),
                hr_pick(hr_in('status', 20), ['draft', 'open', 'paused', 'closed', 'filled'], 'draft'), isset($_POST['is_public']) ? 1 : 0, ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_openings SET code=?, department_id=?, position_id=?, title_ku=?, title_ar=?, title_en=?, desc_ku=?,
                    desc_ar=?, desc_en=?, requirements_ku=?, requirements_ar=?, requirements_en=?, location=?, job_type=?, openings_count=?,
                    salary_min=?, salary_max=?, currency=?, deadline=?, status=?, is_public=? WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_openings (code, department_id, position_id, title_ku, title_ar, title_en, desc_ku, desc_ar, desc_en,
                    requirements_ku, requirements_ar, requirements_en, location, job_type, openings_count, salary_min, salary_max, currency, deadline, status,
                    is_public) VALUES (' . implode(',', array_fill(0, 21, '?')) . ')') ->execute($data);
            }
            hr_go('recruitment', 'ok', $t['saved_ok']);
        case 'opening_delete':
            db()->prepare('DELETE FROM mv_hr_openings WHERE id = ?')->execute([$id]);
            hr_go('recruitment', 'ok', $t['deleted_ok']);
        case 'candidate_save':
            $name = hr_in('full_name', 160);
            $email = hr_in('email', 180);
            if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) { hr_go('recruitment', 'err', $t['apply_err']); }
            $data = [ hr_in_id_or_null('opening_id'), $name, $email, hr_in('phone', 40), hr_in('city', 100), hr_in('current_role', 160), max(0.0, min(60.0, hr_in_float('years_experience'))),
                max(0.0, hr_in_float('expected_salary')), hr_in('skills', 600), hr_in('cover_letter', 4000), hr_in('cv_url', 500), hr_in('portfolio_url', 500), hr_pick(hr_in('source', 20),
                    ['website', 'referral', 'walk_in', 'agency', 'other'], 'other'), hr_pick(hr_in('stage', 20), array_keys(hr_candidate_stages()), 'new'),
                (int) hr_clamp_rating(hr_in_float('rating')), hr_in('notes', 4000), ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_candidates SET opening_id=?, full_name=?, email=?, phone=?, city=?, current_job=?, years_experience=?,
                    expected_salary=?, skills=?, cover_letter=?, cv_url=?, portfolio_url=?, source=?, stage=?, rating=?, notes=? WHERE id=?') ->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_candidates (opening_id, full_name, email, phone, city, current_job, years_experience, expected_salary, skills,
                    cover_letter, cv_url, portfolio_url, source, stage, rating, notes)
                    VALUES (' . implode(',', array_fill(0, 16, '?')) . ')')->execute($data);
            }
            hr_go('recruitment', 'ok', $t['saved_ok']);
        case 'candidate_stage':
            $stage = hr_pick(hr_in('stage', 20), array_keys(hr_candidate_stages()), 'new');
            db()->prepare('UPDATE mv_hr_candidates SET stage = ? WHERE id = ?') ->execute([$stage, $id]);
            hr_go('recruitment', 'ok', $t['saved_ok']);
        case 'candidate_delete':
            db()->prepare('DELETE FROM mv_hr_candidates WHERE id = ?')->execute([$id]);
            hr_go('recruitment', 'ok', $t['deleted_ok']);
        case 'candidate_hire':
            $candidate = hr_query_one('mv_hr_candidates', '
                SELECT c.*, o.department_id, o.position_id, o.currency
                FROM mv_hr_candidates c
                LEFT JOIN mv_hr_openings o ON o.id = c.opening_id
                WHERE c.id = ?', [$id]);
            if (!$candidate) { hr_go('recruitment', 'err', $t['no_records']); }
            $codes = array_column( hr_query('mv_hr_employees', 'SELECT code FROM mv_hr_employees'), 'code');
            db()->prepare('INSERT INTO mv_hr_employees (code, full_name, email, phone, department_id, position_id, employment_type, status, hire_date, city,
                base_salary, currency, skills, is_public)
                VALUES (?,?,?,?,?,?, \'full_time\', \'probation\', CURDATE(), ?, ?, ?, ?, 0)') ->execute([ hr_next_employee_code($codes),
                    $candidate['full_name'], $candidate['email'], $candidate['phone'], $candidate['department_id'], $candidate['position_id'], $candidate['city'],
                    (float) $candidate['expected_salary'], $candidate['currency'] ?: 'IQD', $candidate['skills'], ]);
            $newEmployeeId = (int) db()->lastInsertId();
            hr_ensure_balances($newEmployeeId, (int) date('Y'));
            db()->prepare('UPDATE mv_hr_candidates SET stage = \'hired\' WHERE id = ?') ->execute([$id]);
            hr_go('recruitment', 'ok', $t['hired_ok']);
        case 'interview_save':
            $candidateId = hr_in_int('candidate_id');
            $when = trim((string) ($_POST['scheduled_at'] ?? ''));
            if ($candidateId <= 0 || $when === '' || strtotime($when) === false) { hr_go('recruitment', 'err', $t['invalid_dates']); }
            $score = ($_POST['score'] ?? '') === '' ? null : max(0.0, min(10.0, hr_in_float('score')));
            $data = [ $candidateId, hr_in_id_or_null('interviewer_id'), str_replace('T', ' ', $when) . (strlen($when) === 16 ? ':00' : ''), max(5, hr_in_int('duration_min') ?: 45),
                hr_pick(hr_in('mode', 20), ['onsite', 'phone', 'video'], 'onsite'), hr_in('location', 200), hr_pick(hr_in('kind', 20), ['screening', 'technical', 'hr', 'final', 'other'], 'hr'),
                hr_pick(hr_in('status', 20), ['scheduled', 'done', 'no_show', 'cancelled', 'rescheduled'], 'scheduled'), $score, hr_in('feedback', 4000), ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_interviews SET candidate_id=?, interviewer_id=?, scheduled_at=?, duration_min=?, mode=?, location=?, kind=?, status=?,
                    score=?, feedback=? WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_interviews (candidate_id, interviewer_id, scheduled_at, duration_min, mode, location, kind, status, score,
                    feedback) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($data);
            }
            hr_go('recruitment', 'ok', $t['saved_ok']);
        case 'interview_delete':
            db()->prepare('DELETE FROM mv_hr_interviews WHERE id = ?')->execute([$id]);
            hr_go('recruitment', 'ok', $t['deleted_ok']);
        /* -------------------------------------------------- performance */
        case 'review_save':
            $employeeId = hr_in_int('employee_id');
            if ($employeeId <= 0) { hr_go('performance', 'err', $t['apply_err']); }
            $ratings = [];
            foreach (array_keys(hr_review_criteria()) as $key) {
                $ratings[$key] = hr_clamp_rating(hr_in_float($key));
            }
            $data = [ $employeeId, hr_in_id_or_null('reviewer_id'), hr_in('period_label', 80), hr_in_date('review_date') ?: date('Y-m-d'),
                $ratings['quality'], $ratings['productivity'], $ratings['teamwork'], $ratings['communication'], $ratings['initiative'], $ratings['punctuality'], hr_rating_average($ratings),
                hr_in('strengths', 3000), hr_in('improvements', 3000), hr_pick(hr_in('recommendation', 20), ['promote', 'raise', 'keep', 'train', 'warn', ''], ''),
                hr_pick(hr_in('status', 20), ['draft', 'shared', 'acknowledged'], 'draft'), ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_reviews SET employee_id=?, reviewer_id=?, period_label=?, review_date=?, quality=?, productivity=?, teamwork=?,
                    communication=?, initiative=?, punctuality=?, overall=?, strengths=?, improvements=?, recommendation=?, status=? WHERE id=?') ->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_reviews (employee_id, reviewer_id, period_label, review_date, quality, productivity, teamwork,
                    communication, initiative, punctuality, overall, strengths, improvements, recommendation, status)
                    VALUES (' . implode(',', array_fill(0, 15, '?')) . ')')->execute($data);
            }
            hr_go('performance', 'ok', $t['saved_ok']);
        case 'review_delete':
            db()->prepare('DELETE FROM mv_hr_reviews WHERE id = ?')->execute([$id]);
            hr_go('performance', 'ok', $t['deleted_ok']);
        case 'goal_save':
            if (hr_in('title_en', 220) === '') { hr_go('performance', 'err', $t['apply_err']); }
            $target = hr_in_float('target_value') ?: 100.0;
            $current = max(0.0, hr_in_float('current_value'));
            $status = hr_pick(hr_in('status', 20), array_keys(hr_goal_statuses()), 'not_started');
            if ($current >= $target && $status === 'in_progress') { $status = 'done'; }
            $data = [ hr_in_id_or_null('employee_id'), hr_in_id_or_null('department_id'), hr_in('title_ku', 220), hr_in('title_ar', 220), hr_in('title_en', 220),
                hr_in('description', 3000), $target, $current, hr_in('unit', 40) ?: '%', max(0.0, hr_in_float('weight') ?: 1.0), hr_in_date('start_date'), hr_in_date('due_date'), $status, ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_goals SET employee_id=?, department_id=?, title_ku=?, title_ar=?, title_en=?, description=?, target_value=?,
                    current_value=?, unit=?, weight=?, start_date=?, due_date=?, status=?
                    WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_goals (employee_id, department_id, title_ku, title_ar, title_en, description, target_value,
                    current_value, unit, weight, start_date, due_date, status)
                    VALUES (' . implode(',', array_fill(0, 13, '?')) . ')')->execute($data);
            }
            hr_go('performance', 'ok', $t['saved_ok']);
        case 'goal_delete':
            db()->prepare('DELETE FROM mv_hr_goals WHERE id = ?')->execute([$id]);
            hr_go('performance', 'ok', $t['deleted_ok']);
        /* ------------------------------------------------ announcements */
        case 'announcement_save':
            if (hr_in('title_en', 240) === '') { hr_go('announcements', 'err', $t['apply_err']); }
            $publishAt = trim((string) ($_POST['publish_at'] ?? ''));
            $expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
            $toDt = fn (string $v) => $v === '' ? null : str_replace('T', ' ', $v) . (strlen($v) === 16 ? ':00' : '');
            $data = [ hr_in('title_ku', 240), hr_in('title_ar', 240), hr_in('title_en', 240), hr_in('body_ku', 6000), hr_in('body_ar', 6000), hr_in('body_en', 6000),
                hr_pick(hr_in('audience', 20), ['public', 'staff', 'department'], 'public'), hr_in_id_or_null('department_id'),
                hr_pick(hr_in('priority', 20), ['normal', 'important', 'urgent'], 'normal'), isset($_POST['is_pinned']) ? 1 : 0, isset($_POST['is_active']) ? 1 : 0,
                $toDt($publishAt), $toDt($expiresAt), $adminName, ];
            if ($id > 0) {
                db()->prepare('UPDATE mv_hr_announcements SET title_ku=?, title_ar=?, title_en=?, body_ku=?, body_ar=?, body_en=?, audience=?,
                    department_id=?, priority=?, is_pinned=?, is_active=?, publish_at=?, expires_at=?, author=? WHERE id=?')->execute([...$data, $id]);
            } else {
                db()->prepare('INSERT INTO mv_hr_announcements (title_ku, title_ar, title_en, body_ku, body_ar, body_en, audience, department_id,
                    priority, is_pinned, is_active, publish_at, expires_at, author)
                    VALUES (' . implode(',', array_fill(0, 14, '?')) . ')')->execute($data);
            }
            hr_go('announcements', 'ok', $t['saved_ok']);
        case 'announcement_delete':
            db()->prepare('DELETE FROM mv_hr_announcements WHERE id = ?')->execute([$id]);
            hr_go('announcements', 'ok', $t['deleted_ok']);
        default:
            hr_go($tab, 'err', $t['error_generic']);
        }
    } catch (Throwable $ex) {
        if (function_exists('log_activity')) { log_activity('hr.error', $action . ': ' . $ex->getMessage()); }
        hr_go($tab, 'err', $t['error_generic'] . ' (' . $ex->getMessage() . ')');
    }
}
/* ==========================================================================
 * Views
 * ======================================================================== */
$flash = take_flash();
$stats = $ready ? hr_dashboard_stats() : [];
$departments = $ready ? hr_departments() : [];
$positions = $ready ? hr_positions() : [];
$employees = $ready ? hr_employees() : [];
$activeEmployees = array_values(array_filter($employees, fn ($e) => $e['status'] !== 'left'));
$editId = (int) ($_GET['edit'] ?? 0);
$tabLabels = [ 'dashboard' => $t['dashboard'], 'employees' => $t['employees'], 'departments' => $t['departments'], 'positions' => $t['positions'],
    'attendance' => $t['attendance'], 'leave' => $t['leave'], 'payroll' => $t['payroll'], 'recruitment' => $t['recruitment'],
    'performance' => $t['performance'], 'announcements' => $t['announcements'], 'org' => $t['org_chart'], ];
$tabBadges = [ 'leave' => (int) ($stats['pending_leaves'] ?? 0), 'recruitment' => (int) ($stats['new_candidates'] ?? 0), ];
function hr_employee_select(array $employees, string $lang, string $name, mixed $selected = null, bool $allowNone = false, string $noneLabel = '—'): void
{
    echo '<select name="' . e($name) . '">';
    if ($allowNone) { echo '<option value="">' . e($noneLabel) . '</option>'; }
    echo hr_options($employees, fn ($e) => hr_employee_name($e, $lang) . ' (' . $e['code'] . ')', $selected);
    echo '</select>';
}
function hr_delete_form(string $action, int $id, array $t): void
{
    echo '<form class="hr-inline-form" method="post" data-confirm="' . e($t['confirm_delete']) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">' . '<input type="hidden" name="id" value="' . $id . '">'
        . '<button class="hr-btn-sm danger" type="submit">' . e($t['delete']) . '</button></form>';
}
function hr_edit_link(string $tab, int $id, string $lang, array $t, array $extra = []): void
{
    $qs = array_merge(['tab' => $tab, 'lang' => $lang, 'edit' => $id], $extra);
    echo '<a class="hr-btn-sm" href="admin.php?' . e(http_build_query($qs)) . '">' . e($t['edit']) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['admin_title']) ?> — Mechavision</title>
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css">
</head>
<body>
<div class="hr-admin">
<aside class="hr-side hr-no-print">
  <a class="hr-brand" href="../../admin/index.php">
    <img src="../../assets/img/logo.webp" alt="">MECHA<b>VISION</b>
  </a>
  <p class="who">◉ <?= e($adminName) ?> · <?= e($t['title']) ?></p>
  <nav>
    <?php foreach ($tabLabels as $key => $label): ?>
      <a href="admin.php?tab=<?= e($key) ?>&amp;lang=<?= e($lang) ?>"
         class="<?= $tab === $key ? 'on' : '' ?>">
        <span><?= e($label) ?></span>
        <?php if (!empty($tabBadges[$key])): ?>
          <span class="pill"><?= (int) $tabBadges[$key] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
    <a href="index.php?lang=<?= e($lang) ?>" target="_blank"><span><?= e($t['team_directory']) ?> ↗</span></a>
    <a href="../../admin/index.php"><span><?= e($t['back_site']) ?></span></a>
    <a href="../../admin/logout.php"><span>Logout</span></a>
  </nav>
  <div class="hr-langs" style="margin-top:20px"> <a href="?tab=<?= e($tab) ?>&amp;lang=ku" class="<?= $lang === 'ku' ? 'on' : '' ?>">کوردی</a>
    <a href="?tab=<?= e($tab) ?>&amp;lang=ar" class="<?= $lang === 'ar' ? 'on' : '' ?>">العربية</a>
    <a href="?tab=<?= e($tab) ?>&amp;lang=en" class="<?= $lang === 'en' ? 'on' : '' ?>">EN</a> </div>
</aside>
<main class="hr-main">
<h1><?= e($tabLabels[$tab]) ?></h1>
<p class="sub"><?= e($t['welcome_back']) ?>, <?= e($adminName) ?> · <?= e($t['see_think_act']) ?></p>
<?php if ($flash): ?>
  <div class="alert <?= e($flash['type'] === 'ok' ? 'ok' : 'err') ?> hr-no-print"><?= e($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!$ready): ?>
  <div class="hr-notice"><?= e($t['install_needed']) ?>
    <?php $missing = hr_missing_tables(); if ($missing): ?>
      <br><small><?= e(implode(', ', $missing)) ?></small>
    <?php endif; ?> </div>
<?php endif; ?>
<?php if ($tab === 'dashboard' && $ready):
    $lastDays = hr_attendance_last_days(14);
    $pipeline = hr_pipeline_counts();
    $deptSeries = [];
    foreach ($departments as $d) {
        $deptSeries[] = [ 'label' => hr_field($d, 'name', $lang), 'value' => (int) $d['headcount'], 'color' => $d['color'] ?: '#e8102e', ];
    }
    $attSeries = [];
    foreach ($lastDays as $day) {
        $attSeries[] = [ 'label' => date('m/d', strtotime($day['date'])), 'value' => $day['present'], ];
    }
    $pipeSeries = [];
    foreach ($pipeline as $stage => $n) {
        if ($n > 0) { $pipeSeries[] = ['label' => ucfirst($stage), 'value' => $n]; }
    }
    $upcoming = hr_query('mv_hr_interviews', '
        SELECT i.*, c.full_name AS candidate_name, e.full_name AS interviewer_name
        FROM mv_hr_interviews i
        JOIN mv_hr_candidates c ON c.id = i.candidate_id
        LEFT JOIN mv_hr_employees e ON e.id = i.interviewer_id
        WHERE i.status = \'scheduled\' AND i.scheduled_at >= NOW()
        ORDER BY i.scheduled_at LIMIT 5');
    $pendingLeaves = hr_query('mv_hr_leave_requests', '
        SELECT r.*, e.full_name, lt.name_en AS type_en, lt.name_ku AS type_ku, lt.name_ar AS type_ar
        FROM mv_hr_leave_requests r
        JOIN mv_hr_employees e ON e.id = r.employee_id
        JOIN mv_hr_leave_types lt ON lt.id = r.leave_type_id
        WHERE r.status = \'pending\' ORDER BY r.created_at LIMIT 5');
?>
  <div class="hr-stats"> <div class="hr-stat"><b><?= (int) $stats['employees'] ?></b><span><?= e($t['total_employees']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['present_today'] ?></b><span><?= e($t['present_today']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['on_leave_today'] ?></b><span><?= e($t['on_leave_today']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['pending_leaves'] ?></b><span><?= e($t['pending_leaves']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['new_candidates'] ?></b><span><?= e($t['new_candidates']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['upcoming_interviews'] ?></b><span><?= e($t['upcoming_interviews']) ?></span></div>
    <div class="hr-stat"><b><?= e(number_format((float) $stats['avg_rating'], 2)) ?></b><span><?= e($t['avg_rating']) ?> / 5</span></div>
    <div class="hr-stat"><b><?= (int) $stats['goals_done'] ?>/<?= (int) $stats['goals_total'] ?></b><span><?= e($t['goals_done']) ?></span></div>
  </div>
  <div class="hr-grid hr-grid-2"> <div class="hr-panel">
      <h2><?= e($t['headcount_by_dept']) ?></h2>
      <canvas class="hr-chart" data-hr-chart="donut"
              data-series="<?= e(json_encode($deptSeries, JSON_UNESCAPED_UNICODE)) ?>"></canvas> </div>
    <div class="hr-panel">
      <h2><?= e($t['attendance_last_14']) ?></h2>
      <canvas class="hr-chart" data-hr-chart="bars"
              data-series="<?= e(json_encode($attSeries, JSON_UNESCAPED_UNICODE)) ?>"></canvas> </div>
    <div class="hr-panel">
      <h2><?= e($t['pipeline']) ?></h2>
      <?php if ($pipeSeries): ?>
        <canvas class="hr-chart" data-hr-chart="bars"
                data-series="<?= e(json_encode($pipeSeries, JSON_UNESCAPED_UNICODE)) ?>"></canvas>
      <?php else: ?>
        <div class="hr-empty"><?= e($t['no_records']) ?></div>
      <?php endif; ?> </div>
    <div class="hr-panel">
      <h2><?= e($t['payroll_total_net']) ?></h2>
      <p class="hr-clock"><?= e(hr_money((float) $stats['last_payroll_net'])) ?>
        <small><?= e($t['payroll_run']) ?> · <?= e($t['net']) ?></small></p>
      <p style="margin-top:16px"> <a class="hr-btn-sm red" href="admin.php?tab=payroll&amp;lang=<?= e($lang) ?>"><?= e($t['run_payroll']) ?></a>
        <a class="hr-btn-sm" href="admin.php?tab=attendance&amp;lang=<?= e($lang) ?>"><?= e($t['quick_checkin']) ?></a>
      </p> </div> </div>
  <div class="hr-grid hr-grid-2"> <div class="hr-panel">
      <h2><?= e($t['pending_leaves']) ?></h2>
      <?php if (!$pendingLeaves): ?><div class="hr-empty"><?= e($t['no_records']) ?></div><?php endif; ?>
      <?php foreach ($pendingLeaves as $r): ?>
        <p style="margin-bottom:12px"> <b><?= e($r['full_name']) ?></b> ·
          <?= e(hr_field(['name_ku' => $r['type_ku'], 'name_ar' => $r['type_ar'],
                          'name_en' => $r['type_en']], 'name', $lang)) ?> ·
          <?= e($r['start_date']) ?> → <?= e($r['end_date']) ?>
          (<?= e(rtrim(rtrim((string) $r['days'], '0'), '.')) ?> <?= e($t['days']) ?>)
          <a class="hr-btn-sm" href="admin.php?tab=leave&amp;lang=<?= e($lang) ?>"><?= e($t['approve']) ?></a>
        </p>
      <?php endforeach; ?> </div>
    <div class="hr-panel">
      <h2><?= e($t['upcoming_interviews']) ?></h2>
      <?php if (!$upcoming): ?><div class="hr-empty"><?= e($t['no_records']) ?></div><?php endif; ?>
      <?php foreach ($upcoming as $i): ?>
        <p style="margin-bottom:12px"> <b><?= e($i['candidate_name']) ?></b> ·
          <?= e(date('Y-m-d H:i', strtotime((string) $i['scheduled_at']))) ?> ·
          <?= e(ucfirst((string) $i['mode'])) ?>
          <?php if (!empty($i['interviewer_name'])): ?>
            · <?= e($i['interviewer_name']) ?>
          <?php endif; ?>
        </p>
      <?php endforeach; ?> </div> </div>
<?php endif; ?>
<?php if ($tab === 'employees' && $ready):
    $editing = $editId ? hr_employee($editId) : null;
    $row = $editing ?? [];
    $search = trim((string) ($_GET['q'] ?? ''));
    $deptFilter = (int) ($_GET['dept'] ?? 0);
    $listed = hr_employees(['search' => $search, 'dept' => $deptFilter]);
?>
  <div class="hr-panel">
    <h2><?= $editing ? e($t['edit']) . ' — ' . e($editing['full_name']) : e($t['add_new']) ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="employee_save"> <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
      <div class="hr-form-grid"> <div class="field"><label><?= e($t['full_name']) ?> *</label> <input name="full_name" required maxlength="160" value="<?= e($row['full_name'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['code']) ?></label> <input name="code" maxlength="30" value="<?= e($row['code'] ?? '') ?>"
                 placeholder="MV-<?= e(str_pad((string) (count($employees) + 1), 3, '0', STR_PAD_LEFT)) ?>"></div>
        <div class="field"><label><?= e($t['full_name']) ?> (کوردی)</label> <input name="name_ku" maxlength="160" value="<?= e($row['name_ku'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['full_name']) ?> (العربية)</label> <input name="name_ar" maxlength="160" value="<?= e($row['name_ar'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['email']) ?></label> <input name="email" type="email" maxlength="180" value="<?= e($row['email'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['phone']) ?></label> <input name="phone" maxlength="40" value="<?= e($row['phone'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['department']) ?></label> <select name="department_id"><option value=""><?= e($t['none']) ?></option>
            <?= hr_options($departments, fn ($d) => hr_field($d, 'name', $lang), $row['department_id'] ?? null) ?>
          </select></div>
        <div class="field"><label><?= e($t['position']) ?></label> <select name="position_id"><option value=""><?= e($t['none']) ?></option>
            <?= hr_options($positions, fn ($p) => hr_field($p, 'title', $lang), $row['position_id'] ?? null) ?>
          </select></div>
        <div class="field"><label><?= e($t['manager']) ?></label>
          <?php hr_employee_select($activeEmployees, $lang, 'manager_id',
              $row['manager_id'] ?? null, true, $t['none']); ?></div>
        <div class="field"><label><?= e($t['employment_type']) ?></label> <select name="employment_type">
            <?= hr_enum_options(hr_employment_types(), $row['employment_type'] ?? 'full_time') ?>
          </select></div>
        <div class="field"><label><?= e($t['status']) ?></label> <select name="status">
            <?= hr_enum_options(hr_employee_statuses(), $row['status'] ?? 'active') ?>
          </select></div>
        <div class="field"><label><?= e($t['hire_date']) ?></label> <input name="hire_date" type="date" value="<?= e($row['hire_date'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['end_date']) ?></label> <input name="end_date" type="date" value="<?= e($row['end_date'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['birth_date']) ?></label> <input name="birth_date" type="date" value="<?= e($row['birth_date'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['gender']) ?></label> <select name="gender">
            <?= hr_enum_options(['' => '—', 'male' => $t['male'],
                'female' => $t['female'], 'other' => $t['other']], $row['gender'] ?? '') ?>
          </select></div>
        <div class="field"><label><?= e($t['city']) ?></label> <input name="city" maxlength="100" value="<?= e($row['city'] ?? 'Erbil') ?>"></div>
        <div class="field"><label><?= e($t['address']) ?></label> <input name="address" maxlength="255" value="<?= e($row['address'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['emergency_contact']) ?></label> <input name="emergency_name" maxlength="140" value="<?= e($row['emergency_name'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['phone']) ?> (<?= e($t['emergency_contact']) ?>)</label>
          <input name="emergency_phone" maxlength="40" value="<?= e($row['emergency_phone'] ?? '') ?>"></div>
        <div class="field"><label><?= e($t['base_salary']) ?></label> <input name="base_salary" type="number" min="0" step="1000" value="<?= e($row['base_salary'] ?? 0) ?>"></div>
        <div class="field"><label><?= e($t['currency']) ?></label> <select name="currency">
            <?= hr_enum_options(['IQD' => 'IQD', 'USD' => 'USD', 'EUR' => 'EUR'], $row['currency'] ?? 'IQD') ?>
          </select></div>
        <div class="field"><label><?= e($t['total_hours']) ?> / <?= e($t['days']) ?></label>
          <input name="work_hours_day" type="number" min="1" max="16" step="0.5" value="<?= e($row['work_hours_day'] ?? 8) ?>"></div>
        <div class="field"><label><?= e($t['working_days']) ?> / week</label> <input name="work_days_week" type="number" min="1" max="7" value="<?= e($row['work_days_week'] ?? 5) ?>"></div>
        <div class="field"><label><?= e($t['leave_balance']) ?> (<?= e($t['days']) ?>)</label>
          <input name="annual_leave_days" type="number" min="0" step="0.5" value="<?= e($row['annual_leave_days'] ?? 21) ?>"></div>
        <div class="field"><label><?= e($t['skills']) ?></label> <input name="skills" maxlength="500" value="<?= e($row['skills'] ?? '') ?>"></div>
        <div class="field"><label>Photo path</label> <input name="photo" maxlength="255" value="<?= e($row['photo'] ?? '') ?>"
                 placeholder="assets/uploads/…"></div>
        <div class="field"><label><?= e($t['sort_order']) ?></label> <input name="sort_order" type="number" value="<?= e($row['sort_order'] ?? 0) ?>"></div>
        <?php hr_textarea_inputs($t, 'bio', $row, 'bio', 2); ?> </div>
      <div class="hr-check"> <input type="checkbox" name="is_public" id="empPublic"
               <?= !isset($row['is_public']) || $row['is_public'] ? 'checked' : '' ?>>
        <label for="empPublic"><?= e($t['is_public']) ?></label> </div>
      <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
      <?php if ($editing): ?>
        <a class="btn btn-ghost" href="admin.php?tab=employees&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
      <?php endif; ?> </form> </div>
  <form class="hr-toolbar" method="get">
    <input type="hidden" name="tab" value="employees"> <input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div class="field"><label><?= e($t['search']) ?></label> <input name="q" value="<?= e($search) ?>" placeholder="<?= e($t['search_team']) ?>"></div>
    <div class="field narrow"><label><?= e($t['department']) ?></label> <select name="dept"><option value="0"><?= e($t['all_departments']) ?></option>
        <?= hr_options($departments, fn ($d) => hr_field($d, 'name', $lang), $deptFilter) ?>
      </select></div>
    <button class="btn btn-ghost" type="submit"><?= e($t['filter']) ?></button>
    <button class="btn btn-ghost" type="button" data-hr-csv="hrEmployeesTable"
            data-filename="employees.csv"><?= e($t['export_csv']) ?></button> </form>
  <div class="hr-table-wrap"><table class="hr-table" id="hrEmployeesTable">
    <thead><tr>
      <th><?= e($t['employee']) ?></th><th><?= e($t['department']) ?></th> <th><?= e($t['position']) ?></th><th><?= e($t['manager']) ?></th>
      <th><?= e($t['status']) ?></th><th><?= e($t['hire_date']) ?></th> <th class="num"><?= e($t['base_salary']) ?></th> <th class="hr-no-csv"><?= e($t['actions']) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($listed as $e): ?>
      <tr>
        <td><div class="who-cell">
          <span class="hr-avatar sm"><?= e(hr_initials((string) $e['full_name'])) ?></span>
          <span><b><?= e(hr_employee_name($e, $lang)) ?></b>
            <small><?= e($e['code']) ?><?= $e['email'] ? ' · ' . e($e['email']) : '' ?>
              <?= $e['phone'] ? ' · ' . e($e['phone']) : '' ?></small></span>
        </div></td>
        <td><?= e(hr_field(['name_ku' => $e['dept_ku'] ?? '', 'name_ar' => $e['dept_ar'] ?? '',
                            'name_en' => $e['dept_en'] ?? ''], 'name', $lang) ?: '—') ?></td>
        <td><?= e(hr_field(['title_ku' => $e['pos_ku'] ?? '', 'title_ar' => $e['pos_ar'] ?? '',
                            'title_en' => $e['pos_en'] ?? ''], 'title', $lang) ?: '—') ?></td>
        <td><?= e($e['manager_name'] ?: '—') ?></td>
        <td><?= hr_badge((string) $e['status']) ?></td>
        <td><?= e($e['hire_date'] ?: '—') ?>
          <small style="color:var(--muted)">(<?= e(hr_tenure_label($e['hire_date'])) ?>)</small></td>
        <td class="num"><?= e(hr_money((float) $e['base_salary'], (string) $e['currency'])) ?></td>
        <td class="hr-no-csv"><div class="hr-actions">
          <?php hr_edit_link('employees', (int) $e['id'], $lang, $t); ?>
          <?php hr_delete_form('employee_delete', (int) $e['id'], $t); ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$listed): ?>
      <tr><td colspan="8" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
<?php endif; ?>
<?php if ($tab === 'departments' && $ready):
    $row = [];
    foreach ($departments as $d) {
        if ((int) $d['id'] === $editId) $row = $d;
    }
?>
  <div class="hr-panel">
    <h2><?= $row ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['department']) ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="dept_save"> <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
      <div class="hr-form-grid"> <div class="field"><label><?= e($t['code']) ?> *</label> <input name="code" required maxlength="30" value="<?= e($row['code'] ?? '') ?>"></div>
        <?php hr_title_inputs($t, 'name', $row, 'title_field'); ?>
        <div class="field"><label><?= e($t['manager']) ?></label>
          <?php hr_employee_select($activeEmployees, $lang, 'manager_id',
              $row['manager_id'] ?? null, true, $t['none']); ?></div>
        <div class="field"><label><?= e($t['location']) ?></label> <input name="location" maxlength="140" value="<?= e($row['location'] ?? 'Erbil') ?>"></div>
        <div class="field"><label><?= e($t['color']) ?></label> <input name="color" type="color" value="<?= e($row['color'] ?? '#e8102e') ?>"></div>
        <div class="field"><label><?= e($t['sort_order']) ?></label> <input name="sort_order" type="number" value="<?= e($row['sort_order'] ?? 0) ?>"></div>
        <?php hr_textarea_inputs($t, 'desc', $row, 'description', 2); ?> </div>
      <div class="hr-check"> <input type="checkbox" name="is_active" id="deptActive"
               <?= !isset($row['is_active']) || $row['is_active'] ? 'checked' : '' ?>>
        <label for="deptActive"><?= e($t['active']) ?></label> </div>
      <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
      <?php if ($row): ?>
        <a class="btn btn-ghost" href="admin.php?tab=departments&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
      <?php endif; ?> </form> </div>
  <div class="hr-grid hr-grid-3">
    <?php foreach ($departments as $d): ?>
    <article class="hr-card" style="border-top:3px solid <?= e($d['color'] ?: '#e8102e') ?>">
      <h3><?= e(hr_field($d, 'name', $lang)) ?> <small style="color:var(--muted)"><?= e($d['code']) ?></small></h3>
      <p><?= e(hr_field($d, 'desc', $lang)) ?></p>
      <p style="margin:12px 0"> <span class="hr-badge"><?= (int) $d['headcount'] ?> <?= e($t['employees']) ?></span>
        <?= $d['is_active'] ? hr_badge('active') : hr_badge('cancelled') ?>
        <?php if (!empty($d['manager_name'])): ?>
          <span class="hr-badge red"><?= e($d['manager_name']) ?></span>
        <?php endif; ?>
      </p>
      <div class="hr-actions">
        <?php hr_edit_link('departments', (int) $d['id'], $lang, $t); ?>
        <?php hr_delete_form('dept_delete', (int) $d['id'], $t); ?> </div>
    </article>
    <?php endforeach; ?>
    <?php if (!$departments): ?><div class="hr-empty"><?= e($t['no_records']) ?></div><?php endif; ?> </div>
<?php endif; ?>
<?php if ($tab === 'positions' && $ready):
    $row = [];
    foreach ($positions as $p) {
        if ((int) $p['id'] === $editId) $row = $p;
    }
?>
  <div class="hr-panel">
    <h2><?= $row ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['position']) ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="position_save"> <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
      <div class="hr-form-grid"> <div class="field"><label><?= e($t['code']) ?> *</label> <input name="code" required maxlength="30" value="<?= e($row['code'] ?? '') ?>"></div>
        <?php hr_title_inputs($t, 'title', $row, 'title_field'); ?>
        <div class="field"><label><?= e($t['department']) ?></label> <select name="department_id"><option value=""><?= e($t['none']) ?></option>
            <?= hr_options($departments, fn ($d) => hr_field($d, 'name', $lang), $row['department_id'] ?? null) ?>
          </select></div>
        <div class="field"><label><?= e($t['level']) ?></label> <select name="level">
            <?= hr_enum_options(['intern' => 'Intern', 'junior' => 'Junior', 'mid' => 'Mid',
                'senior' => 'Senior', 'lead' => 'Lead', 'executive' => 'Executive'], $row['level'] ?? 'mid') ?>
          </select></div>
        <div class="field"><label><?= e($t['min_salary']) ?></label> <input name="min_salary" type="number" min="0" step="1000" value="<?= e($row['min_salary'] ?? 0) ?>"></div>
        <div class="field"><label><?= e($t['max_salary']) ?></label> <input name="max_salary" type="number" min="0" step="1000" value="<?= e($row['max_salary'] ?? 0) ?>"></div>
        <div class="field"><label><?= e($t['headcount']) ?></label> <input name="headcount" type="number" min="1" value="<?= e($row['headcount'] ?? 1) ?>"></div>
      </div>
      <div class="hr-check"> <input type="checkbox" name="is_active" id="posActive"
               <?= !isset($row['is_active']) || $row['is_active'] ? 'checked' : '' ?>>
        <label for="posActive"><?= e($t['active']) ?></label> </div>
      <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
      <?php if ($row): ?>
        <a class="btn btn-ghost" href="admin.php?tab=positions&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
      <?php endif; ?> </form> </div>
  <div class="hr-table-wrap"><table class="hr-table">
    <thead><tr>
      <th><?= e($t['code']) ?></th><th><?= e($t['position']) ?></th> <th><?= e($t['department']) ?></th><th><?= e($t['level']) ?></th> <th class="num"><?= e($t['salary_range']) ?></th>
      <th><?= e($t['headcount']) ?></th><th><?= e($t['actions']) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($positions as $p): ?>
      <tr>
        <td><?= e($p['code']) ?></td>
        <td><b><?= e(hr_field($p, 'title', $lang)) ?></b></td>
        <td><?= e(hr_field(['name_ku' => $p['dept_name_ku'] ?? '', 'name_ar' => $p['dept_name_ar'] ?? '',
                            'name_en' => $p['dept_name_en'] ?? ''], 'name', $lang) ?: '—') ?></td>
        <td><?= hr_badge((string) $p['level']) ?></td>
        <td class="num"><?= e(hr_money((float) $p['min_salary'])) ?> –
            <?= e(hr_money((float) $p['max_salary'])) ?></td>
        <td><?= (int) $p['filled'] ?> / <?= (int) $p['headcount'] ?></td>
        <td><div class="hr-actions">
          <?php hr_edit_link('positions', (int) $p['id'], $lang, $t); ?>
          <?php hr_delete_form('position_delete', (int) $p['id'], $t); ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$positions): ?>
      <tr><td colspan="7" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
<?php endif; ?>
<?php if ($tab === 'attendance' && $ready):
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
    [$year, $mon] = array_map('intval', explode('-', $month));
    $calEmployeeId = (int) ($_GET['employee'] ?? ($activeEmployees[0]['id'] ?? 0));
    $report = hr_attendance_report($month);
    $byEmployee = [];
    foreach ($report as $r) {
        $byEmployee[(int) $r['employee_id']]['name'] = $r['full_name'];
        $byEmployee[(int) $r['employee_id']]['code'] = $r['emp_code'];
        $byEmployee[(int) $r['employee_id']]['rows'][] = $r;
        $byEmployee[(int) $r['employee_id']]['standard'] =
            (float) ($r['work_hours_day'] ?: 8);
    }
    $todayRows = [];
    foreach (hr_query('mv_hr_attendance', 'SELECT * FROM mv_hr_attendance WHERE work_date = CURDATE()') as $r) {
        $todayRows[(int) $r['employee_id']] = $r;
    }
    $calData = [];
    foreach (hr_attendance_month($calEmployeeId, $month) as $r) {
        $hours = hr_attendance_hours($r['check_in'], $r['check_out'], (int) $r['break_minutes']);
        $calData[$r['work_date']] = [ 'status' => $r['status'], 'hours' => $hours > 0 ? $hours : null, 'overtime' => hr_overtime_hours($hours),
            'check_in' => $r['check_in'] ? date('H:i', strtotime($r['check_in'])) : null, 'check_out' => $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : null, ];
    }
    $statusLabels = [];
    foreach (hr_attendance_statuses() as $key => $label) {
        $statusLabels[$key] = $label;
    }
    $editRow = $editId ? hr_query_one('mv_hr_attendance', 'SELECT * FROM mv_hr_attendance WHERE id = ?', [$editId]) : null;
    $toLocal = fn ($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
?>
  <div class="hr-grid hr-grid-2"> <div class="hr-panel">
      <h2><?= e($t['quick_checkin']) ?> — <?= e($t['today']) ?> <?= e(date('Y-m-d')) ?></h2>
      <p class="hr-clock" data-hr-clock>00:00:00<small><?= e($t['attendance']) ?></small></p>
      <div class="hr-table-wrap" style="margin-top:16px"><table class="hr-table">
        <thead><tr><th><?= e($t['employee']) ?></th><th><?= e($t['check_in']) ?></th>
          <th><?= e($t['check_out']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($activeEmployees as $e):
            $today = $todayRows[(int) $e['id']] ?? null; ?>
          <tr>
            <td><b><?= e(hr_employee_name($e, $lang)) ?></b>
              <?php if ($today): ?><?= hr_badge((string) $today['status']) ?><?php endif; ?></td>
            <td><?= $today && $today['check_in']
                ? e(date('H:i', strtotime((string) $today['check_in']))) : '—' ?></td>
            <td><?= $today && $today['check_out']
                ? e(date('H:i', strtotime((string) $today['check_out']))) : '—' ?></td>
            <td><div class="hr-actions">
              <form class="hr-inline-form" method="post"><?= csrf_field() ?>
                <input type="hidden" name="action" value="check_in"> <input type="hidden" name="employee_id" value="<?= (int) $e['id'] ?>">
                <button class="hr-btn-sm green" type="submit"
                  <?= $today && $today['check_in'] ? 'disabled' : '' ?>><?= e($t['check_in']) ?></button> </form>
              <form class="hr-inline-form" method="post"><?= csrf_field() ?>
                <input type="hidden" name="action" value="check_out"> <input type="hidden" name="employee_id" value="<?= (int) $e['id'] ?>">
                <button class="hr-btn-sm red" type="submit"
                  <?= !$today || !$today['check_in'] || $today['check_out'] ? 'disabled' : '' ?>><?= e($t['check_out']) ?></button> </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$activeEmployees): ?>
          <tr><td colspan="4" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table></div> </div>
    <div class="hr-panel">
      <h2><?= $editRow ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['attendance']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="attendance_save"> <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['employee']) ?> *</label>
            <?php hr_employee_select($activeEmployees, $lang, 'employee_id',
                $editRow['employee_id'] ?? null); ?></div>
          <div class="field"><label><?= e($t['date']) ?> *</label> <input name="work_date" type="date" required
                   value="<?= e($editRow['work_date'] ?? date('Y-m-d')) ?>"></div>
          <div class="field"><label><?= e($t['check_in']) ?></label> <input name="check_in" type="datetime-local"
                   value="<?= e($toLocal($editRow['check_in'] ?? null)) ?>"></div>
          <div class="field"><label><?= e($t['check_out']) ?></label> <input name="check_out" type="datetime-local"
                   value="<?= e($toLocal($editRow['check_out'] ?? null)) ?>"></div>
          <div class="field"><label><?= e($t['break_minutes']) ?></label> <input name="break_minutes" type="number" min="0"
                   value="<?= e($editRow['break_minutes'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['status']) ?></label> <select name="status">
              <?= hr_enum_options(hr_attendance_statuses(), $editRow['status'] ?? 'present') ?>
            </select></div>
          <div class="field wide"><label><?= e($t['note']) ?></label> <input name="note" maxlength="255" value="<?= e($editRow['note'] ?? '') ?>"></div>
        </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editRow): ?>
          <a class="btn btn-ghost" href="admin.php?tab=attendance&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form>
      <h3><?= e($t['calendar']) ?></h3>
      <form class="hr-toolbar" method="get">
        <input type="hidden" name="tab" value="attendance"> <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="field"><label><?= e($t['employee']) ?></label>
          <?php hr_employee_select($activeEmployees, $lang, 'employee', $calEmployeeId); ?></div>
        <div class="field narrow"><label><?= e($t['month']) ?></label> <input name="month" type="month" value="<?= e($month) ?>"></div>
        <button class="btn btn-ghost" type="submit"><?= e($t['filter']) ?></button> </form>
      <div class="hr-cal" data-hr-calendar="<?= e(json_encode($calData)) ?>"
           data-year="<?= $year ?>" data-month="<?= $mon ?>"
           data-labels="<?= e(json_encode($statusLabels, JSON_UNESCAPED_UNICODE)) ?>"
           data-weekend="[5,6]"></div>
      <div class="hr-legend"> <span><i style="background:#3ddc84"></i><?= e($t['legend_present']) ?></span>
        <span><i style="background:#ffb02e"></i><?= e($t['legend_late']) ?></span>
        <span><i style="background:#e8102e"></i><?= e($t['legend_absent']) ?></span>
        <span><i style="background:#c9ccd4"></i><?= e($t['legend_leave']) ?></span>
        <span><i style="background:#3a3a42"></i><?= e($t['legend_weekend']) ?> (Fri–Sat)</span> </div> </div> </div>
  <div class="hr-panel">
    <h2><?= e($t['attendance_report']) ?> — <?= e($month) ?>
      <small style="color:var(--muted)">(<?= hr_working_days_in_month($year, $mon) ?>
        <?= e($t['working_days']) ?>)</small></h2>
    <p style="margin-bottom:14px"> <button class="hr-btn-sm" type="button" data-hr-csv="hrAttTable"
              data-filename="attendance-<?= e($month) ?>.csv"><?= e($t['export_csv']) ?></button>
    </p>
    <div class="hr-table-wrap"><table class="hr-table" id="hrAttTable">
      <thead><tr>
        <th><?= e($t['employee']) ?></th><th><?= e($t['present_days']) ?></th> <th><?= e($t['absent_days']) ?></th><th><?= e($t['late_days']) ?></th>
        <th><?= e($t['leave']) ?></th><th class="num"><?= e($t['total_hours']) ?></th> <th class="num"><?= e($t['overtime_hours']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($byEmployee as $empId => $group):
          $s = hr_attendance_summary($group['rows'], $group['standard'] ?: 8.0); ?>
        <tr>
          <td><b><?= e($group['name']) ?></b> <small style="color:var(--muted)"><?= e($group['code']) ?></small></td>
          <td><?= e(rtrim(rtrim((string) $s['present'], '0'), '.')) ?></td>
          <td><?= (int) $s['absent'] ?></td>
          <td><?= (int) $s['late'] ?></td>
          <td><?= (int) $s['leave'] ?></td>
          <td class="num"><?= e(number_format($s['hours'], 2)) ?></td>
          <td class="num"><?= e(number_format($s['overtime'], 2)) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$byEmployee): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <h3><?= e($t['attendance']) ?> — <?= e($month) ?></h3>
    <div class="hr-table-wrap"><table class="hr-table">
      <thead><tr>
        <th><?= e($t['date']) ?></th><th><?= e($t['employee']) ?></th> <th><?= e($t['check_in']) ?></th><th><?= e($t['check_out']) ?></th>
        <th><?= e($t['status']) ?></th><th class="num"><?= e($t['total_hours']) ?></th> <th><?= e($t['note']) ?></th><th><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach (array_slice($report, 0, 200) as $r):
          $hours = hr_attendance_hours($r['check_in'], $r['check_out'], (int) $r['break_minutes']); ?>
        <tr>
          <td><?= e($r['work_date']) ?></td>
          <td><?= e($r['full_name']) ?></td>
          <td><?= $r['check_in'] ? e(date('H:i', strtotime((string) $r['check_in']))) : '—' ?></td>
          <td><?= $r['check_out'] ? e(date('H:i', strtotime((string) $r['check_out']))) : '—' ?></td>
          <td><?= hr_badge((string) $r['status']) ?></td>
          <td class="num"><?= $hours > 0 ? e(number_format($hours, 2)) : '—' ?></td>
          <td><?= e($r['note']) ?></td>
          <td><div class="hr-actions">
            <?php hr_edit_link('attendance', (int) $r['id'], $lang, $t, ['month' => $month]); ?>
            <?php hr_delete_form('attendance_delete', (int) $r['id'], $t); ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$report): ?>
        <tr><td colspan="8" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div> </div>
<?php endif; ?>
<?php if ($tab === 'leave' && $ready):
    $leaveTypes = hr_leave_types();
    $requests = hr_query('mv_hr_leave_requests', '
        SELECT r.*, e.full_name, e.code AS emp_code, lt.name_ku AS type_ku, lt.name_ar AS type_ar, lt.name_en AS type_en, lt.color AS type_color
        FROM mv_hr_leave_requests r
        JOIN mv_hr_employees e ON e.id = r.employee_id
        JOIN mv_hr_leave_types lt ON lt.id = r.leave_type_id
        ORDER BY FIELD(r.status, \'pending\', \'approved\', \'rejected\', \'cancelled\'), r.start_date DESC LIMIT 200');
    $balEmployeeId = (int) ($_GET['employee'] ?? ($activeEmployees[0]['id'] ?? 0));
    $balYear = max(2000, min(2100, (int) ($_GET['year'] ?? date('Y'))));
    if ($balEmployeeId > 0) { hr_ensure_balances($balEmployeeId, $balYear); }
    $balances = $balEmployeeId ? hr_leave_balances($balEmployeeId, $balYear) : [];
    $editType = [];
    foreach ($leaveTypes as $lt) {
        if ((int) $lt['id'] === $editId && ($_GET['kind'] ?? '') === 'type') $editType = $lt;
    }
?>
  <div class="hr-grid hr-grid-2"> <div class="hr-panel">
      <h2><?= e($t['leave_request']) ?></h2>
      <form method="post" data-hr-leave-form>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="leave_save"> <input type="hidden" name="id" value="0">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['employee']) ?> *</label>
            <?php hr_employee_select($activeEmployees, $lang, 'employee_id'); ?></div>
          <div class="field"><label><?= e($t['leave_type']) ?> *</label> <select name="leave_type_id">
              <?= hr_options($leaveTypes, fn ($lt) => hr_field($lt, 'name', $lang)) ?>
            </select></div>
          <div class="field"><label><?= e($t['start_date']) ?> *</label> <input name="start_date" type="date" required value="<?= e(date('Y-m-d')) ?>"></div>
          <div class="field"><label><?= e($t['end_date']) ?> *</label> <input name="end_date" type="date" required value="<?= e(date('Y-m-d')) ?>"></div>
          <div class="field wide"><label><?= e($t['reason']) ?></label> <input name="reason" maxlength="500"></div> </div>
        <div class="hr-check"> <input type="checkbox" name="half_day" id="halfDay"> <label for="halfDay"><?= e($t['half_day']) ?></label> </div>
        <p style="color:var(--muted);margin-bottom:14px">
          <?= e($t['days']) ?>: <b data-hr-leave-days style="color:var(--red2)">0</b>
          <small>(Fri–Sat <?= e($t['legend_weekend']) ?>)</small></p>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button> </form>
      <h3><?= e($t['leave_balance']) ?></h3>
      <form class="hr-toolbar" method="get">
        <input type="hidden" name="tab" value="leave"> <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="field"><label><?= e($t['employee']) ?></label>
          <?php hr_employee_select($activeEmployees, $lang, 'employee', $balEmployeeId); ?></div>
        <div class="field narrow"><label><?= e($t['year']) ?></label> <input name="year" type="number" value="<?= $balYear ?>"></div>
        <button class="btn btn-ghost" type="submit"><?= e($t['filter']) ?></button> </form>
      <?php foreach ($balances as $b):
          $bal = $b['balance'];
          $total = max(0.1, $bal['entitled'] + $bal['carried'] + $bal['adjustment']);
          $pct = hr_goal_progress($bal['used'], $total); ?>
        <div class="hr-balance-row"> <div class="top"> <b><i style="display:inline-block;width:10px;height:10px;border-radius:3px;
               background:<?= e($b['color']) ?>"></i>
               <?= e(hr_field($b, 'name', $lang)) ?></b>
            <span><?= e($t['remaining']) ?>: <b style="color:#fff"><?= e($bal['available']) ?></b>
              / <?= e($total) ?> <?= e($t['days']) ?>
              <?php if ($bal['pending'] > 0): ?>
                (<?= e($t['pending']) ?>: <?= e($bal['pending']) ?>)
              <?php endif; ?></span> </div>
          <div class="hr-progress <?= $pct >= 90 ? '' : 'green' ?>">
            <i style="width:<?= e($pct) ?>%"></i> </div>
          <small style="color:var(--muted)">
            <?= e($t['entitled']) ?> <?= e($bal['entitled']) ?> ·
            <?= e($t['carried']) ?> <?= e($bal['carried']) ?> ·
            <?= e($t['used']) ?> <?= e($bal['used']) ?> ·
            <?= e($t['adjustment']) ?> <?= e($bal['adjustment']) ?>
          </small> </div>
      <?php endforeach; ?>
      <?php if (!$balances): ?><div class="hr-empty"><?= e($t['no_records']) ?></div><?php endif; ?>
      <h3><?= e($t['edit']) ?> — <?= e($t['leave_balance']) ?></h3>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="balance_save">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['employee']) ?></label>
            <?php hr_employee_select($activeEmployees, $lang, 'employee_id', $balEmployeeId); ?></div>
          <div class="field"><label><?= e($t['leave_type']) ?></label> <select name="leave_type_id">
              <?= hr_options($leaveTypes, fn ($lt) => hr_field($lt, 'name', $lang)) ?>
            </select></div>
          <div class="field"><label><?= e($t['year']) ?></label> <input name="year" type="number" value="<?= $balYear ?>"></div>
          <div class="field"><label><?= e($t['entitled']) ?></label> <input name="entitled_days" type="number" min="0" step="0.5" value="21"></div>
          <div class="field"><label><?= e($t['carried']) ?></label> <input name="carried_days" type="number" min="0" step="0.5" value="0"></div>
          <div class="field"><label><?= e($t['used']) ?></label> <input name="used_days" type="number" min="0" step="0.5" value="0"></div>
          <div class="field"><label><?= e($t['adjustment']) ?></label> <input name="adjustment_days" type="number" step="0.5" value="0"></div>
          <div class="field"><label><?= e($t['note']) ?></label> <input name="note" maxlength="255"></div> </div>
        <button class="btn btn-ghost" type="submit"><?= e($t['save']) ?></button> </form> </div>
    <div class="hr-panel">
      <h2><?= $editType ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['leave_type']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="leave_type_save"> <input type="hidden" name="id" value="<?= (int) ($editType['id'] ?? 0) ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['code']) ?> *</label> <input name="code" required maxlength="30" value="<?= e($editType['code'] ?? '') ?>"></div>
          <?php hr_title_inputs($t, 'name', $editType, 'title_field'); ?>
          <div class="field"><label><?= e($t['days']) ?> (default)</label> <input name="default_days" type="number" min="0" step="0.5"
                   value="<?= e($editType['default_days'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['color']) ?></label> <input name="color" type="color" value="<?= e($editType['color'] ?? '#c9ccd4') ?>"></div>
        </div>
        <div class="hr-check"> <input type="checkbox" name="is_paid" id="ltPaid"
                 <?= !isset($editType['is_paid']) || $editType['is_paid'] ? 'checked' : '' ?>>
          <label for="ltPaid">Paid</label> <input type="checkbox" name="is_active" id="ltActive" style="margin-inline-start:18px"
                 <?= !isset($editType['is_active']) || $editType['is_active'] ? 'checked' : '' ?>>
          <label for="ltActive"><?= e($t['active']) ?></label> </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editType): ?>
          <a class="btn btn-ghost" href="admin.php?tab=leave&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form>
      <div class="hr-table-wrap" style="margin-top:18px"><table class="hr-table">
        <thead><tr><th><?= e($t['leave_type']) ?></th><th><?= e($t['days']) ?></th>
          <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($leaveTypes as $lt): ?>
          <tr>
            <td><i style="display:inline-block;width:10px;height:10px;border-radius:3px;
                background:<?= e($lt['color']) ?>"></i>
              <b><?= e(hr_field($lt, 'name', $lang)) ?></b>
              <small style="color:var(--muted)"><?= e($lt['code']) ?></small></td>
            <td><?= e($lt['default_days']) ?></td>
            <td><?= $lt['is_active'] ? hr_badge('active') : hr_badge('cancelled') ?>
                <?= $lt['is_paid'] ? '<span class="hr-badge green">Paid</span>'
                                   : '<span class="hr-badge">Unpaid</span>' ?></td>
            <td><div class="hr-actions">
              <?php hr_edit_link('leave', (int) $lt['id'], $lang, $t, ['kind' => 'type']); ?>
              <?php hr_delete_form('leave_type_delete', (int) $lt['id'], $t); ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div> </div> </div>
  <div class="hr-panel">
    <h2><?= e($t['leave']) ?> — <?= e($t['leave_request']) ?></h2>
    <div class="hr-table-wrap"><table class="hr-table">
      <thead><tr>
        <th><?= e($t['employee']) ?></th><th><?= e($t['leave_type']) ?></th> <th><?= e($t['period']) ?></th><th><?= e($t['days']) ?></th>
        <th><?= e($t['reason']) ?></th><th><?= e($t['status']) ?></th> <th><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td><b><?= e($r['full_name']) ?></b>
            <small style="color:var(--muted)"><?= e($r['emp_code']) ?></small></td>
          <td><?= e(hr_field(['name_ku' => $r['type_ku'], 'name_ar' => $r['type_ar'],
                              'name_en' => $r['type_en']], 'name', $lang)) ?></td>
          <td><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?>
            <?= $r['half_day'] ? '(' . e($t['half_day']) . ')' : '' ?></td>
          <td><?= e(rtrim(rtrim((string) $r['days'], '0'), '.')) ?></td>
          <td><?= e($r['reason']) ?>
            <?php if (!empty($r['decision_note'])): ?>
              <small style="display:block;color:var(--muted)">
                <?= e($r['decided_by']) ?>: <?= e($r['decision_note']) ?></small>
            <?php endif; ?></td>
          <td><?= hr_badge((string) $r['status']) ?></td>
          <td>
            <?php if ($r['status'] === 'pending'): ?>
            <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="leave_decide"> <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <input name="decision_note" maxlength="500"
                     placeholder="<?= e($t['decision_note']) ?>" style="width:150px;padding:7px 10px">
              <label style="font-size:.82rem;color:var(--muted)"> <input type="checkbox" name="force" style="width:auto;accent-color:var(--red)">
                force</label>
              <button class="hr-btn-sm green" name="decision" value="approved"
                      type="submit"><?= e($t['approve']) ?></button>
              <button class="hr-btn-sm danger" name="decision" value="rejected"
                      type="submit"><?= e($t['reject']) ?></button> </form>
            <?php else: ?>
            <div class="hr-actions">
              <form class="hr-inline-form" method="post"><?= csrf_field() ?>
                <input type="hidden" name="action" value="leave_decide"> <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="hr-btn-sm" name="decision" value="pending"
                        type="submit"><?= e($t['pending']) ?></button> </form>
              <?php hr_delete_form('leave_delete', (int) $r['id'], $t); ?> </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requests): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div> </div>
<?php endif; ?>
<?php if ($tab === 'payroll' && $ready):
    $runs = hr_query('mv_hr_payroll_runs', 'SELECT * FROM mv_hr_payroll_runs ORDER BY period_year DESC, period_month DESC, id DESC');
    $runId = (int) ($_GET['run'] ?? ($runs[0]['id'] ?? 0));
    $run = null;
    foreach ($runs as $r) {
        if ((int) $r['id'] === $runId) $run = $r;
    }
    $items = $run ? hr_query('mv_hr_payroll_items', '
        SELECT i.*, e.full_name, e.code AS emp_code, e.currency AS emp_currency
        FROM mv_hr_payroll_items i
        JOIN mv_hr_employees e ON e.id = i.employee_id
        WHERE i.run_id = ? ORDER BY e.full_name', [$runId]) : [];
    $payslipId = (int) ($_GET['payslip'] ?? 0);
    $payslip = $payslipId ? hr_query_one('mv_hr_payroll_items', '
        SELECT i.*, e.full_name, e.code AS emp_code, e.email, e.hire_date, d.name_ku AS dept_ku, d.name_ar AS dept_ar, d.name_en AS dept_en,
               p.title_ku AS pos_ku, p.title_ar AS pos_ar, p.title_en AS pos_en, r.period_year, r.period_month, r.title AS run_title, r.currency AS run_currency, r.status AS run_status
        FROM mv_hr_payroll_items i
        JOIN mv_hr_employees e ON e.id = i.employee_id
        JOIN mv_hr_payroll_runs r ON r.id = i.run_id
        LEFT JOIN mv_hr_departments d ON d.id = e.department_id
        LEFT JOIN mv_hr_positions p ON p.id = e.position_id
        WHERE i.id = ?', [$payslipId]) : null;
    $compEmployeeId = (int) ($_GET['employee'] ?? ($activeEmployees[0]['id'] ?? 0));
    $components = $compEmployeeId ? hr_query('mv_hr_pay_components', '
            SELECT * FROM mv_hr_pay_components WHERE employee_id = ?
            ORDER BY kind, id', [$compEmployeeId]) : [];
    $editComp = [];
    foreach ($components as $c) {
        if ((int) $c['id'] === $editId) $editComp = $c;
    }
    $previewMonth = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
    [$pvYear, $pvMon] = array_map('intval', explode('-', $previewMonth));
?>
  <?php if ($payslip):
      $detail = json_decode((string) ($payslip['detail_json'] ?? ''), true) ?: [];
      $currency = (string) ($payslip['run_currency'] ?: 'IQD');
      $periodLabel = sprintf('%04d-%02d', $payslip['period_year'], $payslip['period_month']);
  ?>
  <div class="hr-panel hr-no-print"> <a class="hr-btn-sm" href="admin.php?tab=payroll&amp;run=<?= (int) $payslip['run_id'] ?>&amp;lang=<?= e($lang) ?>">← <?= e($t['payroll']) ?></a>
    <button class="hr-btn-sm red" type="button" data-hr-print><?= e($t['print']) ?> <?= e($t['payslip']) ?></button> </div>
  <div class="hr-payslip"> <div class="head"> <div> <p class="brand">MECHA<b>VISION</b></p>
        <h2><?= e($t['payslip']) ?></h2>
        <p><?= e($t['period']) ?>: <?= e($periodLabel) ?> · <?= e($payslip['run_title']) ?></p> </div>
      <div style="text-align:end"> <p><b><?= e($payslip['full_name']) ?></b> (<?= e($payslip['emp_code']) ?>)</p>
        <p><?= e(hr_field(['title_ku' => $payslip['pos_ku'] ?? '', 'title_ar' => $payslip['pos_ar'] ?? '',
                           'title_en' => $payslip['pos_en'] ?? ''], 'title', $lang)) ?></p>
        <p><?= e(hr_field(['name_ku' => $payslip['dept_ku'] ?? '', 'name_ar' => $payslip['dept_ar'] ?? '',
                           'name_en' => $payslip['dept_en'] ?? ''], 'name', $lang)) ?></p>
        <p><?= e($t['present_days']) ?>: <?= e($payslip['present_days']) ?> /
           <?= e($payslip['working_days']) ?> <?= e($t['working_days']) ?></p> </div> </div>
    <table>
      <tr><th><?= e($t['allowances']) ?></th><th class="num"><?= e($t['amount']) ?></th></tr>
      <tr><td><?= e($t['base_salary']) ?></td>
          <td class="num"><?= e(hr_money((float) $payslip['base_salary'], $currency)) ?></td></tr>
      <?php foreach (($detail['allowances'] ?? []) as $row): ?>
        <tr><td><?= e($row['name']) ?></td>
            <td class="num"><?= e(hr_money((float) $row['amount'], $currency)) ?></td></tr>
      <?php endforeach; ?>
      <?php if ((float) $payslip['overtime_amount'] > 0): ?>
        <tr><td><?= e($t['overtime_hours']) ?> (<?= e($payslip['overtime_hours']) ?>h)</td>
            <td class="num"><?= e(hr_money((float) $payslip['overtime_amount'], $currency)) ?></td></tr>
      <?php endif; ?>
      <?php if ((float) $payslip['bonus'] > 0): ?>
        <tr><td><?= e($t['bonus']) ?></td>
            <td class="num"><?= e(hr_money((float) $payslip['bonus'], $currency)) ?></td></tr>
      <?php endif; ?>
      <tr class="total"><td><?= e($t['gross']) ?></td>
          <td class="num"><?= e(hr_money((float) $payslip['gross'], $currency)) ?></td></tr>
    </table>
    <table>
      <tr><th><?= e($t['deductions']) ?></th><th class="num"><?= e($t['amount']) ?></th></tr>
      <?php foreach (($detail['deductions'] ?? []) as $row): ?>
        <tr><td><?= e($row['name']) ?></td>
            <td class="num">−<?= e(hr_money((float) $row['amount'], $currency)) ?></td></tr>
      <?php endforeach; ?>
      <?php if ((float) $payslip['absent_deduction'] > 0): ?>
        <tr><td><?= e($t['absent_days']) ?> (<?= e($payslip['absent_days']) ?>)</td>
            <td class="num">−<?= e(hr_money((float) $payslip['absent_deduction'], $currency)) ?></td></tr>
      <?php endif; ?>
      <?php if ((float) $payslip['tax_amount'] > 0): ?>
        <tr><td><?= e($t['tax']) ?></td>
            <td class="num">−<?= e(hr_money((float) $payslip['tax_amount'], $currency)) ?></td></tr>
      <?php endif; ?>
      <?php if ((float) $payslip['deductions_total'] + (float) $payslip['absent_deduction']
              + (float) $payslip['tax_amount'] <= 0): ?>
        <tr><td colspan="2">—</td></tr>
      <?php endif; ?>
    </table>
    <div class="net-box"> <span><?= e($t['net']) ?></span>
      <b><?= e(hr_money((float) $payslip['net'], $currency)) ?></b> </div>
    <p class="foot">Mechavision — <?= e($t['see_think_act']) ?> ·
      <?= e($t['status']) ?>: <?= e(ucfirst((string) $payslip['status'])) ?>
      <?php if (!empty($payslip['paid_at'])): ?>
        · <?= e($t['paid']) ?> <?= e(date('Y-m-d', strtotime((string) $payslip['paid_at']))) ?>
      <?php endif; ?></p> </div>
  <?php endif; ?>
  <div class="hr-grid hr-grid-2 hr-no-print"> <div class="hr-panel">
      <h2><?= e($t['run_payroll']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="payroll_run_create">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['year']) ?></label> <input name="period_year" type="number" value="<?= (int) date('Y') ?>"></div>
          <div class="field"><label><?= e($t['month']) ?></label> <select name="period_month">
              <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m ?>" <?= $m === (int) date('n') ? 'selected' : '' ?>>
                  <?= e(date('F', mktime(0, 0, 0, $m, 1))) ?></option>
              <?php endfor; ?>
            </select></div>
          <div class="field"><label><?= e($t['title_field']) ?></label> <input name="title" maxlength="160" placeholder="<?= e(date('Y-m')) ?>"></div>
          <div class="field"><label><?= e($t['currency']) ?></label> <select name="currency">
              <?= hr_enum_options(['IQD' => 'IQD', 'USD' => 'USD', 'EUR' => 'EUR'], 'IQD') ?>
            </select></div>
          <div class="field"><label><?= e($t['tax_percent']) ?></label> <input name="tax_percent" type="number" min="0" max="100" step="0.5" value="0"></div>
          <div class="field"><label><?= e($t['overtime_rate']) ?> (×)</label> <input name="overtime_rate" type="number" min="0" max="5" step="0.25" value="1.5"></div>
          <div class="field wide"><label><?= e($t['note']) ?></label> <input name="note" maxlength="500"></div> </div>
        <h3><?= e($t['bonus']) ?> (<?= e($t['employee']) ?>)</h3>
        <div class="hr-form-grid">
          <?php foreach ($activeEmployees as $e): ?>
            <div class="field"><label><?= e(hr_employee_name($e, $lang)) ?></label> <input name="bonus_<?= (int) $e['id'] ?>" type="number" min="0" step="1000" value="0"></div>
          <?php endforeach; ?> </div>
        <button class="btn btn-red" type="submit"><?= e($t['run_payroll']) ?></button> </form>
      <h3><?= e($t['payroll']) ?> — preview <?= e($previewMonth) ?></h3>
      <form class="hr-toolbar" method="get">
        <input type="hidden" name="tab" value="payroll"> <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="field narrow"><label><?= e($t['month']) ?></label> <input name="month" type="month" value="<?= e($previewMonth) ?>"></div>
        <button class="btn btn-ghost" type="submit"><?= e($t['filter']) ?></button> </form>
      <div class="hr-table-wrap"><table class="hr-table">
        <thead><tr><th><?= e($t['employee']) ?></th>
          <th class="num"><?= e($t['base_salary']) ?></th> <th class="num"><?= e($t['allowances']) ?></th> <th class="num"><?= e($t['overtime_hours']) ?></th>
          <th class="num"><?= e($t['absent_days']) ?></th> <th class="num"><?= e($t['net']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($activeEmployees as $e):
            $calc = hr_preview_payslip($e, $pvYear, $pvMon, 0, 1.5, 0, $lang); ?>
          <tr>
            <td><b><?= e(hr_employee_name($e, $lang)) ?></b></td>
            <td class="num"><?= e(hr_money($calc['base_salary'], (string) $e['currency'])) ?></td>
            <td class="num"><?= e(hr_money($calc['allowances_total'], (string) $e['currency'])) ?></td>
            <td class="num"><?= e($calc['overtime_hours']) ?>h</td>
            <td class="num"><?= e($calc['absent_days']) ?></td>
            <td class="num"><b><?= e(hr_money($calc['net'], (string) $e['currency'])) ?></b></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$activeEmployees): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table></div> </div>
    <div class="hr-panel">
      <h2><?= e($t['allowances']) ?> / <?= e($t['deductions']) ?></h2>
      <form class="hr-toolbar" method="get">
        <input type="hidden" name="tab" value="payroll"> <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="field"><label><?= e($t['employee']) ?></label>
          <?php hr_employee_select($activeEmployees, $lang, 'employee', $compEmployeeId); ?></div>
        <button class="btn btn-ghost" type="submit"><?= e($t['filter']) ?></button> </form>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="component_save"> <input type="hidden" name="id" value="<?= (int) ($editComp['id'] ?? 0) ?>">
        <input type="hidden" name="employee_id" value="<?= $compEmployeeId ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['kind']) ?></label> <select name="kind">
              <?= hr_enum_options(['allowance' => $t['allowance'], 'deduction' => $t['deduction']], $editComp['kind'] ?? 'allowance') ?>
            </select></div>
          <?php hr_title_inputs($t, 'name', $editComp, 'title_field'); ?>
          <div class="field"><label><?= e($t['amount']) ?></label> <input name="amount" type="number" min="0" step="100" required
                   value="<?= e($editComp['amount'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['start_date']) ?></label> <input name="starts_on" type="date" value="<?= e($editComp['starts_on'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['end_date']) ?></label> <input name="ends_on" type="date" value="<?= e($editComp['ends_on'] ?? '') ?>"></div>
        </div>
        <div class="hr-check"> <input type="checkbox" name="is_percent" id="compPercent"
                 <?= !empty($editComp['is_percent']) ? 'checked' : '' ?>>
          <label for="compPercent"><?= e($t['is_percent']) ?></label> <input type="checkbox" name="is_active" id="compActive" style="margin-inline-start:18px"
                 <?= !isset($editComp['is_active']) || $editComp['is_active'] ? 'checked' : '' ?>>
          <label for="compActive"><?= e($t['active']) ?></label> </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editComp): ?>
          <a class="btn btn-ghost" href="admin.php?tab=payroll&amp;employee=<?= $compEmployeeId ?>&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form>
      <div class="hr-table-wrap" style="margin-top:18px"><table class="hr-table">
        <thead><tr><th><?= e($t['kind']) ?></th><th><?= e($t['title_field']) ?></th>
          <th class="num"><?= e($t['amount']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($components as $c): ?>
          <tr>
            <td><?= $c['kind'] === 'allowance' ? '<span class="hr-badge green">' . e($t['allowance']) . '</span>'
                : '<span class="hr-badge red">' . e($t['deduction']) . '</span>' ?></td>
            <td><b><?= e(hr_field($c, 'name', $lang)) ?></b>
              <?php if (!$c['is_active']): ?><?= hr_badge('cancelled') ?><?php endif; ?></td>
            <td class="num"><?= $c['is_percent'] ? e(rtrim(rtrim((string) $c['amount'], '0'), '.')) . '%'
                : e(hr_money((float) $c['amount'])) ?></td>
            <td><div class="hr-actions">
              <?php hr_edit_link('payroll', (int) $c['id'], $lang, $t,
                  ['employee' => $compEmployeeId]); ?>
              <?php hr_delete_form('component_delete', (int) $c['id'], $t); ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$components): ?>
          <tr><td colspan="4" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table></div> </div> </div>
  <div class="hr-panel hr-no-print">
    <h2><?= e($t['payroll_run']) ?></h2>
    <div class="hr-table-wrap"><table class="hr-table">
      <thead><tr>
        <th><?= e($t['period']) ?></th><th><?= e($t['title_field']) ?></th> <th><?= e($t['employees']) ?></th><th class="num"><?= e($t['gross']) ?></th>
        <th class="num"><?= e($t['deductions']) ?></th><th class="num"><?= e($t['net']) ?></th> <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($runs as $r): ?>
        <tr <?= (int) $r['id'] === $runId ? 'style="background:rgba(232,16,46,.06)"' : '' ?>>
          <td><?= e(sprintf('%04d-%02d', $r['period_year'], $r['period_month'])) ?></td>
          <td><a href="admin.php?tab=payroll&amp;run=<?= (int) $r['id'] ?>&amp;lang=<?= e($lang) ?>"
                 style="color:var(--red2);font-weight:700"><?= e($r['title']) ?></a></td>
          <td><?= (int) $r['employees_count'] ?></td>
          <td class="num"><?= e(hr_money((float) $r['total_gross'], (string) $r['currency'])) ?></td>
          <td class="num"><?= e(hr_money((float) $r['total_deductions'], (string) $r['currency'])) ?></td>
          <td class="num"><b><?= e(hr_money((float) $r['total_net'], (string) $r['currency'])) ?></b></td>
          <td><?= hr_badge((string) $r['status']) ?></td>
          <td>
            <form method="post" style="display:flex;gap:6px;flex-wrap:wrap">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="payroll_run_status"> <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <select name="status" style="width:auto;padding:6px 10px">
                <?= hr_enum_options(['draft' => $t['draft'], 'approved' => $t['approved'],
                    'paid' => $t['paid'], 'cancelled' => 'Cancelled'], $r['status']) ?>
              </select>
              <button class="hr-btn-sm" type="submit"><?= e($t['save']) ?></button> </form>
            <?php hr_delete_form('payroll_run_delete', (int) $r['id'], $t); ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$runs): ?>
        <tr><td colspan="8" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <?php if ($run): ?>
    <h3><?= e($t['payslip']) ?> — <?= e($run['title']) ?></h3>
    <p style="margin-bottom:14px"> <button class="hr-btn-sm" type="button" data-hr-csv="hrPayTable"
              data-filename="payroll-<?= e($run['title']) ?>.csv"><?= e($t['export_csv']) ?></button>
    </p>
    <div class="hr-table-wrap"><table class="hr-table" id="hrPayTable">
      <thead><tr>
        <th><?= e($t['employee']) ?></th><th class="num"><?= e($t['base_salary']) ?></th> <th class="num"><?= e($t['allowances']) ?></th> <th class="num"><?= e($t['overtime_hours']) ?></th>
        <th class="num"><?= e($t['bonus']) ?></th> <th class="num"><?= e($t['deductions']) ?></th> <th class="num"><?= e($t['tax']) ?></th>
        <th class="num"><?= e($t['gross']) ?></th><th class="num"><?= e($t['net']) ?></th> <th><?= e($t['status']) ?></th><th class="hr-no-csv"><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($items as $i): ?>
        <tr>
          <td><b><?= e($i['full_name']) ?></b>
            <small style="color:var(--muted)"><?= e($i['emp_code']) ?></small></td>
          <td class="num"><?= e(hr_money((float) $i['base_salary'], (string) $run['currency'])) ?></td>
          <td class="num"><?= e(hr_money((float) $i['allowances_total'], (string) $run['currency'])) ?></td>
          <td class="num"><?= e($i['overtime_hours']) ?>h ·
              <?= e(hr_money((float) $i['overtime_amount'], (string) $run['currency'])) ?></td>
          <td class="num"><?= e(hr_money((float) $i['bonus'], (string) $run['currency'])) ?></td>
          <td class="num"><?= e(hr_money((float) $i['deductions_total']
              + (float) $i['absent_deduction'], (string) $run['currency'])) ?></td>
          <td class="num"><?= e(hr_money((float) $i['tax_amount'], (string) $run['currency'])) ?></td>
          <td class="num"><?= e(hr_money((float) $i['gross'], (string) $run['currency'])) ?></td>
          <td class="num"><b><?= e(hr_money((float) $i['net'], (string) $run['currency'])) ?></b></td>
          <td><?= hr_badge((string) $i['status']) ?></td>
          <td class="hr-no-csv"><div class="hr-actions">
            <a class="hr-btn-sm" href="admin.php?tab=payroll&amp;run=<?= $runId ?>&amp;payslip=<?= (int) $i['id'] ?>&amp;lang=<?= e($lang) ?>"><?= e($t['view_payslip']) ?></a>
            <?php if ($i['status'] !== 'paid'): ?>
            <form class="hr-inline-form" method="post"><?= csrf_field() ?>
              <input type="hidden" name="action" value="payslip_status"> <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
              <input type="hidden" name="run_id" value="<?= $runId ?>"> <input type="hidden" name="status" value="paid">
              <button class="hr-btn-sm green" type="submit"><?= e($t['mark_paid']) ?></button> </form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$items): ?>
        <tr><td colspan="11" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <?php endif; ?> </div>
<?php endif; ?>
<?php if ($tab === 'recruitment' && $ready):
    $openings = hr_query('mv_hr_openings', '
        SELECT o.*, d.name_ku AS dept_ku, d.name_ar AS dept_ar, d.name_en AS dept_en, (SELECT COUNT(*) FROM mv_hr_candidates c WHERE c.opening_id = o.id)
                   AS applicants
        FROM mv_hr_openings o
        LEFT JOIN mv_hr_departments d ON d.id = o.department_id
        ORDER BY o.created_at DESC');
    $candidates = hr_query('mv_hr_candidates', '
        SELECT c.*, o.title_en AS opening_en, o.title_ku AS opening_ku, o.title_ar AS opening_ar, (SELECT AVG(score) FROM mv_hr_interviews i
                 WHERE i.candidate_id = c.id AND i.score IS NOT NULL) AS avg_score, (SELECT COUNT(*) FROM mv_hr_interviews i
                 WHERE i.candidate_id = c.id) AS interview_count
        FROM mv_hr_candidates c
        LEFT JOIN mv_hr_openings o ON o.id = c.opening_id
        ORDER BY c.applied_at DESC LIMIT 300');
    $interviews = hr_query('mv_hr_interviews', '
        SELECT i.*, c.full_name AS candidate_name, e.full_name AS interviewer_name
        FROM mv_hr_interviews i
        JOIN mv_hr_candidates c ON c.id = i.candidate_id
        LEFT JOIN mv_hr_employees e ON e.id = i.interviewer_id
        ORDER BY i.scheduled_at DESC LIMIT 100');
    $pipeline = hr_pipeline_counts();
    $editKind = (string) ($_GET['kind'] ?? '');
    $editOpening = []; $editCandidate = []; $editInterview = [];
    foreach ($openings as $o) {
        if ((int) $o['id'] === $editId && $editKind === 'opening') $editOpening = $o;
    }
    foreach ($candidates as $c) {
        if ((int) $c['id'] === $editId && $editKind === 'candidate') $editCandidate = $c;
    }
    foreach ($interviews as $i) {
        if ((int) $i['id'] === $editId && $editKind === 'interview') $editInterview = $i;
    }
    $stageFilter = hr_pick($_GET['stage'] ?? '', array_keys(hr_candidate_stages()), '');
?>
  <div class="hr-panel">
    <h2><?= e($t['pipeline']) ?></h2>
    <div class="hr-pipeline">
      <?php foreach (hr_candidate_stages() as $stage => $label): ?>
      <div class="hr-stage-col">
        <h4><span><?= e($label) ?></span><span class="hr-badge"><?= (int) $pipeline[$stage] ?></span></h4>
        <?php foreach ($candidates as $c):
            if ($c['stage'] !== $stage) continue; ?>
          <div class="hr-candidate"> <b><?= e($c['full_name']) ?></b>
            <small><?= e(hr_field(['title_ku' => $c['opening_ku'] ?? '', 'title_ar' => $c['opening_ar'] ?? '', 'title_en' => $c['opening_en'] ?? ''],
                'title', $lang) ?: '—') ?></small>
            <small><span class="hr-stars"><?= e(hr_rating_stars((float) $c['rating'])) ?></span>
              · <?= e(hr_candidate_score((float) $c['rating'],
                    (float) $c['years_experience'], $c['avg_score'] !== null ? [(float) $c['avg_score']] : [])) ?>/100</small>
            <div class="hr-actions" style="margin-top:8px">
              <?php hr_edit_link('recruitment', (int) $c['id'], $lang, $t,
                  ['kind' => 'candidate']); ?>
              <?php if ($stage !== 'hired'): ?>
              <form class="hr-inline-form" method="post"
                    data-confirm="<?= e($t['hire_candidate']) ?> — <?= e($c['full_name']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="candidate_hire"> <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <button class="hr-btn-sm green" type="submit"><?= e($t['hire_candidate']) ?></button> </form>
              <?php endif; ?> </div> </div>
        <?php endforeach; ?> </div>
      <?php endforeach; ?> </div> </div>
  <div class="hr-grid hr-grid-2"> <div class="hr-panel">
      <h2><?= $editOpening ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['open_positions']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="opening_save"> <input type="hidden" name="id" value="<?= (int) ($editOpening['id'] ?? 0) ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['code']) ?> *</label> <input name="code" required maxlength="30" value="<?= e($editOpening['code'] ?? '') ?>"></div>
          <?php hr_title_inputs($t, 'title', $editOpening, 'title_field'); ?>
          <div class="field"><label><?= e($t['department']) ?></label> <select name="department_id"><option value=""><?= e($t['none']) ?></option>
              <?= hr_options($departments, fn ($d) => hr_field($d, 'name', $lang), $editOpening['department_id'] ?? null) ?></select></div>
          <div class="field"><label><?= e($t['position']) ?></label> <select name="position_id"><option value=""><?= e($t['none']) ?></option>
              <?= hr_options($positions, fn ($p) => hr_field($p, 'title', $lang), $editOpening['position_id'] ?? null) ?></select></div>
          <div class="field"><label><?= e($t['location']) ?></label> <input name="location" maxlength="140" value="<?= e($editOpening['location'] ?? 'Erbil') ?>"></div>
          <div class="field"><label><?= e($t['job_type']) ?></label> <select name="job_type">
              <?= hr_enum_options(hr_employment_types() + ['remote' => 'Remote'], $editOpening['job_type'] ?? 'full_time') ?></select></div>
          <div class="field"><label><?= e($t['openings_count']) ?></label> <input name="openings_count" type="number" min="1"
                   value="<?= e($editOpening['openings_count'] ?? 1) ?>"></div>
          <div class="field"><label><?= e($t['min_salary']) ?></label> <input name="salary_min" type="number" min="0" step="1000"
                   value="<?= e($editOpening['salary_min'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['max_salary']) ?></label> <input name="salary_max" type="number" min="0" step="1000"
                   value="<?= e($editOpening['salary_max'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['currency']) ?></label> <select name="currency">
              <?= hr_enum_options(['IQD' => 'IQD', 'USD' => 'USD', 'EUR' => 'EUR'],
                  $editOpening['currency'] ?? 'IQD') ?></select></div>
          <div class="field"><label><?= e($t['deadline']) ?></label> <input name="deadline" type="date" value="<?= e($editOpening['deadline'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['status']) ?></label> <select name="status">
              <?= hr_enum_options(['draft' => $t['draft'], 'open' => $t['open'],
                  'paused' => 'Paused', 'closed' => $t['closed'], 'filled' => 'Filled'], $editOpening['status'] ?? 'draft') ?></select></div>
          <?php hr_textarea_inputs($t, 'desc', $editOpening, 'description', 3); ?>
          <?php hr_textarea_inputs($t, 'requirements', $editOpening, 'requirements', 2); ?> </div>
        <div class="hr-check"> <input type="checkbox" name="is_public" id="openPublic"
                 <?= !isset($editOpening['is_public']) || $editOpening['is_public'] ? 'checked' : '' ?>>
          <label for="openPublic"><?= e($t['is_public']) ?></label> </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editOpening): ?>
          <a class="btn btn-ghost" href="admin.php?tab=recruitment&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form>
      <h3><?= e($t['open_positions']) ?></h3>
      <div class="hr-table-wrap"><table class="hr-table">
        <thead><tr><th><?= e($t['title_field']) ?></th><th><?= e($t['department']) ?></th>
          <th><?= e($t['candidates']) ?></th><th><?= e($t['deadline']) ?></th> <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($openings as $o): ?>
          <tr>
            <td><b><?= e(hr_field($o, 'title', $lang)) ?></b>
              <small style="color:var(--muted)"><?= e($o['code']) ?></small></td>
            <td><?= e(hr_field(['name_ku' => $o['dept_ku'] ?? '', 'name_ar' => $o['dept_ar'] ?? '',
                                'name_en' => $o['dept_en'] ?? ''], 'name', $lang) ?: '—') ?></td>
            <td><?= (int) $o['applicants'] ?> / <?= (int) $o['openings_count'] ?></td>
            <td><?= e($o['deadline'] ?: '—') ?></td>
            <td><?= hr_badge((string) $o['status']) ?></td>
            <td><div class="hr-actions">
              <?php hr_edit_link('recruitment', (int) $o['id'], $lang, $t, ['kind' => 'opening']); ?>
              <?php hr_delete_form('opening_delete', (int) $o['id'], $t); ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$openings): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table></div> </div>
    <div> <div class="hr-panel">
      <h2><?= $editCandidate ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['candidates']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="candidate_save"> <input type="hidden" name="id" value="<?= (int) ($editCandidate['id'] ?? 0) ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['full_name']) ?> *</label> <input name="full_name" required maxlength="160"
                   value="<?= e($editCandidate['full_name'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['open_positions']) ?></label> <select name="opening_id"><option value=""><?= e($t['none']) ?></option>
              <?= hr_options($openings, fn ($o) => hr_field($o, 'title', $lang), $editCandidate['opening_id'] ?? null) ?></select></div>
          <div class="field"><label><?= e($t['email']) ?></label> <input name="email" type="email" maxlength="180"
                   value="<?= e($editCandidate['email'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['phone']) ?></label> <input name="phone" maxlength="40" value="<?= e($editCandidate['phone'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['city']) ?></label> <input name="city" maxlength="100" value="<?= e($editCandidate['city'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['current_role']) ?></label> <input name="current_role" maxlength="160"
                   value="<?= e($editCandidate['current_job'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['years_experience']) ?></label> <input name="years_experience" type="number" min="0" max="60" step="0.5"
                   value="<?= e($editCandidate['years_experience'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['expected_salary']) ?></label> <input name="expected_salary" type="number" min="0" step="1000"
                   value="<?= e($editCandidate['expected_salary'] ?? 0) ?>"></div>
          <div class="field"><label><?= e($t['stage']) ?></label> <select name="stage">
              <?= hr_enum_options(hr_candidate_stages(), $editCandidate['stage'] ?? 'new') ?>
            </select></div>
          <div class="field"><label><?= e($t['rating']) ?> (0–5)</label> <div class="hr-range-row">
              <input name="rating" type="range" min="0" max="5" step="1"
                     value="<?= e($editCandidate['rating'] ?? 0) ?>" data-output="candRatingOut">
              <output id="candRatingOut"><?= e($editCandidate['rating'] ?? 0) ?></output>
            </div></div>
          <div class="field"><label><?= e($t['source']) ?></label> <select name="source">
              <?= hr_enum_options(['website' => 'Website', 'referral' => 'Referral',
                  'walk_in' => 'Walk-in', 'agency' => 'Agency', 'other' => $t['other']], $editCandidate['source'] ?? 'other') ?></select></div>
          <div class="field"><label><?= e($t['skills']) ?></label> <input name="skills" maxlength="600" value="<?= e($editCandidate['skills'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['cv_url']) ?></label> <input name="cv_url" type="url" maxlength="500"
                   value="<?= e($editCandidate['cv_url'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['portfolio_url']) ?></label> <input name="portfolio_url" type="url" maxlength="500"
                   value="<?= e($editCandidate['portfolio_url'] ?? '') ?>"></div>
          <div class="field wide"><label><?= e($t['cover_letter']) ?></label> <textarea name="cover_letter" rows="3"><?= e($editCandidate['cover_letter'] ?? '') ?></textarea></div>
          <div class="field wide"><label><?= e($t['note']) ?></label> <textarea name="notes" rows="2"><?= e($editCandidate['notes'] ?? '') ?></textarea></div>
        </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editCandidate): ?>
          <a class="btn btn-ghost" href="admin.php?tab=recruitment&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form> </div>
    <div class="hr-panel">
      <h2><?= $editInterview ? e($t['edit']) : e($t['schedule']) ?> — <?= e($t['interview']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="interview_save"> <input type="hidden" name="id" value="<?= (int) ($editInterview['id'] ?? 0) ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['candidates']) ?> *</label> <select name="candidate_id" required>
              <?= hr_options($candidates, fn ($c) => $c['full_name'], $editInterview['candidate_id'] ?? null) ?></select></div>
          <div class="field"><label><?= e($t['interviewer']) ?></label>
            <?php hr_employee_select($activeEmployees, $lang, 'interviewer_id',
                $editInterview['interviewer_id'] ?? null, true, $t['none']); ?></div>
          <div class="field"><label><?= e($t['date']) ?> *</label> <input name="scheduled_at" type="datetime-local" required
                   value="<?= $editInterview ? e(date('Y-m-d\TH:i', strtotime((string) $editInterview['scheduled_at'])))
                       : e(date('Y-m-d\TH:i', strtotime('+1 day 10:00'))) ?>"></div>
          <div class="field"><label><?= e($t['duration_min']) ?></label> <input name="duration_min" type="number" min="5" step="5"
                   value="<?= e($editInterview['duration_min'] ?? 45) ?>"></div>
          <div class="field"><label><?= e($t['mode']) ?></label> <select name="mode">
              <?= hr_enum_options(['onsite' => 'Onsite', 'phone' => 'Phone',
                  'video' => 'Video'], $editInterview['mode'] ?? 'onsite') ?></select></div>
          <div class="field"><label><?= e($t['kind']) ?></label> <select name="kind">
              <?= hr_enum_options(['screening' => 'Screening', 'technical' => 'Technical',
                  'hr' => 'HR', 'final' => 'Final', 'other' => $t['other']], $editInterview['kind'] ?? 'hr') ?></select></div>
          <div class="field"><label><?= e($t['location']) ?></label> <input name="location" maxlength="200"
                   value="<?= e($editInterview['location'] ?? 'Erbil') ?>"></div>
          <div class="field"><label><?= e($t['status']) ?></label> <select name="status">
              <?= hr_enum_options(['scheduled' => 'Scheduled', 'done' => 'Done',
                  'no_show' => 'No show', 'cancelled' => 'Cancelled', 'rescheduled' => 'Rescheduled'], $editInterview['status'] ?? 'scheduled') ?></select></div>
          <div class="field"><label><?= e($t['score']) ?> (0–10)</label> <input name="score" type="number" min="0" max="10" step="0.5"
                   value="<?= e($editInterview['score'] ?? '') ?>"></div>
          <div class="field wide"><label><?= e($t['feedback']) ?></label> <textarea name="feedback" rows="2"><?= e($editInterview['feedback'] ?? '') ?></textarea></div>
        </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editInterview): ?>
          <a class="btn btn-ghost" href="admin.php?tab=recruitment&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form> </div> </div> </div>
  <div class="hr-panel">
    <h2><?= e($t['candidates']) ?></h2>
    <form class="hr-toolbar" method="get">
      <input type="hidden" name="tab" value="recruitment"> <input type="hidden" name="lang" value="<?= e($lang) ?>">
      <div class="field narrow"><label><?= e($t['stage']) ?></label> <select name="stage"><option value=""><?= e($t['all_departments']) ?></option>
          <?= hr_enum_options(hr_candidate_stages(), $stageFilter) ?></select></div>
      <button class="btn btn-ghost" type="submit"><?= e($t['filter']) ?></button>
      <button class="btn btn-ghost" type="button" data-hr-csv="hrCandTable"
              data-filename="candidates.csv"><?= e($t['export_csv']) ?></button> </form>
    <div class="hr-table-wrap"><table class="hr-table" id="hrCandTable">
      <thead><tr>
        <th><?= e($t['full_name']) ?></th><th><?= e($t['open_positions']) ?></th> <th><?= e($t['email']) ?></th><th><?= e($t['years_experience']) ?></th>
        <th><?= e($t['rating']) ?></th><th><?= e($t['score']) ?></th> <th><?= e($t['interviews']) ?></th><th><?= e($t['applied_at']) ?></th>
        <th><?= e($t['stage']) ?></th><th class="hr-no-csv"><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($candidates as $c):
          if ($stageFilter !== '' && $c['stage'] !== $stageFilter) continue; ?>
        <tr>
          <td><b><?= e($c['full_name']) ?></b>
            <small style="display:block;color:var(--muted)"><?= e($c['skills']) ?></small></td>
          <td><?= e(hr_field(['title_ku' => $c['opening_ku'] ?? '', 'title_ar' => $c['opening_ar'] ?? '', 'title_en' => $c['opening_en'] ?? ''],
              'title', $lang) ?: '—') ?></td>
          <td><?= e($c['email']) ?><?= $c['phone'] ? '<br>' . e($c['phone']) : '' ?></td>
          <td><?= e(rtrim(rtrim((string) $c['years_experience'], '0'), '.')) ?></td>
          <td><span class="hr-stars"><?= e(hr_rating_stars((float) $c['rating'])) ?></span></td>
          <td><?= e(hr_candidate_score((float) $c['rating'],
              (float) $c['years_experience'], $c['avg_score'] !== null ? [(float) $c['avg_score']] : [])) ?>/100</td>
          <td><?= (int) $c['interview_count'] ?></td>
          <td><?= e(date('Y-m-d', strtotime((string) $c['applied_at']))) ?></td>
          <td>
            <form method="post" style="display:flex;gap:6px">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="candidate_stage"> <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <select name="stage" style="width:auto;padding:6px 10px">
                <?= hr_enum_options(hr_candidate_stages(), $c['stage']) ?>
              </select>
              <button class="hr-btn-sm" type="submit"><?= e($t['save']) ?></button> </form>
          </td>
          <td class="hr-no-csv"><div class="hr-actions">
            <?php hr_edit_link('recruitment', (int) $c['id'], $lang, $t, ['kind' => 'candidate']); ?>
            <?php if ($c['stage'] !== 'hired'): ?>
            <form class="hr-inline-form" method="post"
                  data-confirm="<?= e($t['hire_candidate']) ?> — <?= e($c['full_name']) ?>?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="candidate_hire"> <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <button class="hr-btn-sm green" type="submit"><?= e($t['hire_candidate']) ?></button> </form>
            <?php endif; ?>
            <?php hr_delete_form('candidate_delete', (int) $c['id'], $t); ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$candidates): ?>
        <tr><td colspan="10" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <h3><?= e($t['interviews']) ?></h3>
    <div class="hr-table-wrap"><table class="hr-table">
      <thead><tr>
        <th><?= e($t['date']) ?></th><th><?= e($t['candidates']) ?></th> <th><?= e($t['interviewer']) ?></th><th><?= e($t['kind']) ?></th>
        <th><?= e($t['mode']) ?></th><th><?= e($t['score']) ?></th> <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($interviews as $i): ?>
        <tr>
          <td><?= e(date('Y-m-d H:i', strtotime((string) $i['scheduled_at']))) ?>
            <small style="color:var(--muted)">(<?= (int) $i['duration_min'] ?>m)</small></td>
          <td><b><?= e($i['candidate_name']) ?></b></td>
          <td><?= e($i['interviewer_name'] ?: '—') ?></td>
          <td><?= hr_badge((string) $i['kind']) ?></td>
          <td><?= e(ucfirst((string) $i['mode'])) ?>
            <?= $i['location'] ? '· ' . e($i['location']) : '' ?></td>
          <td><?= $i['score'] !== null ? e($i['score']) . '/10' : '—' ?></td>
          <td><?= hr_badge((string) $i['status']) ?></td>
          <td><div class="hr-actions">
            <?php hr_edit_link('recruitment', (int) $i['id'], $lang, $t, ['kind' => 'interview']); ?>
            <?php hr_delete_form('interview_delete', (int) $i['id'], $t); ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$interviews): ?>
        <tr><td colspan="8" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div> </div>
<?php endif; ?>
<?php if ($tab === 'performance' && $ready):
    $reviews = hr_query('mv_hr_reviews', '
        SELECT r.*, e.full_name, rv.full_name AS reviewer_name
        FROM mv_hr_reviews r
        JOIN mv_hr_employees e ON e.id = r.employee_id
        LEFT JOIN mv_hr_employees rv ON rv.id = r.reviewer_id
        ORDER BY r.review_date DESC, r.id DESC LIMIT 100');
    $goals = hr_query('mv_hr_goals', '
        SELECT g.*, e.full_name, d.name_ku AS dept_ku, d.name_ar AS dept_ar, d.name_en AS dept_en
        FROM mv_hr_goals g
        LEFT JOIN mv_hr_employees e ON e.id = g.employee_id
        LEFT JOIN mv_hr_departments d ON d.id = g.department_id
        ORDER BY FIELD(g.status, \'in_progress\', \'not_started\', \'done\', \'missed\', \'cancelled\'), g.due_date');
    $editKind = (string) ($_GET['kind'] ?? '');
    $editReview = []; $editGoal = [];
    foreach ($reviews as $r) {
        if ((int) $r['id'] === $editId && $editKind === 'review') $editReview = $r;
    }
    foreach ($goals as $g) {
        if ((int) $g['id'] === $editId && $editKind === 'goal') $editGoal = $g;
    }
    $criteriaLabels = [ 'quality' => $t['quality'], 'productivity' => $t['productivity'], 'teamwork' => $t['teamwork'], 'communication' => $t['communication'],
        'initiative' => $t['initiative'], 'punctuality' => $t['punctuality'], ];
?>
  <div class="hr-grid hr-grid-2"> <div class="hr-panel">
      <h2><?= $editReview ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['review']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="review_save"> <input type="hidden" name="id" value="<?= (int) ($editReview['id'] ?? 0) ?>">
        <div class="hr-form-grid"> <div class="field"><label><?= e($t['employee']) ?> *</label>
            <?php hr_employee_select($activeEmployees, $lang, 'employee_id',
                $editReview['employee_id'] ?? null); ?></div>
          <div class="field"><label><?= e($t['interviewer']) ?> / Reviewer</label>
            <?php hr_employee_select($activeEmployees, $lang, 'reviewer_id',
                $editReview['reviewer_id'] ?? null, true, $t['none']); ?></div>
          <div class="field"><label><?= e($t['period']) ?></label> <input name="period_label" maxlength="80"
                   value="<?= e($editReview['period_label'] ?? date('Y') . ' H1') ?>"></div>
          <div class="field"><label><?= e($t['date']) ?></label> <input name="review_date" type="date"
                   value="<?= e($editReview['review_date'] ?? date('Y-m-d')) ?>"></div>
          <?php foreach ($criteriaLabels as $key => $label): ?>
          <div class="field"><label><?= e($label) ?> (0–5)</label> <div class="hr-range-row">
              <input name="<?= e($key) ?>" type="range" min="0" max="5" step="0.5"
                     value="<?= e($editReview[$key] ?? 3) ?>"
                     data-output="out_<?= e($key) ?>">
              <output id="out_<?= e($key) ?>"><?= e($editReview[$key] ?? 3) ?></output>
            </div></div>
          <?php endforeach; ?>
          <div class="field"><label><?= e($t['recommendation']) ?></label> <select name="recommendation">
              <?= hr_enum_options(['' => '—', 'promote' => 'Promote', 'raise' => 'Raise',
                  'keep' => 'Keep', 'train' => 'Train', 'warn' => 'Warn'], $editReview['recommendation'] ?? '') ?></select></div>
          <div class="field"><label><?= e($t['status']) ?></label> <select name="status">
              <?= hr_enum_options(['draft' => $t['draft'], 'shared' => 'Shared',
                  'acknowledged' => 'Acknowledged'], $editReview['status'] ?? 'draft') ?></select></div>
          <div class="field wide"><label><?= e($t['strengths']) ?></label> <textarea name="strengths" rows="2"><?= e($editReview['strengths'] ?? '') ?></textarea></div>
          <div class="field wide"><label><?= e($t['improvements']) ?></label> <textarea name="improvements" rows="2"><?= e($editReview['improvements'] ?? '') ?></textarea></div>
        </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editReview): ?>
          <a class="btn btn-ghost" href="admin.php?tab=performance&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form> </div>
    <div class="hr-panel">
      <h2><?= $editGoal ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['goals']) ?></h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="goal_save"> <input type="hidden" name="id" value="<?= (int) ($editGoal['id'] ?? 0) ?>">
        <div class="hr-form-grid">
          <?php hr_title_inputs($t, 'title', $editGoal, 'title_field'); ?>
          <div class="field"><label><?= e($t['employee']) ?></label>
            <?php hr_employee_select($activeEmployees, $lang, 'employee_id',
                $editGoal['employee_id'] ?? null, true, $t['none']); ?></div>
          <div class="field"><label><?= e($t['department']) ?></label> <select name="department_id"><option value=""><?= e($t['none']) ?></option>
              <?= hr_options($departments, fn ($d) => hr_field($d, 'name', $lang), $editGoal['department_id'] ?? null) ?></select></div>
          <div class="field"><label><?= e($t['target']) ?></label> <input name="target_value" type="number" step="any"
                   value="<?= e($editGoal['target_value'] ?? 100) ?>"></div>
          <div class="field"><label><?= e($t['progress']) ?> (current)</label> <input name="current_value" type="number" step="any" min="0"
                   value="<?= e($editGoal['current_value'] ?? 0) ?>"></div>
          <div class="field"><label>Unit</label> <input name="unit" maxlength="40" value="<?= e($editGoal['unit'] ?? '%') ?>"></div>
          <div class="field"><label>Weight</label> <input name="weight" type="number" step="0.5" min="0"
                   value="<?= e($editGoal['weight'] ?? 1) ?>"></div>
          <div class="field"><label><?= e($t['start_date']) ?></label> <input name="start_date" type="date" value="<?= e($editGoal['start_date'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['due_date']) ?></label> <input name="due_date" type="date" value="<?= e($editGoal['due_date'] ?? '') ?>"></div>
          <div class="field"><label><?= e($t['status']) ?></label> <select name="status">
              <?= hr_enum_options(hr_goal_statuses(), $editGoal['status'] ?? 'not_started') ?>
            </select></div>
          <div class="field wide"><label><?= e($t['description']) ?></label> <textarea name="description" rows="2"><?= e($editGoal['description'] ?? '') ?></textarea></div>
        </div>
        <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($editGoal): ?>
          <a class="btn btn-ghost" href="admin.php?tab=performance&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
        <?php endif; ?> </form> </div> </div>
  <div class="hr-panel">
    <h2><?= e($t['reviews']) ?></h2>
    <div class="hr-table-wrap"><table class="hr-table">
      <thead><tr>
        <th><?= e($t['employee']) ?></th><th><?= e($t['period']) ?></th>
        <?php foreach ($criteriaLabels as $label): ?><th><?= e($label) ?></th><?php endforeach; ?>
        <th><?= e($t['overall']) ?></th><th><?= e($t['recommendation']) ?></th> <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($reviews as $r): ?>
        <tr>
          <td><b><?= e($r['full_name']) ?></b>
            <small style="display:block;color:var(--muted)">
              <?= e($r['review_date'] ?: '') ?>
              <?= $r['reviewer_name'] ? '· ' . e($r['reviewer_name']) : '' ?></small></td>
          <td><?= e($r['period_label']) ?></td>
          <?php foreach (array_keys($criteriaLabels) as $key): ?>
            <td><?= e(rtrim(rtrim((string) $r[$key], '0'), '.')) ?></td>
          <?php endforeach; ?>
          <td><b><?= e(number_format((float) $r['overall'], 2)) ?></b>
            <span class="hr-stars"><?= e(hr_rating_stars((float) $r['overall'])) ?></span></td>
          <td><?= $r['recommendation'] ? hr_badge((string) $r['recommendation']) : '—' ?></td>
          <td><?= hr_badge((string) $r['status']) ?></td>
          <td><div class="hr-actions">
            <?php hr_edit_link('performance', (int) $r['id'], $lang, $t, ['kind' => 'review']); ?>
            <?php hr_delete_form('review_delete', (int) $r['id'], $t); ?>
          </div></td>
        </tr>
        <?php if (!empty($r['strengths']) || !empty($r['improvements'])): ?>
        <tr><td colspan="12" style="color:var(--muted);font-size:.9rem">
          <?php if (!empty($r['strengths'])): ?>
            <b style="color:#7deeb0"><?= e($t['strengths']) ?>:</b> <?= e($r['strengths']) ?>
          <?php endif; ?>
          <?php if (!empty($r['improvements'])): ?>
            · <b style="color:#ffb02e"><?= e($t['improvements']) ?>:</b> <?= e($r['improvements']) ?>
          <?php endif; ?>
        </td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (!$reviews): ?>
        <tr><td colspan="12" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <h3><?= e($t['goals']) ?></h3>
    <div class="hr-grid hr-grid-3">
      <?php foreach ($goals as $g):
          $pct = hr_goal_progress((float) $g['current_value'], (float) $g['target_value']);
          $overdue = hr_goal_overdue($g['due_date'], (string) $g['status']); ?>
      <article class="hr-card">
        <h3><?= e(hr_field($g, 'title', $lang)) ?></h3>
        <p><?= e($g['description']) ?></p>
        <p style="margin:10px 0">
          <?= hr_badge((string) $g['status']) ?>
          <?php if ($overdue): ?><span class="hr-badge red">Overdue</span><?php endif; ?>
          <?php if (!empty($g['full_name'])): ?>
            <span class="hr-badge"><?= e($g['full_name']) ?></span>
          <?php endif; ?>
          <?php if (!empty($g['due_date'])): ?>
            <span class="hr-badge amber"><?= e($t['due_date']) ?>: <?= e($g['due_date']) ?></span>
          <?php endif; ?>
        </p>
        <div class="hr-progress <?= $pct >= 100 ? 'green' : '' ?>">
          <i style="width:<?= e($pct) ?>%"></i> </div>
        <p style="margin-top:8px;color:var(--muted)">
          <?= e(rtrim(rtrim((string) $g['current_value'], '0'), '.')) ?> /
          <?= e(rtrim(rtrim((string) $g['target_value'], '0'), '.')) ?>
          <?= e($g['unit']) ?> · <b style="color:#fff"><?= e($pct) ?>%</b></p>
        <div class="hr-actions" style="margin-top:12px">
          <?php hr_edit_link('performance', (int) $g['id'], $lang, $t, ['kind' => 'goal']); ?>
          <?php hr_delete_form('goal_delete', (int) $g['id'], $t); ?> </div>
      </article>
      <?php endforeach; ?>
      <?php if (!$goals): ?><div class="hr-empty"><?= e($t['no_records']) ?></div><?php endif; ?> </div> </div>
<?php endif; ?>
<?php if ($tab === 'announcements' && $ready):
    $announcements = hr_query('mv_hr_announcements', '
        SELECT a.*, d.name_en AS dept_name_en FROM mv_hr_announcements a
        LEFT JOIN mv_hr_departments d ON d.id = a.department_id
        ORDER BY a.is_pinned DESC, a.created_at DESC');
    $row = [];
    foreach ($announcements as $a) {
        if ((int) $a['id'] === $editId) $row = $a;
    }
    $toLocal = fn ($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
?>
  <div class="hr-panel">
    <h2><?= $row ? e($t['edit']) : e($t['add_new']) ?> — <?= e($t['announcement']) ?></h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="announcement_save"> <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
      <div class="hr-form-grid">
        <?php hr_title_inputs($t, 'title', $row, 'title_field'); ?>
        <div class="field"><label><?= e($t['audience']) ?></label> <select name="audience">
            <?= hr_enum_options(['public' => $t['public'], 'staff' => $t['staff_only'],
                'department' => $t['department']], $row['audience'] ?? 'public') ?>
          </select></div>
        <div class="field"><label><?= e($t['department']) ?></label> <select name="department_id"><option value=""><?= e($t['none']) ?></option>
            <?= hr_options($departments, fn ($d) => hr_field($d, 'name', $lang), $row['department_id'] ?? null) ?></select></div>
        <div class="field"><label><?= e($t['priority']) ?></label> <select name="priority">
            <?= hr_enum_options(['normal' => 'Normal', 'important' => 'Important',
                'urgent' => 'Urgent'], $row['priority'] ?? 'normal') ?></select></div>
        <div class="field"><label><?= e($t['start_date']) ?> (publish)</label> <input name="publish_at" type="datetime-local"
                 value="<?= e($toLocal($row['publish_at'] ?? null)) ?>"></div>
        <div class="field"><label><?= e($t['end_date']) ?> (expires)</label> <input name="expires_at" type="datetime-local"
                 value="<?= e($toLocal($row['expires_at'] ?? null)) ?>"></div>
        <?php hr_textarea_inputs($t, 'body', $row, 'body', 3); ?> </div>
      <div class="hr-check"> <input type="checkbox" name="is_pinned" id="annPin"
               <?= !empty($row['is_pinned']) ? 'checked' : '' ?>>
        <label for="annPin"><?= e($t['pinned']) ?></label> <input type="checkbox" name="is_active" id="annActive" style="margin-inline-start:18px"
               <?= !isset($row['is_active']) || $row['is_active'] ? 'checked' : '' ?>>
        <label for="annActive"><?= e($t['active']) ?></label> </div>
      <button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
      <?php if ($row): ?>
        <a class="btn btn-ghost" href="admin.php?tab=announcements&amp;lang=<?= e($lang) ?>"><?= e($t['cancel']) ?></a>
      <?php endif; ?> </form> </div>
  <div class="hr-grid hr-grid-2">
    <?php foreach ($announcements as $a): ?>
    <article class="hr-card hr-announce <?= $a['priority'] === 'urgent' ? 'urgent' : '' ?>">
      <div class="meta">
        <?php if (!empty($a['is_pinned'])): ?>
          <span class="hr-badge solid"><?= e($t['pinned']) ?></span>
        <?php endif; ?>
        <?= hr_badge((string) $a['priority']) ?>
        <span class="hr-badge"><?= e($a['audience']) ?></span>
        <?= $a['is_active'] ? hr_badge('active') : hr_badge('cancelled') ?>
        <span><?= e(date('Y-m-d', strtotime((string) $a['created_at']))) ?></span> </div>
      <h3><?= e(hr_field($a, 'title', $lang)) ?></h3>
      <p><?= nl2br(e(hr_field($a, 'body', $lang))) ?></p>
      <div class="hr-actions" style="margin-top:14px">
        <?php hr_edit_link('announcements', (int) $a['id'], $lang, $t); ?>
        <?php hr_delete_form('announcement_delete', (int) $a['id'], $t); ?> </div>
    </article>
    <?php endforeach; ?>
    <?php if (!$announcements): ?>
      <div class="hr-empty"><?= e($t['no_announcements']) ?></div>
    <?php endif; ?> </div>
<?php endif; ?>
<?php if ($tab === 'org' && $ready):
    $tree = hr_org_data($lang);
    $flat = hr_org_flatten($tree);
?>
  <div class="hr-panel">
    <h2><?= e($t['org_chart']) ?></h2>
    <?php if ($tree): ?>
      <div class="hr-org" data-hr-org="<?= e(json_encode($tree, JSON_UNESCAPED_UNICODE)) ?>"></div>
    <?php else: ?>
      <div class="hr-empty"><?= e($t['no_records']) ?></div>
    <?php endif; ?> </div>
  <div class="hr-panel">
    <h2><?= e($t['employees']) ?> — <?= e($t['manager']) ?></h2>
    <div class="hr-table-wrap"><table class="hr-table">
      <thead><tr><th><?= e($t['employee']) ?></th><th><?= e($t['position']) ?></th>
        <th><?= e($t['department']) ?></th><th><?= e($t['status']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($flat as $node): ?>
        <tr>
          <td style="padding-inline-start:<?= 14 + $node['depth'] * 28 ?>px">
            <?= $node['depth'] > 0 ? '↳ ' : '' ?><b><?= e($node['name']) ?></b></td>
          <td><?= e($node['position'] ?: '—') ?></td>
          <td><?= e($node['department'] ?: '—') ?></td>
          <td><?= hr_badge((string) $node['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$flat): ?>
        <tr><td colspan="4" style="text-align:center;color:var(--muted)"><?= e($t['no_records']) ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div> </div>
<?php endif; ?>
</main> </div>
<script src="module.js"></script>
</body>
</html>
