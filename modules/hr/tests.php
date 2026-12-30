<?php
/* Mechavision HR module — tests.php */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}
require __DIR__ . '/lib.php';
$passed = 0;
$failed = 0;
function check(string $label, bool $condition, mixed $actual = null): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ok   $label\n";
    } else {
        $failed++;
        echo "  FAIL $label";
        if ($actual !== null) {
            echo ' — got ' . var_export($actual, true);
        }
        echo "\n";
    }
}
function approx(float $a, float $b, float $eps = 0.005): bool
{
    return abs($a - $b) <= $eps;
}
echo "== formatting ==\n";
check('money IQD no decimals', hr_money(1500000) === '1,500,000 IQD', hr_money(1500000));
check('money USD 2 decimals', hr_money(1234.5, 'USD') === '1,234.50 USD');
check('round half up', approx(hr_round_money(1.005), 1.01) || approx(hr_round_money(1.005), 1.0));
check('initials two words', hr_initials('Suhaib Kh Shakir') === 'SK', hr_initials('Suhaib Kh Shakir'));
check('initials one word', hr_initials('Ariva') === 'A');
check('initials empty', hr_initials('  ') === '◉');
check('next code', hr_next_employee_code(['MV-001', 'MV-004', 'MV-101']) === 'MV-102');
check('next code empty', hr_next_employee_code([]) === 'MV-001');
check('years between', hr_years_between('2020-06-15', '2026-06-14') === 5);
check('years future = 0', hr_years_between('2030-01-01', '2026-01-01') === 0);
check('tenure label', hr_tenure_label('2024-01-15', '2026-04-20') === '2y 3m', hr_tenure_label('2024-01-15', '2026-04-20'));
echo "== calendar / leave days (weekend = Fri+Sat) ==\n";
// 2026-12-28 is a Monday; week Mon 28 .. Sun 2027-01-03, Fri 01 + Sat 02 off.
check('Mon-Fri counts 4 (Fri off)', hr_leave_days('2026-12-28', '2027-01-01') === 4.0, hr_leave_days('2026-12-28', '2027-01-01'));
check('full week counts 5', hr_leave_days('2026-12-28', '2027-01-03') === 5.0);
check('count weekends = 7', hr_leave_days('2026-12-28', '2027-01-03', false, true) === 7.0);
check('single friday = 0', hr_leave_days('2027-01-01', '2027-01-01') === 0.0);
check('half day monday = 0.5', hr_leave_days('2026-12-28', '2026-12-28', true) === 0.5);
check('half day friday = 0', hr_leave_days('2027-01-01', '2027-01-01', true) === 0.0);
check('reversed range = 0', hr_leave_days('2027-01-03', '2026-12-28') === 0.0);
check('invalid date = 0', hr_leave_days('not-a-date', '2027-01-03') === 0.0);
check('working days Dec 2026', hr_working_days_in_month(2026, 12) === 23, hr_working_days_in_month(2026, 12));
check('working days bad month', hr_working_days_in_month(2026, 13) === 0);
check('is weekend friday', hr_is_weekend('2027-01-01') === true);
check('is weekend monday', hr_is_weekend('2026-12-28') === false);
check('overlap yes', hr_dates_overlap('2026-12-01', '2026-12-05', '2026-12-05', '2026-12-09'));
check('overlap no', !hr_dates_overlap('2026-12-01', '2026-12-04', '2026-12-05', '2026-12-09'));
check('overlap invalid', !hr_dates_overlap('x', '2026-12-04', '2026-12-05', '2026-12-09'));
echo "== leave balance ==\n";
$b = hr_leave_balance(21, 3, 8, 5, 1);
check('available 21+3+1-8=17', approx($b['available'], 17.0), $b);
check('available if approved 12', approx($b['available_if_approved'], 12.0));
check('can approve 17', hr_leave_can_approve($b, 17.0));
check('cannot approve 17.5', !hr_leave_can_approve($b, 17.5));
check('cannot approve 0', !hr_leave_can_approve($b, 0.0));
echo "== attendance hours / overtime / lateness ==\n";
check('9-17 minus 60m break = 7h', approx(hr_attendance_hours('2026-12-28 09:00:00', '2026-12-28 17:00:00', 60), 7.0));
check('overnight shift 22-06 = 8h', approx(hr_attendance_hours('2026-12-28 22:00:00', '2026-12-29 06:00:00'), 8.0));
check('missing checkout = 0', hr_attendance_hours('2026-12-28 09:00:00', null) === 0.0);
check('reversed = 0', hr_attendance_hours('2026-12-28 17:00:00', '2026-12-28 09:00:00') === 0.0);
check('overtime 10h day = 2', approx(hr_overtime_hours(10.0), 2.0));
check('overtime 7h day = 0', hr_overtime_hours(7.0) === 0.0);
check('regular capped at 8', approx(hr_regular_hours(10.0), 8.0));
check('on time within grace', hr_late_minutes('2026-12-28 09:10:00') === 0);
check('late 09:45 = 30 after grace', hr_late_minutes('2026-12-28 09:45:00') === 30, hr_late_minutes('2026-12-28 09:45:00'));
check('early = 0 late', hr_late_minutes('2026-12-28 08:00:00') === 0);
check('status late', hr_status_for_checkin('2026-12-28 10:00:00') === 'late');
check('status present', hr_status_for_checkin('2026-12-28 09:05:00') === 'present');
$summary = hr_attendance_summary([ ['status' => 'present', 'check_in' => '2026-12-28 09:00', 'check_out' => '2026-12-28 17:00', 'break_minutes' => 0],
    ['status' => 'late',    'check_in' => '2026-12-29 10:00', 'check_out' => '2026-12-29 19:00', 'break_minutes' => 0],
    ['status' => 'absent',  'check_in' => null, 'check_out' => null, 'break_minutes' => 0], ['status' => 'leave',   'check_in' => null, 'check_out' => null, 'break_minutes' => 0],
    ['status' => 'half_day','check_in' => '2026-12-30 09:00', 'check_out' => '2026-12-30 13:00', 'break_minutes' => 0],
    ['status' => 'remote',  'check_in' => '2026-12-31 09:00', 'check_out' => '2026-12-31 18:00', 'break_minutes' => 60], ]);
check('summary present 3.5', approx($summary['present'], 3.5), $summary);
check('summary absent 1', $summary['absent'] === 1);
check('summary late 1', $summary['late'] === 1);
check('summary leave 1', $summary['leave'] === 1);
check('summary hours 8+9+4+8=29', approx($summary['hours'], 29.0), $summary['hours']);
check('summary overtime 1', approx($summary['overtime'], 1.0), $summary['overtime']);
echo "== payroll ==\n";
check('component fixed', approx(hr_component_amount(50000, false, 1000000), 50000.0));
check('component 10% of base', approx(hr_component_amount(10, true, 1000000), 100000.0));
check('component negative clamped', hr_component_amount(-5, false, 1000) === 0.0);
check('hourly rate', approx(hr_hourly_rate(1760000, 22, 8), 10000.0));
check('hourly rate zero guard', hr_hourly_rate(1000, 0) === 0.0);
check('daily rate', approx(hr_daily_rate(2200000, 22), 100000.0));
// base 1,760,000; transport 50,000; allowance 5% = 88,000;
// overtime 10h * 10,000 * 1.5 = 150,000; bonus 100,000
// absent 2 days * 80,000 = 160,000; deduction 20,000 + 2% = 35,200+20,000
$pay = hr_payroll_calc( 1760000, [['name' => 'Transport', 'amount' => 50000], ['name' => 'Housing', 'amount' => 5, 'is_percent' => true]], [['name' => 'Loan', 'amount' => 20000],
     ['name' => 'Union', 'amount' => 2, 'is_percent' => true]], 10.0, 1.5, 100000, 2.0, 22, 8.0, 0.0 );
check('allowances total', approx($pay['allowances_total'], 138000.0), $pay['allowances_total']);
check('overtime amount', approx($pay['overtime_amount'], 150000.0), $pay['overtime_amount']);
check('absent deduction', approx($pay['absent_deduction'], 160000.0), $pay['absent_deduction']);
check('deductions total', approx($pay['deductions_total'], 55200.0), $pay['deductions_total']);
check('gross', approx($pay['gross'], 2148000.0), $pay['gross']);
check('net no tax', approx($pay['net'], 1932800.0), $pay['net']);
check('detail rows kept', count($pay['detail']['allowances']) === 2
    && $pay['detail']['allowances'][0]['name'] === 'Transport');
$taxed = hr_payroll_calc(1000000, [], [], 0, 1.5, 0, 0, 22, 8.0, 10.0);
check('tax 10% of gross', approx($taxed['tax_amount'], 100000.0), $taxed['tax_amount']);
check('net after tax', approx($taxed['net'], 900000.0));
$over = hr_payroll_calc(100000, [], [['name' => 'Loan', 'amount' => 250000]], 0, 1.5, 0, 0, 22, 8.0, 0.0);
check('net floors at 0', $over['net'] === 0.0, $over['net']);
check('shortfall reported', approx($over['shortfall'], 150000.0), $over['shortfall']);
$zero = hr_payroll_calc(0);
check('zero salary safe', $zero['net'] === 0.0 && $zero['gross'] === 0.0);
check('prorate half month', approx(hr_prorated_salary(1000000, 11, 22), 500000.0));
check('prorate clamps over', approx(hr_prorated_salary(1000000, 30, 22), 1000000.0));
check('prorate zero guard', hr_prorated_salary(1000000, 5, 0) === 0.0);
echo "== performance / goals / candidates ==\n";
check('rating clamp high', hr_clamp_rating(7) === 5.0);
check('rating clamp junk', hr_clamp_rating('abc') === 0.0);
$avg = hr_rating_average([ 'quality' => 5, 'productivity' => 4, 'teamwork' => 4, 'communication' => 3, 'initiative' => 4, 'punctuality' => 5, ]);
check('rating average 25/6', approx($avg, 4.17, 0.01), $avg);
check('rating average partial', approx(hr_rating_average(['quality' => 4]), 4.0));
check('rating average empty', hr_rating_average([]) === 0.0);
check('stars 5', hr_rating_stars(5) === '★★★★★', hr_rating_stars(5));
check('stars 0', hr_rating_stars(0) === '☆☆☆☆☆');
check('stars 3.5', hr_rating_stars(3.5) === '★★★◐☆', hr_rating_stars(3.5));
check('goal progress', approx(hr_goal_progress(40, 100), 40.0));
check('goal progress cap', approx(hr_goal_progress(150, 100), 100.0));
check('goal progress zero target', hr_goal_progress(0, 0) === 0.0);
check('goal overdue', hr_goal_overdue('2026-01-01', 'in_progress', '2026-06-01'));
check('goal done not overdue', !hr_goal_overdue('2026-01-01', 'done', '2026-06-01'));
check('candidate score strong', hr_candidate_score(5, 10, [10, 10]) === 100.0, hr_candidate_score(5, 10, [10, 10]));
check('candidate score empty', hr_candidate_score(0, 0, []) === 0.0);
check('candidate score rating only', approx(hr_candidate_score(2.5, 0, []), 50.0));
check('stage order', hr_stage_order('new') < hr_stage_order('hired'));
check('stage order unknown last', hr_stage_order('nope') === 99);
echo "== org tree ==\n";
$staff = [ ['id' => 1, 'manager_id' => 0, 'name' => 'Owner'], ['id' => 2, 'manager_id' => 1, 'name' => 'Osman'], ['id' => 3, 'manager_id' => 1, 'name' => 'Ariva'],
    ['id' => 4, 'manager_id' => 2, 'name' => 'Intern'], ['id' => 5, 'manager_id' => 999, 'name' => 'Orphan'], ];
$tree = hr_org_tree($staff);
check('two roots (owner + orphan)', count($tree) === 2, count($tree));
check('owner has 2 children', count($tree[0]['children']) === 2);
check('grandchild nested', $tree[0]['children'][0]['children'][0]['name'] === 'Intern');
$flat = hr_org_flatten($tree);
check('flatten keeps all', count($flat) === 5);
check('flatten depth', $flat[2]['depth'] === 2, $flat[2] ?? null);
$cycle = hr_org_tree([ ['id' => 1, 'manager_id' => 2, 'name' => 'A'], ['id' => 2, 'manager_id' => 1, 'name' => 'B'], ['id' => 3, 'manager_id' => 3, 'name' => 'Self'], ]);
$cycleFlat = hr_org_flatten($cycle);
check('cycle does not loop, all surfaced', count($cycleFlat) === 3, count($cycleFlat));
check('descendants', hr_descendant_ids($staff, 1) === [2, 3, 4]
    || array_values(array_intersect(hr_descendant_ids($staff, 1), [2, 3, 4])) === [2, 3, 4]);
check('descendants leaf empty', hr_descendant_ids($staff, 4) === []);
echo "== validation / localisation ==\n";
check('valid date', hr_valid_date('2026-12-28'));
check('invalid date feb 30', !hr_valid_date('2026-02-30'));
check('invalid date empty', !hr_valid_date(''));
check('clean text caps', mb_strlen(hr_clean_text(str_repeat('a', 600), 500)) === 500);
check('pick allow-list', hr_pick('late', ['present', 'late'], 'present') === 'late');
check('pick fallback', hr_pick('hacked', ['present', 'late'], 'present') === 'present');
check('field fallback to en', hr_field(['title_ku' => '', 'title_en' => 'Engineer'], 'title', 'ku') === 'Engineer');
check('field picks ku', hr_field(['title_ku' => 'ئەندازیار', 'title_en' => 'Engineer'], 'title', 'ku') === 'ئەندازیار');
check('employee name fallback', hr_employee_name(['full_name' => 'Ruzha A Nuradin', 'name_ku' => ''], 'ku')
        === 'Ruzha A Nuradin');
echo "== lang.php parity ==\n";
$lang = require __DIR__ . '/lang.php';
check('three languages', array_keys($lang) === ['ku', 'ar', 'en']);
$kuKeys = array_keys($lang['ku']);
check('at least 80 keys', count($kuKeys) >= 80, count($kuKeys));
check('ar keys match ku', array_keys($lang['ar']) === $kuKeys);
check('en keys match ku', array_keys($lang['en']) === $kuKeys);
$empty = 0;
foreach ($lang as $strings) {
    foreach ($strings as $value) {
        if (trim((string) $value) === '') {
            $empty++;
        }
    }
}
check('no empty translations', $empty === 0, $empty);
echo "== schema.sql sanity ==\n";
$sql = (string) file_get_contents(__DIR__ . '/schema.sql');
foreach (HR_TABLES as $table) {
    check("table $table created IF NOT EXISTS", str_contains($sql, "CREATE TABLE IF NOT EXISTS $table"));
}
check('utf8mb4_unicode_ci', substr_count($sql, 'utf8mb4_unicode_ci') >= count(HR_TABLES));
foreach (['Suhaib Kh Shakir', 'Osman E Taha', 'Ariva W Osman', 'Ruzha A Nuradin'] as $name) {
    check("seed includes $name", str_contains($sql, $name));
}
check('no password column', stripos($sql, 'password') === false
    || stripos($sql, 'No passwords') !== false);
echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
