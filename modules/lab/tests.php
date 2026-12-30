<?php
/**
 * Mechavision Lab — CLI tests for the pure math in lib.php.
 * Usage: php modules/lab/tests.php   (exit code 0 = all passed)
 * No database needed: lib.php pure functions are standalone.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/lib.php';

$pass = 0;
$fail = 0;
function ok(bool $cond, string $name): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  ok   {$name}\n";
    } else {
        $fail++;
        echo "  FAIL {$name}\n";
    }
}
function near(float $a, float $b, float $eps = 1e-6): bool
{
    return abs($a - $b) <= $eps;
}

echo "== Robot arm FK/IK ==\n";
// FK: straight arm along +x
$fk = lab_fk([0.0, 0.0], [100.0, 80.0]);
ok(near($fk['x'], 180.0) && near($fk['y'], 0.0), 'FK straight arm reaches (180,0)');
// FK: first link up, second relative -90deg => EE at (80,100)
$fk = lab_fk([M_PI / 2, -M_PI / 2], [100.0, 80.0]);
ok(near($fk['x'], 80.0, 1e-9) && near($fk['y'], 100.0, 1e-9), 'FK bent arm EE (80,100)');
ok(count($fk['joints']) === 3, 'FK returns base + 2 joints');

// IK round-trip: solve then FK must land on the target (both elbows)
foreach ([true, false] as $up) {
    foreach ([[120.0, 60.0], [50.0, 130.0], [-40.0, 90.0], [0.0, 180.0]] as [$x, $y]) {
        $sol = lab_ik_2link($x, $y, 150.0, 120.0, $up);
        $back = lab_fk([$sol['a1'], $sol['a2']], [150.0, 120.0]);
        ok($sol['ok'] && near($back['x'], $x, 1e-6) && near($back['y'], $y, 1e-6),
            'IK round-trip ' . ($up ? 'elbow-up' : 'elbow-down') . " to ({$x},{$y})");
    }
}
// Elbow sign: elbow-up gives negative relative a2, elbow-down positive
ok(lab_ik_2link(150, 80, 150, 120, true)['a2'] < 0, 'elbow-up => a2 < 0');
ok(lab_ik_2link(150, 80, 150, 120, false)['a2'] > 0, 'elbow-down => a2 > 0');
// Full extension: target at exactly l1+l2
$sol = lab_ik_2link(270, 0, 150, 120, true);
ok($sol['ok'] && near($sol['a2'], 0.0, 1e-9), 'full extension a2 = 0');
// Unreachable: clamped, not ok, FK lands on clamped point, no NaN
$sol = lab_ik_2link(1000, 0, 150, 120, true);
$back = lab_fk([$sol['a1'], $sol['a2']], [150, 120]);
ok(!$sol['ok'] && $sol['clamped'] && near($back['x'], 270.0, 1e-6)
    && is_finite($sol['a1']) && is_finite($sol['a2']), 'unreachable target clamped to reach');
// Inside inner radius (l1 != l2): clamped outward
$sol = lab_ik_2link(5, 0, 150, 120, true);
ok(!$sol['ok'] && $sol['clamped'] && near(hypot($sol['x'], $sol['y']), 30.0, 1e-9),
    'target inside inner radius clamped to |l1-l2|');
// Reachability + workspace
ok(lab_is_reachable(270, 0, 150, 120) && !lab_is_reachable(271, 0, 150, 120),
    'reachability boundary');
ok(near(lab_workspace_area(150, 120), M_PI * (270 ** 2 - 30 ** 2), 1e-6),
    'workspace annulus area');
ok(near(lab_manipulability(150, 120, M_PI / 2), 150 * 120, 1e-9)
    && near(lab_manipulability(150, 120, 0.0), 0.0), 'manipulability max/singular');

// 3-link IK with tool orientation: FK of solution hits target + angle
$sol = lab_ik_3link(200, 120, 0.0, 150, 120, 80, true);
$back = lab_fk([$sol['a1'], $sol['a2'], $sol['a3']], [150, 120, 80]);
ok($sol['ok'] && near($back['x'], 200, 1e-6) && near($back['y'], 120, 1e-6)
    && near(lab_norm_angle($back['angle']), 0.0, 1e-9),
    '3-link IK hits target with horizontal tool');
$sol = lab_ik_3link(100, 150, -M_PI / 2, 150, 120, 80, false);
$back = lab_fk([$sol['a1'], $sol['a2'], $sol['a3']], [150, 120, 80]);
ok(near($back['x'], 100, 1e-6) && near($back['y'], 150, 1e-6)
    && near(lab_norm_angle($back['angle']), -M_PI / 2, 1e-9),
    '3-link IK tool pointing down');

// Joint limits
ok(lab_joint_violations([lab_rad(10), lab_rad(200)], [[-180, 180], [-150, 150]]) === [1],
    'joint limit violation detected');
ok(lab_joint_violations([0.0, 0.0], [[-180, 180], [-150, 150]]) === [],
    'joint limits satisfied');
ok(near(lab_norm_angle(3 * M_PI), M_PI) && near(lab_norm_angle(-3 * M_PI), M_PI),
    'angle normalisation');

echo "== Camera optics / FOV ==\n";
// 50mm on full frame: HFOV = 2*atan(36/100) = 39.6deg (known value)
ok(near(lab_fov_deg(50, 36), 39.5978, 0.001), 'HFOV 50mm full-frame = 39.6°');
ok(near(lab_fov_deg(50, 24), 26.9915, 0.001), 'VFOV 50mm full-frame = 27.0°');
// focal <-> fov are inverses
ok(near(lab_focal_for_fov(lab_fov_deg(8, 6.287), 6.287), 8.0, 1e-9),
    'focal_for_fov inverts fov_deg');
$fov = lab_fov_set(8, 6.287, 4.712);
ok($fov['d'] > $fov['h'] && $fov['h'] > $fov['v'], 'diagonal > horizontal > vertical FOV');
// Coverage: 90deg HFOV at 5m covers 10m wide
$cov = lab_coverage(5, 90, 90);
ok(near($cov['w'], 10.0, 1e-9) && near($cov['h'], 10.0, 1e-9), 'coverage 90° @5m = 10m');
// GSD + pixels on target + resolution needed are consistent
ok(near(lab_gsd_mm(10, 1000), 10.0), 'GSD 10m/1000px = 10mm/px');
ok(near(lab_pixels_on_target(0.5, 10, 1920), 96.0), '0.5m target in 10m @1920px = 96px');
ok(lab_resolution_needed(0.5, 10, 96) === 1920, 'resolution needed inverts pixels_on_target');
ok(lab_fov_deg(0, 36) === 0.0 && lab_focal_for_fov(180, 36) === 0.0, 'degenerate optics guarded');
ok(count(lab_sensor_presets()) >= 5, 'sensor presets present');

echo "== Detection metrics ==\n";
$prf = lab_prf(80, 20, 20);
ok(near($prf['precision'], 0.8) && near($prf['recall'], 0.8) && near($prf['f1'], 0.8),
    'PRF symmetric case');
$prf = lab_prf(90, 10, 30);
ok(near($prf['precision'], 0.9) && near($prf['recall'], 0.75)
    && near($prf['f1'], 2 * 0.9 * 0.75 / 1.65, 1e-12), 'PRF asymmetric case');
ok(lab_prf(0, 0, 0) === ['precision' => 0.0, 'recall' => 0.0, 'f1' => 0.0],
    'PRF zero counts guarded');
// IoU: identical, disjoint, half-overlap known value 1/3, contained
ok(near(lab_iou([0, 0, 10, 10], [0, 0, 10, 10]), 1.0), 'IoU identical = 1');
ok(near(lab_iou([0, 0, 10, 10], [20, 20, 10, 10]), 0.0), 'IoU disjoint = 0');
ok(near(lab_iou([0, 0, 100, 100], [50, 50, 100, 100]), 2500 / 17500, 1e-12),
    'IoU offset boxes = 1/7 ≈ 0.143');
ok(near(lab_iou([0, 0, 10, 10], [0, 0, 5, 10]), 0.5), 'IoU contained half = 0.5');
// AP-lite: perfect detector AP=1; PR points envelope
$pts = lab_pr_points([
    ['score' => 0.9, 'tp' => true], ['score' => 0.8, 'tp' => true],
    ['score' => 0.7, 'tp' => true], ['score' => 0.6, 'tp' => true],
], 4);
ok(near(lab_ap_lite($pts), 1.0, 1e-12), 'AP perfect detector = 1');
// One FP first, then all TP: precision envelope = 4/5 at full recall... AP = 0.8
$pts = lab_pr_points([
    ['score' => 0.95, 'tp' => false], ['score' => 0.9, 'tp' => true],
    ['score' => 0.8, 'tp' => true], ['score' => 0.7, 'tp' => true],
    ['score' => 0.6, 'tp' => true],
], 4);
ok(near(lab_ap_lite($pts), 0.8, 1e-12), 'AP with leading FP = 0.8');
ok(near(lab_map_lite([0.8, 0.6, 1.0]), 0.8, 1e-12), 'mAP-lite mean of class APs');
ok(lab_ap_lite([]) === 0.0 && lab_map_lite([]) === 0.0, 'AP/mAP empty guarded');
// Greedy matching: duplicate detection of same GT counts once
$m = lab_match_detections(
    [['box' => [0, 0, 10, 10], 'score' => 0.9],
     ['box' => [0, 0, 10, 10], 'score' => 0.8],
     ['box' => [50, 50, 10, 10], 'score' => 0.7]],
    [[0, 0, 10, 10], [100, 100, 10, 10]],
    0.5
);
ok($m['tp'] === 1 && $m['fp'] === 2 && $m['fn'] === 1, 'greedy matching TP/FP/FN');
// Higher score wins the GT even if listed second
$m = lab_match_detections(
    [['box' => [1, 1, 10, 10], 'score' => 0.6],
     ['box' => [0, 0, 10, 10], 'score' => 0.9]],
    [[0, 0, 10, 10]],
    0.5
);
ok($m['matches'] === [1 => 0], 'highest score matched first');

echo "== Sensors / thresholds ==\n";
ok(lab_threshold_status(50, null, 70, null, 85) === 'normal', 'threshold normal');
ok(lab_threshold_status(70, null, 70, null, 85) === 'warn', 'threshold warn at boundary');
ok(lab_threshold_status(85, null, 70, null, 85) === 'critical', 'threshold critical at boundary');
ok(lab_threshold_status(20, 25, 65, 15, 80) === 'warn', 'threshold low-side warn');
ok(lab_threshold_status(10, 25, 65, 15, 80) === 'critical', 'threshold low-side critical');
ok(lab_threshold_status(46, 25, 65, 15, 80) === 'normal', 'threshold inside band normal');
// Simulator: deterministic + bounded near base±amp
$a = lab_sensor_simulate(123.4, 58, 9, 1);
$b = lab_sensor_simulate(123.4, 58, 9, 1);
ok($a === $b, 'sensor simulator deterministic');
$bounded = true;
for ($i = 0; $i < 500; $i++) {
    $v = lab_sensor_simulate($i * 0.7, 58, 9, 2);
    if ($v < 58 - 9 * 1.6 || $v > 58 + 9 * 1.6) {
        $bounded = false;
        break;
    }
}
ok($bounded, 'sensor simulator stays near base ± amp');
$st = lab_stats([1, 2, 3, 4, 5]);
ok($st['n'] === 5 && near($st['mean'], 3.0) && near($st['min'], 1.0)
    && near($st['max'], 5.0) && near($st['std'], sqrt(2.0), 1e-12), 'stats mean/min/max/std');

echo "== Annotation boxes ==\n";
$v = lab_validate_box(['label' => 'car', 'x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4]);
ok($v['ok'] && near($v['box']['x'], 0.1), 'valid box passes');
// Dragged backwards (negative w/h) flips origin
$v = lab_validate_box(['label' => 'car', 'x' => 0.4, 'y' => 0.6, 'w' => -0.3, 'h' => -0.4]);
ok($v['ok'] && near($v['box']['x'], 0.1) && near($v['box']['y'], 0.2)
    && near($v['box']['w'], 0.3), 'negative-size box normalised');
// Clamped to image bounds
$v = lab_validate_box(['label' => 'car', 'x' => 0.9, 'y' => 0.9, 'w' => 0.5, 'h' => 0.5]);
ok($v['ok'] && near($v['box']['w'], 0.1) && near($v['box']['h'], 0.1),
    'box clamped to image bounds');
ok(!lab_validate_box(['label' => '', 'x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5])['ok'],
    'empty label rejected');
ok(!lab_validate_box(['label' => 'x', 'x' => 0, 'y' => 0, 'w' => 0.001, 'h' => 0.5])['ok'],
    'too-small box rejected');
// COCO + YOLO conversions round-trip
$box = ['label' => 'car', 'x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4];
$coco = lab_box_to_coco($box, 1000, 500, 1, 1, 2);
ok($coco['bbox'] === [100.0, 100.0, 300.0, 200.0] && near($coco['area'], 60000.0),
    'COCO bbox in pixels');
$yolo = lab_box_to_yolo($box, 2);
ok($yolo === '2 0.250000 0.400000 0.300000 0.400000', 'YOLO line centre format');
$back = lab_yolo_to_box($yolo, ['person', 'helmet', 'car']);
ok($back !== null && $back['label'] === 'car' && near($back['x'], 0.1, 1e-9)
    && near($back['y'], 0.2, 1e-9), 'YOLO round-trip');
ok(lab_yolo_to_box('garbage', []) === null, 'bad YOLO line rejected');

echo "== Calibration helpers ==\n";
ok(lab_inner_corners(9, 6) === ['cols' => 8, 'rows' => 5], 'inner corners 9x6 -> 8x5');
$pts = lab_checkerboard_points(9, 6, 25.0);
ok(count($pts) === 40 && $pts[0] === [0.0, 0.0, 0.0]
    && $pts[39] === [175.0, 100.0, 0.0], 'checkerboard object points grid (mm)');
ok(near(lab_reprojection_rms([0.3, 0.4]), sqrt((0.09 + 0.16) / 2), 1e-12),
    'reprojection RMS');
ok(lab_reprojection_rms([]) === 0.0, 'RMS empty guarded');

echo "== i18n + sample data ==\n";
foreach (['ku', 'ar', 'en'] as $lang) {
    $s = lab_strings($lang);
    ok(count($s) >= 80, "lang {$lang} has 80+ keys (" . count($s) . ')');
}
$ku = array_keys(lab_strings('ku'));
$ar = array_keys(lab_strings('ar'));
$en = array_keys(lab_strings('en'));
ok($ku === $ar && $ar === $en, 'ku/ar/en key sets identical');
ok(lab_t('ku', 'no_such_key_xyz') === 'no_such_key_xyz', 'missing key falls back to key');
ok(lab_field(['name_ku' => '', 'name_en' => 'Arm'], 'name', 'ku') === 'Arm',
    'field falls back to English');
foreach (['lab_sample_models', 'lab_sample_datasets', 'lab_sample_demos', 'lab_sample_sensors'] as $fn) {
    $rows = $fn();
    $flagged = array_reduce($rows, fn($c, $r) => $c && !empty($r['_sample']), true);
    ok($rows !== [] && $flagged, "{$fn} non-empty + flagged sample");
}
ok(lab_human_count(118287) === '118.3k' && lab_human_count(1281167) === '1.28M'
    && lab_human_count(80) === '80', 'human count formatting');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
