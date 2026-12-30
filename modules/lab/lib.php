<?php
/**
 * Mechavision Lab — library.
 *
 * Two halves:
 *  1. Pure math (no DB, no globals): robot-arm FK/IK, camera FOV / GSD,
 *     detection metrics (precision/recall/F1, IoU, AP-lite, mAP-lite),
 *     sensor threshold checks and a deterministic sensor simulator,
 *     annotation-box validation and COCO/YOLO conversion, checkerboard
 *     geometry. module.js mirrors this math so the browser and the server
 *     agree; tests.php asserts the numbers.
 *  2. DB readers (prepared statements only) that degrade gracefully:
 *     when the mv_lab_* tables do not exist yet they return the built-in
 *     sample rows, clearly flagged with '_sample' => true, so the public
 *     hub still renders and never pretends sample data is live data.
 *
 * This file does NOT include includes/functions.php itself; pages include
 * that first (for e(), current_lang(), db(), table_exists(), csrf_*()).
 * Pure functions work standalone, which is what tests.php relies on.
 */

declare(strict_types=1);

/* ------------------------------------------------------------------ i18n */

function lab_strings(string $lang): array
{
    static $all = null;
    if ($all === null) {
        $all = require __DIR__ . '/lang.php';
    }
    return $all[$lang] ?? $all['en'];
}

/** Translate one lab key; falls back to English, then to the key itself. */
function lab_t(string $lang, string $key): string
{
    $s = lab_strings($lang);
    if (isset($s[$key])) {
        return $s[$key];
    }
    $en = lab_strings('en');
    return $en[$key] ?? $key;
}

/** Pick a *_ku / *_ar / *_en column with English fallback. */
function lab_field(array $row, string $base, string $lang): string
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    if ($v === '') {
        $v = trim((string)($row[$base . '_en'] ?? ''));
    }
    if ($v === '') {
        $v = trim((string)($row[$base . '_ku'] ?? ''));
    }
    return $v;
}

/* ------------------------------------------------------- robot arm: FK/IK
 *
 * Planar arm, angles in radians measured from the +x axis, lengths in
 * arbitrary units (the UI uses cm-like units). Joint angles are RELATIVE
 * (each joint rotates relative to the previous link), which is how real
 * serial arms and the sliders in the UI behave.
 */

/**
 * Forward kinematics.
 * @param float[] $angles relative joint angles (rad), one per link
 * @param float[] $lengths link lengths, same count
 * @return array{joints: array<int,array{x:float,y:float}>, x:float, y:float, angle:float}
 *         joints[0] is the base (0,0); joints[i+1] is the end of link i.
 */
function lab_fk(array $angles, array $lengths): array
{
    $joints = [['x' => 0.0, 'y' => 0.0]];
    $x = 0.0;
    $y = 0.0;
    $heading = 0.0;
    $n = min(count($angles), count($lengths));
    for ($i = 0; $i < $n; $i++) {
        $heading += (float)$angles[$i];
        $x += (float)$lengths[$i] * cos($heading);
        $y += (float)$lengths[$i] * sin($heading);
        $joints[] = ['x' => $x, 'y' => $y];
    }
    return ['joints' => $joints, 'x' => $x, 'y' => $y, 'angle' => $heading];
}

/** Reachable annulus radii for a 2-link arm: [inner, outer]. */
function lab_reach_range(float $l1, float $l2): array
{
    return [abs($l1 - $l2), $l1 + $l2];
}

function lab_is_reachable(float $x, float $y, float $l1, float $l2, float $eps = 1e-9): bool
{
    [$inner, $outer] = lab_reach_range($l1, $l2);
    $r = hypot($x, $y);
    return $r <= $outer + $eps && $r >= $inner - $eps;
}

/**
 * Pull a target into the reachable annulus (used when the user drags the
 * target outside the workspace: the arm reaches as far as it can instead
 * of producing NaN angles).
 * @return array{x:float,y:float,clamped:bool}
 */
function lab_clamp_target(float $x, float $y, float $l1, float $l2): array
{
    [$inner, $outer] = lab_reach_range($l1, $l2);
    $r = hypot($x, $y);
    if ($r < 1e-12) {
        // Target at the base: direction is undefined; park at inner radius.
        return ['x' => $inner, 'y' => 0.0, 'clamped' => $inner > 0.0];
    }
    if ($r > $outer) {
        $s = $outer / $r;
        return ['x' => $x * $s, 'y' => $y * $s, 'clamped' => true];
    }
    if ($r < $inner) {
        $s = $inner / $r;
        return ['x' => $x * $s, 'y' => $y * $s, 'clamped' => true];
    }
    return ['x' => $x, 'y' => $y, 'clamped' => false];
}

/**
 * Analytic 2-link inverse kinematics (law of cosines).
 * @param bool $elbowUp true = elbow above the base→target line.
 * @return array{ok:bool, clamped:bool, a1:float, a2:float, x:float, y:float}
 *         a1/a2 are relative joint angles; x/y is the (possibly clamped)
 *         target actually solved for.
 */
function lab_ik_2link(float $x, float $y, float $l1, float $l2, bool $elbowUp = true): array
{
    if ($l1 <= 0 || $l2 <= 0) {
        return ['ok' => false, 'clamped' => false, 'a1' => 0.0, 'a2' => 0.0, 'x' => $x, 'y' => $y];
    }
    $reachable = lab_is_reachable($x, $y, $l1, $l2);
    $t = lab_clamp_target($x, $y, $l1, $l2);
    $x = $t['x'];
    $y = $t['y'];
    $r2 = $x * $x + $y * $y;
    // cos of the interior elbow angle, clamped against float drift.
    $cosElbow = ($r2 - $l1 * $l1 - $l2 * $l2) / (2.0 * $l1 * $l2);
    $cosElbow = max(-1.0, min(1.0, $cosElbow));
    $a2 = acos($cosElbow);
    if ($elbowUp) {
        $a2 = -$a2;
    }
    $a1 = atan2($y, $x) - atan2($l2 * sin($a2), $l1 + $l2 * cos($a2));
    return [
        'ok' => $reachable,
        'clamped' => $t['clamped'],
        'a1' => lab_norm_angle($a1),
        'a2' => lab_norm_angle($a2),
        'x' => $x,
        'y' => $y,
    ];
}

/**
 * 3-link IK with a desired end-effector orientation: the wrist centre is
 * the target pulled back along the tool direction by l3, then the first
 * two links solve for the wrist and the third joint takes the remainder.
 * @return array{ok:bool,clamped:bool,a1:float,a2:float,a3:float,wx:float,wy:float}
 */
function lab_ik_3link(
    float $x, float $y, float $toolAngle,
    float $l1, float $l2, float $l3,
    bool $elbowUp = true
): array {
    $wx = $x - $l3 * cos($toolAngle);
    $wy = $y - $l3 * sin($toolAngle);
    $sol = lab_ik_2link($wx, $wy, $l1, $l2, $elbowUp);
    $a3 = lab_norm_angle($toolAngle - $sol['a1'] - $sol['a2']);
    return [
        'ok' => $sol['ok'],
        'clamped' => $sol['clamped'],
        'a1' => $sol['a1'],
        'a2' => $sol['a2'],
        'a3' => $a3,
        'wx' => $sol['x'],
        'wy' => $sol['y'],
    ];
}

/** Normalise an angle to (-pi, pi]. */
function lab_norm_angle(float $a): float
{
    while ($a > M_PI) {
        $a -= 2.0 * M_PI;
    }
    while ($a <= -M_PI) {
        $a += 2.0 * M_PI;
    }
    return $a;
}

function lab_deg(float $rad): float
{
    return $rad * 180.0 / M_PI;
}

function lab_rad(float $deg): float
{
    return $deg * M_PI / 180.0;
}

/**
 * Check relative joint angles against per-joint limits (degrees in the UI).
 * @param float[] $anglesRad
 * @param array<int,array{0:float,1:float}> $limitsDeg [min,max] per joint
 * @return int[] indexes of joints outside their limits
 */
function lab_joint_violations(array $anglesRad, array $limitsDeg): array
{
    $bad = [];
    foreach ($anglesRad as $i => $a) {
        if (!isset($limitsDeg[$i])) {
            continue;
        }
        $d = lab_deg((float)$a);
        if ($d < $limitsDeg[$i][0] - 1e-9 || $d > $limitsDeg[$i][1] + 1e-9) {
            $bad[] = $i;
        }
    }
    return $bad;
}

/** Workspace area of a 2-link arm (annulus), same units^2 as lengths. */
function lab_workspace_area(float $l1, float $l2): float
{
    [$inner, $outer] = lab_reach_range($l1, $l2);
    return M_PI * ($outer * $outer - $inner * $inner);
}

/**
 * Simple manipulability proxy for a 2-link arm: |det(J)| = l1*l2*|sin(a2)|.
 * Zero at full extension / full fold (singularities).
 */
function lab_manipulability(float $l1, float $l2, float $a2): float
{
    return abs($l1 * $l2 * sin($a2));
}

/* ---------------------------------------------------------- camera optics
 *
 * Thin-lens pinhole model. FOV = 2*atan(sensor_dim / (2*focal)).
 * All lengths in mm unless the name says otherwise.
 */

/** Field of view in degrees for one sensor dimension. */
function lab_fov_deg(float $focalMm, float $sensorMm): float
{
    if ($focalMm <= 0 || $sensorMm <= 0) {
        return 0.0;
    }
    return lab_deg(2.0 * atan($sensorMm / (2.0 * $focalMm)));
}

/** Focal length (mm) needed for a desired FOV over a sensor dimension. */
function lab_focal_for_fov(float $fovDeg, float $sensorMm): float
{
    if ($fovDeg <= 0 || $fovDeg >= 180 || $sensorMm <= 0) {
        return 0.0;
    }
    return $sensorMm / (2.0 * tan(lab_rad($fovDeg) / 2.0));
}

/**
 * Full FOV set for a sensor.
 * @return array{h:float,v:float,d:float} degrees
 */
function lab_fov_set(float $focalMm, float $sensorW, float $sensorH): array
{
    return [
        'h' => lab_fov_deg($focalMm, $sensorW),
        'v' => lab_fov_deg($focalMm, $sensorH),
        'd' => lab_fov_deg($focalMm, hypot($sensorW, $sensorH)),
    ];
}

/** Width/height (m) covered at a distance, from FOV. */
function lab_coverage(float $distanceM, float $hfovDeg, float $vfovDeg): array
{
    return [
        'w' => 2.0 * $distanceM * tan(lab_rad($hfovDeg) / 2.0),
        'h' => 2.0 * $distanceM * tan(lab_rad($vfovDeg) / 2.0),
    ];
}

/** Ground sample distance: mm of scene per pixel, horizontally. */
function lab_gsd_mm(float $coverageWidthM, int $imageWidthPx): float
{
    if ($imageWidthPx <= 0) {
        return 0.0;
    }
    return $coverageWidthM * 1000.0 / $imageWidthPx;
}

/** How many pixels wide a target of $targetM metres appears. */
function lab_pixels_on_target(float $targetM, float $coverageWidthM, int $imageWidthPx): float
{
    if ($coverageWidthM <= 0) {
        return 0.0;
    }
    return $targetM / $coverageWidthM * $imageWidthPx;
}

/** Image width (px) needed so a target gets at least $wantPx pixels. */
function lab_resolution_needed(float $targetM, float $coverageWidthM, float $wantPx): int
{
    if ($targetM <= 0 || $coverageWidthM <= 0) {
        return 0;
    }
    return (int)ceil($wantPx * $coverageWidthM / $targetM);
}

/**
 * Common sensor formats (mm) for the calculator presets.
 * Values are the widely published nominal active-area sizes.
 */
function lab_sensor_presets(): array
{
    return [
        'full_frame' => ['label' => 'Full frame 36×24', 'w' => 36.0, 'h' => 24.0],
        'aps_c'      => ['label' => 'APS-C 23.5×15.6', 'w' => 23.5, 'h' => 15.6],
        'mft'        => ['label' => 'Micro 4/3 17.3×13', 'w' => 17.3, 'h' => 13.0],
        '1inch'      => ['label' => '1" 13.2×8.8', 'w' => 13.2, 'h' => 8.8],
        'imx477'     => ['label' => 'IMX477 (HQ cam) 6.287×4.712', 'w' => 6.287, 'h' => 4.712],
        'ov5647'     => ['label' => 'OV5647 (Pi cam v1) 3.76×2.74', 'w' => 3.76, 'h' => 2.74],
        'imx219'     => ['label' => 'IMX219 (Pi cam v2) 3.68×2.76', 'w' => 3.68, 'h' => 2.76],
    ];
}

/* ------------------------------------------------------- detection metrics */

/**
 * Precision / recall / F1 from confusion counts.
 * @return array{precision:float,recall:float,f1:float}
 */
function lab_prf(int $tp, int $fp, int $fn): array
{
    $p = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0.0;
    $r = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0.0;
    $f1 = ($p + $r) > 0 ? 2.0 * $p * $r / ($p + $r) : 0.0;
    return ['precision' => $p, 'recall' => $r, 'f1' => $f1];
}

/**
 * Intersection over Union of two boxes [x, y, w, h] (top-left + size).
 * Works in pixels or normalised coordinates, as long as both agree.
 */
function lab_iou(array $a, array $b): float
{
    $ax2 = $a[0] + $a[2];
    $ay2 = $a[1] + $a[3];
    $bx2 = $b[0] + $b[2];
    $by2 = $b[1] + $b[3];
    $iw = max(0.0, min($ax2, $bx2) - max($a[0], $b[0]));
    $ih = max(0.0, min($ay2, $by2) - max($a[1], $b[1]));
    $inter = $iw * $ih;
    $union = $a[2] * $a[3] + $b[2] * $b[3] - $inter;
    return $union > 0 ? $inter / $union : 0.0;
}

/**
 * AP-lite: area under the precision–recall curve with the standard
 * "all-point interpolation" (precision envelope), the same definition
 * COCO-style evaluation uses, minus the IoU-threshold sweep.
 *
 * @param array<int,array{recall:float,precision:float}> $points
 *        PR points in any order; recall in [0,1].
 */
function lab_ap_lite(array $points): float
{
    if ($points === []) {
        return 0.0;
    }
    usort($points, fn($a, $b) => $a['recall'] <=> $b['recall']);
    // Precision envelope: p_interp(r) = max precision at recall >= r.
    $n = count($points);
    for ($i = $n - 2; $i >= 0; $i--) {
        $points[$i]['precision'] = max($points[$i]['precision'], $points[$i + 1]['precision']);
    }
    $ap = 0.0;
    $prevRecall = 0.0;
    foreach ($points as $pt) {
        $r = max(0.0, min(1.0, (float)$pt['recall']));
        if ($r > $prevRecall) {
            $ap += ($r - $prevRecall) * max(0.0, min(1.0, (float)$pt['precision']));
            $prevRecall = $r;
        }
    }
    return $ap;
}

/**
 * PR points from scored detections for one class.
 * @param array<int,array{score:float,tp:bool}> $detections
 * @return array<int,array{recall:float,precision:float}>
 */
function lab_pr_points(array $detections, int $totalGroundTruth): array
{
    if ($totalGroundTruth <= 0) {
        return [];
    }
    usort($detections, fn($a, $b) => $b['score'] <=> $a['score']);
    $tp = 0;
    $fp = 0;
    $points = [];
    foreach ($detections as $d) {
        if (!empty($d['tp'])) {
            $tp++;
        } else {
            $fp++;
        }
        $points[] = [
            'recall' => $tp / $totalGroundTruth,
            'precision' => $tp / max(1, $tp + $fp),
        ];
    }
    return $points;
}

/** mAP-lite: mean of per-class AP values. */
function lab_map_lite(array $perClassAp): float
{
    if ($perClassAp === []) {
        return 0.0;
    }
    return array_sum($perClassAp) / count($perClassAp);
}

/**
 * Greedy matching of predicted boxes to ground-truth boxes at an IoU
 * threshold (highest score first) — the core of detection evaluation.
 *
 * @param array<int,array{box:array,score:float}> $preds
 * @param array<int,array> $gts list of [x,y,w,h]
 * @return array{tp:int,fp:int,fn:int,matches:array<int,int>}
 *         matches maps pred index => gt index.
 */
function lab_match_detections(array $preds, array $gts, float $iouThreshold = 0.5): array
{
    $order = array_keys($preds);
    usort($order, fn($i, $j) => $preds[$j]['score'] <=> $preds[$i]['score']);
    $usedGt = [];
    $matches = [];
    $tp = 0;
    foreach ($order as $pi) {
        $bestGt = -1;
        $bestIou = $iouThreshold;
        foreach ($gts as $gi => $gt) {
            if (isset($usedGt[$gi])) {
                continue;
            }
            $iou = lab_iou($preds[$pi]['box'], $gt);
            if ($iou >= $bestIou) {
                $bestIou = $iou;
                $bestGt = $gi;
            }
        }
        if ($bestGt >= 0) {
            $usedGt[$bestGt] = true;
            $matches[$pi] = $bestGt;
            $tp++;
        }
    }
    return [
        'tp' => $tp,
        'fp' => count($preds) - $tp,
        'fn' => count($gts) - $tp,
        'matches' => $matches,
    ];
}

/* ------------------------------------------------------------ sensors */

/**
 * Threshold status for one reading. Thresholds may be null (unset side).
 * @return string 'normal' | 'warn' | 'critical'
 */
function lab_threshold_status(
    float $value,
    ?float $warnLow, ?float $warnHigh,
    ?float $critLow, ?float $critHigh
): string {
    if (($critLow !== null && $value <= $critLow) || ($critHigh !== null && $value >= $critHigh)) {
        return 'critical';
    }
    if (($warnLow !== null && $value <= $warnLow) || ($warnHigh !== null && $value >= $warnHigh)) {
        return 'warn';
    }
    return 'normal';
}

/**
 * Deterministic simulated sensor value at time $t (seconds): slow sine
 * drift + faster ripple + hash-based pseudo-noise. Same inputs always
 * give the same value, so the PHP mirror and tests agree; the browser
 * uses its own live random-walk version and labels it simulated.
 */
function lab_sensor_simulate(float $t, float $base, float $amp, int $seed = 1): float
{
    $slow = sin($t / 47.0 + $seed * 1.7);
    $ripple = 0.35 * sin($t / 6.3 + $seed * 0.9);
    // Deterministic noise in [-0.5, 0.5] from a hash of the whole second.
    $h = crc32($seed . ':' . (int)floor($t));
    $noise = (($h % 1000) / 1000.0) - 0.5;
    return $base + $amp * ($slow + $ripple) + $amp * 0.25 * $noise;
}

/** Basic stats for a value series. */
function lab_stats(array $values): array
{
    if ($values === []) {
        return ['n' => 0, 'mean' => 0.0, 'min' => 0.0, 'max' => 0.0, 'std' => 0.0, 'p95' => 0.0];
    }
    $n = count($values);
    $mean = array_sum($values) / $n;
    $var = 0.0;
    foreach ($values as $v) {
        $var += ($v - $mean) ** 2;
    }
    $sorted = $values;
    sort($sorted);
    $p95 = $sorted[min($n - 1, (int)floor(0.95 * $n))];
    return [
        'n' => $n,
        'mean' => $mean,
        'min' => min($values),
        'max' => max($values),
        'std' => sqrt($var / $n),
        'p95' => (float)$p95,
    ];
}

/* ---------------------------------------------------------- annotation */

/**
 * Validate + normalise one annotation box. Coordinates are normalised
 * [0,1] relative to image width/height (x,y = top-left).
 * @return array{ok:bool,error:string,box:?array}
 */
function lab_validate_box(array $box): array
{
    $label = trim((string)($box['label'] ?? ''));
    if ($label === '' || mb_strlen($label) > 60) {
        return ['ok' => false, 'error' => 'label', 'box' => null];
    }
    foreach (['x', 'y', 'w', 'h'] as $k) {
        if (!isset($box[$k]) || !is_numeric($box[$k])) {
            return ['ok' => false, 'error' => $k, 'box' => null];
        }
    }
    $x = (float)$box['x'];
    $y = (float)$box['y'];
    $w = (float)$box['w'];
    $h = (float)$box['h'];
    // Allow boxes dragged in any direction: negative w/h flips the origin.
    if ($w < 0) {
        $x += $w;
        $w = -$w;
    }
    if ($h < 0) {
        $y += $h;
        $h = -$h;
    }
    $x = max(0.0, min(1.0, $x));
    $y = max(0.0, min(1.0, $y));
    $w = max(0.0, min(1.0 - $x, $w));
    $h = max(0.0, min(1.0 - $y, $h));
    if ($w < 0.002 || $h < 0.002) {
        return ['ok' => false, 'error' => 'too_small', 'box' => null];
    }
    return ['ok' => true, 'error' => '', 'box' => [
        'label' => $label, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
    ]];
}

/** Normalised box -> COCO annotation fragment (pixels). */
function lab_box_to_coco(array $box, int $imgW, int $imgH, int $id, int $imageId, int $categoryId): array
{
    $bw = $box['w'] * $imgW;
    $bh = $box['h'] * $imgH;
    return [
        'id' => $id,
        'image_id' => $imageId,
        'category_id' => $categoryId,
        'bbox' => [round($box['x'] * $imgW, 2), round($box['y'] * $imgH, 2), round($bw, 2), round($bh, 2)],
        'area' => round($bw * $bh, 2),
        'iscrowd' => 0,
    ];
}

/** Normalised box -> YOLO line "class cx cy w h". */
function lab_box_to_yolo(array $box, int $classIndex): string
{
    return sprintf(
        '%d %.6f %.6f %.6f %.6f',
        $classIndex,
        $box['x'] + $box['w'] / 2.0,
        $box['y'] + $box['h'] / 2.0,
        $box['w'],
        $box['h']
    );
}

/** YOLO line -> normalised box (inverse of lab_box_to_yolo). */
function lab_yolo_to_box(string $line, array $classNames): ?array
{
    $p = preg_split('/\s+/', trim($line));
    if (count($p) !== 5) {
        return null;
    }
    [$cls, $cx, $cy, $w, $h] = $p;
    if (!is_numeric($cls) || !is_numeric($cx) || !is_numeric($cy) || !is_numeric($w) || !is_numeric($h)) {
        return null;
    }
    $label = $classNames[(int)$cls] ?? ('class_' . (int)$cls);
    $v = lab_validate_box([
        'label' => $label,
        'x' => (float)$cx - (float)$w / 2.0,
        'y' => (float)$cy - (float)$h / 2.0,
        'w' => (float)$w,
        'h' => (float)$h,
    ]);
    return $v['ok'] ? $v['box'] : null;
}

/* --------------------------------------------------------- calibration */

/** Inner corners of a checkerboard with $cols x $rows squares. */
function lab_inner_corners(int $cols, int $rows): array
{
    return ['cols' => max(0, $cols - 1), 'rows' => max(0, $rows - 1)];
}

/**
 * Object points for OpenCV calibration: (x, y, 0) grid in mm.
 * @return array<int,array{0:float,1:float,2:float}>
 */
function lab_checkerboard_points(int $cols, int $rows, float $squareMm): array
{
    $inner = lab_inner_corners($cols, $rows);
    $pts = [];
    for ($r = 0; $r < $inner['rows']; $r++) {
        for ($c = 0; $c < $inner['cols']; $c++) {
            $pts[] = [$c * $squareMm, $r * $squareMm, 0.0];
        }
    }
    return $pts;
}

/** RMS reprojection error (px) from per-point errors. */
function lab_reprojection_rms(array $errorsPx): float
{
    if ($errorsPx === []) {
        return 0.0;
    }
    $sum = 0.0;
    foreach ($errorsPx as $e) {
        $sum += ((float)$e) ** 2;
    }
    return sqrt($sum / count($errorsPx));
}

/* ------------------------------------------------------------ formatting */

function lab_fmt(float $v, int $dec = 2): string
{
    return number_format($v, $dec, '.', ',');
}

function lab_pct(float $ratio, int $dec = 1): string
{
    return number_format($ratio * 100.0, $dec, '.', ',') . '%';
}

function lab_human_count(int $n): string
{
    if ($n >= 1000000) {
        return rtrim(rtrim(number_format($n / 1000000, 2, '.', ''), '0'), '.') . 'M';
    }
    if ($n >= 1000) {
        return rtrim(rtrim(number_format($n / 1000, 1, '.', ''), '0'), '.') . 'k';
    }
    return (string)$n;
}

/* ------------------------------------------------------------- DB readers
 *
 * Every reader: if the table is missing (or db() is unavailable) return
 * sample rows flagged '_sample' => true. Callers show the "sample data"
 * label. Prepared statements only; no string-built values.
 */

function lab_table_ready(string $table): bool
{
    return function_exists('table_exists') && function_exists('db') && table_exists($table);
}

function lab_models(bool $onlyActive = true): array
{
    if (lab_table_ready('mv_lab_models')) {
        try {
            $sql = 'SELECT * FROM mv_lab_models'
                 . ($onlyActive ? " WHERE status = 'active'" : '')
                 . ' ORDER BY sort_order, id';
            return db()->query($sql)->fetchAll();
        } catch (Throwable $ex) {
            // fall through to sample rows
        }
    }
    return lab_sample_models();
}

function lab_datasets(bool $onlyActive = true): array
{
    if (lab_table_ready('mv_lab_datasets')) {
        try {
            $sql = 'SELECT * FROM mv_lab_datasets'
                 . ($onlyActive ? " WHERE status = 'active'" : '')
                 . ' ORDER BY sort_order, id';
            return db()->query($sql)->fetchAll();
        } catch (Throwable $ex) {
        }
    }
    return lab_sample_datasets();
}

function lab_demos(bool $onlyActive = true): array
{
    if (lab_table_ready('mv_lab_demos')) {
        try {
            $sql = 'SELECT d.*, m.name_en AS model_name_en FROM mv_lab_demos d
                    LEFT JOIN mv_lab_models m ON m.id = d.model_id'
                 . ($onlyActive ? " WHERE d.status = 'active'" : '')
                 . ' ORDER BY d.sort_order, d.id';
            return db()->query($sql)->fetchAll();
        } catch (Throwable $ex) {
        }
    }
    return lab_sample_demos();
}

function lab_sensors(bool $onlyActive = true): array
{
    if (lab_table_ready('mv_lab_sensors')) {
        try {
            $sql = 'SELECT * FROM mv_lab_sensors'
                 . ($onlyActive ? " WHERE status = 'active'" : '')
                 . ' ORDER BY sort_order, id';
            return db()->query($sql)->fetchAll();
        } catch (Throwable $ex) {
        }
    }
    return lab_sample_sensors();
}

function lab_calibrations(): array
{
    if (lab_table_ready('mv_lab_calibrations')) {
        try {
            return db()->query('SELECT * FROM mv_lab_calibrations ORDER BY id DESC LIMIT 50')->fetchAll();
        } catch (Throwable $ex) {
        }
    }
    return [];
}

function lab_annotations(int $limit = 100): array
{
    if (lab_table_ready('mv_lab_annotations')) {
        try {
            $st = db()->prepare('SELECT * FROM mv_lab_annotations ORDER BY id DESC LIMIT ?');
            $st->bindValue(1, max(1, min(500, $limit)), PDO::PARAM_INT);
            $st->execute();
            return $st->fetchAll();
        } catch (Throwable $ex) {
        }
    }
    return [];
}

function lab_counts(): array
{
    return [
        'models' => count(lab_models()),
        'datasets' => count(lab_datasets()),
        'demos' => count(lab_demos()),
        'sensors' => count(lab_sensors()),
        'sample' => !lab_table_ready('mv_lab_models'),
    ];
}

/* ---------------------------------------------------------- sample rows
 * Mirror of the schema.sql seeds. Metrics are published/approximate
 * example figures (COCO val where stated) — the UI labels them as such.
 */

function lab_sample_models(): array
{
    $rows = [
        ['slug' => 'yolov8n', 'name_en' => 'YOLOv8n', 'name_ku' => 'YOLOv8n', 'name_ar' => 'YOLOv8n',
         'task' => 'detection', 'architecture' => 'CSPDarknet + PAN', 'input_size' => '640×640',
         'params_m' => 3.2, 'map50' => 0.525, 'map5095' => 0.377, 'precision_v' => 0.558, 'recall_v' => 0.479,
         'latency_ms' => 8.0, 'fps' => 125.0, 'license' => 'AGPL-3.0', 'framework' => 'PyTorch / ONNX',
         'desc_en' => 'Nano detector for edge devices. Example COCO-val figures — verify on your data.',
         'desc_ku' => 'دەستنیشانکەرێکی بچووک بۆ ئامێرە لاوەکییەکان. ژمارەکان نموونەی COCOن — لەسەر داتای خۆت بیپێوە.',
         'desc_ar' => 'كاشف صغير للأجهزة الطرفية. الأرقام أمثلة من COCO — تحقق على بياناتك.'],
        ['slug' => 'yolov8s', 'name_en' => 'YOLOv8s', 'name_ku' => 'YOLOv8s', 'name_ar' => 'YOLOv8s',
         'task' => 'detection', 'architecture' => 'CSPDarknet + PAN', 'input_size' => '640×640',
         'params_m' => 11.2, 'map50' => 0.611, 'map5095' => 0.449, 'precision_v' => 0.643, 'recall_v' => 0.563,
         'latency_ms' => 16.0, 'fps' => 62.0, 'license' => 'AGPL-3.0', 'framework' => 'PyTorch / ONNX',
         'desc_en' => 'Small detector, good speed/accuracy balance. Example figures.',
         'desc_ku' => 'دەستنیشانکەرێکی بچووک، هاوسەنگی باشی خێرایی و وردی. ژمارە نموونەیین.',
         'desc_ar' => 'كاشف صغير بتوازن جيد بين السرعة والدقة. أرقام نموذجية.'],
        ['slug' => 'yolov8m-seg', 'name_en' => 'YOLOv8m-seg', 'name_ku' => 'YOLOv8m-seg', 'name_ar' => 'YOLOv8m-seg',
         'task' => 'segmentation', 'architecture' => 'CSPDarknet + PAN + proto', 'input_size' => '640×640',
         'params_m' => 27.3, 'map50' => 0.637, 'map5095' => 0.490, 'precision_v' => 0.660, 'recall_v' => 0.590,
         'latency_ms' => 34.0, 'fps' => 29.0, 'license' => 'AGPL-3.0', 'framework' => 'PyTorch / ONNX',
         'desc_en' => 'Instance segmentation (mask per object). Example figures.',
         'desc_ku' => 'دابەشکردنی نموونەکان (ماسک بۆ هەر شتێک). ژمارە نموونەیین.',
         'desc_ar' => 'تجزئة الحالات (قناع لكل شيء). أرقام نموذجية.'],
        ['slug' => 'yolov8n-pose', 'name_en' => 'YOLOv8n-pose', 'name_ku' => 'YOLOv8n-pose', 'name_ar' => 'YOLOv8n-pose',
         'task' => 'pose', 'architecture' => 'CSPDarknet + keypoints', 'input_size' => '640×640',
         'params_m' => 3.3, 'map50' => 0.705, 'map5095' => 0.500, 'precision_v' => 0.720, 'recall_v' => 0.640,
         'latency_ms' => 9.0, 'fps' => 110.0, 'license' => 'AGPL-3.0', 'framework' => 'PyTorch / ONNX',
         'desc_en' => '17-keypoint human pose (COCO keypoints). Example figures.',
         'desc_ku' => 'هەڵوێستی مرۆڤ بە ١٧ خاڵ (COCO). ژمارە نموونەیین.',
         'desc_ar' => 'وضعية الإنسان بـ١٧ نقطة (COCO). أرقام نموذجية.'],
        ['slug' => 'mobilenetv3', 'name_en' => 'MobileNetV3-Large', 'name_ku' => 'MobileNetV3-Large', 'name_ar' => 'MobileNetV3-Large',
         'task' => 'classification', 'architecture' => 'Depthwise-separable CNN', 'input_size' => '224×224',
         'params_m' => 5.4, 'map50' => 0.0, 'map5095' => 0.0, 'precision_v' => 0.752, 'recall_v' => 0.752,
         'latency_ms' => 5.0, 'fps' => 200.0, 'license' => 'Apache-2.0', 'framework' => 'PyTorch / TFLite',
         'desc_en' => 'Image classifier; precision column shows ImageNet top-1 (example).',
         'desc_ku' => 'پۆلێنکەری وێنە؛ ستونی وردی top-1ی ImageNet نیشان دەدات (نموونە).',
         'desc_ar' => 'مصنّف صور؛ عمود الدقة يعرض top-1 على ImageNet (مثال).'],
        ['slug' => 'easyocr', 'name_en' => 'EasyOCR (CRNN)', 'name_ku' => 'EasyOCR (CRNN)', 'name_ar' => 'EasyOCR (CRNN)',
         'task' => 'ocr', 'architecture' => 'CRAFT + CRNN', 'input_size' => 'variable',
         'params_m' => 12.0, 'map50' => 0.0, 'map5095' => 0.0, 'precision_v' => 0.860, 'recall_v' => 0.820,
         'latency_ms' => 120.0, 'fps' => 8.0, 'license' => 'Apache-2.0', 'framework' => 'PyTorch',
         'desc_en' => 'Text detection + recognition. Example figures; language-dependent.',
         'desc_ku' => 'دەستنیشانکردن و خوێندنەوەی دەق. ژمارە نموونەیین و بەپێی زمان دەگۆڕێن.',
         'desc_ar' => 'كشف النص وقراءته. أرقام نموذجية وتعتمد على اللغة.'],
    ];
    foreach ($rows as $i => &$r) {
        $r += ['id' => $i + 1, 'status' => 'active', 'sort_order' => $i + 1,
               'download_url' => '', '_sample' => true];
    }
    unset($r);
    return $rows;
}

function lab_sample_datasets(): array
{
    $rows = [
        ['slug' => 'coco-2017', 'name_en' => 'COCO 2017', 'name_ku' => 'COCO 2017', 'name_ar' => 'COCO 2017',
         'task' => 'detection', 'images_count' => 118287, 'classes_count' => 80, 'annotations_count' => 860001,
         'size_mb' => 19000, 'license' => 'CC BY 4.0 (images vary)', 'source_url' => 'https://cocodataset.org',
         'desc_en' => 'Everyday objects with boxes, masks and keypoints. The standard detection benchmark.',
         'desc_ku' => 'شتی ڕۆژانە بە سندوق و ماسک و خاڵەوە. پێوەری ستانداردی دەستنیشانکردن.',
         'desc_ar' => 'أشياء يومية بصناديق وأقنعة ونقاط. المعيار القياسي للكشف.'],
        ['slug' => 'voc-2012', 'name_en' => 'Pascal VOC 2012', 'name_ku' => 'Pascal VOC 2012', 'name_ar' => 'Pascal VOC 2012',
         'task' => 'detection', 'images_count' => 17125, 'classes_count' => 20, 'annotations_count' => 40158,
         'size_mb' => 2000, 'license' => 'Research use', 'source_url' => 'http://host.robots.ox.ac.uk/pascal/VOC/',
         'desc_en' => 'Classic 20-class detection/segmentation set, good for teaching.',
         'desc_ku' => 'داتاسێتی کلاسیکی ٢٠ پۆل، باشە بۆ فێرکردن.',
         'desc_ar' => 'مجموعة كلاسيكية بـ٢٠ فئة، جيدة للتعليم.'],
        ['slug' => 'kitti', 'name_en' => 'KITTI', 'name_ku' => 'KITTI', 'name_ar' => 'KITTI',
         'task' => 'detection', 'images_count' => 14999, 'classes_count' => 8, 'annotations_count' => 80256,
         'size_mb' => 12000, 'license' => 'CC BY-NC-SA 3.0', 'source_url' => 'https://www.cvlibs.net/datasets/kitti/',
         'desc_en' => 'Driving scenes: cars, pedestrians, cyclists, stereo + LiDAR.',
         'desc_ku' => 'دیمەنی لێخوڕین: ئۆتۆمبێل، پیادە، پاسکیل، ستێریۆ و LiDAR.',
         'desc_ar' => 'مشاهد قيادة: سيارات ومشاة ودراجات وستيريو وLiDAR.'],
        ['slug' => 'imagenet', 'name_en' => 'ImageNet-1k', 'name_ku' => 'ImageNet-1k', 'name_ar' => 'ImageNet-1k',
         'task' => 'classification', 'images_count' => 1281167, 'classes_count' => 1000, 'annotations_count' => 1281167,
         'size_mb' => 150000, 'license' => 'Research, non-commercial', 'source_url' => 'https://www.image-net.org',
         'desc_en' => 'The classification benchmark; most backbones are pretrained on it.',
         'desc_ku' => 'پێوەری پۆلێنکردن؛ زۆربەی مۆدێلەکان لەسەری ڕاهێنراون.',
         'desc_ar' => 'معيار التصنيف؛ معظم النماذج مُدرّبة عليه مسبقاً.'],
        ['slug' => 'mechavision-field', 'name_en' => 'Mechavision field set (planned)', 'name_ku' => 'داتاسێتی مەیدانی میکافیژن (پلانکراو)', 'name_ar' => 'مجموعة ميكافيجن الميدانية (مخطط لها)',
         'task' => 'detection', 'images_count' => 0, 'classes_count' => 6, 'annotations_count' => 0,
         'size_mb' => 0, 'license' => 'Internal', 'source_url' => '',
         'desc_en' => 'Planned local dataset (workshop / site scenes) to collect with the annotation tool above. Not collected yet.',
         'desc_ku' => 'داتاسێتێکی ناوخۆیی پلانکراو (وۆرکشۆپ/شوێنی کار) کە بە ئامرازی نیشانەکردنەکە کۆدەکرێتەوە. هێشتا کۆنەکراوەتەوە.',
         'desc_ar' => 'مجموعة محلية مخطط لها (ورشة/موقع عمل) تُجمع بأداة التعليق أعلاه. لم تُجمع بعد.'],
    ];
    foreach ($rows as $i => &$r) {
        $r += ['id' => $i + 1, 'status' => 'active', 'sort_order' => $i + 1, '_sample' => true];
    }
    unset($r);
    return $rows;
}

function lab_sample_demos(): array
{
    $rows = [
        ['slug' => 'detection-sim', 'name_en' => 'Object detection (simulated)', 'name_ku' => 'دەستنیشانکردنی شتەکان (هاوشێوەکراو)', 'name_ar' => 'كشف الأشياء (محاكاة)',
         'demo_type' => 'detection', 'model_id' => 1, 'model_name_en' => 'YOLOv8n', 'demo_url' => '#demos',
         'desc_en' => 'Synthetic scene with simulated boxes + confidence. Shows output shape, not a real model.',
         'desc_ku' => 'دیمەنێکی دروستکراو بە سندوق و متمانەی هاوشێوەکراو. شێوازی دەرهاویشتە نیشان دەدات، مۆدێلی ڕاستەقینە نییە.',
         'desc_ar' => 'مشهد مُنشأ بصناديق وثقة محاكاة. يعرض شكل المخرجات، ليس نموذجاً حقيقياً.'],
        ['slug' => 'annotation', 'name_en' => 'Annotation tool', 'name_ku' => 'ئامرازی نیشانەکردن', 'name_ar' => 'أداة التعليق',
         'demo_type' => 'annotation', 'model_id' => null, 'model_name_en' => '', 'demo_url' => '#annotate',
         'desc_en' => 'Draw boxes on your own image in the browser and export COCO/YOLO JSON.',
         'desc_ku' => 'لە وێبگەڕەکەتدا لەسەر وێنەی خۆت سندوق بکێشە و COCO/YOLO دەربهێنە.',
         'desc_ar' => 'ارسم صناديق على صورتك في المتصفح وصدّر COCO/YOLO.'],
        ['slug' => 'arm-ik', 'name_en' => 'Robot arm IK simulator', 'name_ku' => 'هاوشێوەسازی IKی قۆڵی ڕۆبۆت', 'name_ar' => 'محاكاة IK لذراع الروبوت',
         'demo_type' => 'robotics', 'model_id' => null, 'model_name_en' => '', 'demo_url' => '#arm',
         'desc_en' => '2–3 link planar arm, analytic inverse kinematics, drag the target.',
         'desc_ku' => 'قۆڵی ٢–٣ بەستەر، IKی شیکاری، ئامانجەکە ڕابکێشە.',
         'desc_ar' => 'ذراع بوصْلتين أو ثلاث، IK تحليلي، اسحب الهدف.'],
        ['slug' => 'sensor-dash', 'name_en' => 'Sensor dashboard (simulated)', 'name_ku' => 'داشبۆردی هەستەوەر (هاوشێوەکراو)', 'name_ar' => 'لوحة الحساسات (محاكاة)',
         'demo_type' => 'sensors', 'model_id' => null, 'model_name_en' => '', 'demo_url' => '#sensors',
         'desc_en' => 'Temperature / vibration / current charts with threshold alerts, simulated data.',
         'desc_ku' => 'گرافی گەرمی/لەرینەوە/تەزوو بە ئاگادارکردنەوەی ئاست، داتای هاوشێوەکراو.',
         'desc_ar' => 'رسوم حرارة/اهتزاز/تيار مع تنبيهات عتبة، بيانات محاكاة.'],
    ];
    foreach ($rows as $i => &$r) {
        $r += ['id' => $i + 1, 'status' => 'active', 'sort_order' => $i + 1, 'config_json' => '', '_sample' => true];
    }
    unset($r);
    return $rows;
}

function lab_sample_sensors(): array
{
    $rows = [
        ['slug' => 'motor-temp', 'name_en' => 'Motor temperature', 'name_ku' => 'پلەی گەرمی مۆتۆر', 'name_ar' => 'حرارة المحرك',
         'sensor_type' => 'temperature', 'unit' => '°C', 'location' => 'Arm joint 1 (simulated)',
         'warn_low' => null, 'warn_high' => 70.0, 'crit_low' => null, 'crit_high' => 85.0,
         'sim_base' => 58.0, 'sim_amp' => 9.0, 'sim_period' => 60],
        ['slug' => 'arm-vibration', 'name_en' => 'Arm vibration', 'name_ku' => 'لەرینەوەی قۆڵ', 'name_ar' => 'اهتزاز الذراع',
         'sensor_type' => 'vibration', 'unit' => 'mm/s', 'location' => 'End effector (simulated)',
         'warn_low' => null, 'warn_high' => 4.5, 'crit_low' => null, 'crit_high' => 7.1,
         'sim_base' => 2.6, 'sim_amp' => 1.6, 'sim_period' => 45],
        ['slug' => 'motor-current', 'name_en' => 'Motor current', 'name_ku' => 'تەزووی مۆتۆر', 'name_ar' => 'تيار المحرك',
         'sensor_type' => 'current', 'unit' => 'A', 'location' => 'Joint 1 driver (simulated)',
         'warn_low' => null, 'warn_high' => 6.0, 'crit_low' => null, 'crit_high' => 8.0,
         'sim_base' => 3.8, 'sim_amp' => 1.9, 'sim_period' => 38],
        ['slug' => 'cabinet-humidity', 'name_en' => 'Cabinet humidity', 'name_ku' => 'شێی کابینە', 'name_ar' => 'رطوبة الخزانة',
         'sensor_type' => 'humidity', 'unit' => '%RH', 'location' => 'Control cabinet (simulated)',
         'warn_low' => 25.0, 'warn_high' => 65.0, 'crit_low' => 15.0, 'crit_high' => 80.0,
         'sim_base' => 46.0, 'sim_amp' => 14.0, 'sim_period' => 90],
    ];
    foreach ($rows as $i => &$r) {
        $r += ['id' => $i + 1, 'status' => 'active', 'sort_order' => $i + 1, '_sample' => true];
    }
    unset($r);
    return $rows;
}
