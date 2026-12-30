<?php
/**
 * Mechavision Tools — CLI assertions for the pure PHP calculators in lib.php.
 * Run:  php tests.php        (exit code 0 = all pass, 1 = failures)
 * Web access is refused: these are developer tests, not a public page.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/lib.php';

$pass = 0;
$fail = 0;
$failures = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) {
        $pass++;
        echo "  ok   $name\n";
    } else {
        $fail++;
        $failures[] = $name . ($detail !== '' ? " — $detail" : '');
        echo "  FAIL $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

function approx(float $a, float $b, float $eps = 1e-6): bool
{
    return abs($a - $b) <= $eps * max(1.0, abs($a), abs($b));
}

function throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException $ex) {
        return true;
    }
}

echo "Mechavision Tools — lib.php tests\n\n";

/* ---- Registry ------------------------------------------------------ */
echo "[registry]\n";
check('24 tools registered', count(mv_tools_registry()) === 24);
check('ohm exists', mv_tool_exists('ohm'));
check('unknown tool rejected', !mv_tool_exists('nope'));
check('all categories known', array_diff(
    array_unique(array_values(mv_tools_registry())),
    ['electrical', 'mechanical', 'control', 'dev', 'design', 'network']
) === []);

/* ---- Ohm's law ----------------------------------------------------- */
echo "[ohm]\n";
$r = mv_tool_ohm(12.0, null, 4.0, null);            // V,R -> I=3, P=36
check('V,R -> I', approx($r['i'], 3.0));
check('V,R -> P', approx($r['p'], 36.0));
$r = mv_tool_ohm(null, 2.0, 10.0, null);           // I,R -> V=20
check('I,R -> V', approx($r['v'], 20.0) && approx($r['p'], 40.0));
$r = mv_tool_ohm(null, null, 9.0, 36.0);           // R,P -> I=2, V=18
check('R,P -> I,V', approx($r['i'], 2.0) && approx($r['v'], 18.0));
$r = mv_tool_ohm(24.0, null, null, 48.0);          // V,P -> I=2, R=12
check('V,P -> I,R', approx($r['i'], 2.0) && approx($r['r'], 12.0));
$r = mv_tool_ohm(null, 0.5, null, 6.0);            // I,P -> V=12
check('I,P -> V', approx($r['v'], 12.0));
check('one value throws', throws(fn() => mv_tool_ohm(12.0, null, null, null)));
check('negative throws', throws(fn() => mv_tool_ohm(-12.0, 1.0, null, null)));
check('zero R with V throws', throws(fn() => mv_tool_ohm(12.0, null, 0.0, null)));

/* ---- Divider / LED ------------------------------------------------- */
echo "[divider + led]\n";
$d = mv_tool_divider(12.0, 1000.0, 2000.0);
check('divider vout = 8V', approx($d['vout'], 8.0));
check('divider current = 4mA', approx($d['current'], 0.004));
check('divider ratio', approx($d['ratio'], 2 / 3));
check('divider solve R2', approx(mv_tool_divider_solve_r2(12.0, 1000.0, 8.0), 2000.0));
check('divider impossible target throws',
    throws(fn() => mv_tool_divider_solve_r2(12.0, 1000.0, 12.0)));
$led = mv_tool_led(5.0, 2.0, 20.0);                // (5-2)/0.02 = 150 Ω
check('LED resistor 150Ω', approx($led['r'], 150.0));
check('LED resistor power', approx($led['p_resistor'], 0.06));
check('LED nearest E12 = 150', approx($led['nearest_e12'], 150.0));
check('E12 rounds up (155 -> 180)', approx(mv_tool_nearest_e12(155.0), 180.0));
check('E12 small (0.47 -> 0.47)', approx(mv_tool_nearest_e12(0.47), 0.47));
check('LED supply <= Vf throws', throws(fn() => mv_tool_led(2.0, 2.0, 20.0)));

/* ---- Resistor codes ------------------------------------------------ */
echo "[resistor]\n";
$r = mv_tool_resistor_decode(['yellow', 'violet', 'red', 'gold']);   // 47 x100 = 4.7k ±5%
check('4-band 4.7kΩ', approx($r['ohms'], 4700.0) && approx($r['tolerance'], 5.0));
check('4-band formatted', $r['formatted'] === '4.7 kΩ', $r['formatted']);
check('4-band range', approx($r['min'], 4465.0) && approx($r['max'], 4935.0));
$r = mv_tool_resistor_decode(['brown', 'black', 'black', 'brown', 'brown']); // 100x10=1k ±1%
check('5-band 1kΩ ±1%', approx($r['ohms'], 1000.0) && approx($r['tolerance'], 1.0));
$r = mv_tool_resistor_decode(['red', 'red', 'black', 'black', 'brown', 'red']); // 220 Ω ±1% 50ppm
check('6-band 220Ω tempco 50', approx($r['ohms'], 220.0) && $r['tempco'] === 50);
$r = mv_tool_resistor_decode(['brown', 'black', 'gold', 'gold']);    // 10 x0.1 = 1 Ω
check('gold multiplier 1Ω', approx($r['ohms'], 1.0));
check('3 bands throws', throws(fn() => mv_tool_resistor_decode(['red', 'red', 'red'])));
check('gold digit throws',
    throws(fn() => mv_tool_resistor_decode(['gold', 'red', 'red', 'gold'])));
check('unknown colour throws',
    throws(fn() => mv_tool_resistor_decode(['pink', 'red', 'red', 'gold'])));
check('format MΩ', mv_tool_format_ohms(1_000_000.0) === '1 MΩ');

/* ---- Wire / battery ------------------------------------------------ */
echo "[wire + battery]\n";
$w = mv_tool_wire(12);
check('AWG12 diameter ≈2.05mm', approx($w['diameter_mm'], 2.052, 0.01), (string)$w['diameter_mm']);
check('AWG12 area ≈3.31mm²', approx($w['area_mm2'], 3.309, 0.01));
check('AWG12 ampacity 30A', approx($w['ampacity'], 30.0));
check('AWG24 ampacity 3.5A', approx(mv_tool_wire(24)['ampacity'], 3.5));
check('thicker wire = lower resistance',
    mv_tool_wire(10)['ohm_per_km'] < mv_tool_wire(20)['ohm_per_km']);
check('voltage drop positive', mv_tool_voltage_drop(12, 10.0, 5.0) > 0.4
    && mv_tool_voltage_drop(12, 10.0, 5.0) < 0.6);
check('AWG out of range throws', throws(fn() => mv_tool_wire(99)));
check('battery 2000mAh @ 500mA = 4h', approx(mv_tool_battery_hours(2000, 500), 4.0));
check('battery 85% efficiency', approx(mv_tool_battery_hours(2000, 500, 85), 3.4));
check('battery zero load throws', throws(fn() => mv_tool_battery_hours(2000, 0)));

/* ---- Torque / gear / belt ------------------------------------------ */
echo "[mechanical]\n";
$t = mv_tool_torque(10.0, null, 3000.0);           // P = 10 * 314.16 = 3141.6 W
check('torque+rpm -> power', approx($t['power_w'], 3141.59265, 1e-4));
check('power hp', approx($t['power_hp'], 3141.59265 / 745.699872, 1e-4));
$t2 = mv_tool_torque(null, $t['power_w'], 3000.0);
check('power+rpm -> torque round-trip', approx($t2['torque_nm'], 10.0, 1e-9));
$t3 = mv_tool_torque(10.0, $t['power_w'], null);
check('torque+power -> rpm round-trip', approx($t3['rpm'], 3000.0, 1e-9));
$g = mv_tool_gear(20, 60, 1800, 5.0);
check('gear ratio 3', approx($g['ratio'], 3.0));
check('gear output 600 rpm', approx($g['output_rpm'], 600.0));
check('gear output torque 15 N·m', approx($g['output_torque'], 15.0));
check('gear zero teeth throws', throws(fn() => mv_tool_gear(0, 60, 1800)));
$b = mv_tool_belt(100, 200, 400, 1450);
check('belt ratio 2', approx($b['ratio'], 2.0));
check('belt output 725 rpm', approx($b['output_rpm'], 725.0));
// L = 800 + π*150 + 10000/1600 = 800 + 471.239 + 6.25
check('belt length', approx($b['belt_length'], 1277.489, 1e-3), (string)$b['belt_length']);
check('belt wrap < 180°', $b['wrap_deg'] < 180 && $b['wrap_deg'] > 160);
check('belt centre too small throws', throws(fn() => mv_tool_belt(100, 400, 100)));

/* ---- Beam / spring ------------------------------------------------- */
echo "[beam + spring]\n";
// Steel cantilever: P=100N, L=1m, E=200GPa, I=1e-6 m4 -> δ=100/(3*200e9*1e-6)=1.667e-4 m
$beam = mv_tool_beam('cantilever_point', 100, 1.0, 200e9, 1e-6);
check('cantilever δ', approx($beam['deflection_m'], 100 / (3 * 200e9 * 1e-6), 1e-9));
check('cantilever moment', approx($beam['max_moment'], 100.0));
$ss = mv_tool_beam('simply_point', 100, 1.0, 200e9, 1e-6);
check('simply supported δ = PL³/48EI', approx($ss['deflection_m'], 100 / (48 * 200e9 * 1e-6), 1e-9));
check('simply stiffer than cantilever', $ss['deflection_m'] < $beam['deflection_m']);
$udl = mv_tool_beam('simply_udl', 1000, 2.0, 200e9, 1e-6);
check('simply UDL δ = 5wL⁴/384EI',
    approx($udl['deflection_m'], 5 * 1000 * 16 / (384 * 200e9 * 1e-6), 1e-9));
check('unknown beam throws', throws(fn() => mv_tool_beam('magic', 1, 1, 1, 1)));
check('rectangle inertia', approx(mv_tool_inertia('rectangle', 0.05, 0.1), 0.05 * 0.001 / 12, 1e-12));
check('circle inertia', approx(mv_tool_inertia('circle', 0.02), M_PI * 1.6e-7 / 64, 1e-9));
$s = mv_tool_spring(2.0, 16.0, 8.0, 79.3, 10.0);
check('spring index 8', approx($s['index'], 8.0));
check('spring rate > 0', $s['rate_n_per_mm'] > 0);
check('spring force = rate x deflection',
    approx($s['force_n'], $s['rate_n_per_mm'] * 10.0, 1e-9));
check('spring solid height', approx($s['solid_height_mm'], 20.0));
check('spring D<=d throws', throws(fn() => mv_tool_spring(16.0, 16.0, 8.0)));

/* ---- Units --------------------------------------------------------- */
echo "[units]\n";
check('1 in = 25.4 mm', approx(mv_tool_convert(1, 'length', 'in', 'mm'), 25.4));
check('100 cm = 1 m', approx(mv_tool_convert(100, 'length', 'cm', 'm'), 1.0));
check('1 lb = 0.45359237 kg', approx(mv_tool_convert(1, 'mass', 'lb', 'kg'), 0.45359237));
check('1 bar = 100 kPa', approx(mv_tool_convert(1, 'pressure', 'bar', 'kPa'), 100.0));
check('1 kWh = 3600 kJ', approx(mv_tool_convert(1, 'energy', 'kWh', 'kJ'), 3600.0));
check('0°C = 32°F', approx(mv_tool_convert(0, 'temperature', 'C', 'F'), 32.0));
check('100°C = 373.15K', approx(mv_tool_convert(100, 'temperature', 'C', 'K'), 373.15));
check('-40°C = -40°F', approx(mv_tool_convert(-40, 'temperature', 'C', 'F'), -40.0));
check('36 km/h = 10 m/s', approx(mv_tool_convert(36, 'speed', 'km/h', 'm/s'), 10.0));
check('bad unit throws', throws(fn() => mv_tool_convert(1, 'length', 'm', 'furlong')));

/* ---- PID ----------------------------------------------------------- */
echo "[pid]\n";
$pid = mv_tool_pid_sim(2.0, 1.0, 0.1, 1.0, 1.0, 1.0, 10.0, 0.005);
check('pid produces samples', count($pid['samples']) > 100);
check('pid settles near setpoint', abs($pid['steady_error']) < 0.02,
    (string)$pid['steady_error']);
check('pid overshoot sane', $pid['overshoot_pct'] >= 0 && $pid['overshoot_pct'] < 60);
$pidP = mv_tool_pid_sim(1.0, 0.0, 0.0, 1.0, 1.0, 1.0, 10.0, 0.005);
check('P-only has steady-state error', $pidP['steady_error'] > 0.3,
    (string)$pidP['steady_error']);           // y -> Kp/(1+Kp) = 0.5
check('pid bad tau throws', throws(fn() => mv_tool_pid_sim(1, 1, 0, 1, 0)));

/* ---- Subnet -------------------------------------------------------- */
echo "[subnet]\n";
$sn = mv_tool_subnet('192.168.1.130', 24);
check('/24 network', $sn['network'] === '192.168.1.0');
check('/24 broadcast', $sn['broadcast'] === '192.168.1.255');
check('/24 netmask', $sn['netmask'] === '255.255.255.0');
check('/24 usable 254', $sn['usable'] === 254 && $sn['total'] === 256);
check('/24 host range', $sn['first_host'] === '192.168.1.1'
    && $sn['last_host'] === '192.168.1.254');
$sn = mv_tool_subnet('10.0.0.5', 30);
check('/30 usable 2', $sn['usable'] === 2 && $sn['network'] === '10.0.0.4'
    && $sn['broadcast'] === '10.0.0.7');
$sn = mv_tool_subnet('172.16.5.4', 16);
check('/16 network', $sn['network'] === '172.16.0.0' && $sn['usable'] === 65534);
$sn = mv_tool_subnet('8.8.8.8', 32);
check('/32 single host', $sn['usable'] === 1 && $sn['network'] === '8.8.8.8');
check('bad IP throws', throws(fn() => mv_tool_subnet('999.1.1.1', 24)));
check('bad prefix throws', throws(fn() => mv_tool_subnet('10.0.0.1', 33)));

/* ---- Design helpers ------------------------------------------------ */
echo "[design]\n";
$a = mv_tool_aspect(1920, 1080);
check('1920x1080 = 16:9', $a['ratio_w'] === 16 && $a['ratio_h'] === 9);
$a = mv_tool_aspect(1080, 1080);
check('square = 1:1', $a['ratio_w'] === 1 && $a['ratio_h'] === 1);
check('gcd', mv_tool_gcd(48, 36) === 12 && mv_tool_gcd(7, 5) === 1);
check('contrast black/white = 21', approx(mv_tool_contrast('#000000', '#ffffff'), 21.0, 1e-6));
check('contrast same colour = 1', approx(mv_tool_contrast('#e11d2e', '#e11d2e'), 1.0));
check('contrast symmetric',
    approx(mv_tool_contrast('#123456', '#fedcba'), mv_tool_contrast('#fedcba', '#123456')));
check('bad hex throws', throws(fn() => mv_tool_contrast('#xyz', '#fff')));
check('entropy 16 chars / 62 charset',
    approx(mv_tool_password_entropy(16, 62), 16 * log(62, 2), 1e-9));

/* ---- DB helpers degrade gracefully (no DB in CLI test) ------------- */
echo "[db graceful]\n";
check('enabled map all true without DB',
    count(array_filter(mv_tools_enabled_map())) === 24);
check('history save returns null without DB',
    mv_tool_history_save('ohm', 'V=12 I=3', 'en') === null);
check('history recent empty without DB', mv_tool_history_recent() === []);
check('history stats zero without DB', mv_tool_history_stats()['total'] === 0);
check('set_enabled false without DB', mv_tool_set_enabled('ohm', false) === false);

/* ---- Language file parity ------------------------------------------ */
echo "[lang]\n";
$lang = require __DIR__ . '/lang.php';
check('ku/ar/en present', isset($lang['ku'], $lang['ar'], $lang['en']));
check('100+ keys', count($lang['en']) >= 100, (string)count($lang['en']));
check('key parity ku=en',
    array_keys($lang['ku']) === array_keys($lang['en']));
check('key parity ar=en',
    array_keys($lang['ar']) === array_keys($lang['en']));
$empty = 0;
foreach ($lang as $strings) {
    foreach ($strings as $v) if (trim($v) === '') $empty++;
}
check('no empty translations', $empty === 0);
foreach (array_keys(mv_tools_registry()) as $id) {
    if (!isset($lang['en']["tool_$id"], $lang['en']["tool_{$id}_desc"])) {
        check("lang has tool_$id", false);
    }
}
check('every tool has name+desc keys', true);

echo "\n$pass passed, $fail failed\n";
if ($fail > 0) {
    echo "Failures:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
exit(0);
