<?php
declare(strict_types=1);
/**
 * Mechavision LMS — public academy.
 * Catalog / course detail / enroll-by-email / lesson view / quiz /
 * assignments / discussions / progress / certificate + verify.
 * Students are identified by email only (session), never a password.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$L = require __DIR__ . '/lang.php';
$t = $L[$lang] ?? $L['en'];
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = lms_ready();
$view = (string)($_GET['view'] ?? 'catalog');
$flash = take_flash();

$studentEmail = lms_normalize_email((string)($_SESSION['lms_email'] ?? ''));
$studentName = (string)($_SESSION['lms_name'] ?? '');

function lms_url(array $params = []): string
{
    global $lang;
    return 'index.php?' . http_build_query(array_merge(['lang' => $lang], $params));
}
function lms_go(array $params, ?string $type = null, ?string $msg = null): void
{
    if ($type !== null && $msg !== null) {
        flash($type, $msg);
    }
    header('Location: ' . lms_url($params));
    exit;
}
function lms_progress_bar(float $percent): string
{
    $pct = number_format($percent, $percent == (int)$percent ? 0 : 1);
    return '<div class="lms-progress-row"><div class="lms-progress">'
        . '<i data-percent="' . e((string)$percent) . '" style="width:' . e((string)$percent) . '%"></i></div>'
        . '<span class="lms-progress-pct">' . e($pct) . '%</span></div>';
}
function lms_level_badge(array $course, array $t): string
{
    $level = (string)($course['level'] ?? 'beginner');
    return '<span class="lms-badge">' . e($t[$level] ?? $level) . '</span>';
}
function lms_price_label(array $course, array $t): string
{
    $price = trim((string)($course['price'] ?? ''));
    return $price === '' ? $t['free'] : $price;
}

/* ---------------- POST actions ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'identify') {
        $email = lms_normalize_email((string)($_POST['email'] ?? ''));
        if (!lms_valid_email($email)) {
            lms_go(['view' => 'my'], 'err', $t['invalid_email']);
        }
        $_SESSION['lms_email'] = $email;
        lms_go(['view' => 'my']);
    }

    if ($action === 'enroll' && $ready) {
        $courseId = (int)($_POST['course_id'] ?? 0);
        $name = lms_clean_name((string)($_POST['name'] ?? ''));
        $email = lms_normalize_email((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($name === '') {
            lms_go(['view' => 'course', 'id' => $courseId], 'err', $t['name_required']);
        }
        if (!lms_valid_email($email)) {
            lms_go(['view' => 'course', 'id' => $courseId], 'err', $t['invalid_email']);
        }
        $course = lms_course($courseId);
        if ($course === null || $course['status'] !== 'published') {
            lms_go(['view' => 'catalog'], 'err', $t['course_not_found']);
        }
        $result = lms_enroll($courseId, $name, $email, $phone);
        if ($result === null) {
            lms_go(['view' => 'course', 'id' => $courseId], 'err', $t['required_fields']);
        }
        $_SESSION['lms_email'] = $email;
        $_SESSION['lms_name'] = $name;
        lms_go(
            ['view' => 'course', 'id' => $courseId],
            'ok',
            $result['created'] ? $t['enroll_ok'] : $t['already_enrolled']
        );
    }

    if ($action === 'mark_complete' && $ready && $studentEmail !== '') {
        $lessonId = (int)($_POST['lesson_id'] ?? 0);
        $lesson = lms_lesson($lessonId);
        if ($lesson !== null) {
            $enrollment = lms_enrollment((int)$lesson['course_id'], $studentEmail);
            if ($enrollment !== null) {
                lms_mark_lesson_done((int)$enrollment['id'], $lessonId);
                // Completing the last lesson may unlock the certificate.
                $cert = lms_issue_certificate($enrollment);
                if ($cert !== null) {
                    lms_go(['view' => 'certificate', 'code' => $cert['verify_code']], 'ok', $t['passed']);
                }
            }
            lms_go(['view' => 'lesson', 'id' => $lessonId], 'ok', $t['marked_complete']);
        }
        lms_go(['view' => 'catalog']);
    }

    if ($action === 'submit_quiz' && $ready && $studentEmail !== '') {
        $quizId = (int)($_POST['quiz_id'] ?? 0);
        $quiz = lms_quiz($quizId);
        if ($quiz === null || empty($quiz['is_active'])) {
            lms_go(['view' => 'catalog'], 'err', $t['course_not_found']);
        }
        $enrollment = lms_enrollment((int)$quiz['course_id'], $studentEmail);
        if ($enrollment === null) {
            lms_go(['view' => 'course', 'id' => (int)$quiz['course_id']], 'err', $t['locked']);
        }
        $used = count(lms_attempts($quizId, (int)$enrollment['id']));
        if (!lms_can_attempt($used, (int)$quiz['max_attempts'])) {
            lms_go(['view' => 'course', 'id' => (int)$quiz['course_id']], 'err', $t['no_attempts_left']);
        }
        $answers = [];
        foreach ((array)($_POST['answers'] ?? []) as $qid => $value) {
            $answers[(int)$qid] = is_array($value)
                ? array_map('intval', $value)
                : (is_numeric($value) ? (int)$value : trim((string)$value));
        }
        $result = lms_submit_attempt($quiz, (int)$enrollment['id'], $answers);
        if ($result === null) {
            lms_go(['view' => 'course', 'id' => (int)$quiz['course_id']], 'err', $t['required_fields']);
        }
        $_SESSION['lms_last_result'] = [
            'quiz_id' => $quizId,
            'percent' => $result['percent'],
            'passed' => $result['passed'],
            'detail' => $result['detail'],
            'answers' => $answers,
        ];
        $cert = $result['passed'] ? lms_issue_certificate($enrollment) : null;
        if ($cert !== null) {
            lms_go(['view' => 'certificate', 'code' => $cert['verify_code']], 'ok', $t['passed']);
        }
        lms_go(['view' => 'quiz_result', 'id' => $quizId]);
    }

    if ($action === 'submit_assignment' && $ready && $studentEmail !== '') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $answer = trim((string)($_POST['answer'] ?? ''));
        $assignment = lms_assignment($assignmentId);
        if ($assignment === null || $answer === '') {
            lms_go(['view' => 'catalog'], 'err', $t['required_fields']);
        }
        $enrollment = lms_enrollment((int)$assignment['course_id'], $studentEmail);
        if ($enrollment === null) {
            lms_go(['view' => 'course', 'id' => (int)$assignment['course_id']], 'err', $t['locked']);
        }
        lms_submit_assignment($assignmentId, (int)$enrollment['id'], mb_substr($answer, 0, 20000));
        lms_go(['view' => 'course', 'id' => (int)$assignment['course_id']], 'ok', $t['submitted']);
    }

    if ($action === 'new_discussion' && $ready && $studentEmail !== '') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if ($title === '' || $body === '' || lms_enrollment($courseId, $studentEmail) === null) {
            lms_go(['view' => 'course', 'id' => $courseId], 'err', $t['required_fields']);
        }
        lms_exec(
            'INSERT INTO mv_lms_discussions (course_id, author_name, author_email, title, body) VALUES (?,?,?,?,?)',
            [$courseId, $studentName !== '' ? $studentName : $studentEmail, $studentEmail,
             mb_substr($title, 0, 190), mb_substr($body, 0, 10000)]
        );
        lms_go(['view' => 'course', 'id' => $courseId], 'ok', $t['saved_ok']);
    }

    if ($action === 'reply' && $ready && $studentEmail !== '') {
        $discussionId = (int)($_POST['discussion_id'] ?? 0);
        $body = trim((string)($_POST['body'] ?? ''));
        $discussion = lms_discussion($discussionId);
        if ($discussion === null || $body === ''
            || lms_enrollment((int)$discussion['course_id'], $studentEmail) === null) {
            lms_go(['view' => 'catalog'], 'err', $t['required_fields']);
        }
        lms_exec(
            'INSERT INTO mv_lms_discussion_replies (discussion_id, author_name, author_email, body) VALUES (?,?,?,?)',
            [$discussionId, $studentName !== '' ? $studentName : $studentEmail, $studentEmail,
             mb_substr($body, 0, 10000)]
        );
        lms_go(['view' => 'discussion', 'id' => $discussionId], 'ok', $t['saved_ok']);
    }

    if ($action === 'claim_certificate' && $ready && $studentEmail !== '') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        $enrollment = lms_enrollment($courseId, $studentEmail);
        $cert = $enrollment === null ? null : lms_issue_certificate($enrollment);
        if ($cert !== null) {
            lms_go(['view' => 'certificate', 'code' => $cert['verify_code']], 'ok', $t['passed']);
        }
        lms_go(['view' => 'course', 'id' => $courseId], 'err', $t['cert_locked']);
    }

    lms_go(['view' => 'catalog']);
}

/* ---------------- layout ---------------- */
function lms_head(string $title): void
{
    global $lang, $dir, $t, $view;
    $nav = [
        'catalog' => $t['catalog'], 'my' => $t['my_learning'],
        'instructors' => $t['instructors'], 'verify' => $t['verify'],
    ];
    echo '<!DOCTYPE html><html lang="' . e($lang) . '" dir="' . e($dir) . '"><head>'
        . '<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' — ' . e($t['title']) . '</title>'
        . '<link rel="stylesheet" href="module.css"></head><body>'
        . '<header class="lms-top"><div class="lms-wrap lms-top-in" style="padding-bottom:0">'
        . '<a class="lms-brand" href="' . e(lms_url()) . '"><span class="eye-dot"></span>MECHA<b>VISION</b></a>'
        . '<nav class="lms-nav">';
    foreach ($nav as $key => $label) {
        echo '<a class="' . ($view === $key ? 'on' : '') . '" href="' . e(lms_url(['view' => $key])) . '">'
            . e($label) . '</a>';
    }
    echo '<span class="lms-langs">';
    foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'EN'] as $code => $label) {
        $params = array_merge($_GET, ['lang' => $code]);
        echo '<a class="' . ($lang === $code ? 'on' : '') . '" href="index.php?'
            . e(http_build_query($params)) . '">' . e($label) . '</a>';
    }
    echo '</span></nav></div></header><main class="lms-wrap">';
}

function lms_foot(): void
{
    global $t;
    echo '</main><footer class="lms-foot">◉ MECHA<b>VISION</b> — '
        . e($t['tagline']) . '</footer>'
        . '<script src="module.js" defer></script></body></html>';
}

function lms_show_flash(): void
{
    global $flash;
    if ($flash === null) {
        return;
    }
    $class = ($flash['type'] ?? '') === 'ok' ? 'lms-flash-ok' : 'lms-flash-err';
    echo '<div class="lms-flash ' . $class . '">' . e($flash['msg'] ?? '') . '</div>';
}

function lms_course_card(array $course): void
{
    global $t, $lang, $ready, $studentEmail;
    $title = lms_field($course, 'title', $lang);
    $search = $title . ' ' . lms_field($course, 'desc', $lang) . ' ' . ($course['category'] ?? '');
    echo '<article class="lms-card lms-course" data-search="' . e($search) . '">'
        . '<div>' . lms_level_badge($course, $t) . ' '
        . '<span class="lms-badge lms-badge-red">' . e((string)($course['category'] ?? '')) . '</span></div>'
        . '<h3>' . e($title) . '</h3>'
        . '<p class="desc">' . e(excerpt(lms_field($course, 'desc', $lang), 150)) . '</p>'
        . '<div class="lms-meta">'
        . '<span>◉ <b>' . e((string)($course['lesson_count'] ?? 0)) . '</b> ' . e($t['lessons']) . '</span>'
        . '<span>◷ <b>' . e(lms_format_duration((int)($course['total_minutes'] ?? ((float)($course['duration_hours'] ?? 0)) * 60), $lang)) . '</b></span>'
        . '<span>👥 <b>' . e((string)($course['student_count'] ?? 0)) . '</b> ' . e($t['students']) . '</span>'
        . '</div>';
    if (!empty($course['instructor_name'])) {
        echo '<div class="lms-muted">' . e($t['instructor']) . ': ' . e((string)$course['instructor_name']) . '</div>';
    }
    if ($ready && $studentEmail !== '' && (int)($course['id'] ?? 0) > 0) {
        $enrollment = lms_enrollment((int)$course['id'], $studentEmail);
        if ($enrollment !== null) {
            echo lms_progress_bar(lms_enrollment_progress($enrollment)['percent']);
        }
    }
    echo '<div class="foot"><span class="lms-price">' . e(lms_price_label($course, $t)) . '</span>';
    if ((int)($course['id'] ?? 0) > 0) {
        echo '<a class="lms-btn lms-btn-red lms-btn-sm" href="'
            . e(lms_url(['view' => 'course', 'id' => (int)$course['id']])) . '">'
            . e($t['view_course']) . '</a>';
    }
    echo '</div></article>';
}

/* ============================================================
 * Views
 * ============================================================ */
if ($view === 'catalog') {
    lms_head($t['catalog']);
    echo '<section class="lms-hero"><p class="kicker">◉ ' . e($t['title']) . '</p>'
        . '<h1>' . e($t['catalog']) . '</h1><p>' . e($t['tagline']) . '</p></section>';
    lms_show_flash();
    if (!$ready) {
        echo '<div class="lms-flash lms-flash-warn">' . e($t['tables_missing'])
            . ' ' . e($t['demo_notice']) . '</div>';
    }
    $query = trim((string)($_GET['q'] ?? ''));
    $level = in_array($_GET['level'] ?? '', lms_levels(), true) ? (string)$_GET['level'] : '';
    $category = in_array($_GET['category'] ?? '', lms_categories(), true) ? (string)$_GET['category'] : '';
    echo '<form class="lms-filters" method="get">'
        . '<input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input class="lms-input" type="search" name="q" data-catalog-search value="' . e($query)
        . '" placeholder="' . e($t['search_ph']) . '">'
        . '<select class="lms-input" name="level"><option value="">' . e($t['all_levels']) . '</option>';
    foreach (lms_levels() as $lv) {
        echo '<option value="' . e($lv) . '"' . ($level === $lv ? ' selected' : '') . '>'
            . e($t[$lv]) . '</option>';
    }
    echo '</select><select class="lms-input" name="category"><option value="">'
        . e($t['all_categories']) . '</option>';
    foreach (lms_categories() as $cat) {
        echo '<option value="' . e($cat) . '"' . ($category === $cat ? ' selected' : '') . '>'
            . e($cat) . '</option>';
    }
    echo '</select><button class="lms-btn lms-btn-ghost" type="submit">' . e($t['filter']) . '</button></form>';

    $courses = $ready ? lms_courses(true) : lms_demo_courses();
    $courses = lms_filter_courses($courses, $query, $level, $category, $lang);
    if ($courses === []) {
        echo '<div class="lms-card lms-empty"><span class="big">◉</span>' . e($t['no_courses']) . '</div>';
    } else {
        echo '<div class="lms-grid lms-grid-3" data-catalog-grid>';
        foreach ($courses as $course) {
            lms_course_card($course);
        }
        echo '</div><div class="lms-card lms-empty" data-catalog-empty hidden>'
            . e($t['no_courses']) . '</div>';
    }
    lms_foot();
    exit;
}

if ($view === 'instructors') {
    lms_head($t['instructors']);
    echo '<section class="lms-hero"><p class="kicker">◉ ' . e($t['title']) . '</p>'
        . '<h1>' . e($t['instructors']) . '</h1></section>';
    lms_show_flash();
    $instructors = $ready ? lms_instructors(true) : [];
    if ($instructors === []) {
        echo '<div class="lms-flash lms-flash-warn">' . e($t['tables_missing']) . '</div>';
    }
    echo '<div class="lms-grid lms-grid-3">';
    foreach ($instructors as $ins) {
        $initial = mb_substr(trim((string)$ins['name']), 0, 1);
        echo '<article class="lms-card lms-instructor">';
        if (trim((string)($ins['photo'] ?? '')) !== '') {
            echo '<img src="' . e((string)$ins['photo']) . '" alt="' . e((string)$ins['name']) . '">';
        } else {
            echo '<div class="lms-avatar">' . e($initial !== '' ? $initial : '◉') . '</div>';
        }
        echo '<h3>' . e((string)$ins['name']) . '</h3>'
            . '<p class="lms-muted">' . e(lms_field($ins, 'specialty', $lang)) . '</p>'
            . '<p>' . e(lms_field($ins, 'bio', $lang)) . '</p>'
            . '<span class="lms-badge lms-badge-red">' . e((string)($ins['course_count'] ?? 0))
            . ' ' . e($t['catalog']) . '</span></article>';
    }
    echo '</div>';
    lms_foot();
    exit;
}

if ($view === 'my') {
    lms_head($t['my_learning']);
    echo '<section class="lms-hero"><p class="kicker">◉ ' . e($t['title']) . '</p>'
        . '<h1>' . e($t['my_learning']) . '</h1></section>';
    lms_show_flash();
    if (!$ready) {
        echo '<div class="lms-flash lms-flash-warn">' . e($t['tables_missing']) . '</div>';
        lms_foot();
        exit;
    }
    echo '<form class="lms-card lms-verify-box" method="post">' . csrf_field()
        . '<input type="hidden" name="action" value="identify">'
        . '<label class="lms-label">' . e($t['identify']) . '</label>'
        . '<div class="row"><input class="lms-input" type="email" name="email" required '
        . 'data-remember-email value="' . e($studentEmail) . '" placeholder="you@example.com">'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['show_my_courses']) . '</button></div></form>';

    if ($studentEmail !== '') {
        $enrollments = lms_enrollments_for_email($studentEmail);
        if ($enrollments === []) {
            echo '<div class="lms-card lms-empty"><span class="big">◉</span>' . e($t['no_enrollments'])
                . '<br><br><a class="lms-btn lms-btn-red" href="' . e(lms_url()) . '">'
                . e($t['catalog']) . '</a></div>';
        }
        echo '<div class="lms-grid lms-grid-2">';
        foreach ($enrollments as $enrollment) {
            $progress = lms_enrollment_progress($enrollment);
            $grades = lms_grade_summary($enrollment);
            $cert = lms_certificate_for_enrollment((int)$enrollment['id']);
            echo '<article class="lms-card"><h3>' . e(lms_field($enrollment, 'title', $lang)) . '</h3>'
                . '<p class="lms-muted">' . e(sprintf($t['of_lessons'], $progress['done'], $progress['total'])) . '</p>'
                . lms_progress_bar($progress['percent']);
            if ($grades['overall'] !== null) {
                echo '<p>' . e($t['overall_grade']) . ': <b>' . e(number_format($grades['overall'], 1))
                    . '%</b> · ' . e($t['letter_grade']) . ': <b>' . e((string)$grades['letter']) . '</b></p>';
            }
            echo '<div class="lms-actions" style="margin-top:14px">'
                . '<a class="lms-btn lms-btn-red lms-btn-sm" href="'
                . e(lms_url(['view' => 'course', 'id' => (int)$enrollment['course_id']])) . '">'
                . e($progress['done'] > 0 ? $t['continue'] : $t['start_course']) . '</a>';
            if ($cert !== null && $cert['status'] === 'valid') {
                echo '<a class="lms-btn lms-btn-ghost lms-btn-sm" href="'
                    . e(lms_url(['view' => 'certificate', 'code' => $cert['verify_code']])) . '">🎓 '
                    . e($t['certificate']) . '</a>';
            }
            echo '</div></article>';
        }
        echo '</div>';
    }
    lms_foot();
    exit;
}

if ($view === 'course') {
    $courseId = (int)($_GET['id'] ?? 0);
    $course = $ready ? lms_course($courseId) : null;
    if ($course === null || $course['status'] !== 'published') {
        lms_head($t['course_not_found']);
        echo '<div class="lms-card lms-empty"><span class="big">◉</span>' . e($t['course_not_found'])
            . ($ready ? '' : '<br>' . e($t['tables_missing'])) . '</div>';
        lms_foot();
        exit;
    }
    $lessons = lms_lessons($courseId);
    $modules = lms_modules($courseId);
    $enrollment = $studentEmail !== '' ? lms_enrollment($courseId, $studentEmail) : null;
    $doneIds = $enrollment === null ? [] : lms_done_lesson_ids((int)$enrollment['id']);
    $progress = lms_progress_from_ids(array_map(static fn($l) => (int)$l['id'], $lessons), $doneIds);
    $totalMinutes = array_sum(array_map(static fn($l) => (int)$l['duration_min'], $lessons));

    lms_head(lms_field($course, 'title', $lang));
    echo '<section class="lms-hero" style="text-align:start"><p class="kicker">◉ '
        . e((string)$course['category']) . '</p><h1>' . e(lms_field($course, 'title', $lang)) . '</h1>'
        . '<p style="margin:0">' . e(lms_field($course, 'desc', $lang)) . '</p>'
        . '<div class="lms-meta" style="margin-top:16px">' . lms_level_badge($course, $t)
        . '<span>◉ <b>' . count($lessons) . '</b> ' . e($t['lessons']) . '</span>'
        . '<span>◷ <b>' . e(lms_format_duration($totalMinutes, $lang)) . '</b></span>'
        . '<span class="lms-price">' . e(lms_price_label($course, $t)) . '</span></div></section>';
    lms_show_flash();

    echo '<div class="lms-layout"><div>';
    echo '<h2 class="lms-h">' . e($t['curriculum']) . '</h2>';
    $byModule = [];
    foreach ($lessons as $lesson) {
        $byModule[(int)($lesson['module_id'] ?? 0)][] = $lesson;
    }
    $renderLessons = static function (array $rows) use ($t, $lang, $enrollment, $doneIds): void {
        foreach ($rows as $i => $lesson) {
            $done = in_array((int)$lesson['id'], $doneIds, true);
            $open = $enrollment !== null || !empty($lesson['is_preview']);
            echo '<div class="lms-lesson-row' . ($done ? ' done' : '') . ($open ? '' : ' locked') . '">'
                . '<span class="num">' . ($done ? '✓' : (string)($i + 1)) . '</span><span class="t">';
            if ($open) {
                echo '<a href="' . e(lms_url(['view' => 'lesson', 'id' => (int)$lesson['id']])) . '">'
                    . e(lms_field($lesson, 'title', $lang)) . '</a>';
            } else {
                echo e(lms_field($lesson, 'title', $lang));
            }
            echo '</span>';
            if (!empty($lesson['is_preview'])) {
                echo '<span class="lms-badge lms-badge-red">' . e($t['preview']) . '</span>';
            }
            if (!$open) {
                echo '<span class="lms-muted">🔒 ' . e($t['locked']) . '</span>';
            }
            echo '<span class="lms-muted">' . e(lms_format_duration((int)$lesson['duration_min'], $lang))
                . '</span></div>';
        }
    };
    if ($modules === []) {
        $renderLessons($lessons);
    } else {
        foreach ($modules as $module) {
            echo '<h3 class="lms-module-title">◉ ' . e(lms_field($module, 'title', $lang)) . '</h3>';
            $renderLessons($byModule[(int)$module['id']] ?? []);
        }
        if (!empty($byModule[0])) {
            $renderLessons($byModule[0]);
        }
    }

    // Quizzes
    $quizzes = lms_quizzes($courseId);
    if ($quizzes !== []) {
        echo '<h2 class="lms-h">' . e($t['quizzes']) . '</h2><div class="lms-grid">';
        foreach ($quizzes as $quiz) {
            $attempts = $enrollment === null ? [] : lms_attempts((int)$quiz['id'], (int)$enrollment['id']);
            $best = lms_best_percent($attempts);
            $left = lms_attempts_left(count($attempts), (int)$quiz['max_attempts']);
            echo '<article class="lms-card"><div class="lms-item-head"><h3 style="margin:0">'
                . e(lms_field($quiz, 'title', $lang)) . '</h3>';
            if (lms_has_passed($attempts)) {
                echo '<span class="lms-badge lms-badge-ok">' . e($t['passed']) . '</span>';
            }
            echo '</div><div class="lms-meta" style="margin:10px 0">'
                . '<span><b>' . e((string)$quiz['question_count']) . '</b> ' . e($t['questions']) . '</span>'
                . '<span>' . e($t['pass_mark']) . ': <b>' . e((string)$quiz['pass_percent']) . '%</b></span>';
            if ((int)$quiz['time_limit_min'] > 0) {
                echo '<span>' . e($t['time_limit']) . ': <b>'
                    . e(lms_format_duration((int)$quiz['time_limit_min'], $lang)) . '</b></span>';
            }
            if ($best !== null) {
                echo '<span>' . e($t['best_score']) . ': <b>' . e(number_format($best, 1)) . '%</b></span>';
            }
            if ($left !== null && $enrollment !== null) {
                echo '<span>' . e(sprintf($t['attempts_left'], $left)) . '</span>';
            }
            echo '</div>';
            if ($enrollment !== null && lms_can_attempt(count($attempts), (int)$quiz['max_attempts'])) {
                echo '<a class="lms-btn lms-btn-red lms-btn-sm" href="'
                    . e(lms_url(['view' => 'quiz', 'id' => (int)$quiz['id']])) . '">'
                    . e($t['take_quiz']) . '</a>';
            } elseif ($enrollment !== null) {
                echo '<span class="lms-muted">' . e($t['no_attempts_left']) . '</span>';
            } else {
                echo '<span class="lms-muted">🔒 ' . e($t['locked']) . '</span>';
            }
            echo '</article>';
        }
        echo '</div>';
    }

    // Assignments
    $assignments = lms_assignments($courseId);
    if ($assignments !== []) {
        echo '<h2 class="lms-h">' . e($t['assignments']) . '</h2><div class="lms-grid">';
        foreach ($assignments as $assignment) {
            $sub = $enrollment === null ? null
                : lms_submission((int)$assignment['id'], (int)$enrollment['id']);
            $dueStatus = lms_due_status($assignment['due_at'] ?? null);
            echo '<article class="lms-card"><div class="lms-item-head"><h3 style="margin:0">'
                . e(lms_field($assignment, 'title', $lang)) . '</h3>';
            if ($sub !== null && $sub['score'] !== null) {
                echo '<span class="lms-badge lms-badge-ok">' . e($t['graded']) . ': '
                    . e((string)$sub['score']) . '/' . e((string)$assignment['max_score']) . '</span>';
            } elseif ($sub !== null) {
                echo '<span class="lms-badge lms-badge-warn">' . e($t['pending_grade']) . '</span>';
            } elseif ($dueStatus === 'overdue') {
                echo '<span class="lms-badge lms-badge-red">' . e($t['overdue']) . '</span>';
            }
            echo '</div><p>' . nl2br(e(lms_field($assignment, 'desc', $lang))) . '</p>'
                . '<div class="lms-meta"><span>' . e($t['max_score']) . ': <b>'
                . e((string)$assignment['max_score']) . '</b></span>';
            if (!empty($assignment['due_at'])) {
                echo '<span>' . e($t['due']) . ': <b>' . e(substr((string)$assignment['due_at'], 0, 16)) . '</b></span>';
            }
            echo '</div>';
            if ($sub !== null && trim((string)($sub['feedback'] ?? '')) !== '') {
                echo '<div class="lms-explain"><b>' . e($t['feedback']) . ':</b> '
                    . nl2br(e((string)$sub['feedback'])) . '</div>';
            }
            if ($enrollment !== null) {
                echo '<form method="post" style="margin-top:14px">' . csrf_field()
                    . '<input type="hidden" name="action" value="submit_assignment">'
                    . '<input type="hidden" name="assignment_id" value="' . (int)$assignment['id'] . '">'
                    . '<label class="lms-label">' . e($t['your_answer']) . '</label>'
                    . '<textarea class="lms-input" name="answer" rows="4" required>'
                    . e((string)($sub['answer_text'] ?? '')) . '</textarea>'
                    . '<button class="lms-btn lms-btn-red lms-btn-sm" type="submit" style="margin-top:10px">'
                    . e($t['submit_work']) . '</button></form>';
            }
            echo '</article>';
        }
        echo '</div>';
    }

    // Discussions
    echo '<h2 class="lms-h">' . e($t['discussions']) . '</h2>';
    $discussions = lms_discussions($courseId);
    if ($discussions === []) {
        echo '<p class="lms-muted">' . e($t['no_discussions']) . '</p>';
    }
    foreach ($discussions as $d) {
        echo '<article class="lms-card lms-thread"><h3>'
            . (!empty($d['is_pinned']) ? '📌 ' : '')
            . '<a href="' . e(lms_url(['view' => 'discussion', 'id' => (int)$d['id']])) . '">'
            . e((string)$d['title']) . '</a></h3>'
            . '<div class="lms-when"><span class="lms-author">' . e((string)$d['author_name']) . '</span> · '
            . e(substr((string)$d['created_at'], 0, 16)) . ' · '
            . e((string)$d['reply_count']) . ' ' . e($t['replies']) . '</div>'
            . '<p>' . e(excerpt((string)$d['body'], 220)) . '</p></article>';
    }
    if ($enrollment !== null) {
        echo '<form class="lms-card" method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="new_discussion">'
            . '<input type="hidden" name="course_id" value="' . $courseId . '">'
            . '<h3 style="margin-top:0">' . e($t['new_discussion']) . '</h3>'
            . '<label class="lms-label">' . e($t['topic_title']) . '</label>'
            . '<input class="lms-input" name="title" maxlength="190" required>'
            . '<label class="lms-label">' . e($t['message']) . '</label>'
            . '<textarea class="lms-input" name="body" rows="3" required></textarea>'
            . '<button class="lms-btn lms-btn-red" type="submit" style="margin-top:14px">'
            . e($t['post']) . '</button></form>';
    }

    echo '</div><aside><div class="lms-card lms-sticky">';
    if ($enrollment === null) {
        echo '<h3 style="margin-top:0">' . e($t['enroll']) . '</h3>'
            . '<p class="lms-muted">' . e($t['enroll_hint']) . '</p>'
            . '<form method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="enroll">'
            . '<input type="hidden" name="course_id" value="' . $courseId . '">'
            . '<label class="lms-label">' . e($t['your_name']) . '</label>'
            . '<input class="lms-input" name="name" maxlength="120" required value="' . e($studentName) . '">'
            . '<label class="lms-label">' . e($t['your_email']) . '</label>'
            . '<input class="lms-input" type="email" name="email" required data-remember-email value="'
            . e($studentEmail) . '">'
            . '<label class="lms-label">' . e($t['phone']) . '</label>'
            . '<input class="lms-input" name="phone" maxlength="40">'
            . '<button class="lms-btn lms-btn-red" type="submit" style="width:100%;margin-top:18px">'
            . e($t['enroll']) . ' — ' . e(lms_price_label($course, $t)) . '</button></form>';
    } else {
        $grades = lms_grade_summary($enrollment);
        $cert = lms_certificate_for_enrollment((int)$enrollment['id']);
        echo '<h3 style="margin-top:0">✓ ' . e($t['enrolled']) . '</h3>'
            . '<p class="lms-muted">' . e($t['your_progress']) . ' — '
            . e(sprintf($t['of_lessons'], $progress['done'], $progress['total'])) . '</p>'
            . lms_progress_bar($progress['percent']);
        if ($grades['overall'] !== null) {
            echo '<p>' . e($t['overall_grade']) . ': <b>' . e(number_format($grades['overall'], 1))
                . '%</b> (' . e((string)$grades['letter']) . ')</p>';
        }
        if ($progress['next_id'] !== null) {
            echo '<a class="lms-btn lms-btn-red" style="width:100%;text-align:center;margin-top:12px" href="'
                . e(lms_url(['view' => 'lesson', 'id' => $progress['next_id']])) . '">'
                . e($progress['done'] > 0 ? $t['continue'] : $t['start_course']) . '</a>';
        }
        if ($cert !== null && $cert['status'] === 'valid') {
            echo '<a class="lms-btn lms-btn-ghost" style="width:100%;text-align:center;margin-top:10px" href="'
                . e(lms_url(['view' => 'certificate', 'code' => $cert['verify_code']])) . '">🎓 '
                . e($t['certificate']) . '</a>';
        } else {
            echo '<form method="post" style="margin-top:10px">' . csrf_field()
                . '<input type="hidden" name="action" value="claim_certificate">'
                . '<input type="hidden" name="course_id" value="' . $courseId . '">'
                . '<button class="lms-btn lms-btn-ghost" type="submit" style="width:100%">🎓 '
                . e($t['get_certificate']) . '</button>'
                . '<p class="lms-muted" style="font-size:.88rem">' . e($t['cert_locked']) . '</p></form>';
        }
    }
    if (!empty($course['instructor_name'])) {
        echo '<hr style="border-color:var(--line);margin:22px 0"><h3>' . e($t['instructor']) . '</h3>'
            . '<p><b>' . e((string)$course['instructor_name']) . '</b><br><span class="lms-muted">'
            . e(lms_field($course, 'specialty', $lang)) . '</span></p>'
            . '<p class="lms-muted">' . e(lms_field($course, 'bio', $lang)) . '</p>';
    }
    echo '</div></aside></div>';
    lms_foot();
    exit;
}

if ($view === 'lesson') {
    $lessonId = (int)($_GET['id'] ?? 0);
    $lesson = $ready ? lms_lesson($lessonId) : null;
    if ($lesson === null) {
        lms_head($t['course_not_found']);
        echo '<div class="lms-card lms-empty">' . e($t['course_not_found']) . '</div>';
        lms_foot();
        exit;
    }
    $course = lms_course((int)$lesson['course_id']);
    $enrollment = $studentEmail !== '' ? lms_enrollment((int)$lesson['course_id'], $studentEmail) : null;
    if ($enrollment === null && empty($lesson['is_preview'])) {
        lms_go(['view' => 'course', 'id' => (int)$lesson['course_id']], 'err', $t['locked']);
    }
    $lessons = lms_lessons((int)$lesson['course_id']);
    $ids = array_map(static fn($l) => (int)$l['id'], $lessons);
    $pos = array_search($lessonId, $ids, true);
    $prevId = $pos !== false && $pos > 0 ? $ids[$pos - 1] : null;
    $nextId = $pos !== false && $pos < count($ids) - 1 ? $ids[$pos + 1] : null;
    $doneIds = $enrollment === null ? [] : lms_done_lesson_ids((int)$enrollment['id']);
    $isDone = in_array($lessonId, $doneIds, true);
    $video = lms_video_embed((string)($lesson['video_url'] ?? ''));

    lms_head(lms_field($lesson, 'title', $lang));
    echo '<p style="margin-top:26px"><a href="'
        . e(lms_url(['view' => 'course', 'id' => (int)$lesson['course_id']])) . '">← '
        . e($t['back_to_course']) . '</a></p>';
    lms_show_flash();
    echo '<h1>' . e(lms_field($lesson, 'title', $lang)) . '</h1>'
        . '<div class="lms-meta"><span>' . e(lms_field($course ?? [], 'title', $lang)) . '</span>'
        . '<span>◷ ' . e(lms_format_duration((int)$lesson['duration_min'], $lang)) . '</span>'
        . ($isDone ? '<span class="lms-badge lms-badge-ok">✓ ' . e($t['completed']) . '</span>' : '')
        . '</div><br>';
    if ($video['kind'] === 'iframe') {
        echo '<div class="lms-video"><iframe src="' . e($video['src'])
            . '" allowfullscreen loading="lazy" title="video"></iframe></div>';
    } elseif ($video['kind'] === 'video') {
        echo '<div class="lms-video"><video controls src="' . e($video['src']) . '"></video></div>';
    } elseif ($video['kind'] === 'link') {
        echo '<p><a class="lms-btn lms-btn-ghost" target="_blank" rel="noopener" href="'
            . e($video['src']) . '">▶ ' . e($t['preview']) . '</a></p>';
    }
    $content = lms_field($lesson, 'content', $lang);
    echo '<article class="lms-card lms-lesson-body">';
    foreach (preg_split('/\n\s*\n/', $content) ?: [] as $para) {
        if (trim($para) !== '') {
            echo '<p>' . nl2br(e(trim($para))) . '</p>';
        }
    }
    echo '</article>';
    if ($enrollment !== null && !$isDone) {
        echo '<form method="post" style="margin-top:20px">' . csrf_field()
            . '<input type="hidden" name="action" value="mark_complete">'
            . '<input type="hidden" name="lesson_id" value="' . $lessonId . '">'
            . '<button class="lms-btn lms-btn-red" type="submit">✓ ' . e($t['mark_complete'])
            . '</button></form>';
    }
    echo '<nav class="lms-lesson-nav">';
    echo $prevId === null ? '<span></span>'
        : '<a class="lms-btn lms-btn-ghost" data-lesson-prev href="'
          . e(lms_url(['view' => 'lesson', 'id' => $prevId])) . '">← ' . e($t['prev_lesson']) . '</a>';
    echo $nextId === null ? '<span></span>'
        : '<a class="lms-btn lms-btn-red" data-lesson-next href="'
          . e(lms_url(['view' => 'lesson', 'id' => $nextId])) . '">' . e($t['next_lesson']) . ' →</a>';
    echo '</nav>';
    lms_foot();
    exit;
}

if ($view === 'quiz' || $view === 'quiz_result') {
    $quizId = (int)($_GET['id'] ?? 0);
    $quiz = $ready ? lms_quiz($quizId) : null;
    if ($quiz === null || $studentEmail === '') {
        lms_go(['view' => 'catalog'], 'err', $t['locked']);
    }
    $enrollment = lms_enrollment((int)$quiz['course_id'], $studentEmail);
    if ($enrollment === null) {
        lms_go(['view' => 'course', 'id' => (int)$quiz['course_id']], 'err', $t['locked']);
    }
    $questions = lms_questions($quizId);
    $attempts = lms_attempts($quizId, (int)$enrollment['id']);
    $isResult = $view === 'quiz_result';
    $result = $isResult ? ($_SESSION['lms_last_result'] ?? null) : null;
    if ($isResult && ($result === null || (int)$result['quiz_id'] !== $quizId)) {
        lms_go(['view' => 'course', 'id' => (int)$quiz['course_id']]);
    }
    if (!$isResult && !lms_can_attempt(count($attempts), (int)$quiz['max_attempts'])) {
        lms_go(['view' => 'course', 'id' => (int)$quiz['course_id']], 'err', $t['no_attempts_left']);
    }

    lms_head(lms_field($quiz, 'title', $lang));
    echo '<p style="margin-top:26px"><a href="'
        . e(lms_url(['view' => 'course', 'id' => (int)$quiz['course_id']])) . '">← '
        . e($t['back_to_course']) . '</a></p>';
    lms_show_flash();
    echo '<div class="lms-quiz-head"><h1 style="margin:0">' . e(lms_field($quiz, 'title', $lang)) . '</h1>';
    if (!$isResult && (int)$quiz['time_limit_min'] > 0) {
        echo '<span class="lms-timer" data-quiz-timer="lms-quiz-form" data-quiz-id="' . $quizId
            . '" data-seconds="' . ((int)$quiz['time_limit_min'] * 60) . '">--:--</span>';
    }
    echo '</div><div class="lms-meta" style="margin:12px 0 22px">'
        . '<span><b>' . count($questions) . '</b> ' . e($t['questions']) . '</span>'
        . '<span>' . e($t['pass_mark']) . ': <b>' . e((string)$quiz['pass_percent']) . '%</b></span>';
    if (!$isResult) {
        $left = lms_attempts_left(count($attempts), (int)$quiz['max_attempts']);
        if ($left !== null) {
            echo '<span>' . e(sprintf($t['attempts_left'], $left)) . '</span>';
        }
        echo '<span data-answered-count>0 / ' . count($questions) . '</span>';
    }
    echo '</div>';

    if ($isResult) {
        $passed = !empty($result['passed']);
        echo '<div class="lms-card" style="text-align:center;margin-bottom:22px">'
            . '<div class="lms-muted">' . e($t['your_score']) . '</div>'
            . '<div class="lms-score-big ' . ($passed ? 'pass' : 'fail') . '">'
            . e(number_format((float)$result['percent'], 1)) . '%</div>'
            . '<div>' . e($passed ? $t['passed'] : $t['failed']) . '</div></div>';
    }

    $detailByQ = [];
    if ($isResult) {
        foreach ((array)$result['detail'] as $d) {
            $detailByQ[(int)$d['question_id']] = $d;
        }
    }
    if (!$isResult) {
        echo '<form id="lms-quiz-form" data-quiz-form="' . count($questions)
            . '" data-confirm-incomplete="' . e($t['required_fields']) . '" method="post">' . csrf_field()
            . '<input type="hidden" name="action" value="submit_quiz">'
            . '<input type="hidden" name="quiz_id" value="' . $quizId . '">';
    }
    foreach ($questions as $i => $q) {
        $qid = (int)$q['id'];
        $given = $isResult ? ($result['answers'][$qid] ?? null) : null;
        $detail = $detailByQ[$qid] ?? null;
        echo '<section class="lms-card lms-question"><h3>' . ($i + 1) . '. '
            . e(lms_field($q, 'question', $lang))
            . ' <span class="pts">(' . e((string)$q['points']) . ')</span>';
        if ($isResult && $detail !== null) {
            echo ' <span class="lms-badge ' . ($detail['correct'] ? 'lms-badge-ok' : 'lms-badge-red') . '">'
                . e($detail['correct'] ? '✓ ' . $t['correct'] : '✗ ' . $t['wrong']) . '</span>';
        }
        echo '</h3>';
        if (($q['qtype'] ?? 'single') === 'short') {
            if ($isResult) {
                echo '<p>' . e(is_string($given) ? $given : '') . '</p>';
            } else {
                echo '<input class="lms-input" type="text" data-question name="answers[' . $qid . ']">';
            }
        } else {
            $multi = ($q['qtype'] ?? '') === 'multiple';
            foreach ((array)$q['options'] as $oi => $option) {
                $label = is_array($option)
                    ? (string)($option[$lang] ?? ($option['en'] ?? ($option['ku'] ?? '')))
                    : (string)$option;
                $classes = 'lms-option';
                $checked = false;
                if ($isResult) {
                    $givenList = is_array($given) ? array_map('intval', $given) : [(int)$given];
                    $checked = $given !== null && in_array($oi, $givenList, true);
                    $isCorrectOption = in_array($oi, array_map('intval', (array)$q['correct']), true);
                    if ($isCorrectOption) {
                        $classes .= ' is-correct';
                    } elseif ($checked) {
                        $classes .= ' is-wrong';
                    }
                }
                echo '<label class="' . $classes . '"><input type="' . ($multi ? 'checkbox' : 'radio')
                    . '" name="answers[' . $qid . ']' . ($multi ? '[]' : '') . '" value="' . $oi . '"'
                    . ($checked ? ' checked' : '') . ($isResult ? ' disabled' : '') . '> '
                    . '<span>' . e($label) . '</span></label>';
            }
        }
        if ($isResult && lms_field($q, 'explanation', $lang) !== '') {
            echo '<div class="lms-explain"><b>' . e($t['explanation']) . ':</b> '
                . e(lms_field($q, 'explanation', $lang)) . '</div>';
        }
        echo '</section>';
    }
    if (!$isResult) {
        echo '<button class="lms-btn lms-btn-red" type="submit">' . e($t['submit_quiz'])
            . '</button></form>';
    } else {
        echo '<div class="lms-actions">'
            . '<a class="lms-btn lms-btn-ghost" href="'
            . e(lms_url(['view' => 'course', 'id' => (int)$quiz['course_id']])) . '">'
            . e($t['back_to_course']) . '</a>';
        if (lms_can_attempt(count($attempts), (int)$quiz['max_attempts'])) {
            echo '<a class="lms-btn lms-btn-red" href="' . e(lms_url(['view' => 'quiz', 'id' => $quizId]))
                . '">' . e($t['take_quiz']) . '</a>';
        }
        echo '</div>';
    }
    lms_foot();
    exit;
}

if ($view === 'discussion') {
    $discussionId = (int)($_GET['id'] ?? 0);
    $discussion = $ready ? lms_discussion($discussionId) : null;
    if ($discussion === null || !empty($discussion['is_hidden'])) {
        lms_go(['view' => 'catalog'], 'err', $t['course_not_found']);
    }
    $course = lms_course((int)$discussion['course_id']);
    lms_head((string)$discussion['title']);
    echo '<p style="margin-top:26px"><a href="'
        . e(lms_url(['view' => 'course', 'id' => (int)$discussion['course_id']])) . '">← '
        . e(lms_field($course ?? [], 'title', $lang)) . '</a></p>';
    lms_show_flash();
    echo '<article class="lms-card"><h1 style="margin-top:0">' . e((string)$discussion['title']) . '</h1>'
        . '<div class="lms-when"><span class="lms-author">' . e((string)$discussion['author_name'])
        . '</span> · ' . e(substr((string)$discussion['created_at'], 0, 16)) . '</div>'
        . '<p>' . nl2br(e((string)$discussion['body'])) . '</p></article>';
    foreach (lms_replies($discussionId) as $reply) {
        echo '<div class="lms-reply"><div class="lms-when"><span class="lms-author">'
            . e((string)$reply['author_name']) . '</span> · '
            . e(substr((string)$reply['created_at'], 0, 16)) . '</div>'
            . '<p style="margin:6px 0">' . nl2br(e((string)$reply['body'])) . '</p></div>';
    }
    if ($studentEmail !== '' && lms_enrollment((int)$discussion['course_id'], $studentEmail) !== null) {
        echo '<form class="lms-card" method="post" style="margin-top:20px">' . csrf_field()
            . '<input type="hidden" name="action" value="reply">'
            . '<input type="hidden" name="discussion_id" value="' . $discussionId . '">'
            . '<label class="lms-label">' . e($t['reply']) . '</label>'
            . '<textarea class="lms-input" name="body" rows="3" required></textarea>'
            . '<button class="lms-btn lms-btn-red" type="submit" style="margin-top:12px">'
            . e($t['reply']) . '</button></form>';
    }
    lms_foot();
    exit;
}

if ($view === 'certificate' || $view === 'verify') {
    $code = lms_cert_code_normalize((string)($_GET['code'] ?? ''));
    $cert = ($ready && $code !== '') ? lms_certificate_by_code($code) : null;
    lms_head($t['certificate']);
    echo '<section class="lms-hero"><p class="kicker">◉ ' . e($t['title']) . '</p>'
        . '<h1>' . e($view === 'verify' ? $t['verify'] : $t['certificate']) . '</h1>'
        . '<p>' . e($t['cert_verify_hint']) . '</p></section>';
    lms_show_flash();
    echo '<form class="lms-card lms-verify-box lms-no-print" method="get">'
        . '<input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input type="hidden" name="view" value="verify">'
        . '<div class="row"><input class="lms-input" name="code" data-cert-code required '
        . 'placeholder="MV-XXXX-XXXX-XXXX-X" value="' . e($code) . '">'
        . '<button class="lms-btn lms-btn-red" type="submit">' . e($t['verify_btn']) . '</button></div></form>';
    if (!$ready) {
        echo '<div class="lms-flash lms-flash-warn">' . e($t['tables_missing']) . '</div>';
    } elseif ($code !== '' && $cert === null) {
        echo '<div class="lms-flash lms-flash-err" style="max-width:640px;margin-inline:auto">✗ '
            . e($t['cert_invalid']) . '</div>';
    } elseif ($cert !== null) {
        echo '<div class="lms-flash lms-flash-ok lms-no-print" style="max-width:640px;margin-inline:auto">✓ '
            . e($t['cert_valid']) . '</div>'
            . '<article class="lms-cert"><div class="eye-dot"></div>'
            . '<div class="brand">MECHA<b>VISION</b></div>'
            . '<h1>' . e($t['cert_of_completion']) . '</h1>'
            . '<p class="lms-muted">' . e($t['cert_presented']) . '</p>'
            . '<div class="name">' . e((string)$cert['student_name']) . '</div>'
            . '<p class="lms-muted">' . e($t['cert_completed']) . '</p>'
            . '<div class="course">' . e(lms_field($cert, 'title', $lang)) . '</div>'
            . '<p>' . e($t['overall_grade']) . ': <b>' . e(number_format((float)$cert['final_percent'], 1))
            . '%</b> (' . e(lms_letter_grade((float)$cert['final_percent'])) . ')</p>'
            . '<div class="meta"><span>' . e($t['cert_issued']) . ':<br><b>'
            . e(substr((string)$cert['issued_at'], 0, 10)) . '</b></span>'
            . '<span>' . e($t['cert_code']) . ':<br><span class="code">'
            . e((string)$cert['verify_code']) . '</span></span></div></article>'
            . '<p class="lms-no-print" style="text-align:center">'
            . '<button class="lms-btn lms-btn-red" onclick="window.print()">🖨 ' . e($t['print']) . '</button> '
            . '<button class="lms-btn lms-btn-ghost" data-copy="' . e((string)$cert['verify_code'])
            . '">' . e($t['cert_code']) . ' ⧉</button></p>';
    }
    lms_foot();
    exit;
}

// Unknown view → catalog.
lms_go(['view' => 'catalog']);
