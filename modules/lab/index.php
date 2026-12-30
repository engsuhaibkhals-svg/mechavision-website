<?php
/**
 * Mechavision Lab — public hub.
 * Vision demos registry, model zoo, datasets, annotation canvas,
 * robot-arm IK simulator, simulated sensor dashboard, checkerboard
 * calibration board generator and vision calculators.
 * Own layout (Living Eye black/red/silver); RTL for ku/ar.
 * Simulated/demo parts are labelled as such everywhere they appear.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$t = fn(string $k): string => lab_t($lang, $k);

$models = lab_models();
$datasets = lab_datasets();
$demos = lab_demos();
$sensors = lab_sensors();
$calibrations = lab_calibrations();
$counts = lab_counts();
$usingSample = $counts['sample'];

$tasks = ['detection', 'segmentation', 'pose', 'ocr', 'tracking', 'classification'];

/* Server-side FOV calculator (works without JS; JS updates it live too). */
$focal = max(0.1, min(500.0, (float)($_GET['focal'] ?? 8)));
$sensorW = max(0.1, min(200.0, (float)($_GET['sw'] ?? 6.287)));
$sensorH = max(0.1, min(200.0, (float)($_GET['sh'] ?? 4.712)));
$distance = max(0.05, min(10000.0, (float)($_GET['dist'] ?? 5)));
$imgW = max(16, min(100000, (int)($_GET['imgw'] ?? 1920)));
$targetM = max(0.001, min(1000.0, (float)($_GET['target'] ?? 0.5)));
$fov = lab_fov_set($focal, $sensorW, $sensorH);
$coverage = lab_coverage($distance, $fov['h'], $fov['v']);
$gsd = lab_gsd_mm($coverage['w'], $imgW);
$pxOnTarget = lab_pixels_on_target($targetM, $coverage['w'], $imgW);

/* Server-side metrics calculator. */
$tp = max(0, (int)($_GET['tp'] ?? 80));
$fp = max(0, (int)($_GET['fp'] ?? 15));
$fn = max(0, (int)($_GET['fn'] ?? 20));
$prf = lab_prf($tp, $fp, $fn);

$sensorJson = json_encode(array_map(fn($s) => [
    'slug' => $s['slug'],
    'name' => lab_field($s, 'name', $lang),
    'type' => $s['sensor_type'],
    'unit' => $s['unit'],
    'location' => $s['location'],
    'warnLow' => $s['warn_low'] === null ? null : (float)$s['warn_low'],
    'warnHigh' => $s['warn_high'] === null ? null : (float)$s['warn_high'],
    'critLow' => $s['crit_low'] === null ? null : (float)$s['crit_low'],
    'critHigh' => $s['crit_high'] === null ? null : (float)$s['crit_high'],
    'base' => (float)$s['sim_base'],
    'amp' => (float)$s['sim_amp'],
    'period' => max(5, (int)$s['sim_period']),
], $sensors), JSON_UNESCAPED_UNICODE);

$jsStrings = json_encode([
    'simulated' => $t('simulated'),
    'warn' => $t('warn'),
    'critical' => $t('critical'),
    'normal' => $t('normal'),
    'reachable' => $t('reachable'),
    'unreachable' => $t('unreachable'),
    'noBoxes' => $t('no_boxes'),
    'delete' => $t('delete'),
    'noAlerts' => $t('no_alerts'),
    'innerCorners' => $t('inner_corners'),
    'objects' => $t('objects'),
], JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t('title')) ?> — Mechavision</title>
<meta name="description" content="<?= e($t('subtitle')) ?>">
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="module.css">
</head>
<body class="lab">
<header class="lab-top">
  <a class="lab-brand" href="../../index.php?lang=<?= e($lang) ?>">
    <span class="lab-eye" aria-hidden="true"><i></i></span>
    MECHA<b>VISION</b> <span class="lab-brand-sub">LAB</span>
  </a>
  <nav class="lab-nav" aria-label="Lab">
    <a href="#demos"><?= e($t('nav_demos')) ?></a>
    <a href="#models"><?= e($t('nav_models')) ?></a>
    <a href="#datasets"><?= e($t('nav_datasets')) ?></a>
    <a href="#annotate"><?= e($t('nav_annotate')) ?></a>
    <a href="#arm"><?= e($t('nav_arm')) ?></a>
    <a href="#sensors"><?= e($t('nav_sensors')) ?></a>
    <a href="#calib"><?= e($t('nav_calib')) ?></a>
    <a href="#calc"><?= e($t('nav_calc')) ?></a>
  </nav>
  <div class="lab-langs">
    <a href="?lang=ku" class="<?= $lang === 'ku' ? 'on' : '' ?>">کوردی</a>
    <a href="?lang=ar" class="<?= $lang === 'ar' ? 'on' : '' ?>">العربية</a>
    <a href="?lang=en" class="<?= $lang === 'en' ? 'on' : '' ?>">EN</a>
  </div>
</header>

<main class="lab-wrap">
  <section class="lab-hero">
    <p class="lab-kicker">◉ MECHAVISION · <?= e($t('demo_label')) ?> / <?= e($t('simulated')) ?></p>
    <h1><?= e($t('title')) ?></h1>
    <p class="lab-sub"><?= e($t('subtitle')) ?></p>
    <p class="lab-honest">⚠ <?= e($t('honest_note')) ?></p>
    <?php if ($usingSample): ?>
      <p class="lab-honest lab-honest-sample"><?= e($t('missing_tables')) ?></p>
    <?php endif; ?>
    <div class="lab-stats">
      <div><strong><?= e((string)$counts['models']) ?></strong><span><?= e($t('stat_models')) ?></span></div>
      <div><strong><?= e((string)$counts['datasets']) ?></strong><span><?= e($t('stat_datasets')) ?></span></div>
      <div><strong><?= e((string)$counts['demos']) ?></strong><span><?= e($t('stat_demos')) ?></span></div>
      <div><strong><?= e((string)$counts['sensors']) ?></strong><span><?= e($t('stat_sensors')) ?> · <?= e($t('simulated')) ?></span></div>
    </div>
  </section>

  <!-- ---------------------------------------------------------- demos -->
  <section id="demos" class="lab-section">
    <h2><?= e($t('demos_h')) ?></h2>
    <p class="lab-lead"><?= e($t('demos_p')) ?></p>
    <div class="lab-grid lab-grid-4">
      <?php foreach ($demos as $d): ?>
        <article class="lab-card">
          <p class="lab-chip"><?= e($d['demo_type']) ?><?= !empty($d['_sample']) ? ' · ' . e($t('sample_data')) : '' ?></p>
          <h3><?= e(lab_field($d, 'name', $lang)) ?></h3>
          <p><?= e(lab_field($d, 'desc', $lang)) ?></p>
          <?php if (!empty($d['model_name_en'])): ?>
            <p class="lab-meta"><?= e($t('col_model')) ?>: <bdi><?= e($d['model_name_en']) ?></bdi></p>
          <?php endif; ?>
          <?php if (!empty($d['demo_url'])): ?>
            <a class="lab-btn lab-btn-ghost" href="<?= e($d['demo_url']) ?>"><?= e($t('view_demo')) ?></a>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="lab-panel">
      <div class="lab-panel-head">
        <h3><?= e($t('detection_demo')) ?> <span class="lab-badge-sim"><?= e($t('simulated')) ?></span></h3>
        <div class="lab-controls">
          <button type="button" class="lab-btn" id="detToggle"><?= e($t('pause')) ?></button>
          <label><?= e($t('speed')) ?>
            <input type="range" id="detSpeed" min="0.2" max="3" step="0.1" value="1">
          </label>
          <label><?= e($t('conf_threshold')) ?> <span id="detConfVal">0.50</span>
            <input type="range" id="detConf" min="0" max="0.95" step="0.05" value="0.5">
          </label>
        </div>
      </div>
      <p class="lab-note"><?= e($t('detection_note')) ?></p>
      <canvas id="detCanvas" class="lab-canvas" width="960" height="420"
              aria-label="<?= e($t('detection_demo')) ?>"></canvas>
      <p class="lab-readout" dir="ltr">
        <span><?= e($t('objects')) ?>: <b id="detCount">0</b></span>
        <span><?= e($t('fps')) ?>: <b id="detFps">–</b></span>
        <span class="lab-mono" id="detList"></span>
      </p>
    </div>
  </section>

  <!-- --------------------------------------------------------- models -->
  <section id="models" class="lab-section">
    <h2><?= e($t('models_h')) ?></h2>
    <p class="lab-lead"><?= e($t('models_p')) ?></p>
    <div class="lab-toolbar">
      <input type="search" id="modelSearch" placeholder="<?= e($t('search')) ?>"
             aria-label="<?= e($t('search')) ?>">
      <select id="modelTask" aria-label="<?= e($t('col_task')) ?>">
        <option value=""><?= e($t('all_tasks')) ?></option>
        <?php foreach ($tasks as $task): ?>
          <option value="<?= e($task) ?>"><?= e($t('task_' . $task)) ?></option>
        <?php endforeach; ?>
      </select>
      <label><?= e($t('sort_by')) ?>
        <select id="modelSort">
          <option value="map5095">mAP@50-95</option>
          <option value="map50">mAP@50</option>
          <option value="latency"><?= e($t('col_latency')) ?></option>
          <option value="params"><?= e($t('col_params')) ?></option>
          <option value="name"><?= e($t('col_model')) ?></option>
        </select>
      </label>
    </div>
    <div class="lab-table-wrap">
      <table class="lab-table" id="modelTable">
        <thead>
          <tr>
            <th><?= e($t('col_model')) ?></th>
            <th><?= e($t('col_task')) ?></th>
            <th><?= e($t('col_input')) ?></th>
            <th><?= e($t('col_params')) ?></th>
            <th>mAP@50</th>
            <th>mAP@50-95</th>
            <th><?= e($t('col_prec')) ?></th>
            <th><?= e($t('col_recall')) ?></th>
            <th><?= e($t('col_latency')) ?></th>
            <th><?= e($t('col_license')) ?></th>
            <th><?= e($t('col_framework')) ?></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($models as $m): ?>
          <tr data-task="<?= e($m['task']) ?>"
              data-name="<?= e(mb_strtolower(lab_field($m, 'name', $lang) . ' ' . $m['architecture'])) ?>"
              data-map50="<?= e((string)(float)$m['map50']) ?>"
              data-map5095="<?= e((string)(float)$m['map5095']) ?>"
              data-latency="<?= e((string)(float)$m['latency_ms']) ?>"
              data-params="<?= e((string)(float)$m['params_m']) ?>">
            <td>
              <bdi class="lab-model-name"><?= e(lab_field($m, 'name', $lang)) ?></bdi>
              <small class="lab-meta"><bdi><?= e($m['architecture']) ?></bdi></small>
              <small class="lab-desc"><?= e(lab_field($m, 'desc', $lang)) ?></small>
              <?php if (!empty($m['download_url'])): ?>
                <a href="<?= e($m['download_url']) ?>" rel="noopener" target="_blank"><?= e($t('source')) ?> ↗</a>
              <?php endif; ?>
            </td>
            <td><?= e($t('task_' . $m['task'])) ?></td>
            <td dir="ltr"><?= e($m['input_size']) ?></td>
            <td dir="ltr"><?= e(lab_fmt((float)$m['params_m'], 1)) ?></td>
            <td dir="ltr"><?= (float)$m['map50'] > 0 ? e(lab_fmt((float)$m['map50'], 3)) : '—' ?>
              <?php if ((float)$m['map50'] > 0): ?><span class="lab-bar"><i style="width:<?= e((string)round((float)$m['map50'] * 100)) ?>%"></i></span><?php endif; ?>
            </td>
            <td dir="ltr"><?= (float)$m['map5095'] > 0 ? e(lab_fmt((float)$m['map5095'], 3)) : '—' ?></td>
            <td dir="ltr"><?= e(lab_fmt((float)$m['precision_v'], 3)) ?></td>
            <td dir="ltr"><?= e(lab_fmt((float)$m['recall_v'], 3)) ?></td>
            <td dir="ltr"><?= e(lab_fmt((float)$m['latency_ms'], 0)) ?>
              <small class="lab-meta"><?= e(lab_fmt((float)$m['fps'], 0)) ?> fps</small></td>
            <td><bdi><?= e($m['license']) ?></bdi></td>
            <td><bdi><?= e($m['framework']) ?></bdi></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="lab-note" id="modelEmpty" hidden><?= e($t('no_results')) ?></p>
    </div>
  </section>

  <!-- ------------------------------------------------------- datasets -->
  <section id="datasets" class="lab-section">
    <h2><?= e($t('datasets_h')) ?></h2>
    <p class="lab-lead"><?= e($t('datasets_p')) ?></p>
    <div class="lab-toolbar">
      <input type="search" id="dsSearch" placeholder="<?= e($t('search')) ?>"
             aria-label="<?= e($t('search')) ?>">
      <select id="dsTask" aria-label="<?= e($t('col_task')) ?>">
        <option value=""><?= e($t('all_tasks')) ?></option>
        <?php foreach ($tasks as $task): ?>
          <option value="<?= e($task) ?>"><?= e($t('task_' . $task)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="lab-grid lab-grid-3" id="dsGrid">
      <?php foreach ($datasets as $ds): ?>
        <article class="lab-card lab-ds"
                 data-task="<?= e($ds['task']) ?>"
                 data-name="<?= e(mb_strtolower(lab_field($ds, 'name', $lang))) ?>">
          <p class="lab-chip"><?= e($t('task_' . $ds['task'])) ?><?= !empty($ds['_sample']) ? ' · ' . e($t('sample_data')) : '' ?></p>
          <h3><bdi><?= e(lab_field($ds, 'name', $lang)) ?></bdi></h3>
          <p><?= e(lab_field($ds, 'desc', $lang)) ?></p>
          <ul class="lab-ds-stats">
            <li><b dir="ltr"><?= e(lab_human_count((int)$ds['images_count'])) ?></b> <?= e($t('images')) ?></li>
            <li><b dir="ltr"><?= e((string)(int)$ds['classes_count']) ?></b> <?= e($t('classes')) ?></li>
            <li><b dir="ltr"><?= e(lab_human_count((int)$ds['annotations_count'])) ?></b> <?= e($t('annotations')) ?></li>
            <li><?= e($t('size')) ?>: <b dir="ltr"><?= (int)$ds['size_mb'] >= 1000
                    ? e(lab_fmt((int)$ds['size_mb'] / 1000, 1)) . ' GB'
                    : e((string)(int)$ds['size_mb']) . ' MB' ?></b></li>
            <li><?= e($t('col_license')) ?>: <bdi><?= e($ds['license']) ?></bdi></li>
          </ul>
          <?php if (!empty($ds['source_url'])): ?>
            <a class="lab-btn lab-btn-ghost" href="<?= e($ds['source_url']) ?>"
               rel="noopener" target="_blank"><?= e($t('source')) ?> ↗</a>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <p class="lab-note" id="dsEmpty" hidden><?= e($t('no_results')) ?></p>
  </section>

  <!-- ------------------------------------------------------- annotate -->
  <section id="annotate" class="lab-section">
    <h2><?= e($t('annotate_h')) ?></h2>
    <p class="lab-lead"><?= e($t('annotate_p')) ?></p>
    <div class="lab-panel">
      <div class="lab-controls lab-controls-wrap">
        <label class="lab-btn lab-file-btn"><?= e($t('load_image')) ?>
          <input type="file" id="annFile" accept="image/*" hidden>
        </label>
        <button type="button" class="lab-btn lab-btn-ghost" id="annSample"><?= e($t('sample_scene')) ?></button>
        <label><?= e($t('label_name')) ?>
          <input type="text" id="annLabel" value="object" maxlength="60" list="annLabels">
          <datalist id="annLabels">
            <option value="person"></option><option value="car"></option>
            <option value="helmet"></option><option value="tool"></option>
            <option value="box"></option><option value="defect"></option>
          </datalist>
        </label>
        <button type="button" class="lab-btn lab-btn-ghost" id="annUndo"><?= e($t('undo')) ?></button>
        <button type="button" class="lab-btn lab-btn-ghost" id="annClear"><?= e($t('clear_all')) ?></button>
        <label><?= e($t('format')) ?>
          <select id="annFormat">
            <option value="coco">COCO JSON</option>
            <option value="yolo">YOLO txt (in JSON)</option>
            <option value="plain">Plain JSON</option>
          </select>
        </label>
        <button type="button" class="lab-btn" id="annExport"><?= e($t('export_json')) ?></button>
      </div>
      <p class="lab-note"><?= e($t('add_box_hint')) ?> · <span id="annImgInfo" dir="ltr"></span></p>
      <canvas id="annCanvas" class="lab-canvas lab-canvas-ann" width="960" height="540"
              aria-label="<?= e($t('annotate_h')) ?>"></canvas>
      <h3 class="lab-subh"><?= e($t('box_list')) ?> (<span id="annCount">0</span>)</h3>
      <ul class="lab-box-list" id="annList"></ul>
      <label class="lab-json-label">JSON
        <textarea id="annJson" class="lab-json" rows="7" dir="ltr" readonly></textarea>
      </label>
    </div>
  </section>

  <!-- ------------------------------------------------------------ arm -->
  <section id="arm" class="lab-section">
    <h2><?= e($t('arm_h')) ?> <span class="lab-badge-sim"><?= e($t('simulated')) ?></span></h2>
    <p class="lab-lead"><?= e($t('arm_p')) ?></p>
    <div class="lab-panel lab-arm-layout">
      <div>
        <canvas id="armCanvas" class="lab-canvas" width="640" height="520"
                aria-label="<?= e($t('arm_h')) ?>"></canvas>
        <p class="lab-readout" dir="ltr">
          <span><?= e($t('target')) ?>: <b id="armTarget">–</b></span>
          <span><?= e($t('end_effector')) ?>: <b id="armEE">–</b></span>
          <span id="armReach" class="lab-reach"></span>
        </p>
      </div>
      <div class="lab-arm-controls">
        <label><?= e($t('links')) ?>
          <select id="armLinks">
            <option value="2">2</option>
            <option value="3" selected>3</option>
          </select>
        </label>
        <div class="lab-radio-row" role="radiogroup" aria-label="Elbow">
          <label><input type="radio" name="armElbow" value="up" checked> <?= e($t('elbow_up')) ?></label>
          <label><input type="radio" name="armElbow" value="down"> <?= e($t('elbow_down')) ?></label>
        </div>
        <?php for ($i = 1; $i <= 3; $i++): ?>
          <fieldset class="lab-joint" id="armJoint<?= $i ?>">
            <legend><?= e($t('joint')) ?> <?= $i ?></legend>
            <label><?= e($t('link_len')) ?> <span id="armLenVal<?= $i ?>"></span>
              <input type="range" id="armLen<?= $i ?>" min="40" max="220" step="1"
                     value="<?= [150, 120, 80][$i - 1] ?>">
            </label>
            <label>θ<?= $i ?> (°) <span id="armAngVal<?= $i ?>"></span>
              <input type="range" id="armAng<?= $i ?>" min="-180" max="180" step="0.5" value="0">
            </label>
          </fieldset>
        <?php endfor; ?>
        <label class="lab-check"><input type="checkbox" id="armTrail" checked> <?= e($t('show_trail')) ?></label>
        <div class="lab-controls">
          <button type="button" class="lab-btn" id="armAnimate"><?= e($t('animate_path')) ?></button>
          <button type="button" class="lab-btn lab-btn-ghost" id="armReset"><?= e($t('reset')) ?></button>
        </div>
        <p class="lab-note" dir="ltr">IK: cos θ₂ = (x²+y²−L₁²−L₂²)/(2L₁L₂)</p>
      </div>
    </div>
  </section>

  <!-- -------------------------------------------------------- sensors -->
  <section id="sensors" class="lab-section">
    <h2><?= e($t('sensors_h')) ?> <span class="lab-badge-sim"><?= e($t('simulated')) ?></span></h2>
    <p class="lab-lead"><?= e($t('sensors_p')) ?></p>
    <div class="lab-controls">
      <button type="button" class="lab-btn" id="sensorToggle"><?= e($t('pause')) ?></button>
      <span class="lab-note"><?= e($t('thresholds')) ?>:
        <i class="lab-dot lab-dot-warn"></i><?= e($t('warn')) ?>
        <i class="lab-dot lab-dot-crit"></i><?= e($t('critical')) ?>
      </span>
    </div>
    <div class="lab-grid lab-grid-2" id="sensorGrid"></div>
    <div class="lab-panel">
      <h3><?= e($t('alerts')) ?> <span class="lab-badge-sim"><?= e($t('simulated')) ?></span></h3>
      <ul class="lab-alerts" id="sensorAlerts"></ul>
    </div>
  </section>

  <!-- ---------------------------------------------------------- calib -->
  <section id="calib" class="lab-section">
    <h2><?= e($t('calib_h')) ?></h2>
    <p class="lab-lead"><?= e($t('calib_p')) ?></p>
    <div class="lab-panel">
      <div class="lab-controls lab-controls-wrap">
        <label><?= e($t('cols')) ?> <input type="number" id="cbCols" min="3" max="20" value="9"></label>
        <label><?= e($t('rows')) ?> <input type="number" id="cbRows" min="3" max="20" value="6"></label>
        <label><?= e($t('square_mm')) ?> <input type="number" id="cbSquare" min="1" max="200" step="0.5" value="25"></label>
        <span class="lab-note"><?= e($t('inner_corners')) ?>: <b id="cbInner" dir="ltr">8×5</b></span>
        <button type="button" class="lab-btn" id="cbDownload"><?= e($t('download_png')) ?></button>
        <button type="button" class="lab-btn lab-btn-ghost" id="cbPrint"><?= e($t('print_board')) ?></button>
      </div>
      <canvas id="cbCanvas" class="lab-canvas lab-canvas-cb" width="900" height="600"
              aria-label="<?= e($t('calib_h')) ?>"></canvas>
      <p class="lab-note"><?= e($t('calib_steps')) ?></p>
      <pre class="lab-code" dir="ltr">import cv2, numpy as np
cols, rows, sq = 9, 6, 25.0          # squares, square size mm
objp = np.zeros(((cols-1)*(rows-1), 3), np.float32)
objp[:, :2] = np.mgrid[0:cols-1, 0:rows-1].T.reshape(-1, 2) * sq
# ... findChessboardCorners on 15-25 photos, then:
rms, K, dist, rvecs, tvecs = cv2.calibrateCamera(objpoints, imgpoints, gray.shape[::-1], None, None)
print('RMS px:', rms)               # aim &lt; 0.5
print('K =\n', K)                   # fx, fy, cx, cy</pre>
    </div>
    <?php if ($calibrations !== []): ?>
      <h3 class="lab-subh"><?= e($t('saved_profiles')) ?></h3>
      <div class="lab-table-wrap">
        <table class="lab-table">
          <thead><tr><th><?= e($t('col_model')) ?></th><th>Camera</th>
            <th><?= e($t('cols')) ?>×<?= e($t('rows')) ?></th><th><?= e($t('square_mm')) ?></th>
            <th>fx / fy</th><th>cx / cy</th><th>RMS</th><th>Notes</th></tr></thead>
          <tbody>
          <?php foreach ($calibrations as $c): ?>
            <tr>
              <td><?= e($c['name']) ?></td>
              <td><bdi><?= e($c['camera']) ?></bdi></td>
              <td dir="ltr"><?= e((string)(int)$c['cols']) ?>×<?= e((string)(int)$c['rows_count']) ?></td>
              <td dir="ltr"><?= e(lab_fmt((float)$c['square_mm'], 1)) ?></td>
              <td dir="ltr"><?= $c['fx'] === null ? '—' : e(lab_fmt((float)$c['fx'], 1)) . ' / ' . e(lab_fmt((float)$c['fy'], 1)) ?></td>
              <td dir="ltr"><?= $c['cx'] === null ? '—' : e(lab_fmt((float)$c['cx'], 1)) . ' / ' . e(lab_fmt((float)$c['cy'], 1)) ?></td>
              <td dir="ltr"><?= $c['rms_error'] === null ? '—' : e(lab_fmt((float)$c['rms_error'], 3)) ?></td>
              <td><?= e($c['notes'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <!-- ----------------------------------------------------------- calc -->
  <section id="calc" class="lab-section">
    <h2><?= e($t('calc_h')) ?></h2>
    <div class="lab-grid lab-grid-2">
      <form class="lab-panel" method="get" id="fovForm">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <h3><?= e($t('fov_h')) ?> + <?= e($t('resolution_h')) ?></h3>
        <label>Sensor preset
          <select id="fovPreset">
            <option value="">—</option>
            <?php foreach (lab_sensor_presets() as $key => $p): ?>
              <option value="<?= e($key) ?>" data-w="<?= e((string)$p['w']) ?>" data-h="<?= e((string)$p['h']) ?>">
                <?= e($p['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="lab-form-grid">
          <label><?= e($t('focal_mm')) ?><input type="number" step="0.1" min="0.1" name="focal" id="fovFocal" value="<?= e((string)$focal) ?>"></label>
          <label><?= e($t('sensor_w')) ?><input type="number" step="0.001" min="0.1" name="sw" id="fovSw" value="<?= e((string)$sensorW) ?>"></label>
          <label><?= e($t('sensor_h')) ?><input type="number" step="0.001" min="0.1" name="sh" id="fovSh" value="<?= e((string)$sensorH) ?>"></label>
          <label><?= e($t('distance_m')) ?><input type="number" step="0.1" min="0.05" name="dist" id="fovDist" value="<?= e((string)$distance) ?>"></label>
          <label><?= e($t('img_w_px')) ?><input type="number" step="1" min="16" name="imgw" id="fovImgW" value="<?= e((string)$imgW) ?>"></label>
          <label><?= e($t('target_m')) ?><input type="number" step="0.01" min="0.001" name="target" id="fovTarget" value="<?= e((string)$targetM) ?>"></label>
        </div>
        <button type="submit" class="lab-btn"><?= e($t('calculate')) ?></button>
        <dl class="lab-results" dir="ltr">
          <div><dt><?= e($t('hfov')) ?></dt><dd id="resHfov"><?= e(lab_fmt($fov['h'], 1)) ?>°</dd></div>
          <div><dt><?= e($t('vfov')) ?></dt><dd id="resVfov"><?= e(lab_fmt($fov['v'], 1)) ?>°</dd></div>
          <div><dt><?= e($t('dfov')) ?></dt><dd id="resDfov"><?= e(lab_fmt($fov['d'], 1)) ?>°</dd></div>
          <div><dt><?= e($t('coverage')) ?></dt>
            <dd id="resCoverage"><?= e(lab_fmt($coverage['w'], 2)) ?> × <?= e(lab_fmt($coverage['h'], 2)) ?> m</dd></div>
          <div><dt><?= e($t('gsd')) ?></dt><dd id="resGsd"><?= e(lab_fmt($gsd, 2)) ?> mm/px</dd></div>
          <div><dt><?= e($t('pixels_on_target')) ?></dt><dd id="resPx"><?= e(lab_fmt($pxOnTarget, 0)) ?> px</dd></div>
        </dl>
        <canvas id="fovCanvas" class="lab-canvas lab-canvas-fov" width="520" height="240"
                aria-label="<?= e($t('fov_h')) ?>"></canvas>
      </form>

      <form class="lab-panel" method="get" id="metricsForm">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <h3><?= e($t('metrics_h')) ?></h3>
        <p class="lab-note"><?= e($t('metrics_p')) ?></p>
        <div class="lab-form-grid">
          <label>TP<input type="number" min="0" name="tp" id="mTp" value="<?= e((string)$tp) ?>"></label>
          <label>FP<input type="number" min="0" name="fp" id="mFp" value="<?= e((string)$fp) ?>"></label>
          <label>FN<input type="number" min="0" name="fn" id="mFn" value="<?= e((string)$fn) ?>"></label>
        </div>
        <button type="submit" class="lab-btn"><?= e($t('calculate')) ?></button>
        <dl class="lab-results" dir="ltr">
          <div><dt>Precision</dt><dd id="resPrec"><?= e(lab_fmt($prf['precision'], 3)) ?></dd></div>
          <div><dt>Recall</dt><dd id="resRec"><?= e(lab_fmt($prf['recall'], 3)) ?></dd></div>
          <div><dt>F1</dt><dd id="resF1"><?= e(lab_fmt($prf['f1'], 3)) ?></dd></div>
        </dl>
        <p class="lab-note" dir="ltr">
          Precision = TP/(TP+FP) · Recall = TP/(TP+FN) ·
          F1 = 2PR/(P+R) · IoU = |A∩B|/|A∪B| ·
          mAP = mean of per-class AP (area under PR curve)
        </p>
        <h3 class="lab-subh">IoU</h3>
        <div class="lab-form-grid" dir="ltr">
          <label>A x,y,w,h<input type="text" id="iouA" value="0,0,100,100"></label>
          <label>B x,y,w,h<input type="text" id="iouB" value="50,50,100,100"></label>
        </div>
        <p class="lab-readout" dir="ltr">IoU = <b id="resIou">0.143</b></p>
      </form>
    </div>
  </section>

  <footer class="lab-foot">
    <a href="../../index.php?lang=<?= e($lang) ?>">← <?= e($t('back_home')) ?></a>
    <a href="admin.php"><?= e($t('admin')) ?></a>
    <span>Mechavision Lab · <?= e($t('simulated')) ?> / <?= e($t('demo_label')) ?></span>
  </footer>
</main>

<script>
window.LAB_SENSORS = <?= $sensorJson ?>;
window.LAB_STRINGS = <?= $jsStrings ?>;
window.LAB_LANG = <?= json_encode($lang) ?>;
</script>
<script src="module.js" defer></script>
</body>
</html>
