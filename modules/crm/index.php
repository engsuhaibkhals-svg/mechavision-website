<?php
/**
 * Mechavision CRM — public page: lead capture (scored), quotation
 * request, newsletter/segment signup. Own layout, ku/ar/en RTL.
 * Graceful when schema.sql has not been imported yet.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$all = require __DIR__ . '/lang.php';
$t = $all[$lang] ?? $all['ku'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = false;
try {
    $ready = crm_tables_ready();
} catch (Throwable $ex) {
    $ready = false;
}
$msg = null;      // ['ok'|'err', text]
$priority = null; // hot|warm|cold after a lead/quote submit

/* Simple session rate limit: 5 public submits per 10 minutes. */
function crm_rate_ok(): bool
{
    $now = time();
    $_SESSION['crm_hits'] = array_values(array_filter(
        (array)($_SESSION['crm_hits'] ?? []),
        static fn($ts) => $now - (int)$ts < 600
    ));
    if (count($_SESSION['crm_hits']) >= 5) {
        return false;
    }
    $_SESSION['crm_hits'][] = $now;
    return true;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    // Honeypot: bots fill the hidden "website" field; humans never see it.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        $msg = ['ok', $t['lead_ok']];
    } elseif (!crm_rate_ok()) {
        $msg = ['err', $t['err_rate']];
    } elseif ($action === 'lead' || $action === 'quote') {
        [$clean, $errors] = crm_validate_lead(array_merge($_POST, ['lang' => $lang]));
        if ($errors) {
            $msg = ['err', $t['err_required']];
        } else {
            if ($action === 'quote') {
                $qty = max(1, (int)($_POST['qty'] ?? 1));
                $clean['message'] = trim($clean['message']
                    . "\n[Quotation request · qty/cameras: {$qty}]");
                if ($clean['source'] === 'website') {
                    $clean['source'] = 'website';
                }
            }
            $score = crm_score_lead($clean);
            $priority = crm_score_grade($score);
            if ($ready) {
                try {
                    $leadId = crm_create_lead($clean);
                    if ($leadId > 0 && !empty($_POST['interests'])) {
                        crm_attach_tags($leadId, crm_parse_tags(
                            implode(',', array_map('strval', (array)$_POST['interests']))
                        ));
                    }
                    $msg = ['ok', $action === 'quote' ? $t['quote_ok'] : $t['lead_ok']];
                } catch (Throwable $ex) {
                    $msg = ['err', $t['no_tables']];
                }
            } else {
                $msg = ['err', $t['no_tables']];
            }
        }
    } elseif ($action === 'newsletter') {
        $email = crm_normalize_email((string)($_POST['email'] ?? ''));
        if (!crm_valid_email($email)) {
            $msg = ['err', $t['err_email']];
        } elseif (!$ready || !table_exists('mv_crm_subscribers')) {
            $msg = ['err', $t['no_tables']];
        } else {
            $lists = array_map('strval', (array)($_POST['lists'] ?? ['vision-news']));
            crm_upsert_subscriber($email, (string)($_POST['name'] ?? ''), $lang, $lists);
            $msg = ['ok', $t['news_ok']];
        }
    }
}

/* Public lists for the newsletter segment picker. */
$lists = [];
if ($ready && table_exists('mv_crm_lists')) {
    try {
        $lists = db()->query(
            'SELECT * FROM mv_crm_lists WHERE is_public = 1 ORDER BY id'
        )->fetchAll();
    } catch (Throwable $ex) {
        $lists = [];
    }
}
if (!$lists) {
    $lists = [
        ['slug' => 'vision-news', 'name_ku' => 'هەواڵی بینین', 'name_ar' => 'أخبار الرؤية', 'name_en' => 'Vision news'],
        ['slug' => 'robotics', 'name_ku' => 'ڕۆبۆتیک', 'name_ar' => 'الروبوتات', 'name_en' => 'Robotics'],
        ['slug' => 'courses', 'name_ku' => 'کۆرسەکان', 'name_ar' => 'الدورات', 'name_en' => 'Courses'],
    ];
}
$listName = static fn(array $l): string =>
    (string)($l['name_' . $lang] ?? $l['name_en'] ?? $l['slug']);

function crm_options(array $values, array $labels, string $selected = ''): void
{
    foreach ($values as $v) {
        echo '<option value="' . e($v) . '"'
            . ($v === $selected ? ' selected' : '') . '>'
            . e($labels[$v] ?? $v) . '</option>';
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['title']) ?> — Mechavision</title>
<meta name="description" content="<?= e($t['hero_sub']) ?>">
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css">
</head>
<body>
<main>
<section class="crm-hero">
  <div class="wrap">
    <p class="kicker">◉ <?= e($t['kicker']) ?></p>
    <h1><?= e($t['hero_title']) ?></h1>
    <p><?= e($t['hero_sub']) ?></p>
    <nav class="crm-lang" aria-label="<?= e($t['lang_label']) ?>">
      <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
      <a href="?lang=<?= e($code) ?>" class="<?= $code === $lang ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</section>

<section style="padding-top:10px">
  <div class="wrap">
    <?php if ($msg): ?>
    <div class="alert <?= $msg[0] === 'ok' ? 'ok' : 'err' ?>" role="status">
      <?= e($msg[1]) ?>
      <?php if ($priority): ?><br><?= e($t['priority_' . $priority]) ?><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (!$ready): ?>
    <div class="alert err"><?= e($t['no_tables']) ?></div>
    <?php endif; ?>

    <div class="crm-tabs" role="tablist">
      <button type="button" class="crm-tab on" data-crm-tab="lead"><?= e($t['tab_lead']) ?></button>
      <button type="button" class="crm-tab" data-crm-tab="quote"><?= e($t['tab_quote']) ?></button>
      <button type="button" class="crm-tab" data-crm-tab="news"><?= e($t['tab_news']) ?></button>
    </div>

    <!-- Lead capture -->
    <div class="crm-panel on" data-crm-panel="lead">
      <form class="crm-form" method="post" action="index.php?lang=<?= e($lang) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="lead">
        <input type="text" name="website" tabindex="-1" autocomplete="off"
               style="position:absolute;left:-9999px" aria-hidden="true">
        <div class="crm-grid2">
          <div class="field"><label for="l-name"><?= e($t['name']) ?> *</label>
            <input id="l-name" name="name" required maxlength="120"></div>
          <div class="field"><label for="l-email"><?= e($t['email']) ?> *</label>
            <input id="l-email" name="email" type="email" required maxlength="190"></div>
          <div class="field"><label for="l-phone"><?= e($t['phone']) ?></label>
            <input id="l-phone" name="phone" type="tel" maxlength="32" placeholder="+964 7xx xxx xxxx"></div>
          <div class="field"><label for="l-company"><?= e($t['company']) ?></label>
            <input id="l-company" name="company" maxlength="160"></div>
          <div class="field"><label for="l-city"><?= e($t['city']) ?></label>
            <input id="l-city" name="city" maxlength="80"></div>
          <div class="field"><label for="l-type"><?= e($t['project_type']) ?></label>
            <select id="l-type" name="project_type">
              <?php crm_options(crm_project_types(), [
                  'vision' => $t['type_vision'], 'robotics' => $t['type_robotics'],
                  'automation' => $t['type_automation'], 'software' => $t['type_software'],
                  'course' => $t['type_course'], 'other' => $t['type_other'],
              ], 'vision'); ?>
            </select></div>
          <div class="field"><label for="l-budget"><?= e($t['budget']) ?></label>
            <input id="l-budget" name="budget" type="number" min="0" step="100">
            <p class="crm-hint"><?= e($t['budget_hint']) ?></p></div>
          <div class="field"><label for="l-timeline"><?= e($t['timeline']) ?></label>
            <select id="l-timeline" name="timeline">
              <?php crm_options(crm_timelines(), [
                  'now' => $t['tl_now'], 'month' => $t['tl_month'],
                  'quarter' => $t['tl_quarter'], 'later' => $t['tl_later'],
              ], 'month'); ?>
            </select></div>
          <div class="field"><label for="l-emp"><?= e($t['employees']) ?></label>
            <input id="l-emp" name="employees" type="number" min="0" max="100000"></div>
          <div class="field"><label for="l-source"><?= e($t['source']) ?></label>
            <select id="l-source" name="source">
              <?php crm_options(['website', 'referral', 'social', 'event', 'walkin'], [
                  'website' => $t['src_website'], 'referral' => $t['src_referral'],
                  'social' => $t['src_social'], 'event' => $t['src_event'],
                  'walkin' => $t['src_walkin'],
              ]); ?>
            </select></div>
        </div>
        <div class="field"><label><?= e($t['interests']) ?></label>
          <div class="crm-checks">
            <?php foreach (['vision', 'robotics', 'automation', 'courses'] as $interest): ?>
            <label class="crm-check"><input type="checkbox" name="interests[]"
              value="<?= e($interest) ?>"><?= e($interest) ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="field"><label for="l-msg"><?= e($t['message']) ?></label>
          <textarea id="l-msg" name="message" rows="5" maxlength="4000"></textarea></div>
        <label class="crm-consent"><input type="checkbox" name="consent" value="1" required>
          <span><?= e($t['consent']) ?> *</span></label>
        <button class="btn btn-red" type="submit" style="width:100%"><?= e($t['submit_lead']) ?></button>
      </form>
    </div>

    <!-- Quotation request -->
    <div class="crm-panel" data-crm-panel="quote">
      <form class="crm-form" method="post" action="index.php?lang=<?= e($lang) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="quote">
        <input type="text" name="website" tabindex="-1" autocomplete="off"
               style="position:absolute;left:-9999px" aria-hidden="true">
        <div class="crm-grid2">
          <div class="field"><label for="q-name"><?= e($t['name']) ?> *</label>
            <input id="q-name" name="name" required maxlength="120"></div>
          <div class="field"><label for="q-email"><?= e($t['email']) ?> *</label>
            <input id="q-email" name="email" type="email" required maxlength="190"></div>
          <div class="field"><label for="q-phone"><?= e($t['phone']) ?></label>
            <input id="q-phone" name="phone" type="tel" maxlength="32"></div>
          <div class="field"><label for="q-company"><?= e($t['company']) ?></label>
            <input id="q-company" name="company" maxlength="160"></div>
          <div class="field"><label for="q-type"><?= e($t['project_type']) ?></label>
            <select id="q-type" name="project_type">
              <?php crm_options(crm_project_types(), [
                  'vision' => $t['type_vision'], 'robotics' => $t['type_robotics'],
                  'automation' => $t['type_automation'], 'software' => $t['type_software'],
                  'course' => $t['type_course'], 'other' => $t['type_other'],
              ], 'vision'); ?>
            </select></div>
          <div class="field"><label for="q-qty"><?= e($t['qty']) ?></label>
            <input id="q-qty" name="qty" type="number" min="1" max="1000" value="1"></div>
          <div class="field"><label for="q-budget"><?= e($t['budget']) ?></label>
            <input id="q-budget" name="budget" type="number" min="0" step="100"></div>
          <div class="field"><label for="q-timeline"><?= e($t['timeline']) ?></label>
            <select id="q-timeline" name="timeline">
              <?php crm_options(crm_timelines(), [
                  'now' => $t['tl_now'], 'month' => $t['tl_month'],
                  'quarter' => $t['tl_quarter'], 'later' => $t['tl_later'],
              ], 'month'); ?>
            </select></div>
        </div>
        <div class="field"><label for="q-msg"><?= e($t['message']) ?></label>
          <textarea id="q-msg" name="message" rows="5" maxlength="4000"></textarea></div>
        <label class="crm-consent"><input type="checkbox" name="consent" value="1" required>
          <span><?= e($t['consent']) ?> *</span></label>
        <button class="btn btn-red" type="submit" style="width:100%"><?= e($t['submit_quote']) ?></button>
      </form>
    </div>

    <!-- Newsletter / segment signup -->
    <div class="crm-panel" data-crm-panel="news">
      <form class="crm-form" method="post" action="index.php?lang=<?= e($lang) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="newsletter">
        <input type="text" name="website" tabindex="-1" autocomplete="off"
               style="position:absolute;left:-9999px" aria-hidden="true">
        <div class="crm-grid2">
          <div class="field"><label for="n-name"><?= e($t['name']) ?></label>
            <input id="n-name" name="name" maxlength="120"></div>
          <div class="field"><label for="n-email"><?= e($t['email']) ?> *</label>
            <input id="n-email" name="email" type="email" required maxlength="190"></div>
        </div>
        <div class="field"><label><?= e($t['interests']) ?></label>
          <div class="crm-checks">
            <?php foreach ($lists as $i => $list): ?>
            <label class="crm-check"><input type="checkbox" name="lists[]"
              value="<?= e($list['slug']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
              <?= e($listName($list)) ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <button class="btn btn-red" type="submit" style="width:100%"><?= e($t['submit_news']) ?></button>
      </form>
    </div>

    <h2 style="text-align:center;margin:64px 0 8px"><?= e($t['process_title']) ?></h2>
    <div class="crm-steps">
      <?php foreach ([1, 2, 3, 4] as $n): ?>
      <div class="crm-step">
        <h3><?= e($t['step' . $n . '_t']) ?></h3>
        <p><?= e($t['step' . $n . '_d']) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
    <p style="text-align:center;margin-top:44px">
      <a class="btn btn-ghost" href="../../index.php?lang=<?= e($lang) ?>"><?= e($t['back_site']) ?></a>
    </p>
  </div>
</section>
</main>
<script src="module.js" defer></script>
</body>
</html>
