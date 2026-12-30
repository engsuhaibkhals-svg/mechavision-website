<?php
/* Mechavision HR module — public page (modules/hr/index.php) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
$lang = current_lang();
$allLang = require __DIR__ . '/lang.php';
$t = $allLang[$lang] ?? $allLang['en'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = hr_ready();
$flash = take_flash();
/* ------------------------------------------------ application submission */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $openingId = (int) ($_POST['opening_id'] ?? 0);
    $name = hr_clean_text($_POST['full_name'] ?? '', 160);
    $email = hr_clean_text($_POST['email'] ?? '', 180);
    $honeypot = trim((string) ($_POST['website'] ?? ''));
    // Bots fill the hidden field; answer them with a fake success.
    if ($honeypot !== '') {
        flash('ok', $t['apply_ok']);
        header('Location: index.php?lang=' . $lang . '#positions');
        exit;
    }
    // Simple per-session rate limit: one application per minute.
    $lastApply = (int) ($_SESSION['hr_last_apply'] ?? 0);
    if (time() - $lastApply < 60) {
        flash('err', $t['apply_err']);
        header('Location: index.php?lang=' . $lang . '#positions');
        exit;
    }
    $opening = $ready ? hr_query_one('mv_hr_openings', "
        SELECT id FROM mv_hr_openings
        WHERE id = ? AND status = 'open' AND is_public = 1
          AND (deadline IS NULL OR deadline >= CURDATE())", [$openingId]) : null;
    if (!$opening || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('err', $t['apply_err']);
    } else {
        $duplicate = hr_scalar('mv_hr_candidates', '
            SELECT COUNT(*) FROM mv_hr_candidates
            WHERE opening_id = ? AND email = ? AND stage NOT IN (\'rejected\', \'withdrawn\')', [$openingId, $email]);
        if ((int) $duplicate > 0) {
            flash('err', $t['apply_duplicate']);
        } else {
            try {
                db()->prepare('
                    INSERT INTO mv_hr_candidates
                        (opening_id, full_name, email, phone, city, current_job, years_experience, expected_salary, skills, cover_letter, cv_url, portfolio_url, source, stage)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'website\', \'new\')') ->execute([ $openingId, $name, $email, hr_clean_text($_POST['phone'] ?? '', 40),
                        hr_clean_text($_POST['city'] ?? '', 100), hr_clean_text($_POST['current_role'] ?? '', 160), max(0.0, min(60.0, (float) ($_POST['years_experience'] ?? 0))),
                        max(0.0, (float) ($_POST['expected_salary'] ?? 0)), hr_clean_text($_POST['skills'] ?? '', 600), hr_clean_text($_POST['cover_letter'] ?? '', 4000),
                        hr_clean_text($_POST['cv_url'] ?? '', 500), hr_clean_text($_POST['portfolio_url'] ?? '', 500), ]);
                $_SESSION['hr_last_apply'] = time();
                if (function_exists('fire_webhook')) { fire_webhook('hr.application.new', [ 'opening_id' => $openingId, 'email' => $email, ]); }
                flash('ok', $t['apply_ok']);
            } catch (Throwable) {
                flash('err', $t['error_generic']);
            }
        }
    }
    header('Location: index.php?lang=' . $lang . '#positions');
    exit;
}
/* ------------------------------------------------------------------ data */
$departments = $ready ? hr_departments(true) : [];
$members = $ready ? hr_employees(['public' => true]) : [];
$announcements = $ready ? hr_announcements('public', 6) : [];
$openings = $ready ? hr_open_openings() : [];
$orgTree = $ready ? hr_org_data($lang) : [];
$stats = $ready ? hr_dashboard_stats() : [];
// Before the schema is imported, still show the real four-person team.
if (!$ready) {
    $fallback = [ ['Suhaib Kh Shakir', 'Owner & Team Lead', 'Mechatronics, Robotics, Computer Vision'], ['Osman E Taha', 'Mechatronics Engineer', 'Mechatronics, Embedded Systems, CAD'],
        ['Ariva W Osman', 'Mechatronics Engineer', 'Mechatronics, Programming, Design'], ['Ruzha A Nuradin', 'Mechatronics Engineer', 'Mechatronics, Electronics, Testing'], ];
    foreach ($fallback as $i => [$name, $role, $skills]) {
        $members[] = [ 'id' => $i + 1, 'full_name' => $name, 'name_ku' => '', 'name_ar' => '', 'department_id' => 0, 'dept_ku' => '', 'dept_ar' => '', 'dept_en' => 'Mechavision',
            'pos_ku' => '', 'pos_ar' => '', 'pos_en' => $role, 'bio_ku' => '', 'bio_ar' => '', 'bio_en' => '', 'skills' => $skills, 'photo' => '', 'city' => 'Erbil', 'status' => 'active', ];
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['title']) ?> — Mechavision</title>
<meta name="description" content="<?= e($t['subtitle']) ?>">
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css">
</head>
<body class="hr-page">
<header class="hr-topbar">
  <div class="wrap"> <a class="hr-brand" href="../../index.php?lang=<?= e($lang) ?>">
      <img src="../../assets/img/logo.webp" alt="Mechavision">MECHA<b>VISION</b>
    </a>
    <nav class="hr-nav">
      <a href="../../index.php?lang=<?= e($lang) ?>"><?= e($t['home']) ?></a>
      <a href="#team"><?= e($t['team_directory']) ?></a>
      <a href="#announcements"><?= e($t['announcements']) ?></a>
      <a href="#org"><?= e($t['org_chart']) ?></a>
      <a href="#positions"><?= e($t['open_positions']) ?></a>
    </nav>
    <div class="hr-langs"> <a href="?lang=ku" class="<?= $lang === 'ku' ? 'on' : '' ?>">کوردی</a>
      <a href="?lang=ar" class="<?= $lang === 'ar' ? 'on' : '' ?>">العربية</a>
      <a href="?lang=en" class="<?= $lang === 'en' ? 'on' : '' ?>">EN</a> </div> </div>
</header>
<main>
<section class="hr-hero">
  <div class="wrap"> <div class="hr-eye-dot" aria-hidden="true"></div> <p class="kicker">◉ <?= e($t['see_think_act']) ?></p>
    <h1><?= e($t['title']) ?></h1>
    <p class="sub"><?= e($t['subtitle']) ?></p> </div>
</section>
<div class="wrap">
  <?php if ($flash): ?>
    <div class="alert <?= e($flash['type'] === 'ok' ? 'ok' : 'err') ?>"><?= e($flash['msg']) ?></div>
  <?php endif; ?>
  <?php if (!$ready): ?>
    <div class="hr-notice"><?= e($t['install_needed']) ?></div>
  <?php endif; ?>
  <?php if ($ready): ?>
  <div class="hr-stats"> <div class="hr-stat"><b><?= (int) $stats['employees'] ?></b><span><?= e($t['total_employees']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['departments'] ?></b><span><?= e($t['departments']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['present_today'] ?></b><span><?= e($t['present_today']) ?></span></div>
    <div class="hr-stat"><b><?= (int) $stats['open_positions'] ?></b><span><?= e($t['open_positions']) ?></span></div> </div>
  <?php endif; ?> </div>
<!-- ============================================================ team -->
<section class="hr-section" id="team">
  <div class="wrap"> <div class="hr-sec-head"> <p class="kicker"><?= e($t['employees']) ?></p>
      <h2><?= e($t['team_directory']) ?></h2>
      <p><?= e($t['team_sub']) ?></p> </div>
    <div class="hr-toolbar"> <div class="field"> <label for="hrSearch"><?= e($t['search']) ?></label> <input id="hrSearch" type="search" data-hr-search
               placeholder="<?= e($t['search_team']) ?>"> </div>
      <div class="field narrow"> <label for="hrDept"><?= e($t['department']) ?></label> <select id="hrDept" data-hr-dept-filter>
          <option value=""><?= e($t['all_departments']) ?></option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= (int) $d['id'] ?>"><?= e(hr_field($d, 'name', $lang)) ?>
              (<?= (int) $d['headcount'] ?>)</option>
          <?php endforeach; ?>
        </select> </div> </div>
    <?php if (!$members): ?>
      <div class="hr-empty"><?= e($t['no_team']) ?></div>
    <?php else: ?>
    <div class="hr-grid hr-grid-team">
      <?php foreach ($members as $m):
        $name = hr_employee_name($m, $lang);
        $role = hr_field(['title_ku' => $m['pos_ku'] ?? '', 'title_ar' => $m['pos_ar'] ?? '', 'title_en' => $m['pos_en'] ?? ''], 'title', $lang);
        $dept = hr_field(['name_ku' => $m['dept_ku'] ?? '', 'name_ar' => $m['dept_ar'] ?? '', 'name_en' => $m['dept_en'] ?? ''], 'name', $lang);
        $bio = hr_field($m, 'bio', $lang);
        $skills = array_filter(array_map('trim', explode(',', (string) ($m['skills'] ?? ''))));
        $searchText = $name . ' ' . $m['full_name'] . ' ' . $role . ' ' . $dept . ' ' . ($m['skills'] ?? '') . ' ' . ($m['city'] ?? '');
      ?>
      <article class="hr-card hr-member reveal" data-hr-member
               data-dept="<?= (int) ($m['department_id'] ?? 0) ?>"
               data-search="<?= e($searchText) ?>">
        <div class="hr-avatar">
          <?php if (!empty($m['photo'])): ?>
            <img src="../../<?= e(ltrim((string) $m['photo'], '/')) ?>" alt="<?= e($name) ?>">
          <?php else: ?>
            <?= e(hr_initials((string) $m['full_name'])) ?>
          <?php endif; ?> </div>
        <h3><?= e($name) ?></h3>
        <?php if ($role !== ''): ?><p class="role"><?= e($role) ?></p><?php endif; ?>
        <?php if ($dept !== ''): ?><p class="dept"><?= e($dept) ?></p><?php endif; ?>
        <?php if ($bio !== ''): ?><p class="bio"><?= e($bio) ?></p><?php endif; ?>
        <?php if ($skills): ?>
          <div class="hr-skills">
            <?php foreach ($skills as $skill): ?>
              <span class="hr-skill"><?= e($skill) ?></span>
            <?php endforeach; ?> </div>
        <?php endif; ?>
      </article>
      <?php endforeach; ?> </div>
    <div class="hr-empty" data-hr-empty style="display:none"><?= e($t['no_records']) ?></div>
    <?php endif; ?> </div>
</section>
<!-- ==================================================== announcements -->
<section class="hr-section" id="announcements">
  <div class="wrap"> <div class="hr-sec-head"> <p class="kicker">◉ Mechavision</p>
      <h2><?= e($t['announcements']) ?></h2> </div>
    <?php if (!$announcements): ?>
      <div class="hr-empty"><?= e($t['no_announcements']) ?></div>
    <?php else: ?>
    <div class="hr-grid hr-grid-2">
      <?php foreach ($announcements as $a): ?>
      <article class="hr-card hr-announce reveal <?= $a['priority'] === 'urgent' ? 'urgent' : '' ?>">
        <div class="meta">
          <?php if (!empty($a['is_pinned'])): ?>
            <span class="hr-badge solid">📌 <?= e($t['pinned']) ?></span>
          <?php endif; ?>
          <?php if ($a['priority'] !== 'normal'): ?>
            <span class="hr-badge red"><?= e(ucfirst((string) $a['priority'])) ?></span>
          <?php endif; ?>
          <span><?= e(date('Y-m-d', strtotime((string) ($a['publish_at'] ?: $a['created_at'])))) ?></span>
          <?php if (!empty($a['author'])): ?><span>· <?= e($a['author']) ?></span><?php endif; ?> </div>
        <h3><?= e(hr_field($a, 'title', $lang)) ?></h3>
        <p><?= nl2br(e(hr_field($a, 'body', $lang))) ?></p>
      </article>
      <?php endforeach; ?> </div>
    <?php endif; ?> </div>
</section>
<!-- ======================================================== org chart -->
<?php if ($orgTree): ?>
<section class="hr-section" id="org">
  <div class="wrap"> <div class="hr-sec-head"> <p class="kicker"><?= e($t['departments']) ?></p>
      <h2><?= e($t['org_chart']) ?></h2> </div>
    <div class="hr-org" data-hr-org="<?= e(json_encode($orgTree, JSON_UNESCAPED_UNICODE)) ?>"></div> </div>
</section>
<?php endif; ?>
<!-- ====================================================== departments -->
<?php if ($departments): ?>
<section class="hr-section" id="departments">
  <div class="wrap"> <div class="hr-sec-head"> <p class="kicker">◉</p>
      <h2><?= e($t['departments']) ?></h2> </div>
    <div class="hr-grid hr-grid-3">
      <?php foreach ($departments as $d): ?>
      <article class="hr-card reveal" style="border-top:3px solid <?= e($d['color'] ?: '#e8102e') ?>">
        <h3><?= e(hr_field($d, 'name', $lang)) ?></h3>
        <p><?= e(hr_field($d, 'desc', $lang)) ?></p>
        <div class="hr-opening"><div class="meta"> <span class="hr-badge"><?= (int) $d['headcount'] ?> <?= e($t['employees']) ?></span>
          <?php if (!empty($d['location'])): ?>
            <span class="hr-badge"><?= e($d['location']) ?></span>
          <?php endif; ?>
          <?php if (!empty($d['manager_name'])): ?>
            <span class="hr-badge red"><?= e($t['manager']) ?>: <?= e($d['manager_name']) ?></span>
          <?php endif; ?>
        </div></div>
      </article>
      <?php endforeach; ?> </div> </div>
</section>
<?php endif; ?>
<!-- ==================================================== open positions -->
<section class="hr-section" id="positions">
  <div class="wrap"> <div class="hr-sec-head"> <p class="kicker"><?= e($t['recruitment']) ?></p>
      <h2><?= e($t['open_positions']) ?></h2>
      <p><?= e($t['see_think_act']) ?></p> </div>
    <?php if (!$openings): ?>
      <div class="hr-empty"><?= e($t['no_positions']) ?></div>
    <?php else: ?>
    <div class="hr-grid hr-grid-2">
      <?php foreach ($openings as $o):
        $dept = hr_field(['name_ku' => $o['dept_ku'] ?? '', 'name_ar' => $o['dept_ar'] ?? '', 'name_en' => $o['dept_en'] ?? ''], 'name', $lang);
      ?>
      <article class="hr-card hr-opening reveal">
        <p class="cat"><?= e($dept) ?></p>
        <h3><?= e(hr_field($o, 'title', $lang)) ?></h3>
        <p><?= nl2br(e(hr_field($o, 'desc', $lang))) ?></p>
        <?php $req = hr_field($o, 'requirements', $lang); if ($req !== ''): ?>
          <p style="margin-top:10px"><b><?= e($t['requirements']) ?>:</b>
             <?= nl2br(e($req)) ?></p>
        <?php endif; ?>
        <div class="meta"> <span class="hr-badge"><?= e($o['location']) ?></span>
          <span class="hr-badge"><?= e(hr_employment_types()[$o['job_type']] ?? $o['job_type']) ?></span>
          <span class="hr-badge"><?= (int) $o['openings_count'] ?> <?= e($t['openings_count']) ?></span>
          <?php if ((float) $o['salary_max'] > 0): ?>
            <span class="hr-badge green"><?= e($t['salary_range']) ?>:
              <?= e(hr_money((float) $o['salary_min'], (string) $o['currency'])) ?> –
              <?= e(hr_money((float) $o['salary_max'], (string) $o['currency'])) ?></span>
          <?php endif; ?>
          <?php if (!empty($o['deadline'])): ?>
            <span class="hr-badge amber"><?= e($t['deadline']) ?>: <?= e($o['deadline']) ?></span>
          <?php endif; ?> </div>
        <details>
          <summary><?= e($t['apply_now']) ?></summary>
          <form method="post" action="index.php?lang=<?= e($lang) ?>#positions">
            <?= csrf_field() ?>
            <input type="hidden" name="opening_id" value="<?= (int) $o['id'] ?>">
            <input class="hr-honeypot" type="text" name="website" tabindex="-1"
                   autocomplete="off" aria-hidden="true">
            <div class="frow"> <div class="field"> <label><?= e($t['full_name']) ?> *</label> <input name="full_name" required maxlength="160"> </div>
              <div class="field"> <label><?= e($t['email']) ?> *</label> <input name="email" type="email" required maxlength="180"> </div>
            </div>
            <div class="frow"> <div class="field"> <label><?= e($t['phone']) ?></label> <input name="phone" maxlength="40"> </div>
              <div class="field"> <label><?= e($t['city']) ?></label> <input name="city" maxlength="100"> </div> </div>
            <div class="frow"> <div class="field"> <label><?= e($t['current_role']) ?></label> <input name="current_role" maxlength="160"> </div>
              <div class="field"> <label><?= e($t['years_experience']) ?></label> <input name="years_experience" type="number" step="0.5" min="0" max="60">
              </div> </div>
            <div class="frow"> <div class="field"> <label><?= e($t['expected_salary']) ?> (<?= e($o['currency']) ?>)</label> <input name="expected_salary" type="number" min="0" step="1000">
              </div>
              <div class="field"> <label><?= e($t['skills']) ?></label> <input name="skills" maxlength="600" placeholder="Python, OpenCV, …">
              </div> </div>
            <div class="frow"> <div class="field"> <label><?= e($t['cv_url']) ?></label> <input name="cv_url" type="url" maxlength="500" placeholder="https://">
              </div>
              <div class="field"> <label><?= e($t['portfolio_url']) ?></label> <input name="portfolio_url" type="url" maxlength="500" placeholder="https://">
              </div> </div>
            <div class="field"> <label><?= e($t['cover_letter']) ?></label> <textarea name="cover_letter" rows="4" maxlength="4000"></textarea>
            </div>
            <button class="btn btn-red" type="submit"><?= e($t['apply']) ?></button> </form>
        </details>
      </article>
      <?php endforeach; ?> </div>
    <?php endif; ?> </div>
</section>
</main>
<footer class="hr-footer">
  <div class="wrap"> <a class="hr-brand" href="../../index.php?lang=<?= e($lang) ?>">
      <img src="../../assets/img/logo.webp" alt="">MECHA<b>VISION</b>
    </a>
    <p><?= e($t['see_think_act']) ?> — <?= e($t['back_site']) ?>:
       <a href="../../index.php?lang=<?= e($lang) ?>" style="color:var(--red2)">Mechavision</a></p> </div>
</footer>
<script src="module.js"></script>
</body>
</html>
