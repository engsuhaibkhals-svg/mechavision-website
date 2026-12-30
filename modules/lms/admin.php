<?php
declare(strict_types=1);
/**
 * Mechavision LMS — admin.
 * Auth: main site admin session ($_SESSION['admin_id']), else redirect
 * to ../../admin/login.php. Every POST is CSRF-checked; every query is
 * prepared; all output escaped. Graceful when schema.sql not imported.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}

$lang = current_lang();
$L = require __DIR__ . '/lang.php';
$t = $L[$lang] ?? $L['en'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = lms_ready();
$tab = (string)($_GET['tab'] ?? 'dashboard');
$tabs = ['dashboard', 'courses', 'lessons', 'quizzes', 'assignments',
         'submissions', 'enrollments', 'certificates', 'instructors', 'discussions'];
if (!in_array($tab, $tabs, true)) {
    $tab = 'dashboard';
}
$flash = take_flash();

function adm_url(array $params = []): string
{
    global $lang;
    return 'admin.php?' . http_build_query(array_merge(['lang' => $lang], $params));
}
function adm_go(array $params, ?string $type = null, ?string $msg = null): void
{
    if ($type !== null && $msg !== null) {
        flash($type, $msg);
    }
    header('Location: ' . adm_url($params));
    exit;
}
/** Read a trilingual field group from POST: adm_tri('title') → [ku,ar,en]. */
function adm_tri(string $base): array
{
    return [
        substr(trim((string)($_POST[$base . '_ku'] ?? '')), 0, 4000),
        substr(trim((string)($_POST[$base . '_ar'] ?? '')), 0, 4000),
        substr(trim((string)($_POST[$base . '_en'] ?? '')), 0, 4000),
    ];
}
function adm_tri_inputs(string $base, array $row, array $t, bool $textarea = false): void
{
    echo '<div class="lms-form-grid">';
    foreach (['ku', 'ar', 'en'] as $l) {
        $key = $base . '_' . $l;
        $baseLabel = ['specialty' => $t['specialty'], 'bio' => $t['bio'],
                      'question' => $t['question_text'], 'explanation' => $t['explanation'],
                      'content' => $t['content']][$base] ?? null;
        $label = $t[$key] ?? ($baseLabel !== null ? $baseLabel . ' (' . strtoupper($l) . ')' : $key);
        echo '<div><label class="lms-label">' . e($label) . '</label>';
        if ($textarea) {
            echo '<textarea class="lms-input" name="' . e($key) . '" rows="3">'
                . e((string)($row[$key] ?? '')) . '</textarea>';
        } else {
            echo '<input class="lms-input" name="' . e($key) . '" maxlength="190" value="'
                . e((string)($row[$key] ?? '')) . '">';
        }
        echo '</div>';
    }
    echo '</div>';
}
function adm_delete_form(string $action, int $id, array $extra, array $t): void
{
    echo '<form class="lms-inline" method="post" data-confirm="' . e($t['confirm_delete']) . '">'
        . csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
    foreach ($extra as $k => $v) {
        echo '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    }
    echo '<button class="lms-btn lms-btn-danger lms-btn-sm" type="submit">' . e($t['delete'])
        . '</button></form>';
}
function lms_progress_bar(float $percent): string
{
    $pct = number_format($percent, $percent == (int)$percent ? 0 : 1);
    return '<div class="lms-progress-row"><div class="lms-progress">'
        . '<i data-percent="' . e((string)$percent) . '" style="width:' . e((string)$percent) . '%"></i></div>'
        . '<span class="lms-progress-pct">' . e($pct) . '%</span></div>';
}
function adm_course_options(int $selected): void
{
    foreach (lms_courses(false) as $c) {
        echo '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $selected ? ' selected' : '')
            . '>' . e(lms_field($c, 'title', 'en') ?: ('#' . $c['id'])) . '</option>';
    }
}

/* ---------------- POST ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$ready) {
        adm_go(['tab' => $tab], 'err', $t['tables_missing']);
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save_course') {
        [$tku, $tar, $ten] = adm_tri('title');
        [$dku, $dar, $den] = adm_tri('desc');
        if ($tku === '' && $tar === '' && $ten === '') {
            adm_go(['tab' => 'courses', 'edit' => $id], 'err', $t['required_fields']);
        }
        $level = in_array($_POST['level'] ?? '', lms_levels(), true) ? (string)$_POST['level'] : 'beginner';
        $category = in_array($_POST['category'] ?? '', lms_categories(), true) ? (string)$_POST['category'] : 'other';
        $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
        $slug = lms_slug((string)($_POST['slug'] ?? '') !== '' ? (string)$_POST['slug'] : $ten);
        // Keep slug unique without failing the save.
        $clash = lms_q1('SELECT id FROM mv_lms_courses WHERE slug = ? AND id <> ?', [$slug, $id]);
        if ($clash !== null) {
            $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }
        $params = [$slug, (int)($_POST['instructor_id'] ?? 0) ?: null, $tku, $tar, $ten,
                   $dku, $dar, $den, $category, $level,
                   substr(trim((string)($_POST['price'] ?? '')), 0, 60),
                   max(0.0, (float)($_POST['duration_hours'] ?? 0)), $status,
                   (int)($_POST['sort_order'] ?? 0)];
        if ($id > 0) {
            $params[] = $id;
            lms_exec('UPDATE mv_lms_courses SET slug=?, instructor_id=?, title_ku=?, title_ar=?, title_en=?,
                        desc_ku=?, desc_ar=?, desc_en=?, category=?, level=?, price=?,
                        duration_hours=?, status=?, sort_order=? WHERE id=?', $params);
        } else {
            lms_exec('INSERT INTO mv_lms_courses (slug, instructor_id, title_ku, title_ar, title_en,
                        desc_ku, desc_ar, desc_en, category, level, price, duration_hours, status, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $params);
        }
        adm_go(['tab' => 'courses'], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_course') {
        // Cascade manually (no FKs by design, keeps import order simple).
        foreach (['mv_lms_progress p JOIN mv_lms_enrollments en ON en.id = p.enrollment_id',
                  ] as $join) {
            lms_exec("DELETE p FROM $join WHERE en.course_id = ?", [$id]);
        }
        lms_exec('DELETE a FROM mv_lms_attempts a JOIN mv_lms_quizzes q ON q.id = a.quiz_id WHERE q.course_id = ?', [$id]);
        lms_exec('DELETE qq FROM mv_lms_questions qq JOIN mv_lms_quizzes q ON q.id = qq.quiz_id WHERE q.course_id = ?', [$id]);
        lms_exec('DELETE s FROM mv_lms_submissions s JOIN mv_lms_assignments a ON a.id = s.assignment_id WHERE a.course_id = ?', [$id]);
        lms_exec('DELETE r FROM mv_lms_discussion_replies r JOIN mv_lms_discussions d ON d.id = r.discussion_id WHERE d.course_id = ?', [$id]);
        foreach (['mv_lms_quizzes', 'mv_lms_assignments', 'mv_lms_discussions', 'mv_lms_certificates',
                  'mv_lms_lessons', 'mv_lms_modules', 'mv_lms_enrollments'] as $table) {
            lms_exec("DELETE FROM $table WHERE course_id = ?", [$id]);
        }
        lms_exec('DELETE FROM mv_lms_courses WHERE id = ?', [$id]);
        adm_go(['tab' => 'courses'], 'ok', $t['deleted_ok']);
    }

    if ($action === 'save_module') {
        [$tku, $tar, $ten] = adm_tri('title');
        $courseId = (int)($_POST['course_id'] ?? 0);
        if ($courseId <= 0 || ($tku === '' && $tar === '' && $ten === '')) {
            adm_go(['tab' => 'lessons', 'course' => $courseId], 'err', $t['required_fields']);
        }
        if ($id > 0) {
            lms_exec('UPDATE mv_lms_modules SET course_id=?, title_ku=?, title_ar=?, title_en=?, sort_order=? WHERE id=?',
                [$courseId, $tku, $tar, $ten, (int)($_POST['sort_order'] ?? 0), $id]);
        } else {
            lms_exec('INSERT INTO mv_lms_modules (course_id, title_ku, title_ar, title_en, sort_order) VALUES (?,?,?,?,?)',
                [$courseId, $tku, $tar, $ten, (int)($_POST['sort_order'] ?? 0)]);
        }
        adm_go(['tab' => 'lessons', 'course' => $courseId], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_module') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        lms_exec('UPDATE mv_lms_lessons SET module_id = NULL WHERE module_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_modules WHERE id = ?', [$id]);
        adm_go(['tab' => 'lessons', 'course' => $courseId], 'ok', $t['deleted_ok']);
    }

    if ($action === 'save_lesson') {
        [$tku, $tar, $ten] = adm_tri('title');
        [$cku, $car, $cen] = adm_tri('content');
        $courseId = (int)($_POST['course_id'] ?? 0);
        if ($courseId <= 0 || ($tku === '' && $tar === '' && $ten === '')) {
            adm_go(['tab' => 'lessons', 'course' => $courseId], 'err', $t['required_fields']);
        }
        $params = [$courseId, (int)($_POST['module_id'] ?? 0) ?: null, $tku, $tar, $ten,
                   $cku, $car, $cen, lms_safe_url((string)($_POST['video_url'] ?? '')),
                   max(1, (int)($_POST['duration_min'] ?? 10)),
                   empty($_POST['is_preview']) ? 0 : 1, (int)($_POST['sort_order'] ?? 0)];
        if ($id > 0) {
            $params[] = $id;
            lms_exec('UPDATE mv_lms_lessons SET course_id=?, module_id=?, title_ku=?, title_ar=?, title_en=?,
                        content_ku=?, content_ar=?, content_en=?, video_url=?, duration_min=?,
                        is_preview=?, sort_order=? WHERE id=?', $params);
        } else {
            lms_exec('INSERT INTO mv_lms_lessons (course_id, module_id, title_ku, title_ar, title_en,
                        content_ku, content_ar, content_en, video_url, duration_min, is_preview, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $params);
        }
        adm_go(['tab' => 'lessons', 'course' => $courseId], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_lesson') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        lms_exec('DELETE FROM mv_lms_progress WHERE lesson_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_lessons WHERE id = ?', [$id]);
        adm_go(['tab' => 'lessons', 'course' => $courseId], 'ok', $t['deleted_ok']);
    }

    if ($action === 'save_quiz') {
        [$tku, $tar, $ten] = adm_tri('title');
        $courseId = (int)($_POST['course_id'] ?? 0);
        if ($courseId <= 0 || ($tku === '' && $tar === '' && $ten === '')) {
            adm_go(['tab' => 'quizzes', 'course' => $courseId], 'err', $t['required_fields']);
        }
        $params = [$courseId, $tku, $tar, $ten,
                   max(1, min(100, (int)($_POST['pass_percent'] ?? 60))),
                   max(0, (int)($_POST['time_limit_min'] ?? 0)),
                   max(0, (int)($_POST['max_attempts'] ?? 3)),
                   empty($_POST['is_active']) ? 0 : 1, (int)($_POST['sort_order'] ?? 0)];
        if ($id > 0) {
            $params[] = $id;
            lms_exec('UPDATE mv_lms_quizzes SET course_id=?, title_ku=?, title_ar=?, title_en=?,
                        pass_percent=?, time_limit_min=?, max_attempts=?, is_active=?, sort_order=? WHERE id=?', $params);
        } else {
            lms_exec('INSERT INTO mv_lms_quizzes (course_id, title_ku, title_ar, title_en,
                        pass_percent, time_limit_min, max_attempts, is_active, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?)', $params);
        }
        adm_go(['tab' => 'quizzes', 'course' => $courseId], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_quiz') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        lms_exec('DELETE FROM mv_lms_attempts WHERE quiz_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_questions WHERE quiz_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_quizzes WHERE id = ?', [$id]);
        adm_go(['tab' => 'quizzes', 'course' => $courseId], 'ok', $t['deleted_ok']);
    }

    if ($action === 'save_question') {
        $quizId = (int)($_POST['quiz_id'] ?? 0);
        $qtype = in_array($_POST['qtype'] ?? '', ['single', 'multiple', 'truefalse', 'short'], true)
            ? (string)$_POST['qtype'] : 'single';
        [$qku, $qar, $qen] = adm_tri('question');
        [$eku, $ear, $een] = adm_tri('explanation');
        if ($quizId <= 0 || ($qku === '' && $qar === '' && $qen === '')) {
            adm_go(['tab' => 'quizzes', 'quiz' => $quizId], 'err', $t['required_fields']);
        }
        if ($qtype === 'short') {
            $accepted = array_values(array_filter(array_map('trim',
                preg_split('/\r\n|\r|\n/', (string)($_POST['options_text'] ?? '')) ?: [])));
            $options = [];
            $correct = $accepted;
            if ($correct === []) {
                adm_go(['tab' => 'quizzes', 'quiz' => $quizId], 'err', $t['required_fields']);
            }
        } elseif ($qtype === 'truefalse') {
            $options = [
                ['ku' => 'ڕاست', 'ar' => 'صحيح', 'en' => 'True'],
                ['ku' => 'هەڵە', 'ar' => 'خطأ', 'en' => 'False'],
            ];
            $correct = [($_POST['tf_correct'] ?? '0') === '1' ? 1 : 0];
        } else {
            $parsed = lms_parse_options_text((string)($_POST['options_text'] ?? ''));
            $options = $parsed['options'];
            $correct = $parsed['correct'];
            if (count($options) < 2 || $correct === []
                || ($qtype === 'single' && count($correct) !== 1)) {
                adm_go(['tab' => 'quizzes', 'quiz' => $quizId], 'err',
                    $t['required_fields'] . ' ' . $t['options_hint']);
            }
        }
        $params = [$quizId, $qtype, $qku, $qar, $qen,
                   json_encode($options, JSON_UNESCAPED_UNICODE),
                   json_encode($correct, JSON_UNESCAPED_UNICODE),
                   $eku, $ear, $een, max(1, (int)($_POST['points'] ?? 1)),
                   (int)($_POST['sort_order'] ?? 0)];
        if ($id > 0) {
            $params[] = $id;
            lms_exec('UPDATE mv_lms_questions SET quiz_id=?, qtype=?, question_ku=?, question_ar=?, question_en=?,
                        options_json=?, correct_json=?, explanation_ku=?, explanation_ar=?, explanation_en=?,
                        points=?, sort_order=? WHERE id=?', $params);
        } else {
            lms_exec('INSERT INTO mv_lms_questions (quiz_id, qtype, question_ku, question_ar, question_en,
                        options_json, correct_json, explanation_ku, explanation_ar, explanation_en, points, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $params);
        }
        adm_go(['tab' => 'quizzes', 'quiz' => $quizId], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_question') {
        $quizId = (int)($_POST['quiz_id'] ?? 0);
        lms_exec('DELETE FROM mv_lms_questions WHERE id = ?', [$id]);
        adm_go(['tab' => 'quizzes', 'quiz' => $quizId], 'ok', $t['deleted_ok']);
    }

    if ($action === 'save_assignment') {
        [$tku, $tar, $ten] = adm_tri('title');
        [$dku, $dar, $den] = adm_tri('desc');
        $courseId = (int)($_POST['course_id'] ?? 0);
        if ($courseId <= 0 || ($tku === '' && $tar === '' && $ten === '')) {
            adm_go(['tab' => 'assignments', 'course' => $courseId], 'err', $t['required_fields']);
        }
        $due = trim((string)($_POST['due_at'] ?? ''));
        $due = $due !== '' && strtotime($due) !== false ? date('Y-m-d H:i:s', strtotime($due)) : null;
        $params = [$courseId, $tku, $tar, $ten, $dku, $dar, $den,
                   max(1, (int)($_POST['max_score'] ?? 100)), $due,
                   empty($_POST['is_active']) ? 0 : 1, (int)($_POST['sort_order'] ?? 0)];
        if ($id > 0) {
            $params[] = $id;
            lms_exec('UPDATE mv_lms_assignments SET course_id=?, title_ku=?, title_ar=?, title_en=?,
                        desc_ku=?, desc_ar=?, desc_en=?, max_score=?, due_at=?, is_active=?, sort_order=?
                      WHERE id=?', $params);
        } else {
            lms_exec('INSERT INTO mv_lms_assignments (course_id, title_ku, title_ar, title_en,
                        desc_ku, desc_ar, desc_en, max_score, due_at, is_active, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?)', $params);
        }
        adm_go(['tab' => 'assignments', 'course' => $courseId], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_assignment') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        lms_exec('DELETE FROM mv_lms_submissions WHERE assignment_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_assignments WHERE id = ?', [$id]);
        adm_go(['tab' => 'assignments', 'course' => $courseId], 'ok', $t['deleted_ok']);
    }

    if ($action === 'grade_submission') {
        $sub = lms_q1(
            'SELECT s.*, a.max_score FROM mv_lms_submissions s
               JOIN mv_lms_assignments a ON a.id = s.assignment_id WHERE s.id = ?',
            [$id]
        );
        if ($sub === null) {
            adm_go(['tab' => 'submissions'], 'err', $t['required_fields']);
        }
        $score = lms_clamp_score($_POST['score'] ?? null, (int)$sub['max_score']);
        lms_exec('UPDATE mv_lms_submissions SET score=?, feedback=?, graded_at=NOW() WHERE id=?',
            [$score, mb_substr(trim((string)($_POST['feedback'] ?? '')), 0, 4000), $id]);
        adm_go(['tab' => 'submissions'], 'ok', $t['saved_ok']);
    }

    if ($action === 'save_instructor') {
        $name = lms_clean_name((string)($_POST['name'] ?? ''));
        if ($name === '') {
            adm_go(['tab' => 'instructors', 'edit' => $id], 'err', $t['required_fields']);
        }
        [$sku, $sar, $sen] = adm_tri('specialty');
        [$bku, $bar, $ben] = adm_tri('bio');
        $params = [$name, lms_normalize_email((string)($_POST['email'] ?? '')),
                   $sku, $sar, $sen, $bku, $bar, $ben,
                   substr(trim((string)($_POST['photo'] ?? '')), 0, 255),
                   (int)($_POST['sort_order'] ?? 0), empty($_POST['is_active']) ? 0 : 1];
        if ($id > 0) {
            $params[] = $id;
            lms_exec('UPDATE mv_lms_instructors SET name=?, email=?, specialty_ku=?, specialty_ar=?, specialty_en=?,
                        bio_ku=?, bio_ar=?, bio_en=?, photo=?, sort_order=?, is_active=? WHERE id=?', $params);
        } else {
            lms_exec('INSERT INTO mv_lms_instructors (name, email, specialty_ku, specialty_ar, specialty_en,
                        bio_ku, bio_ar, bio_en, photo, sort_order, is_active)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?)', $params);
        }
        adm_go(['tab' => 'instructors'], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_instructor') {
        lms_exec('UPDATE mv_lms_courses SET instructor_id = NULL WHERE instructor_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_instructors WHERE id = ?', [$id]);
        adm_go(['tab' => 'instructors'], 'ok', $t['deleted_ok']);
    }

    if ($action === 'delete_enrollment') {
        lms_exec('DELETE FROM mv_lms_progress WHERE enrollment_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_attempts WHERE enrollment_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_submissions WHERE enrollment_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_certificates WHERE enrollment_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_enrollments WHERE id = ?', [$id]);
        adm_go(['tab' => 'enrollments'], 'ok', $t['deleted_ok']);
    }

    if ($action === 'revoke_certificate') {
        lms_exec("UPDATE mv_lms_certificates SET status = 'revoked' WHERE id = ?", [$id]);
        adm_go(['tab' => 'certificates'], 'ok', $t['saved_ok']);
    }
    if ($action === 'restore_certificate') {
        lms_exec("UPDATE mv_lms_certificates SET status = 'valid' WHERE id = ?", [$id]);
        adm_go(['tab' => 'certificates'], 'ok', $t['saved_ok']);
    }

    if ($action === 'toggle_discussion') {
        lms_exec('UPDATE mv_lms_discussions SET is_hidden = 1 - is_hidden WHERE id = ?', [$id]);
        adm_go(['tab' => 'discussions'], 'ok', $t['saved_ok']);
    }
    if ($action === 'pin_discussion') {
        lms_exec('UPDATE mv_lms_discussions SET is_pinned = 1 - is_pinned WHERE id = ?', [$id]);
        adm_go(['tab' => 'discussions'], 'ok', $t['saved_ok']);
    }
    if ($action === 'delete_discussion') {
        lms_exec('DELETE FROM mv_lms_discussion_replies WHERE discussion_id = ?', [$id]);
        lms_exec('DELETE FROM mv_lms_discussions WHERE id = ?', [$id]);
        adm_go(['tab' => 'discussions'], 'ok', $t['deleted_ok']);
    }

    adm_go(['tab' => $tab]);
}

/* ---------------- layout ---------------- */
echo '<!DOCTYPE html><html lang="' . e($lang) . '" dir="' . e($dir) . '"><head>'
    . '<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>' . e($t['admin']) . ' — ' . e($t['title']) . '</title>'
    . '<link rel="stylesheet" href="module.css"></head><body>'
    . '<header class="lms-top"><div class="lms-wrap lms-top-in" style="padding-bottom:0">'
    . '<a class="lms-brand" href="index.php?lang=' . e($lang) . '"><span class="eye-dot"></span>MECHA<b>VISION</b></a>'
    . '<nav class="lms-nav"><a href="index.php?lang=' . e($lang) . '">' . e($t['catalog']) . '</a>'
    . '<a href="../../admin/index.php">' . e($t['admin']) . ' ↗</a>'
    . '<span class="lms-langs">';
foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'EN'] as $code => $label) {
    echo '<a class="' . ($lang === $code ? 'on' : '') . '" href="'
        . e(adm_url(['tab' => $tab, 'lang' => $code])) . '">' . e($label) . '</a>';
}
echo '</span></nav></div></header><main class="lms-wrap">'
    . '<section class="lms-hero" style="padding:36px 0 8px"><p class="kicker">◉ ' . e($t['title']) . '</p>'
    . '<h1>' . e($t['dashboard']) . '</h1></section><nav class="lms-tabs">';
$tabLabels = [
    'dashboard' => $t['dashboard'], 'courses' => $t['catalog'], 'lessons' => $t['lessons'],
    'quizzes' => $t['quizzes'], 'assignments' => $t['assignments'],
    'submissions' => $t['submissions'], 'enrollments' => $t['enrollments'],
    'certificates' => $t['certificates'], 'instructors' => $t['instructors'],
    'discussions' => $t['discussions'],
];
foreach ($tabLabels as $key => $label) {
    echo '<a class="' . ($tab === $key ? 'on' : '') . '" href="'
        . e(adm_url(['tab' => $key])) . '">' . e($label) . '</a>';
}
echo '</nav>';
if ($flash !== null) {
    echo '<div class="lms-flash ' . (($flash['type'] ?? '') === 'ok' ? 'lms-flash-ok' : 'lms-flash-err')
        . '">' . e($flash['msg'] ?? '') . '</div>';
}
if (!$ready) {
    echo '<div class="lms-flash lms-flash-warn">' . e($t['tables_missing'])
        . '<br><code>mysql -u root mechavision &lt; modules/lms/schema.sql</code></div></main>'
        . '<script src="module.js" defer></script></body></html>';
    exit;
}

/* ---------------- dashboard ---------------- */
if ($tab === 'dashboard') {
    $s = lms_stats();
    $cards = [
        [$s['courses'] . ' (' . $s['published'] . ' ' . $t['published'] . ')', $t['total_courses']],
        [$s['lessons'], $t['lessons']],
        [$s['enrollments'], $t['total_enrollments']],
        [$s['students'], $t['students']],
        [$s['certificates'], $t['total_certificates']],
        [$s['attempts'], $t['attempts']],
        [number_format($s['avg_score'], 1) . '%', $t['avg_score']],
        [number_format($s['pass_rate'], 1) . '%', $t['passed']],
        [$s['pending_submissions'], $t['pending_submissions']],
        [number_format($s['completion_rate'], 1) . '%', $t['completion_rate']],
        [$s['discussions'], $t['discussions']],
    ];
    echo '<div class="lms-stats">';
    foreach ($cards as [$n, $label]) {
        echo '<div class="lms-card lms-stat"><div class="n">' . e((string)$n) . '</div>'
            . '<div class="l">' . e($label) . '</div></div>';
    }
    echo '</div><h2 class="lms-h">' . e($t['catalog']) . '</h2><div class="lms-table-wrap"><table class="lms-table">'
        . '<tr><th>' . e($t['course']) . '</th><th>' . e($t['lessons']) . '</th><th>' . e($t['students'])
        . '</th><th>' . e($t['status']) . '</th><th>' . e($t['actions']) . '</th></tr>';
    foreach (lms_courses(false) as $c) {
        echo '<tr><td><b>' . e(lms_field($c, 'title', $lang)) . '</b><br><span class="lms-muted">'
            . e((string)$c['category']) . ' · ' . e($t[$c['level']] ?? $c['level']) . '</span></td>'
            . '<td>' . e((string)$c['lesson_count']) . '</td><td>' . e((string)$c['student_count']) . '</td>'
            . '<td><span class="lms-badge ' . ($c['status'] === 'published' ? 'lms-badge-ok' : '') . '">'
            . e($t[$c['status']] ?? $c['status']) . '</span></td>'
            . '<td><a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'lessons', 'course' => (int)$c['id']])) . '">' . e($t['lessons']) . '</a> '
            . '<a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'quizzes', 'course' => (int)$c['id']])) . '">' . e($t['quizzes']) . '</a></td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- courses ---------------- */
if ($tab === 'courses') {
    $editId = (int)($_GET['edit'] ?? 0);
    $row = $editId > 0 ? (lms_course($editId) ?? []) : [];
    echo '<form class="lms-card" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_course">'
        . '<input type="hidden" name="id" value="' . $editId . '">'
        . '<h2 style="margin-top:0">' . e($editId > 0 ? $t['edit'] : $t['add_new']) . ' — ' . e($t['course']) . '</h2>';
    adm_tri_inputs('title', $row, $t);
    adm_tri_inputs('desc', $row, $t, true);
    echo '<div class="lms-form-grid">'
        . '<div><label class="lms-label">slug</label><input class="lms-input" name="slug" value="'
        . e((string)($row['slug'] ?? '')) . '"></div>'
        . '<div><label class="lms-label">' . e($t['instructor']) . '</label>'
        . '<select class="lms-input" name="instructor_id"><option value="0">—</option>';
    foreach (lms_instructors(false) as $ins) {
        echo '<option value="' . (int)$ins['id'] . '"'
            . ((int)($row['instructor_id'] ?? 0) === (int)$ins['id'] ? ' selected' : '') . '>'
            . e((string)$ins['name']) . '</option>';
    }
    echo '</select></div>'
        . '<div><label class="lms-label">' . e($t['category']) . '</label><select class="lms-input" name="category">';
    foreach (lms_categories() as $cat) {
        echo '<option value="' . e($cat) . '"' . (($row['category'] ?? '') === $cat ? ' selected' : '')
            . '>' . e($cat) . '</option>';
    }
    echo '</select></div>'
        . '<div><label class="lms-label">' . e($t['level']) . '</label><select class="lms-input" name="level">';
    foreach (lms_levels() as $lv) {
        echo '<option value="' . e($lv) . '"' . (($row['level'] ?? '') === $lv ? ' selected' : '')
            . '>' . e($t[$lv]) . '</option>';
    }
    echo '</select></div>'
        . '<div><label class="lms-label">' . e($t['price']) . ' (' . e($t['free']) . ' = ∅)</label>'
        . '<input class="lms-input" name="price" value="' . e((string)($row['price'] ?? '')) . '"></div>'
        . '<div><label class="lms-label">' . e($t['hours']) . '</label>'
        . '<input class="lms-input" type="number" step="0.5" min="0" name="duration_hours" value="'
        . e((string)($row['duration_hours'] ?? 0)) . '"></div>'
        . '<div><label class="lms-label">' . e($t['status']) . '</label><select class="lms-input" name="status">'
        . '<option value="draft"' . (($row['status'] ?? '') === 'draft' ? ' selected' : '') . '>'
        . e($t['draft']) . '</option>'
        . '<option value="published"' . (($row['status'] ?? '') === 'published' ? ' selected' : '') . '>'
        . e($t['published']) . '</option></select></div>'
        . '<div><label class="lms-label">' . e($t['sort_order']) . '</label>'
        . '<input class="lms-input" type="number" name="sort_order" value="'
        . e((string)($row['sort_order'] ?? 0)) . '"></div></div>'
        . '<div class="lms-actions" style="margin-top:18px">'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['save']) . '</button>';
    if ($editId > 0) {
        echo '<a class="lms-btn lms-btn-ghost" href="' . e(adm_url(['tab' => 'courses'])) . '">'
            . e($t['cancel']) . '</a>';
    }
    echo '</div></form><br><div class="lms-table-wrap"><table class="lms-table">'
        . '<tr><th>' . e($t['course']) . '</th><th>' . e($t['instructor']) . '</th><th>' . e($t['lessons'])
        . '</th><th>' . e($t['students']) . '</th><th>' . e($t['status']) . '</th><th>' . e($t['actions'])
        . '</th></tr>';
    foreach (lms_courses(false) as $c) {
        echo '<tr><td><b>' . e(lms_field($c, 'title', $lang)) . '</b><br><span class="lms-muted">'
            . e((string)$c['slug']) . '</span></td><td>' . e((string)($c['instructor_name'] ?? '—')) . '</td>'
            . '<td>' . e((string)$c['lesson_count']) . '</td><td>' . e((string)$c['student_count']) . '</td>'
            . '<td>' . e($t[$c['status']] ?? $c['status']) . '</td><td><div class="lms-actions">'
            . '<a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'courses', 'edit' => (int)$c['id']])) . '">' . e($t['edit']) . '</a>';
        adm_delete_form('delete_course', (int)$c['id'], [], $t);
        echo '</div></td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- modules + lessons ---------------- */
if ($tab === 'lessons') {
    $courses = lms_courses(false);
    $courseId = (int)($_GET['course'] ?? ($courses[0]['id'] ?? 0));
    echo '<form class="lms-filters" method="get"><input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input type="hidden" name="tab" value="lessons">'
        . '<select class="lms-input" name="course">';
    adm_course_options($courseId);
    echo '</select><button class="lms-btn lms-btn-ghost" type="submit">' . e($t['filter']) . '</button></form>';

    $editModule = (int)($_GET['edit_module'] ?? 0);
    $moduleRow = $editModule > 0
        ? (lms_q1('SELECT * FROM mv_lms_modules WHERE id = ?', [$editModule]) ?? []) : [];
    echo '<form class="lms-card" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_module">'
        . '<input type="hidden" name="id" value="' . $editModule . '">'
        . '<input type="hidden" name="course_id" value="' . $courseId . '">'
        . '<h3 style="margin-top:0">' . e($editModule > 0 ? $t['edit'] : $t['add_new']) . ' — ' . e($t['module']) . '</h3>';
    adm_tri_inputs('title', $moduleRow, $t);
    echo '<label class="lms-label">' . e($t['sort_order']) . '</label>'
        . '<input class="lms-input" type="number" name="sort_order" style="max-width:160px" value="'
        . e((string)($moduleRow['sort_order'] ?? 0)) . '">'
        . '<div style="margin-top:14px"><button class="lms-btn lms-btn-red lms-btn-sm" type="submit">'
        . e($t['save']) . '</button></div></form><br>';

    $modules = $courseId > 0 ? lms_modules($courseId) : [];
    if ($modules !== []) {
        echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['module'])
            . '</th><th>' . e($t['sort_order']) . '</th><th>' . e($t['actions']) . '</th></tr>';
        foreach ($modules as $m) {
            echo '<tr><td>' . e(lms_field($m, 'title', $lang)) . '</td><td>' . e((string)$m['sort_order'])
                . '</td><td><div class="lms-actions"><a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
                . e(adm_url(['tab' => 'lessons', 'course' => $courseId, 'edit_module' => (int)$m['id']])) . '">'
                . e($t['edit']) . '</a>';
            adm_delete_form('delete_module', (int)$m['id'], ['course_id' => $courseId], $t);
            echo '</div></td></tr>';
        }
        echo '</table></div><br>';
    }

    $editLesson = (int)($_GET['edit'] ?? 0);
    $lessonRow = $editLesson > 0 ? (lms_lesson($editLesson) ?? []) : [];
    echo '<form class="lms-card" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_lesson">'
        . '<input type="hidden" name="id" value="' . $editLesson . '">'
        . '<input type="hidden" name="course_id" value="' . $courseId . '">'
        . '<h3 style="margin-top:0">' . e($editLesson > 0 ? $t['edit'] : $t['add_new']) . ' — ' . e($t['lesson']) . '</h3>';
    adm_tri_inputs('title', $lessonRow, $t);
    adm_tri_inputs('content', $lessonRow, $t, true);
    echo '<div class="lms-form-grid">'
        . '<div><label class="lms-label">' . e($t['module']) . '</label><select class="lms-input" name="module_id">'
        . '<option value="0">—</option>';
    foreach ($modules as $m) {
        echo '<option value="' . (int)$m['id'] . '"'
            . ((int)($lessonRow['module_id'] ?? 0) === (int)$m['id'] ? ' selected' : '') . '>'
            . e(lms_field($m, 'title', $lang)) . '</option>';
    }
    echo '</select></div>'
        . '<div><label class="lms-label">' . e($t['video_url']) . '</label>'
        . '<input class="lms-input" name="video_url" value="' . e((string)($lessonRow['video_url'] ?? ''))
        . '" placeholder="https://youtube.com/watch?v=…"></div>'
        . '<div><label class="lms-label">' . e($t['duration_min']) . '</label>'
        . '<input class="lms-input" type="number" min="1" name="duration_min" value="'
        . e((string)($lessonRow['duration_min'] ?? 10)) . '"></div>'
        . '<div><label class="lms-label">' . e($t['sort_order']) . '</label>'
        . '<input class="lms-input" type="number" name="sort_order" value="'
        . e((string)($lessonRow['sort_order'] ?? 0)) . '"></div></div>'
        . '<label class="lms-check"><input type="checkbox" name="is_preview" value="1"'
        . (!empty($lessonRow['is_preview']) ? ' checked' : '') . '> ' . e($t['preview']) . '</label>'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['save']) . '</button></form><br>';

    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>#</th><th>' . e($t['lesson'])
        . '</th><th>' . e($t['module']) . '</th><th>' . e($t['duration_min']) . '</th><th>'
        . e($t['preview']) . '</th><th>' . e($t['actions']) . '</th></tr>';
    $moduleNames = [];
    foreach ($modules as $m) {
        $moduleNames[(int)$m['id']] = lms_field($m, 'title', $lang);
    }
    foreach (($courseId > 0 ? lms_lessons($courseId) : []) as $l) {
        echo '<tr><td>' . e((string)$l['sort_order']) . '</td><td><b>'
            . e(lms_field($l, 'title', $lang)) . '</b></td>'
            . '<td>' . e($moduleNames[(int)($l['module_id'] ?? 0)] ?? '—') . '</td>'
            . '<td>' . e((string)$l['duration_min']) . '</td>'
            . '<td>' . (!empty($l['is_preview']) ? '✓' : '—') . '</td>'
            . '<td><div class="lms-actions"><a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'lessons', 'course' => $courseId, 'edit' => (int)$l['id']])) . '">'
            . e($t['edit']) . '</a>';
        adm_delete_form('delete_lesson', (int)$l['id'], ['course_id' => $courseId], $t);
        echo '</div></td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- quizzes + questions ---------------- */
if ($tab === 'quizzes') {
    $courses = lms_courses(false);
    $courseId = (int)($_GET['course'] ?? ($courses[0]['id'] ?? 0));
    $quizId = (int)($_GET['quiz'] ?? 0);
    echo '<form class="lms-filters" method="get"><input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input type="hidden" name="tab" value="quizzes"><select class="lms-input" name="course">';
    adm_course_options($courseId);
    echo '</select><button class="lms-btn lms-btn-ghost" type="submit">' . e($t['filter']) . '</button></form>';

    $editQuiz = (int)($_GET['edit'] ?? 0);
    $quizRow = $editQuiz > 0 ? (lms_quiz($editQuiz) ?? []) : [];
    echo '<form class="lms-card" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_quiz">'
        . '<input type="hidden" name="id" value="' . $editQuiz . '">'
        . '<input type="hidden" name="course_id" value="' . $courseId . '">'
        . '<h3 style="margin-top:0">' . e($editQuiz > 0 ? $t['edit'] : $t['add_new']) . ' — ' . e($t['quiz']) . '</h3>';
    adm_tri_inputs('title', $quizRow, $t);
    echo '<div class="lms-form-grid">'
        . '<div><label class="lms-label">' . e($t['pass_mark']) . ' %</label>'
        . '<input class="lms-input" type="number" min="1" max="100" name="pass_percent" value="'
        . e((string)($quizRow['pass_percent'] ?? 60)) . '"></div>'
        . '<div><label class="lms-label">' . e($t['time_limit']) . ' (' . e($t['minutes']) . ', 0=∞)</label>'
        . '<input class="lms-input" type="number" min="0" name="time_limit_min" value="'
        . e((string)($quizRow['time_limit_min'] ?? 0)) . '"></div>'
        . '<div><label class="lms-label">' . e($t['attempts']) . ' (0=∞)</label>'
        . '<input class="lms-input" type="number" min="0" name="max_attempts" value="'
        . e((string)($quizRow['max_attempts'] ?? 3)) . '"></div>'
        . '<div><label class="lms-label">' . e($t['sort_order']) . '</label>'
        . '<input class="lms-input" type="number" name="sort_order" value="'
        . e((string)($quizRow['sort_order'] ?? 0)) . '"></div></div>'
        . '<label class="lms-check"><input type="checkbox" name="is_active" value="1"'
        . (($quizRow['is_active'] ?? 1) ? ' checked' : '') . '> ' . e($t['active']) . '</label>'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['save']) . '</button></form><br>';

    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['quiz']) . '</th><th>'
        . e($t['questions']) . '</th><th>' . e($t['pass_mark']) . '</th><th>' . e($t['status'])
        . '</th><th>' . e($t['actions']) . '</th></tr>';
    foreach (($courseId > 0 ? lms_quizzes($courseId, false) : []) as $q) {
        echo '<tr><td><b>' . e(lms_field($q, 'title', $lang)) . '</b></td>'
            . '<td>' . e((string)$q['question_count']) . '</td><td>' . e((string)$q['pass_percent']) . '%</td>'
            . '<td>' . e(!empty($q['is_active']) ? $t['active'] : $t['inactive']) . '</td>'
            . '<td><div class="lms-actions">'
            . '<a class="lms-btn lms-btn-red lms-btn-sm" href="'
            . e(adm_url(['tab' => 'quizzes', 'course' => $courseId, 'quiz' => (int)$q['id']])) . '">'
            . e($t['questions']) . '</a>'
            . '<a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'quizzes', 'course' => $courseId, 'edit' => (int)$q['id']])) . '">'
            . e($t['edit']) . '</a>';
        adm_delete_form('delete_quiz', (int)$q['id'], ['course_id' => $courseId], $t);
        echo '</div></td></tr>';
    }
    echo '</table></div>';

    if ($quizId > 0 && lms_quiz($quizId) !== null) {
        $editQ = (int)($_GET['edit_question'] ?? 0);
        $qRow = [];
        foreach (lms_questions($quizId) as $qq) {
            if ((int)$qq['id'] === $editQ) {
                $qRow = $qq;
            }
        }
        $optionsText = '';
        if ($qRow !== []) {
            $optionsText = ($qRow['qtype'] ?? '') === 'short'
                ? implode("\n", array_map('strval', (array)$qRow['correct']))
                : lms_options_to_text((array)$qRow['options'], (array)$qRow['correct'], $lang);
        }
        echo '<br><form class="lms-card" method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="save_question">'
            . '<input type="hidden" name="id" value="' . $editQ . '">'
            . '<input type="hidden" name="quiz_id" value="' . $quizId . '">'
            . '<h3 style="margin-top:0">' . e($editQ > 0 ? $t['edit'] : $t['add_new']) . ' — '
            . e($t['questions']) . '</h3>'
            . '<label class="lms-label">' . e($t['quiz']) . ' / type</label>'
            . '<select class="lms-input" name="qtype" style="max-width:260px">';
        foreach (['single', 'multiple', 'truefalse', 'short'] as $type) {
            echo '<option value="' . e($type) . '"'
                . (($qRow['qtype'] ?? 'single') === $type ? ' selected' : '') . '>' . e($type) . '</option>';
        }
        echo '</select>';
        adm_tri_inputs('question', $qRow, $t, true);
        echo '<label class="lms-label">' . e($t['options_hint']) . '</label>'
            . '<textarea class="lms-input" name="options_text" rows="5" '
            . 'placeholder="* Correct option&#10;Wrong option">' . e($optionsText) . '</textarea>'
            . '<label class="lms-label">truefalse: 0=True / 1=False</label>'
            . '<select class="lms-input" name="tf_correct" style="max-width:200px">'
            . '<option value="0">True</option><option value="1">False</option></select>';
        adm_tri_inputs('explanation', $qRow, $t, true);
        echo '<div class="lms-form-grid">'
            . '<div><label class="lms-label">points</label>'
            . '<input class="lms-input" type="number" min="1" name="points" value="'
            . e((string)($qRow['points'] ?? 1)) . '"></div>'
            . '<div><label class="lms-label">' . e($t['sort_order']) . '</label>'
            . '<input class="lms-input" type="number" name="sort_order" value="'
            . e((string)($qRow['sort_order'] ?? 0)) . '"></div></div>'
            . '<button class="lms-btn lms-btn-red" type="submit" style="margin-top:14px">'
            . e($t['save']) . '</button></form><br>';

        echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>#</th><th>'
            . e($t['question_text']) . '</th><th>type</th><th>points</th><th>' . e($t['actions'])
            . '</th></tr>';
        foreach (lms_questions($quizId) as $qq) {
            echo '<tr><td>' . e((string)$qq['sort_order']) . '</td><td>'
                . e(lms_field($qq, 'question', $lang)) . '</td><td>' . e((string)$qq['qtype'])
                . '</td><td>' . e((string)$qq['points']) . '</td>'
                . '<td><div class="lms-actions"><a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
                . e(adm_url(['tab' => 'quizzes', 'course' => $courseId, 'quiz' => $quizId,
                             'edit_question' => (int)$qq['id']])) . '">' . e($t['edit']) . '</a>';
            adm_delete_form('delete_question', (int)$qq['id'], ['quiz_id' => $quizId], $t);
            echo '</div></td></tr>';
        }
        echo '</table></div>';
    }
}

/* ---------------- assignments ---------------- */
if ($tab === 'assignments') {
    $courses = lms_courses(false);
    $courseId = (int)($_GET['course'] ?? ($courses[0]['id'] ?? 0));
    echo '<form class="lms-filters" method="get"><input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input type="hidden" name="tab" value="assignments"><select class="lms-input" name="course">';
    adm_course_options($courseId);
    echo '</select><button class="lms-btn lms-btn-ghost" type="submit">' . e($t['filter']) . '</button></form>';

    $editId = (int)($_GET['edit'] ?? 0);
    $row = $editId > 0 ? (lms_assignment($editId) ?? []) : [];
    echo '<form class="lms-card" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_assignment">'
        . '<input type="hidden" name="id" value="' . $editId . '">'
        . '<input type="hidden" name="course_id" value="' . $courseId . '">'
        . '<h3 style="margin-top:0">' . e($editId > 0 ? $t['edit'] : $t['add_new']) . ' — '
        . e($t['assignment']) . '</h3>';
    adm_tri_inputs('title', $row, $t);
    adm_tri_inputs('desc', $row, $t, true);
    echo '<div class="lms-form-grid">'
        . '<div><label class="lms-label">' . e($t['max_score']) . '</label>'
        . '<input class="lms-input" type="number" min="1" name="max_score" value="'
        . e((string)($row['max_score'] ?? 100)) . '"></div>'
        . '<div><label class="lms-label">' . e($t['due']) . '</label>'
        . '<input class="lms-input" type="datetime-local" name="due_at" value="'
        . e(!empty($row['due_at']) ? str_replace(' ', 'T', substr((string)$row['due_at'], 0, 16)) : '')
        . '"></div>'
        . '<div><label class="lms-label">' . e($t['sort_order']) . '</label>'
        . '<input class="lms-input" type="number" name="sort_order" value="'
        . e((string)($row['sort_order'] ?? 0)) . '"></div></div>'
        . '<label class="lms-check"><input type="checkbox" name="is_active" value="1"'
        . (($row['is_active'] ?? 1) ? ' checked' : '') . '> ' . e($t['active']) . '</label>'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['save']) . '</button></form><br>';

    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['assignment'])
        . '</th><th>' . e($t['max_score']) . '</th><th>' . e($t['due']) . '</th><th>'
        . e($t['submissions']) . '</th><th>' . e($t['actions']) . '</th></tr>';
    foreach (($courseId > 0 ? lms_assignments($courseId, false) : []) as $a) {
        $count = lms_q1('SELECT COUNT(*) AS n FROM mv_lms_submissions WHERE assignment_id = ?',
            [(int)$a['id']]);
        echo '<tr><td><b>' . e(lms_field($a, 'title', $lang)) . '</b></td>'
            . '<td>' . e((string)$a['max_score']) . '</td>'
            . '<td>' . e($a['due_at'] ? substr((string)$a['due_at'], 0, 16) : '—') . '</td>'
            . '<td>' . e((string)($count['n'] ?? 0)) . '</td>'
            . '<td><div class="lms-actions"><a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'assignments', 'course' => $courseId, 'edit' => (int)$a['id']])) . '">'
            . e($t['edit']) . '</a>';
        adm_delete_form('delete_assignment', (int)$a['id'], ['course_id' => $courseId], $t);
        echo '</div></td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- submissions / grading ---------------- */
if ($tab === 'submissions') {
    $onlyPending = ($_GET['pending'] ?? '') === '1';
    echo '<div class="lms-actions" style="margin-bottom:16px">'
        . '<a class="lms-btn lms-btn-ghost lms-btn-sm" href="' . e(adm_url(['tab' => 'submissions'])) . '">'
        . e($t['all']) . '</a>'
        . '<a class="lms-btn lms-btn-red lms-btn-sm" href="'
        . e(adm_url(['tab' => 'submissions', 'pending' => 1])) . '">' . e($t['pending_grade']) . '</a></div>';
    $rows = lms_q(
        'SELECT s.*, a.title_ku, a.title_ar, a.title_en, a.max_score,
                en.student_name, en.student_email, c.title_en AS course_en
           FROM mv_lms_submissions s
           JOIN mv_lms_assignments a ON a.id = s.assignment_id
           JOIN mv_lms_enrollments en ON en.id = s.enrollment_id
           JOIN mv_lms_courses c ON c.id = a.course_id'
        . ($onlyPending ? ' WHERE s.score IS NULL' : '')
        . ' ORDER BY (s.score IS NULL) DESC, s.submitted_at DESC LIMIT 200'
    );
    if ($rows === []) {
        echo '<div class="lms-card lms-empty">' . e($t['no_discussions']) . '</div>';
    }
    foreach ($rows as $s) {
        echo '<article class="lms-card" style="margin-bottom:16px"><div class="lms-item-head">'
            . '<h3 style="margin:0">' . e(lms_field($s, 'title', $lang)) . '</h3>'
            . ($s['score'] === null
                ? '<span class="lms-badge lms-badge-warn">' . e($t['pending_grade']) . '</span>'
                : '<span class="lms-badge lms-badge-ok">' . e($t['graded']) . ': '
                  . e((string)$s['score']) . '/' . e((string)$s['max_score']) . '</span>')
            . '</div><div class="lms-when"><span class="lms-author">' . e((string)$s['student_name'])
            . '</span> · ' . e((string)$s['student_email']) . ' · ' . e((string)$s['course_en'])
            . ' · ' . e(substr((string)$s['submitted_at'], 0, 16)) . '</div>'
            . '<p style="white-space:pre-wrap">' . e((string)$s['answer_text']) . '</p>'
            . '<form method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="grade_submission">'
            . '<input type="hidden" name="id" value="' . (int)$s['id'] . '">'
            . '<div class="lms-form-grid">'
            . '<div><label class="lms-label">' . e($t['grade']) . ' / ' . e((string)$s['max_score']) . '</label>'
            . '<input class="lms-input" type="number" step="0.5" min="0" max="' . e((string)$s['max_score'])
            . '" name="score" required value="' . e($s['score'] === null ? '' : (string)$s['score']) . '"></div>'
            . '<div><label class="lms-label">' . e($t['feedback']) . '</label>'
            . '<input class="lms-input" name="feedback" value="' . e((string)($s['feedback'] ?? '')) . '"></div>'
            . '</div><button class="lms-btn lms-btn-red lms-btn-sm" type="submit" style="margin-top:12px">'
            . e($t['save']) . '</button></form></article>';
    }
}

/* ---------------- enrollments ---------------- */
if ($tab === 'enrollments') {
    $rows = lms_q(
        'SELECT en.*, c.title_ku, c.title_ar, c.title_en
           FROM mv_lms_enrollments en JOIN mv_lms_courses c ON c.id = en.course_id
          ORDER BY en.enrolled_at DESC LIMIT 300'
    );
    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['student'])
        . '</th><th>' . e($t['course']) . '</th><th>' . e($t['progress']) . '</th><th>'
        . e($t['overall_grade']) . '</th><th>' . e($t['status']) . '</th><th>' . e($t['date'])
        . '</th><th>' . e($t['actions']) . '</th></tr>';
    foreach ($rows as $en) {
        $progress = lms_enrollment_progress($en);
        $grades = lms_grade_summary($en);
        echo '<tr><td><b>' . e((string)$en['student_name']) . '</b><br><span class="lms-muted">'
            . e((string)$en['student_email']) . '</span></td>'
            . '<td>' . e(lms_field($en, 'title', $lang)) . '</td>'
            . '<td style="min-width:150px">' . lms_progress_bar($progress['percent']) . '</td>'
            . '<td>' . ($grades['overall'] === null ? '—'
                : e(number_format($grades['overall'], 1)) . '% (' . e((string)$grades['letter']) . ')')
            . '</td><td>' . e((string)$en['status']) . '</td>'
            . '<td>' . e(substr((string)$en['enrolled_at'], 0, 10)) . '</td><td>';
        adm_delete_form('delete_enrollment', (int)$en['id'], [], $t);
        echo '</td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- certificates ---------------- */
if ($tab === 'certificates') {
    $rows = lms_q(
        'SELECT cert.*, c.title_ku, c.title_ar, c.title_en
           FROM mv_lms_certificates cert JOIN mv_lms_courses c ON c.id = cert.course_id
          ORDER BY cert.issued_at DESC LIMIT 300'
    );
    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['student'])
        . '</th><th>' . e($t['course']) . '</th><th>' . e($t['overall_grade']) . '</th><th>'
        . e($t['cert_code']) . '</th><th>' . e($t['status']) . '</th><th>' . e($t['date'])
        . '</th><th>' . e($t['actions']) . '</th></tr>';
    foreach ($rows as $cert) {
        echo '<tr><td><b>' . e((string)$cert['student_name']) . '</b><br><span class="lms-muted">'
            . e((string)$cert['student_email']) . '</span></td>'
            . '<td>' . e(lms_field($cert, 'title', $lang)) . '</td>'
            . '<td>' . e(number_format((float)$cert['final_percent'], 1)) . '%</td>'
            . '<td><code dir="ltr">' . e((string)$cert['verify_code']) . '</code></td>'
            . '<td><span class="lms-badge ' . ($cert['status'] === 'valid' ? 'lms-badge-ok' : 'lms-badge-red')
            . '">' . e((string)$cert['status']) . '</span></td>'
            . '<td>' . e(substr((string)$cert['issued_at'], 0, 10)) . '</td>'
            . '<td><div class="lms-actions">'
            . '<a class="lms-btn lms-btn-ghost lms-btn-sm" target="_blank" href="index.php?lang=' . e($lang)
            . '&view=certificate&code=' . e((string)$cert['verify_code']) . '">' . e($t['certificate']) . '</a>'
            . '<form class="lms-inline" method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="'
            . ($cert['status'] === 'valid' ? 'revoke_certificate' : 'restore_certificate') . '">'
            . '<input type="hidden" name="id" value="' . (int)$cert['id'] . '">'
            . '<button class="lms-btn lms-btn-danger lms-btn-sm" type="submit">'
            . e($cert['status'] === 'valid' ? $t['revoke'] : $t['issue']) . '</button></form>'
            . '</div></td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- instructors ---------------- */
if ($tab === 'instructors') {
    $editId = (int)($_GET['edit'] ?? 0);
    $row = $editId > 0
        ? (lms_q1('SELECT * FROM mv_lms_instructors WHERE id = ?', [$editId]) ?? []) : [];
    echo '<form class="lms-card" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="save_instructor">'
        . '<input type="hidden" name="id" value="' . $editId . '">'
        . '<h3 style="margin-top:0">' . e($editId > 0 ? $t['edit'] : $t['add_new']) . ' — '
        . e($t['instructor']) . '</h3>'
        . '<div class="lms-form-grid">'
        . '<div><label class="lms-label">' . e($t['your_name']) . '</label>'
        . '<input class="lms-input" name="name" required value="' . e((string)($row['name'] ?? '')) . '"></div>'
        . '<div><label class="lms-label">' . e($t['your_email']) . '</label>'
        . '<input class="lms-input" type="email" name="email" value="' . e((string)($row['email'] ?? '')) . '"></div>'
        . '<div><label class="lms-label">photo URL</label>'
        . '<input class="lms-input" name="photo" value="' . e((string)($row['photo'] ?? '')) . '"></div>'
        . '<div><label class="lms-label">' . e($t['sort_order']) . '</label>'
        . '<input class="lms-input" type="number" name="sort_order" value="'
        . e((string)($row['sort_order'] ?? 0)) . '"></div></div>';
    adm_tri_inputs('specialty', $row, $t);
    adm_tri_inputs('bio', $row, $t, true);
    echo '<label class="lms-check"><input type="checkbox" name="is_active" value="1"'
        . (($row['is_active'] ?? 1) ? ' checked' : '') . '> ' . e($t['active']) . '</label>'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['save']) . '</button></form><br>';
    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['instructor'])
        . '</th><th>' . e($t['specialty']) . '</th><th>' . e($t['catalog']) . '</th><th>'
        . e($t['status']) . '</th><th>' . e($t['actions']) . '</th></tr>';
    foreach (lms_instructors(false) as $ins) {
        echo '<tr><td><b>' . e((string)$ins['name']) . '</b><br><span class="lms-muted">'
            . e((string)$ins['email']) . '</span></td>'
            . '<td>' . e(lms_field($ins, 'specialty', $lang)) . '</td>'
            . '<td>' . e((string)$ins['course_count']) . '</td>'
            . '<td>' . e(!empty($ins['is_active']) ? $t['active'] : $t['inactive']) . '</td>'
            . '<td><div class="lms-actions"><a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
            . e(adm_url(['tab' => 'instructors', 'edit' => (int)$ins['id']])) . '">' . e($t['edit']) . '</a>';
        adm_delete_form('delete_instructor', (int)$ins['id'], [], $t);
        echo '</div></td></tr>';
    }
    echo '</table></div>';
}

/* ---------------- discussions moderation ---------------- */
if ($tab === 'discussions') {
    $rows = lms_q(
        'SELECT d.*, c.title_en AS course_en,
                (SELECT COUNT(*) FROM mv_lms_discussion_replies r WHERE r.discussion_id = d.id) AS reply_count
           FROM mv_lms_discussions d JOIN mv_lms_courses c ON c.id = d.course_id
          ORDER BY d.created_at DESC LIMIT 200'
    );
    echo '<div class="lms-table-wrap"><table class="lms-table"><tr><th>' . e($t['topic_title'])
        . '</th><th>' . e($t['course']) . '</th><th>' . e($t['student']) . '</th><th>'
        . e($t['replies']) . '</th><th>' . e($t['status']) . '</th><th>' . e($t['actions'])
        . '</th></tr>';
    foreach ($rows as $d) {
        echo '<tr><td>' . (!empty($d['is_pinned']) ? '📌 ' : '') . '<b>' . e((string)$d['title'])
            . '</b><br><span class="lms-muted">' . e(excerpt((string)$d['body'], 120)) . '</span></td>'
            . '<td>' . e((string)$d['course_en']) . '</td>'
            . '<td>' . e((string)$d['author_name']) . '<br><span class="lms-muted">'
            . e((string)$d['author_email']) . '</span></td>'
            . '<td>' . e((string)$d['reply_count']) . '</td>'
            . '<td>' . e(!empty($d['is_hidden']) ? $t['inactive'] : $t['active']) . '</td>'
            . '<td><div class="lms-actions">'
            . '<form class="lms-inline" method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="pin_discussion">'
            . '<input type="hidden" name="id" value="' . (int)$d['id'] . '">'
            . '<button class="lms-btn lms-btn-ghost lms-btn-sm" type="submit">📌</button></form>'
            . '<form class="lms-inline" method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="toggle_discussion">'
            . '<input type="hidden" name="id" value="' . (int)$d['id'] . '">'
            . '<button class="lms-btn lms-btn-ghost lms-btn-sm" type="submit">' . e($t['moderate'])
            . '</button></form>';
        adm_delete_form('delete_discussion', (int)$d['id'], [], $t);
        echo '</div></td></tr>';
    }
    echo '</table></div>';
}

echo '</main><footer class="lms-foot">◉ MECHA<b>VISION</b> — ' . e($t['tagline']) . '</footer>'
    . '<script src="module.js" defer></script></body></html>';
