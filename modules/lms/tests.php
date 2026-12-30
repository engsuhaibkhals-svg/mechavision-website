<?php
declare(strict_types=1);
/**
 * Mechavision LMS — CLI tests for the pure layer of lib.php.
 * Run:  php modules/lms/tests.php
 * Exit code 0 = all passed, 1 = failures (CI friendly).
 * No database needed: DB functions must degrade to []/null/false.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/lib.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  ok   $name\n";
    } else {
        $fail++;
        echo "  FAIL $name\n";
    }
}
function eq(string $name, $got, $want): void
{
    check($name . ' (got ' . var_export($got, true) . ')', $got === $want);
}
function feq(string $name, float $got, float $want): void
{
    check($name . " (got $got, want $want)", abs($got - $want) < 0.001);
}

echo "== validation ==\n";
eq('email normalised', lms_normalize_email('  A@B.COM '), 'a@b.com');
check('valid email', lms_valid_email('student@example.com'));
check('invalid email', !lms_valid_email('not-an-email'));
check('empty email invalid', !lms_valid_email(''));
eq('name whitespace collapsed', lms_clean_name("  Shada   Kh "), 'Shada Kh');
eq('slug basic', lms_slug('Computer Vision 101!'), 'computer-vision-101');
check('slug fallback non-empty', lms_slug('!!!') !== '');
eq('field picks ku', lms_field(['title_ku' => 'ک', 'title_en' => 'E'], 'title', 'ku'), 'ک');
eq('field falls back to en', lms_field(['title_ku' => '', 'title_en' => 'E'], 'title', 'ku'), 'E');
eq('field empty', lms_field([], 'title', 'ar'), '');
eq('safe url https', lms_safe_url('https://example.com/x'), 'https://example.com/x');
eq('safe url rejects javascript', lms_safe_url('javascript:alert(1)'), '');
eq('safe url rejects data', lms_safe_url('data:text/html,x'), '');

echo "== video embed ==\n";
eq('youtube watch', lms_video_embed('https://www.youtube.com/watch?v=abc123XYZ_')['kind'], 'iframe');
check('youtube nocookie', str_contains(
    lms_video_embed('https://youtu.be/abc123XYZ_')['src'], 'youtube-nocookie.com/embed/abc123XYZ_'));
eq('vimeo', lms_video_embed('https://vimeo.com/123456')['src'],
    'https://player.vimeo.com/video/123456');
eq('mp4 direct', lms_video_embed('https://cdn.example.com/a.mp4')['kind'], 'video');
eq('empty video', lms_video_embed('')['kind'], 'none');
eq('evil video', lms_video_embed('javascript:x')['kind'], 'none');

echo "== duration ==\n";
eq('split 95', lms_split_minutes(95), ['hours' => 1, 'minutes' => 35, 'total' => 95]);
eq('split negative', lms_split_minutes(-5)['total'], 0);
eq('format en 90', lms_format_duration(90, 'en'), '1 h 30 min');
eq('format en 45', lms_format_duration(45, 'en'), '45 min');
check('format ku has hour word', str_contains(lms_format_duration(120, 'ku'), 'کاتژمێر'));

echo "== progress ==\n";
feq('progress 0/0', lms_progress_percent(0, 0), 0.0);
feq('progress half', lms_progress_percent(2, 4), 50.0);
feq('progress clamps over', lms_progress_percent(9, 4), 100.0);
feq('progress third', lms_progress_percent(1, 3), 33.3);
$p = lms_progress_from_ids([10, 11, 12], [10, 12]);
eq('progress done count', $p['done'], 2);
eq('progress next is first gap', $p['next_id'], 11);
check('progress not complete', !$p['complete']);
$p2 = lms_progress_from_ids([10, 11], [11, 10, 99]);
check('progress complete ignores extras', $p2['complete'] && $p2['next_id'] === null);
$p3 = lms_progress_from_ids([], []);
check('progress empty course', $p3['total'] === 0 && !$p3['complete']);

echo "== quiz scoring ==\n";
$questions = [
    ['id' => 1, 'qtype' => 'single', 'correct' => [1], 'points' => 1],
    ['id' => 2, 'qtype' => 'multiple', 'correct' => [0, 1, 3], 'points' => 2],
    ['id' => 3, 'qtype' => 'truefalse', 'correct' => [0], 'points' => 1],
    ['id' => 4, 'qtype' => 'short', 'correct' => ['ESP32', 'esp 32'], 'points' => 1],
];
$r = lms_score_quiz($questions, [1 => 1, 2 => [3, 0, 1], 3 => 0, 4 => ' esp32. '], 60);
eq('all correct earned', $r['earned'], 5);
feq('all correct percent', $r['percent'], 100.0);
check('all correct passed', $r['passed']);
$r = lms_score_quiz($questions, [1 => 0, 2 => [0, 1], 3 => 1, 4 => 'arduino'], 60);
eq('all wrong earned (multiple partial = 0)', $r['earned'], 0);
check('all wrong failed', !$r['passed']);
$r = lms_score_quiz($questions, [1 => 1, 3 => 0], 60);
eq('unanswered earn nothing', $r['earned'], 2);
feq('partial percent', $r['percent'], 40.0);
check('detail per question', count($r['detail']) === 4 && $r['detail'][0]['correct'] === true
    && $r['detail'][1]['correct'] === false);
$r = lms_score_quiz([], [], 60);
check('empty quiz never passes', !$r['passed'] && $r['total'] === 0);
check('single accepts array answer', lms_answer_correct($questions[0], [1]));
check('short is case/space tolerant', lms_answer_correct($questions[3], 'ESP  32'));
check('short empty wrong', !lms_answer_correct($questions[3], '  '));
check('multiple extra choice wrong', !lms_answer_correct($questions[1], [0, 1, 3, 2]));
// JSON-string form straight from DB rows.
check('correct_json decoded', lms_answer_correct(
    ['qtype' => 'single', 'correct_json' => '[2]'], 2));

echo "== attempts ==\n";
eq('attempts left', lms_attempts_left(1, 3), 2);
eq('attempts left floor', lms_attempts_left(9, 3), 0);
eq('unlimited attempts', lms_attempts_left(9, 0), null);
check('can attempt', lms_can_attempt(2, 3) && !lms_can_attempt(3, 3) && lms_can_attempt(99, 0));
feq('best percent', lms_best_percent([['score_percent' => 40], ['score_percent' => 85.5]]) ?? -1, 85.5);
eq('best of none', lms_best_percent([]), null);
check('has passed', lms_has_passed([['passed' => 0], ['passed' => 1]]));
check('has not passed', !lms_has_passed([['passed' => 0]]));

echo "== options textarea ==\n";
$parsed = lms_parse_options_text("* Sensor\nMotor\n\n* Camera");
eq('parsed option count', count($parsed['options']), 3);
eq('parsed correct indexes', $parsed['correct'], [0, 2]);
eq('parsed label', $parsed['options'][1]['en'], 'Motor');
$round = lms_parse_options_text(lms_options_to_text($parsed['options'], $parsed['correct']));
eq('options round-trip correct', $round['correct'], [0, 2]);
eq('options round-trip count', count($round['options']), 3);

echo "== grades ==\n";
eq('letter A+', lms_letter_grade(98), 'A+');
eq('letter A boundary', lms_letter_grade(93), 'A');
eq('letter B', lms_letter_grade(85), 'B');
eq('letter D- boundary', lms_letter_grade(60), 'D-');
eq('letter F', lms_letter_grade(59.9), 'F');
eq('letter clamps', lms_letter_grade(140), 'A+');
feq('gpa 4.0', lms_gpa_points(95), 4.0);
feq('gpa 0', lms_gpa_points(20), 0.0);
feq('weighted grade', lms_weighted_grade([
    ['percent' => 80, 'weight' => 3], ['percent' => 100, 'weight' => 1]]) ?? -1, 85.0);
feq('weighted skips null', lms_weighted_grade([
    ['percent' => 80, 'weight' => 1], ['percent' => null, 'weight' => 1]]) ?? -1, 80.0);
feq('weighted null as zero', lms_weighted_grade([
    ['percent' => 80, 'weight' => 1], ['percent' => null, 'weight' => 1]], true) ?? -1, 40.0);
eq('weighted nothing graded', lms_weighted_grade([['percent' => null, 'weight' => 1]]), null);
feq('course grade 60/40', lms_course_grade([90, 70], [100]) ?? -1, 88.0);
feq('course grade quizzes only', lms_course_grade([75], []) ?? -1, 75.0);
eq('course grade empty', lms_course_grade([], []), null);
eq('due none', lms_due_status(null), 'no_due');
eq('due overdue', lms_due_status('2020-01-01 00:00:00', strtotime('2020-01-02')), 'overdue');
eq('due soon', lms_due_status('2020-01-02 12:00:00', strtotime('2020-01-01 12:00:00')), 'due_soon');
eq('due open', lms_due_status('2020-02-01 00:00:00', strtotime('2020-01-01')), 'open');
feq('clamp score high', lms_clamp_score(150, 100) ?? -1, 100.0);
feq('clamp score low', lms_clamp_score(-5, 100) ?? -1, 0.0);
eq('clamp score null', lms_clamp_score(null, 100), null);
feq('score percent', lms_score_percent(45.0, 50) ?? -1, 90.0);
eq('score percent null', lms_score_percent(null, 50), null);

echo "== certificates ==\n";
$codes = [];
for ($i = 0; $i < 50; $i++) {
    $code = lms_cert_code_generate();
    $codes[] = $code;
    if (!lms_cert_code_wellformed($code)) {
        check("generated code wellformed ($code)", false);
        break;
    }
}
check('50 generated codes wellformed', count($codes) === 50);
check('codes are unique-ish', count(array_unique($codes)) >= 49);
check('code format', (bool)preg_match('/^MV-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]$/', $codes[0]));
$tampered = substr($codes[0], 0, -1) . ($codes[0][-1] === 'A' ? 'B' : 'A');
check('tampered checksum rejected', !lms_cert_code_wellformed($tampered));
check('lowercase accepted after normalise', lms_cert_code_wellformed(strtolower($codes[0])));
check('garbage rejected', !lms_cert_code_wellformed('MV-XXXX'));
check('ambiguous letters rejected', !lms_cert_code_wellformed('MV-IOOO-IOOO-IOOO-O'));
eq('normalise strips spaces', lms_cert_code_normalize(' mv-abcd '), 'MV-ABCD');
check('eligible: done + quizzes passed',
    lms_certificate_eligible(['complete' => true], [true, true]));
check('not eligible: quiz failed',
    !lms_certificate_eligible(['complete' => true], [true, false]));
check('not eligible: lessons open',
    !lms_certificate_eligible(['complete' => false], []));
check('eligible: no quizzes',
    lms_certificate_eligible(['complete' => true], []));

echo "== catalog filter / stats ==\n";
$courses = lms_demo_courses();
eq('demo courses count', count($courses), 3);
eq('filter by level', count(lms_filter_courses($courses, '', 'beginner', '', 'en')), 2);
eq('filter by category', count(lms_filter_courses($courses, '', '', 'vision', 'en')), 1);
eq('filter by search en', count(lms_filter_courses($courses, 'vision', '', '', 'en')), 1);
eq('filter no match', count(lms_filter_courses($courses, 'zzzz', '', '', 'en')), 0);
feq('average', lms_average([10, 20, null, 30]), 20.0);
feq('average empty', lms_average([]), 0.0);

echo "== lang parity ==\n";
$L = require __DIR__ . '/lang.php';
check('three languages', array_keys($L) === ['ku', 'ar', 'en']);
$kuKeys = array_keys($L['ku']);
sort($kuKeys);
foreach (['ar', 'en'] as $l) {
    $keys = array_keys($L[$l]);
    sort($keys);
    eq("lang keys parity $l", $keys, $kuKeys);
}
check('at least 80 keys', count($kuKeys) >= 80);
$empty = 0;
foreach ($L as $strings) {
    foreach ($strings as $v) {
        if (trim((string)$v) === '') {
            $empty++;
        }
    }
}
eq('no empty translations', $empty, 0);

echo "== graceful without DB ==\n";
check('lms_ready false without bootstrap', lms_ready() === false);
eq('lms_q empty', lms_q('SELECT 1'), []);
eq('lms_q1 null', lms_q1('SELECT 1'), null);
check('lms_exec false', lms_exec('SELECT 1') === false);
eq('courses empty without DB', lms_courses(), []);
eq('stats zeros without DB', lms_stats()['courses'], 0);
eq('cert lookup null without DB', lms_certificate_by_code($codes[0]), null);
check('table list prefixed', array_reduce(
    lms_tables(), static fn($ok, $t) => $ok && str_starts_with($t, 'mv_lms_'), true));

echo "== schema sanity ==\n";
$schema = (string)file_get_contents(__DIR__ . '/schema.sql');
foreach (lms_tables() as $table) {
    check("schema creates $table",
        str_contains($schema, "CREATE TABLE IF NOT EXISTS $table"));
}
check('schema utf8mb4_unicode_ci', str_contains($schema, 'utf8mb4_unicode_ci'));
check('schema has no password column', stripos($schema, 'password') === false
    || str_contains($schema, 'No passwords'));
check('schema seeds courses', str_contains($schema, 'mechatronics-foundations')
    && str_contains($schema, 'computer-vision-machines-that-see'));
check('schema seeds quiz questions', str_contains($schema, 'mv_lms_questions'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
