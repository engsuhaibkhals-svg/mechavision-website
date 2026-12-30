<?php
/**
 * Mechavision Tools — public hub.
 * 24 engineering / developer tools. All calculation happens client-side
 * (module.js); the only server write is an explicit "Save to history"
 * POST (CSRF-protected), and only when schema.sql has been imported.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$rtl = is_rtl($lang);
$allStrings = require __DIR__ . '/lang.php';
$t = $allStrings[$lang] ?? $allStrings['en'];
$en = $allStrings['en'];

/* ---- Save-to-history endpoint (JSON) ------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'save_history') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'csrf']);
        exit;
    }
    $toolId = (string)($_POST['tool_id'] ?? '');
    $summary = (string)($_POST['summary'] ?? '');
    $enabled = mv_tools_enabled_map();
    if (!mv_tool_exists($toolId) || !($enabled[$toolId] ?? false)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'tool']);
        exit;
    }
    // Never persist anything that looks like a generated password: the JS
    // already sends a redacted summary, this is defence in depth.
    if ($toolId === 'password' && !str_starts_with($summary, 'Password generated')) {
        $summary = 'Password generated';
    }
    $id = mv_tool_history_save($toolId, $summary, $lang);
    echo json_encode(['ok' => $id !== null, 'id' => $id]);
    exit;
}

$enabledMap = mv_tools_enabled_map();
$registry = mv_tools_registry();
$categories = ['electrical', 'mechanical', 'control', 'dev', 'design', 'network'];
$recent = mv_tool_history_recent(12);

/**
 * Field definitions per tool:
 *   [suffix, labelKey|'literal label', type, default, options?]
 * Input ids are "{tool}-{suffix}" — module.js reads exactly those ids.
 */
$fields = [
    'ohm' => [
        ['v', 'voltage', 'number', '12'],
        ['i', 'current', 'number', ''],
        ['r', 'resistance', 'number', '4'],
        ['p', 'power', 'number', ''],
    ],
    'divider' => [
        ['vin', 'vin', 'number', '12'],
        ['r1', 'r1', 'number', '1000'],
        ['r2', 'r2', 'number', '2000'],
        ['vout', 'vout', 'number', ''],
    ],
    'led' => [
        ['vs', 'vsupply', 'number', '5'],
        ['vf', 'vled', 'number', '2.0'],
        ['ma', 'iled', 'number', '20'],
    ],
    'resistor' => [
        ['bands', 'bands', 'select', '4', ['4' => '4', '5' => '5', '6' => '6']],
    ],
    'torque' => [
        ['t', 'torque', 'number', '10'],
        ['p', 'power', 'number', ''],
        ['rpm', 'rpm', 'number', '3000'],
    ],
    'gear' => [
        ['zin', 'teeth_in', 'number', '20'],
        ['zout', 'teeth_out', 'number', '60'],
        ['rpm', 'input_rpm', 'number', '1800'],
        ['torque', 'input_torque', 'number', '5'],
        ['eff', 'efficiency', 'number', '98'],
    ],
    'belt' => [
        ['din', 'pulley_in', 'number', '100'],
        ['dout', 'pulley_out', 'number', '200'],
        ['centre', 'centre', 'number', '400'],
        ['rpm', 'input_rpm', 'number', '1450'],
    ],
    'units' => [
        ['value', 'value', 'number', '1'],
        ['cat', 'category', 'select', 'length', [
            'length' => 'Length', 'mass' => 'Mass', 'force' => 'Force',
            'pressure' => 'Pressure', 'temperature' => 'Temperature',
            'energy' => 'Energy', 'power' => 'Power', 'speed' => 'Speed',
            'torque' => 'Torque',
        ]],
        ['from', 'from', 'select', '', []],
        ['to', 'to', 'select', '', []],
    ],
    'pid' => [
        ['kp', 'kp', 'number', '2.0'],
        ['ki', 'ki', 'number', '1.0'],
        ['kd', 'kd', 'number', '0.1'],
        ['kgain', 'plant_gain', 'number', '1.0'],
        ['tau', 'plant_tau', 'number', '1.0'],
        ['sp', 'setpoint', 'number', '1.0'],
    ],
    'beam' => [
        ['type', 'beam_type', 'select', 'simply_point', [
            'cantilever_point' => 'Cantilever · point load at end (P, N)',
            'cantilever_udl'   => 'Cantilever · uniform load (w, N/m)',
            'simply_point'     => 'Simply supported · centre point (P, N)',
            'simply_udl'       => 'Simply supported · uniform load (w, N/m)',
            'fixed_point'      => 'Fixed–fixed · centre point (P, N)',
        ]],
        ['load', 'load', 'number', '1000'],
        ['length', 'length', 'number', '2'],
        ['e', 'modulus', 'number', '200'],
        ['b', 'width', 'number', '50'],
        ['h', 'height', 'number', '100'],
    ],
    'spring' => [
        ['d', 'wire_d', 'number', '2'],
        ['D', 'mean_coil', 'number', '16'],
        ['n', 'coils', 'number', '8'],
        ['g', 'shear', 'number', '79.3'],
        ['defl', 'deflection', 'number', '10'],
    ],
    'battery' => [
        ['cap', 'capacity', 'number', '3000'],
        ['load', 'load_ma', 'number', '250'],
        ['eff', 'efficiency', 'number', '85'],
    ],
    'wire' => [
        ['awg', 'awg', 'number', '12'],
        ['current', 'current', 'number', '10'],
        ['length', 'length', 'number', '5'],
    ],
    'qr' => [
        ['text', 'qr_text', 'text', 'https://mechavision.example/tools'],
    ],
    'password' => [
        ['len', 'length_chars', 'number', '20'],
        ['upper', 'uppercase', 'checkbox', '1'],
        ['lower', 'lowercase', 'checkbox', '1'],
        ['digits', 'digits', 'checkbox', '1'],
        ['symbols', 'symbols', 'checkbox', '1'],
    ],
    'palette' => [
        ['base', 'base_color', 'color', '#e11d2e'],
        ['fg', 'fg', 'color', '#ffffff'],
        ['bg', 'bg', 'color', '#0b0b0d'],
    ],
    'markdown' => [
        ['src', 'markdown_src', 'textarea',
         "# Mechavision\n\nWe build **machines that see**.\n\n- Mechatronics\n- Robotics\n- `vision` code\n\n> Living Eye — black, red, silver."],
    ],
    'json' => [
        ['src', 'json_src', 'textarea', '{"team":"Mechavision","members":4,"slogan":"We build machines that see"}'],
    ],
    'regex' => [
        ['pattern', 'pattern', 'text', '\\b\\w+@\\w+\\.\\w+\\b'],
        ['flags', 'flags', 'text', 'gi'],
        ['text', 'test_string', 'textarea', 'Mail us: team@mechavision.example or shada@uni.example — no spam.'],
    ],
    'encode' => [
        ['mode', 'category', 'select', 'base64', ['base64' => 'Base64', 'url' => 'URL']],
        ['dir', 'category', 'select', 'encode', ['encode' => 'Encode →', 'decode' => '← Decode']],
        ['text', 'input_text', 'textarea', 'Mechavision — We build machines that see'],
    ],
    'timestamp' => [
        ['ts', 'unix_ts', 'number', (string)time()],
        ['dt', 'datetime', 'datetime-local', ''],
    ],
    'uuidhash' => [
        ['text', 'input_text', 'text', 'Mechavision'],
        ['algo', 'category', 'select', 'SHA-256', [
            'SHA-1' => 'SHA-1', 'SHA-256' => 'SHA-256',
            'SHA-384' => 'SHA-384', 'SHA-512' => 'SHA-512',
        ]],
    ],
    'aspect' => [
        ['w', 'width', 'number', '1920'],
        ['h', 'height', 'number', '1080'],
        ['neww', 'width', 'number', '1280'],
        ['newh', 'height', 'number', ''],
    ],
    'subnet' => [
        ['ip', 'ip', 'text', '192.168.1.130'],
        ['prefix', 'prefix', 'number', '24'],
    ],
];

/** Small unit hints shown next to selected numeric fields. */
$hints = [
    'beam-e' => 'GPa (steel ≈ 200)', 'beam-length' => 'm',
    'beam-b' => 'mm', 'beam-h' => 'mm',
    'wire-length' => 'm, one way', 'spring-g' => 'GPa (steel ≈ 79.3)',
    'ohm-i' => '', 'divider-vout' => 'target — leave R2 blank to solve',
];

function render_field(string $tool, array $field, array $t, array $hints): void
{
    [$suffix, $labelKey, $type, $default] = $field;
    $options = $field[4] ?? [];
    $id = $tool . '-' . $suffix;
    $label = $t[$labelKey] ?? $labelKey;
    $wide = in_array($type, ['textarea'], true) ? ' field-wide' : '';
    echo '<label class="field' . $wide . '" for="' . e($id) . '">';
    echo '<span>' . e($label);
    if (!empty($hints[$id])) echo ' <small>' . e($hints[$id]) . '</small>';
    echo '</span>';
    if ($type === 'select') {
        echo '<select id="' . e($id) . '" name="' . e($id) . '">';
        foreach ($options as $value => $text) {
            $selected = (string)$value === (string)$default ? ' selected' : '';
            echo '<option value="' . e((string)$value) . '"' . $selected . '>' . e($text) . '</option>';
        }
        echo '</select>';
    } elseif ($type === 'textarea') {
        echo '<textarea id="' . e($id) . '" name="' . e($id) . '" rows="6" dir="auto">'
            . e($default) . '</textarea>';
    } elseif ($type === 'checkbox') {
        echo '<input type="checkbox" id="' . e($id) . '" name="' . e($id) . '"'
            . ($default === '1' ? ' checked' : '') . '>';
    } elseif ($type === 'color') {
        echo '<input type="color" id="' . e($id) . '" name="' . e($id)
            . '" value="' . e($default) . '">';
    } elseif ($type === 'number') {
        echo '<input type="number" step="any" inputmode="decimal" id="' . e($id)
            . '" name="' . e($id) . '" value="' . e($default) . '" dir="ltr">';
    } else {
        echo '<input type="' . e($type) . '" id="' . e($id) . '" name="' . e($id)
            . '" value="' . e($default) . '" dir="auto">';
    }
    echo '</label>' . "\n";
}

/** Extra bespoke markup some tools need beyond plain fields. */
function render_extras(string $tool, array $t): void
{
    switch ($tool) {
        case 'resistor':
            echo '<div class="resistor-visual" aria-hidden="true"><span class="rlead"></span>'
                . '<span class="rbody" id="resistor-body"></span><span class="rlead"></span></div>';
            echo '<div class="fields">';
            for ($k = 1; $k <= 6; $k++) {
                echo '<label class="field" id="resistor-bandwrap' . $k . '" for="resistor-band' . $k . '">'
                    . '<span>' . e($t['band']) . ' ' . $k . '</span>'
                    . '<select id="resistor-band' . $k . '"></select></label>';
            }
            echo '</div>';
            break;
        case 'pid':
            echo '<canvas id="pid-canvas" class="pid-canvas" width="640" height="260"></canvas>';
            break;
        case 'qr':
            echo '<div class="qr-wrap"><canvas id="qr-canvas" width="296" height="296"></canvas>'
                . '<button type="button" class="btn btn-ghost" id="qr-download">'
                . e($t['download_png']) . '</button></div>';
            break;
        case 'password':
            echo '<label class="field field-wide" for="password-out"><span>' . e($t['result'])
                . '</span><input type="text" id="password-out" readonly dir="ltr" '
                . 'autocomplete="off" placeholder="••••••••••••••••"></label>';
            break;
        case 'markdown':
            echo '<div class="field field-wide"><span>' . e($t['preview']) . '</span>'
                . '<div id="markdown-preview" class="md-preview"></div></div>';
            break;
        case 'json':
            echo '<label class="field field-wide" for="json-out"><span>' . e($t['result'])
                . '</span><textarea id="json-out" rows="8" readonly dir="ltr"></textarea></label>'
                . '<button type="button" class="btn btn-ghost" id="json-minify">'
                . e($t['minify']) . '</button>';
            break;
        case 'encode':
            echo '<label class="field field-wide" for="encode-out"><span>' . e($t['result'])
                . '</span><textarea id="encode-out" rows="4" readonly dir="ltr"></textarea></label>';
            break;
        case 'units':
            echo '<button type="button" class="btn btn-ghost" id="units-swap">⇄ '
                . e($t['from']) . ' / ' . e($t['to']) . '</button>';
            break;
        case 'timestamp':
            echo '<button type="button" class="btn btn-ghost" id="timestamp-now">'
                . e($t['now']) . '</button>';
            break;
        case 'wire':
            echo '<div id="wire-table" class="wire-table"></div>';
            break;
    }
}

$jsStrings = [
    'invalid' => $t['invalid'],
    'copied' => $t['copied'],
    'saved' => $t['saved'],
    'save' => $t['save'],
    'saveFailed' => $t['save_failed'],
    'qrTooLong' => $t['qr_too_long'],
    'strength' => $t['strength'],
    'entropy' => $t['entropy'],
    'matches' => $t['matches'],
    'valid' => $t['valid'],
    'invalidJson' => $t['invalid_json'],
];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $rtl ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['title']) ?> — Mechavision</title>
<meta name="description" content="<?= e($t['subtitle']) ?>">
<link rel="stylesheet" href="module.css">
</head>
<body>
<header class="tools-hero">
  <div class="wrap">
    <p class="kicker"><span class="eye" aria-hidden="true"></span> MECHAVISION</p>
    <h1><?= e($t['title']) ?></h1>
    <p class="sub"><?= e($t['subtitle']) ?></p>
    <p class="note"><?= e($t['note_client']) ?></p>
    <nav class="hero-nav" aria-label="Language">
      <a href="../../index.php"><?= e($t['home']) ?></a>
      <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $name): ?>
        <a href="?lang=<?= e($code) ?>"<?= $code === $lang ? ' class="active" aria-current="true"' : '' ?>><?= e($name) ?></a>
      <?php endforeach; ?>
      <?php if (!empty($_SESSION['admin_id'])): ?>
        <a href="admin.php"><?= e($t['admin']) ?></a>
      <?php endif; ?>
    </nav>
    <div class="toolbar">
      <input type="search" id="tool-search" placeholder="<?= e($t['search']) ?>"
             aria-label="<?= e($t['search']) ?>">
      <div class="filters" role="group" aria-label="<?= e($t['category']) ?>">
        <button type="button" class="filter-chip active" data-cat="all"><?= e($t['all']) ?></button>
        <?php foreach ($categories as $cat): ?>
          <button type="button" class="filter-chip" data-cat="<?= e($cat) ?>"><?= e($t['cat_' . $cat]) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</header>

<main class="wrap">
  <section class="cards" aria-label="<?= e($t['title']) ?>">
    <?php foreach ($registry as $toolId => $cat): if (!($enabledMap[$toolId] ?? true)) continue; ?>
      <a class="tool-card" href="#tool-<?= e($toolId) ?>" data-tool="<?= e($toolId) ?>"
         data-cat="<?= e($cat) ?>"
         data-search="<?= e($toolId . ' ' . $en['tool_' . $toolId] . ' '
             . $allStrings['ku']['tool_' . $toolId] . ' ' . $allStrings['ar']['tool_' . $toolId]) ?>">
        <span class="card-cat"><?= e($t['cat_' . $cat]) ?></span>
        <strong><?= e($t['tool_' . $toolId]) ?></strong>
        <span><?= e($t['tool_' . $toolId . '_desc']) ?></span>
      </a>
    <?php endforeach; ?>
  </section>

  <?php foreach ($registry as $toolId => $cat): if (!($enabledMap[$toolId] ?? true)) continue; ?>
  <section class="tool" id="tool-<?= e($toolId) ?>" data-tool="<?= e($toolId) ?>" data-cat="<?= e($cat) ?>">
    <header class="tool-head">
      <div>
        <span class="card-cat"><?= e($t['cat_' . $cat]) ?></span>
        <h2><?= e($t['tool_' . $toolId]) ?></h2>
        <p><?= e($t['tool_' . $toolId . '_desc']) ?></p>
        <?php if ($toolId === 'ohm'): ?><p class="tool-note"><?= e($t['leave_blank']) ?></p><?php endif; ?>
      </div>
      <div class="tool-actions">
        <button type="button" class="btn btn-red" data-action="calc" data-tool="<?= e($toolId) ?>"><?= e($t['calculate']) ?></button>
        <button type="button" class="btn btn-ghost" data-action="copy" data-tool="<?= e($toolId) ?>"><?= e($t['copy']) ?></button>
        <button type="button" class="btn btn-ghost" data-action="save" data-tool="<?= e($toolId) ?>"><?= e($t['save']) ?></button>
      </div>
    </header>
    <div class="fields">
      <?php foreach ($fields[$toolId] ?? [] as $field) render_field($toolId, $field, $t, $hints); ?>
    </div>
    <?php render_extras($toolId, $t); ?>
    <div class="tool-out" id="out-<?= e($toolId) ?>" aria-live="polite"></div>
  </section>
  <?php endforeach; ?>

  <?php if ($recent): ?>
  <section class="tool history">
    <h2><?= e($t['history']) ?></h2>
    <ul class="history-list">
      <?php foreach ($recent as $row): ?>
        <li>
          <strong><?= e($t['tool_' . $row['tool_id']] ?? $row['tool_id']) ?></strong>
          <span dir="auto"><?= e($row['summary']) ?></span>
          <time dir="ltr"><?= e($row['created_at']) ?></time>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</main>

<footer class="tools-footer">
  <div class="wrap">
    <p>◉ Mechavision — We build machines that see.</p>
  </div>
</footer>

<script>
window.MV_TOOLS = <?= json_encode([
    'csrf' => csrf_token(),
    'saveUrl' => 'index.php',
    'lang' => $lang,
    'strings' => $jsStrings,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="module.js" defer></script>
</body>
</html>
