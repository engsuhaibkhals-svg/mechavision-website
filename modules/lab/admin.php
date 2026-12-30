<?php
/**
 * Mechavision Lab — admin.
 * CRUD for models / datasets / demos / sensors (incl. thresholds) /
 * calibration profiles, plus annotation import + review list.
 * Auth: site admin session; CSRF on every POST; prepared statements only;
 * column names come from a fixed whitelist config below, never from input.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}

$lang = current_lang();
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$t = fn(string $k): string => lab_t($lang, $k);

/* Field config: [column, label, type, options?]
 * type: text | textarea | number | int | select | url
 * Only columns listed here can ever be written. */
$ENTITIES = [
    'models' => [
        'table' => 'mv_lab_models',
        'title' => $t('nav_models'),
        'fields' => [
            ['slug', 'Slug', 'text'], ['name_ku', 'Name (ku)', 'text'],
            ['name_ar', 'Name (ar)', 'text'], ['name_en', 'Name (en)', 'text'],
            ['task', $t('col_task'), 'select',
                ['detection', 'segmentation', 'pose', 'ocr', 'tracking', 'classification']],
            ['architecture', 'Architecture', 'text'],
            ['input_size', $t('col_input'), 'text'],
            ['params_m', $t('col_params'), 'number'],
            ['map50', 'mAP@50 (0–1)', 'number'], ['map5095', 'mAP@50-95 (0–1)', 'number'],
            ['precision_v', $t('col_prec') . ' (0–1)', 'number'],
            ['recall_v', $t('col_recall') . ' (0–1)', 'number'],
            ['latency_ms', $t('col_latency'), 'number'], ['fps', 'FPS', 'number'],
            ['license', $t('col_license'), 'text'], ['framework', $t('col_framework'), 'text'],
            ['download_url', 'URL', 'url'],
            ['desc_ku', 'Description (ku)', 'textarea'], ['desc_ar', 'Description (ar)', 'textarea'],
            ['desc_en', 'Description (en)', 'textarea'],
            ['status', $t('status'), 'select', ['active', 'draft']],
            ['sort_order', 'Sort', 'int'],
        ],
        'list' => ['name_en', 'task', 'map5095', 'latency_ms', 'status'],
    ],
    'datasets' => [
        'table' => 'mv_lab_datasets',
        'title' => $t('nav_datasets'),
        'fields' => [
            ['slug', 'Slug', 'text'], ['name_ku', 'Name (ku)', 'text'],
            ['name_ar', 'Name (ar)', 'text'], ['name_en', 'Name (en)', 'text'],
            ['task', $t('col_task'), 'select',
                ['detection', 'segmentation', 'pose', 'ocr', 'tracking', 'classification']],
            ['images_count', $t('images'), 'int'], ['classes_count', $t('classes'), 'int'],
            ['annotations_count', $t('annotations'), 'int'], ['size_mb', $t('size') . ' (MB)', 'int'],
            ['license', $t('col_license'), 'text'], ['source_url', 'URL', 'url'],
            ['desc_ku', 'Description (ku)', 'textarea'], ['desc_ar', 'Description (ar)', 'textarea'],
            ['desc_en', 'Description (en)', 'textarea'],
            ['status', $t('status'), 'select', ['active', 'draft']],
            ['sort_order', 'Sort', 'int'],
        ],
        'list' => ['name_en', 'task', 'images_count', 'classes_count', 'status'],
    ],
    'demos' => [
        'table' => 'mv_lab_demos',
        'title' => $t('nav_demos'),
        'fields' => [
            ['slug', 'Slug', 'text'], ['name_ku', 'Name (ku)', 'text'],
            ['name_ar', 'Name (ar)', 'text'], ['name_en', 'Name (en)', 'text'],
            ['demo_type', 'Type', 'select',
                ['detection', 'segmentation', 'pose', 'ocr', 'tracking',
                 'classification', 'annotation', 'robotics', 'sensors']],
            ['model_id', $t('col_model') . ' ID (blank = none)', 'int_or_null'],
            ['demo_url', 'URL / #anchor', 'text'],
            ['config_json', 'Config JSON', 'textarea'],
            ['desc_ku', 'Description (ku)', 'textarea'], ['desc_ar', 'Description (ar)', 'textarea'],
            ['desc_en', 'Description (en)', 'textarea'],
            ['status', $t('status'), 'select', ['active', 'draft']],
            ['sort_order', 'Sort', 'int'],
        ],
        'list' => ['name_en', 'demo_type', 'model_id', 'status'],
    ],
    'sensors' => [
        'table' => 'mv_lab_sensors',
        'title' => $t('nav_sensors') . ' (' . $t('simulated') . ')',
        'fields' => [
            ['slug', 'Slug', 'text'], ['name_ku', 'Name (ku)', 'text'],
            ['name_ar', 'Name (ar)', 'text'], ['name_en', 'Name (en)', 'text'],
            ['sensor_type', 'Type', 'select',
                ['temperature', 'vibration', 'current', 'voltage', 'humidity', 'pressure', 'other']],
            ['unit', $t('unit'), 'text'], ['location', $t('location'), 'text'],
            ['warn_low', $t('warn') . ' low (blank = off)', 'number_or_null'],
            ['warn_high', $t('warn') . ' high (blank = off)', 'number_or_null'],
            ['crit_low', $t('critical') . ' low (blank = off)', 'number_or_null'],
            ['crit_high', $t('critical') . ' high (blank = off)', 'number_or_null'],
            ['sim_base', 'Sim base', 'number'], ['sim_amp', 'Sim amplitude', 'number'],
            ['sim_period', 'Sim period (s)', 'int'],
            ['status', $t('status'), 'select', ['active', 'draft']],
            ['sort_order', 'Sort', 'int'],
        ],
        'list' => ['name_en', 'sensor_type', 'unit', 'warn_high', 'crit_high', 'status'],
    ],
    'calibrations' => [
        'table' => 'mv_lab_calibrations',
        'title' => $t('saved_profiles'),
        'fields' => [
            ['name', 'Name', 'text'], ['camera', 'Camera', 'text'],
            ['cols', $t('cols'), 'int'], ['rows_count', $t('rows'), 'int'],
            ['square_mm', $t('square_mm'), 'number'],
            ['fx', 'fx (blank until calibrated)', 'number_or_null'],
            ['fy', 'fy', 'number_or_null'],
            ['cx', 'cx', 'number_or_null'], ['cy', 'cy', 'number_or_null'],
            ['rms_error', 'RMS error (px)', 'number_or_null'],
            ['notes', 'Notes', 'textarea'],
        ],
        'list' => ['name', 'camera', 'cols', 'rows_count', 'rms_error'],
    ],
];

$entity = (string)($_GET['e'] ?? 'models');
if (!isset($ENTITIES[$entity]) && $entity !== 'annotations') {
    $entity = 'models';
}
$tablesReady = lab_table_ready('mv_lab_models');
$flash = take_flash();

/** Sanitise one posted value according to its configured type. */
function lab_admin_value(string $type, $raw, array $options = [])
{
    $raw = is_string($raw) ? trim($raw) : $raw;
    switch ($type) {
        case 'int':
            return max(0, (int)$raw);
        case 'int_or_null':
            return ($raw === '' || $raw === null || (int)$raw <= 0) ? null : (int)$raw;
        case 'number':
            return is_numeric($raw) ? (float)$raw : 0.0;
        case 'number_or_null':
            return ($raw === '' || $raw === null || !is_numeric($raw)) ? null : (float)$raw;
        case 'select':
            return in_array($raw, $options, true) ? $raw : ($options[0] ?? '');
        case 'url':
            if ($raw === '') {
                return '';
            }
            return filter_var($raw, FILTER_VALIDATE_URL) ? mb_substr($raw, 0, 500) : '';
        case 'textarea':
            return mb_substr((string)$raw, 0, 5000);
        default:
            return mb_substr((string)$raw, 0, 500);
    }
}

function lab_admin_redirect(string $entity, string $msg, string $type = 'ok'): void
{
    flash($type, $msg);
    header('Location: admin.php?e=' . urlencode($entity));
    exit;
}

/* ------------------------------------------------------------- POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$tablesReady) {
        lab_admin_redirect($entity, $t('missing_tables'), 'err');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($entity === 'annotations') {
        if ($action === 'import') {
            // Import boxes exported by the public annotation tool (plain or
            // COCO-ish JSON). Stored for review; nothing is auto-published.
            $json = (string)($_POST['boxes_json'] ?? '');
            $data = json_decode($json, true);
            $boxes = [];
            if (is_array($data)) {
                $rawBoxes = $data['boxes'] ?? $data['annotations'] ?? [];
                $imgW = max(1, (int)($data['image']['width'] ?? 0));
                $imgH = max(1, (int)($data['image']['height'] ?? 0));
                foreach ((array)$rawBoxes as $b) {
                    if (!is_array($b)) {
                        continue;
                    }
                    if (isset($b['bbox']) && is_array($b['bbox']) && count($b['bbox']) === 4 && $imgW > 1) {
                        // COCO pixels -> normalised
                        $b = ['label' => (string)($b['label'] ?? ('class_' . ($b['category_id'] ?? 0))),
                              'x' => $b['bbox'][0] / $imgW, 'y' => $b['bbox'][1] / $imgH,
                              'w' => $b['bbox'][2] / $imgW, 'h' => $b['bbox'][3] / $imgH];
                    }
                    $v = lab_validate_box($b);
                    if ($v['ok']) {
                        $boxes[] = $v['box'];
                    }
                }
            }
            if ($boxes === []) {
                lab_admin_redirect('annotations', 'No valid boxes found in that JSON.', 'err');
            }
            $labels = implode(',', array_unique(array_column($boxes, 'label')));
            db()->prepare(
                'INSERT INTO mv_lab_annotations (image_name, label, boxes_json, boxes_count, annotator, status)
                 VALUES (?,?,?,?,?,?)'
            )->execute([
                mb_substr(trim((string)($_POST['image_name'] ?? '')), 0, 255),
                mb_substr($labels, 0, 120),
                json_encode($boxes, JSON_UNESCAPED_UNICODE),
                count($boxes),
                mb_substr((string)($_SESSION['admin_name'] ?? 'admin'), 0, 120),
                'new',
            ]);
            lab_admin_redirect('annotations', 'Imported ' . count($boxes) . ' boxes.');
        }
        if ($action === 'status') {
            $status = (string)($_POST['status'] ?? 'new');
            if (in_array($status, ['new', 'reviewed', 'rejected'], true)) {
                db()->prepare('UPDATE mv_lab_annotations SET status = ? WHERE id = ?')
                    ->execute([$status, (int)($_POST['id'] ?? 0)]);
            }
            lab_admin_redirect('annotations', 'Status updated.');
        }
        if ($action === 'delete') {
            db()->prepare('DELETE FROM mv_lab_annotations WHERE id = ?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            lab_admin_redirect('annotations', 'Deleted.');
        }
        lab_admin_redirect('annotations', 'Unknown action.', 'err');
    }

    $cfg = $ENTITIES[$entity];
    $table = $cfg['table']; // from whitelist config only

    if ($action === 'delete') {
        db()->prepare("DELETE FROM {$table} WHERE id = ?")
            ->execute([(int)($_POST['id'] ?? 0)]);
        lab_admin_redirect($entity, 'Deleted.');
    }

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $cols = [];
        $vals = [];
        foreach ($cfg['fields'] as $f) {
            [$col, , $type] = $f;
            $options = $f[3] ?? [];
            $cols[] = $col;
            $vals[] = lab_admin_value($type, $_POST[$col] ?? '', $options);
        }
        // Slug sanity where present.
        $slugIdx = array_search('slug', $cols, true);
        if ($slugIdx !== false) {
            $slug = strtolower(preg_replace('/[^a-z0-9\-]+/', '-', (string)$vals[$slugIdx]));
            $slug = trim($slug, '-');
            if ($slug === '') {
                lab_admin_redirect($entity, 'Slug is required (a-z, 0-9, -).', 'err');
            }
            $vals[$slugIdx] = $slug;
        }
        // Metric ratios must stay in [0,1] so the zoo bars stay honest.
        foreach (['map50', 'map5095', 'precision_v', 'recall_v'] as $ratioCol) {
            $i = array_search($ratioCol, $cols, true);
            if ($i !== false) {
                $vals[$i] = max(0.0, min(1.0, (float)$vals[$i]));
            }
        }
        try {
            if ($id > 0) {
                $set = implode(', ', array_map(fn($c) => "{$c} = ?", $cols));
                $vals[] = $id;
                db()->prepare("UPDATE {$table} SET {$set} WHERE id = ?")->execute($vals);
            } else {
                $names = implode(', ', $cols);
                $marks = implode(', ', array_fill(0, count($cols), '?'));
                db()->prepare("INSERT INTO {$table} ({$names}) VALUES ({$marks})")->execute($vals);
            }
        } catch (PDOException $ex) {
            lab_admin_redirect($entity, 'Save failed (duplicate slug?): ' . $ex->getMessage(), 'err');
        }
        lab_admin_redirect($entity, 'Saved.');
    }
    lab_admin_redirect($entity, 'Unknown action.', 'err');
}

/* -------------------------------------------------------------- GET */
$rows = [];
$editing = null;
if ($tablesReady && $entity !== 'annotations') {
    $table = $ENTITIES[$entity]['table'];
    $order = $entity === 'calibrations' ? 'id DESC' : 'sort_order, id';
    $rows = db()->query("SELECT * FROM {$table} ORDER BY {$order}")->fetchAll();
    $editId = (int)($_GET['edit'] ?? 0);
    if ($editId > 0) {
        $st = db()->prepare("SELECT * FROM {$table} WHERE id = ?");
        $st->execute([$editId]);
        $editing = $st->fetch() ?: null;
    }
}
$annotations = $entity === 'annotations' ? lab_annotations(200) : [];
$counts = lab_counts();
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t('title')) ?> — <?= e($t('admin')) ?></title>
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="module.css">
</head>
<body class="lab">
<header class="lab-top">
  <a class="lab-brand" href="index.php?lang=<?= e($lang) ?>">
    <span class="lab-eye" aria-hidden="true"><i></i></span>
    MECHA<b>VISION</b> <span class="lab-brand-sub">LAB · <?= e($t('admin')) ?></span>
  </a>
  <nav class="lab-nav">
    <?php foreach ($ENTITIES as $key => $cfg): ?>
      <a href="admin.php?e=<?= e($key) ?>" class="<?= $entity === $key ? 'on' : '' ?>"><?= e($cfg['title']) ?></a>
    <?php endforeach; ?>
    <a href="admin.php?e=annotations" class="<?= $entity === 'annotations' ? 'on' : '' ?>"><?= e($t('annotations')) ?></a>
    <a href="../../admin/index.php">Site admin</a>
    <a href="index.php?lang=<?= e($lang) ?>"><?= e($t('view_demo')) ?></a>
  </nav>
</header>

<main class="lab-wrap">
  <h1 class="lab-admin-h"><?= e($t('title')) ?> — <?= e($t('admin')) ?></h1>
  <p class="lab-note"><?= e($t('honest_note')) ?></p>
  <?php if ($flash): ?>
    <p class="lab-flash lab-flash-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></p>
  <?php endif; ?>
  <?php if (!$tablesReady): ?>
    <p class="lab-honest"><?= e($t('missing_tables')) ?>
      <code dir="ltr">mysql DB &lt; modules/lab/schema.sql</code></p>
  <?php endif; ?>

  <div class="lab-stats">
    <div><strong><?= e((string)$counts['models']) ?></strong><span><?= e($t('stat_models')) ?></span></div>
    <div><strong><?= e((string)$counts['datasets']) ?></strong><span><?= e($t('stat_datasets')) ?></span></div>
    <div><strong><?= e((string)$counts['demos']) ?></strong><span><?= e($t('stat_demos')) ?></span></div>
    <div><strong><?= e((string)$counts['sensors']) ?></strong><span><?= e($t('stat_sensors')) ?></span></div>
  </div>

  <?php if ($entity === 'annotations'): ?>
    <section class="lab-panel">
      <h2><?= e($t('annotations')) ?> — import</h2>
      <p class="lab-note">Paste JSON exported from the public annotation tool
        (plain <code dir="ltr">{boxes:[…]}</code> or COCO). Boxes are validated
        and stored normalised for review.</p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="import">
        <label>Image name <input type="text" name="image_name" maxlength="255"></label>
        <label>JSON <textarea name="boxes_json" class="lab-json" rows="8" dir="ltr" required></textarea></label>
        <button type="submit" class="lab-btn">Import</button>
      </form>
    </section>
    <section class="lab-panel">
      <h2><?= e($t('annotations')) ?> (<?= e((string)count($annotations)) ?>)</h2>
      <?php if ($annotations === []): ?>
        <p class="lab-note"><?= e($t('no_results')) ?></p>
      <?php else: ?>
      <div class="lab-table-wrap">
        <table class="lab-table">
          <thead><tr><th>ID</th><th>Image</th><th>Labels</th><th><?= e($t('annotations')) ?></th>
            <th>By</th><th><?= e($t('status')) ?></th><th>Created</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($annotations as $a): ?>
            <tr>
              <td dir="ltr"><?= e((string)(int)$a['id']) ?></td>
              <td><bdi><?= e($a['image_name']) ?></bdi></td>
              <td><bdi><?= e($a['label']) ?></bdi></td>
              <td dir="ltr"><?= e((string)(int)$a['boxes_count']) ?></td>
              <td><?= e($a['annotator']) ?></td>
              <td>
                <form method="post" class="lab-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= e((string)(int)$a['id']) ?>">
                  <select name="status" onchange="this.form.submit()">
                    <?php foreach (['new', 'reviewed', 'rejected'] as $s): ?>
                      <option value="<?= e($s) ?>" <?= $a['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td dir="ltr"><?= e($a['created_at']) ?></td>
              <td>
                <details><summary>JSON</summary>
                  <pre class="lab-code" dir="ltr"><?= e($a['boxes_json'] ?? '') ?></pre></details>
                <form method="post" class="lab-inline-form"
                      onsubmit="return confirm('<?= e($t('delete')) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e((string)(int)$a['id']) ?>">
                  <button type="submit" class="lab-btn lab-btn-danger"><?= e($t('delete')) ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>

  <?php else: $cfg = $ENTITIES[$entity]; ?>
    <section class="lab-panel">
      <h2><?= e($cfg['title']) ?> (<?= e((string)count($rows)) ?>)</h2>
      <?php if ($rows === []): ?>
        <p class="lab-note"><?= e($t('no_results')) ?></p>
      <?php else: ?>
      <div class="lab-table-wrap">
        <table class="lab-table">
          <thead><tr><th>ID</th>
            <?php foreach ($cfg['list'] as $col): ?><th><?= e($col) ?></th><?php endforeach; ?>
            <th></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td dir="ltr"><?= e((string)(int)$r['id']) ?></td>
              <?php foreach ($cfg['list'] as $col): ?>
                <td><bdi><?= e((string)($r[$col] ?? '—')) ?></bdi></td>
              <?php endforeach; ?>
              <td class="lab-row-actions">
                <a class="lab-btn lab-btn-ghost"
                   href="admin.php?e=<?= e($entity) ?>&edit=<?= e((string)(int)$r['id']) ?>">Edit</a>
                <form method="post" class="lab-inline-form"
                      onsubmit="return confirm('<?= e($t('delete')) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e((string)(int)$r['id']) ?>">
                  <button type="submit" class="lab-btn lab-btn-danger"><?= e($t('delete')) ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>

    <section class="lab-panel">
      <h2><?= $editing ? 'Edit #' . e((string)(int)$editing['id']) : 'New' ?> — <?= e($cfg['title']) ?></h2>
      <form method="post" class="lab-admin-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= e((string)(int)($editing['id'] ?? 0)) ?>">
        <?php foreach ($cfg['fields'] as $f):
            [$col, $label, $type] = $f;
            $options = $f[3] ?? [];
            $val = $editing[$col] ?? '';
            if ($val === null) {
                $val = '';
            }
        ?>
          <label><?= e($label) ?>
            <?php if ($type === 'textarea'): ?>
              <textarea name="<?= e($col) ?>" rows="3"><?= e((string)$val) ?></textarea>
            <?php elseif ($type === 'select'): ?>
              <select name="<?= e($col) ?>">
                <?php foreach ($options as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= (string)$val === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                <?php endforeach; ?>
              </select>
            <?php elseif ($type === 'number' || $type === 'number_or_null'): ?>
              <input type="number" step="any" name="<?= e($col) ?>" value="<?= e((string)$val) ?>" dir="ltr">
            <?php elseif ($type === 'int' || $type === 'int_or_null'): ?>
              <input type="number" step="1" min="0" name="<?= e($col) ?>" value="<?= e((string)$val) ?>" dir="ltr">
            <?php else: ?>
              <input type="text" name="<?= e($col) ?>" value="<?= e((string)$val) ?>"
                     <?= in_array($col, ['slug', 'download_url', 'source_url', 'demo_url'], true) ? 'dir="ltr"' : '' ?>>
            <?php endif; ?>
          </label>
        <?php endforeach; ?>
        <div class="lab-controls">
          <button type="submit" class="lab-btn">Save</button>
          <?php if ($editing): ?>
            <a class="lab-btn lab-btn-ghost" href="admin.php?e=<?= e($entity) ?>">Cancel edit</a>
          <?php endif; ?>
        </div>
      </form>
      <?php if ($entity === 'sensors'): ?>
        <p class="lab-note"><?= e($t('sensors_p')) ?> Thresholds above drive the
          warn/critical lines and alerts on the public dashboard.</p>
      <?php endif; ?>
      <?php if ($entity === 'models'): ?>
        <p class="lab-note"><?= e($t('models_p')) ?></p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
</body>
</html>
