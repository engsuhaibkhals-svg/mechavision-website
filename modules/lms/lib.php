<?php
declare(strict_types=1);
/**
 * Mechavision LMS — core library.
 *
 * Two layers:
 *  1. Pure functions (no DB, no globals): quiz scoring, progress %,
 *     certificate codes, grade calculation, validation, formatting.
 *     These are unit-tested by tests.php on the CLI.
 *  2. DB functions: prepared statements only, every one guarded by
 *     lms_ready() so the module degrades gracefully before
 *     schema.sql is imported.
 *
 * Students are identified by email only — no passwords anywhere.
 */

if (!function_exists('e')) {
    // Standalone fallback (tests / CLI without the main bootstrap).
    function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

/* ============================================================
 * 1. PURE: text / validation helpers
 * ============================================================ */

function lms_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function lms_valid_email(string $email): bool
{
    $email = lms_normalize_email($email);
    return $email !== '' && strlen($email) <= 160
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function lms_clean_name(string $name): string
{
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));
    return function_exists('mb_substr') ? mb_substr($name, 0, 120) : substr($name, 0, 120);
}

function lms_slug(string $text, string $fallback = 'course'): string
{
    $s = strtolower(trim($text));
    $s = (string)preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    return $s !== '' ? substr($s, 0, 110) : $fallback . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
}

/** Pick a trilingual field: lms_field($row,'title','ku') with en→ku fallback. */
function lms_field(array $row, string $base, string $lang): string
{
    foreach ([$lang, 'en', 'ku', 'ar'] as $l) {
        $v = trim((string)($row[$base . '_' . $l] ?? ''));
        if ($v !== '') {
            return $v;
        }
    }
    return '';
}

function lms_levels(): array
{
    return ['beginner', 'intermediate', 'advanced'];
}

function lms_categories(): array
{
    return ['mechatronics', 'vision', 'robotics', 'programming', 'electronics', 'other'];
}

function lms_clamp_percent(float $p): float
{
    return max(0.0, min(100.0, $p));
}

/** 95 → "1h 35m" style pieces are left to lang; here: minutes → [h, m]. */
function lms_split_minutes(int $minutes): array
{
    $minutes = max(0, $minutes);
    return ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60, 'total' => $minutes];
}

function lms_format_duration(int $minutes, string $lang): string
{
    $p = lms_split_minutes($minutes);
    $h = ['ku' => 'کاتژمێر', 'ar' => 'ساعة', 'en' => 'h'][$lang] ?? 'h';
    $m = ['ku' => 'خولەک', 'ar' => 'دقيقة', 'en' => 'min'][$lang] ?? 'min';
    if ($p['hours'] > 0 && $p['minutes'] > 0) {
        return $p['hours'] . ' ' . $h . ' ' . $p['minutes'] . ' ' . $m;
    }
    if ($p['hours'] > 0) {
        return $p['hours'] . ' ' . $h;
    }
    return max(1, $p['minutes']) . ' ' . $m;
}

/** Only allow http(s) video/embed URLs; returns '' for anything else. */
function lms_safe_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $url : '';
}

/**
 * Convert a YouTube/Vimeo watch URL to an embed URL, else return
 * the (safe) URL unchanged so a direct mp4 can be <video>-played.
 */
function lms_video_embed(string $url): array
{
    $url = lms_safe_url($url);
    if ($url === '') {
        return ['kind' => 'none', 'src' => ''];
    }
    if (preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,})~', $url, $m)) {
        return ['kind' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1]];
    }
    if (preg_match('~vimeo\.com/(\d+)~', $url, $m)) {
        return ['kind' => 'iframe', 'src' => 'https://player.vimeo.com/video/' . $m[1]];
    }
    if (preg_match('~\.(mp4|webm)(\?|$)~i', $url)) {
        return ['kind' => 'video', 'src' => $url];
    }
    return ['kind' => 'link', 'src' => $url];
}

/* ============================================================
 * 2. PURE: progress
 * ============================================================ */

/** Progress percent from counts. 0 lessons → 0 (never divide by zero). */
function lms_progress_percent(int $done, int $total): float
{
    if ($total <= 0) {
        return 0.0;
    }
    return round(lms_clamp_percent($done / $total * 100), 1);
}

/**
 * Progress from lesson ids: which of $lessonIds are in $doneIds.
 * Returns ['done'=>int,'total'=>int,'percent'=>float,'next_id'=>?int]
 * next_id = first not-yet-done lesson in order (for "continue").
 */
function lms_progress_from_ids(array $lessonIds, array $doneIds): array
{
    $doneSet = array_flip(array_map('intval', $doneIds));
    $done = 0;
    $next = null;
    foreach ($lessonIds as $id) {
        $id = (int)$id;
        if (isset($doneSet[$id])) {
            $done++;
        } elseif ($next === null) {
            $next = $id;
        }
    }
    $total = count($lessonIds);
    return [
        'done' => $done,
        'total' => $total,
        'percent' => lms_progress_percent($done, $total),
        'next_id' => $next,
        'complete' => $total > 0 && $done >= $total,
    ];
}

/* ============================================================
 * 3. PURE: quiz scoring
 *
 * Question shape (from DB rows, JSON decoded):
 *   ['id'=>int,'qtype'=>'single|multiple|truefalse|short',
 *    'options'=>[['ku'=>..,'ar'=>..,'en'=>..],...],
 *    'correct'=>[0,2]           // indexes, for choice types
 *    'correct'=>['esp32','...'] // accepted texts, for short
 *    'points'=>int]
 * Answer shape: [questionId => int|int[]|string]
 * ============================================================ */

function lms_decode_json_list($json): array
{
    if (is_array($json)) {
        return $json;
    }
    $v = json_decode((string)$json, true);
    return is_array($v) ? $v : [];
}

function lms_normalize_short(string $s): string
{
    $s = trim(mb_strtolower($s, 'UTF-8'));
    $s = (string)preg_replace('/\s+/u', ' ', $s);
    return trim($s, " \t\n\r\0\x0B.,!?؟،");
}

/** Is one answer correct? Multiple = exact set match (no partial). */
function lms_answer_correct(array $question, $answer): bool
{
    $type = (string)($question['qtype'] ?? 'single');
    $correct = lms_decode_json_list($question['correct'] ?? ($question['correct_json'] ?? '[]'));
    if ($type === 'short') {
        if (!is_string($answer) || trim($answer) === '') {
            return false;
        }
        $given = lms_normalize_short($answer);
        foreach ($correct as $accepted) {
            if ($given === lms_normalize_short((string)$accepted)) {
                return true;
            }
        }
        return false;
    }
    if ($type === 'multiple') {
        $given = is_array($answer) ? array_map('intval', $answer) : [(int)$answer];
        $given = array_values(array_unique($given));
        $want = array_values(array_unique(array_map('intval', $correct)));
        sort($given);
        sort($want);
        return $given === $want && $want !== [];
    }
    // single / truefalse
    if (is_array($answer)) {
        $answer = $answer[0] ?? null;
    }
    if ($answer === null || $answer === '') {
        return false;
    }
    return in_array((int)$answer, array_map('intval', $correct), true);
}

/**
 * Score a whole attempt.
 * Returns earned/total points, percent, passed (vs $passPercent),
 * and per-question detail for the result screen.
 */
function lms_score_quiz(array $questions, array $answers, int $passPercent = 60): array
{
    $earned = 0;
    $total = 0;
    $detail = [];
    foreach ($questions as $q) {
        $points = max(1, (int)($q['points'] ?? 1));
        $total += $points;
        $qid = (int)($q['id'] ?? 0);
        $given = $answers[$qid] ?? ($answers[(string)$qid] ?? null);
        $ok = $given !== null && lms_answer_correct($q, $given);
        if ($ok) {
            $earned += $points;
        }
        $detail[] = [
            'question_id' => $qid,
            'correct' => $ok,
            'points' => $ok ? $points : 0,
            'max_points' => $points,
            'given' => $given,
        ];
    }
    $percent = $total > 0 ? round($earned / $total * 100, 2) : 0.0;
    return [
        'earned' => $earned,
        'total' => $total,
        'percent' => $percent,
        'passed' => $total > 0 && $percent >= max(0, min(100, $passPercent)),
        'detail' => $detail,
    ];
}

/** Attempts left; maxAttempts 0 or negative means unlimited → null. */
function lms_attempts_left(int $used, int $maxAttempts): ?int
{
    if ($maxAttempts <= 0) {
        return null;
    }
    return max(0, $maxAttempts - max(0, $used));
}

function lms_can_attempt(int $used, int $maxAttempts): bool
{
    $left = lms_attempts_left($used, $maxAttempts);
    return $left === null || $left > 0;
}

/** Best percent from a list of attempt rows / percents; null if none. */
function lms_best_percent(array $attempts): ?float
{
    $best = null;
    foreach ($attempts as $a) {
        $p = is_array($a) ? (float)($a['score_percent'] ?? 0) : (float)$a;
        $best = $best === null ? $p : max($best, $p);
    }
    return $best;
}

function lms_has_passed(array $attempts): bool
{
    foreach ($attempts as $a) {
        if (is_array($a) && !empty($a['passed'])) {
            return true;
        }
    }
    return false;
}

/**
 * Parse the admin "options" textarea: one option per line,
 * a leading * marks a correct option. Returns
 * ['options'=>[['ku'=>..,'ar'=>..,'en'=>..],...],'correct'=>[i,...]]
 * The same text is stored for all three languages; admins can
 * refine per-language text later in the DB / future editor.
 */
function lms_parse_options_text(string $text): array
{
    $options = [];
    $correct = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $isCorrect = str_starts_with($line, '*');
        if ($isCorrect) {
            $line = trim(substr($line, 1));
        }
        if ($line === '') {
            continue;
        }
        if ($isCorrect) {
            $correct[] = count($options);
        }
        $options[] = ['ku' => $line, 'ar' => $line, 'en' => $line];
    }
    return ['options' => $options, 'correct' => $correct];
}

/** Inverse of lms_parse_options_text, for the admin edit form. */
function lms_options_to_text(array $options, array $correct, string $lang = 'en'): string
{
    $correctSet = array_flip(array_map('intval', $correct));
    $lines = [];
    foreach ($options as $i => $opt) {
        $label = is_array($opt)
            ? (string)($opt[$lang] ?? ($opt['en'] ?? ($opt['ku'] ?? '')))
            : (string)$opt;
        $lines[] = (isset($correctSet[$i]) ? '* ' : '') . $label;
    }
    return implode("\n", $lines);
}

/* ============================================================
 * 4. PURE: grades
 * ============================================================ */

/** Letter grade for a percent: A+ … F (boundaries inclusive-low). */
function lms_letter_grade(float $percent): string
{
    $p = lms_clamp_percent($percent);
    return match (true) {
        $p >= 97 => 'A+', $p >= 93 => 'A', $p >= 90 => 'A-',
        $p >= 87 => 'B+', $p >= 83 => 'B', $p >= 80 => 'B-',
        $p >= 77 => 'C+', $p >= 73 => 'C', $p >= 70 => 'C-',
        $p >= 67 => 'D+', $p >= 63 => 'D', $p >= 60 => 'D-',
        default => 'F',
    };
}

/** GPA points (4.0 scale) for a percent. */
function lms_gpa_points(float $percent): float
{
    $p = lms_clamp_percent($percent);
    return match (true) {
        $p >= 93 => 4.0, $p >= 90 => 3.7, $p >= 87 => 3.3,
        $p >= 83 => 3.0, $p >= 80 => 2.7, $p >= 77 => 2.3,
        $p >= 73 => 2.0, $p >= 70 => 1.7, $p >= 67 => 1.3,
        $p >= 63 => 1.0, $p >= 60 => 0.7,
        default => 0.0,
    };
}

/**
 * Weighted overall grade from components:
 *   [['percent'=>80,'weight'=>2], ['percent'=>null,'weight'=>1], ...]
 * Null percents are skipped (not counted as zero) unless
 * $missingAsZero is true. Returns null when nothing is graded.
 */
function lms_weighted_grade(array $components, bool $missingAsZero = false): ?float
{
    $sum = 0.0;
    $weights = 0.0;
    foreach ($components as $c) {
        $weight = (float)($c['weight'] ?? 1);
        if ($weight <= 0) {
            continue;
        }
        $percent = $c['percent'] ?? null;
        if ($percent === null) {
            if (!$missingAsZero) {
                continue;
            }
            $percent = 0.0;
        }
        $sum += lms_clamp_percent((float)$percent) * $weight;
        $weights += $weight;
    }
    return $weights > 0 ? round($sum / $weights, 2) : null;
}

/**
 * Course grade = quizzes 60% + assignments 40% by default,
 * renormalised when one side has no graded work yet.
 * $quizPercents / $assignmentPercents: list of ?float best scores.
 */
function lms_course_grade(array $quizPercents, array $assignmentPercents, float $quizWeight = 0.6): ?float
{
    $avg = static function (array $xs): ?float {
        $xs = array_values(array_filter($xs, static fn($x) => $x !== null));
        return $xs === [] ? null : array_sum($xs) / count($xs);
    };
    return lms_weighted_grade([
        ['percent' => $avg($quizPercents), 'weight' => $quizWeight],
        ['percent' => $avg($assignmentPercents), 'weight' => 1.0 - $quizWeight],
    ]);
}

/** Assignment due status: 'open' | 'due_soon' (48h) | 'overdue' | 'no_due'. */
function lms_due_status(?string $dueAt, ?int $now = null): string
{
    if ($dueAt === null || trim($dueAt) === '') {
        return 'no_due';
    }
    $due = strtotime($dueAt);
    if ($due === false) {
        return 'no_due';
    }
    $now ??= time();
    if ($due < $now) {
        return 'overdue';
    }
    return ($due - $now) <= 48 * 3600 ? 'due_soon' : 'open';
}

/** Clamp a teacher-given score into [0, maxScore]; null stays null. */
function lms_clamp_score($score, int $maxScore): ?float
{
    if ($score === null || $score === '') {
        return null;
    }
    return round(max(0.0, min((float)max(1, $maxScore), (float)$score)), 2);
}

function lms_score_percent(?float $score, int $maxScore): ?float
{
    if ($score === null || $maxScore <= 0) {
        return null;
    }
    return round(lms_clamp_percent($score / $maxScore * 100), 2);
}

/* ============================================================
 * 5. PURE: certificates
 *
 * Code format: MV-XXXX-XXXX-XXXX-C
 * 12 payload chars from an unambiguous alphabet + 1 checksum
 * char, so typos are caught before hitting the DB. The code
 * itself is random (not derived from personal data).
 * ============================================================ */

function lms_cert_alphabet(): string
{
    return 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no I, L, O, 0, 1
}

function lms_cert_checksum(string $payload): string
{
    $alpha = lms_cert_alphabet();
    $sum = 0;
    foreach (str_split(strtoupper($payload)) as $i => $ch) {
        $pos = strpos($alpha, $ch);
        $sum += ($pos === false ? 0 : $pos + 1) * ($i + 3);
    }
    return $alpha[$sum % strlen($alpha)];
}

function lms_cert_code_generate(): string
{
    $alpha = lms_cert_alphabet();
    $payload = '';
    for ($i = 0; $i < 12; $i++) {
        $payload .= $alpha[random_int(0, strlen($alpha) - 1)];
    }
    return 'MV-' . substr($payload, 0, 4) . '-' . substr($payload, 4, 4)
        . '-' . substr($payload, 8, 4) . '-' . lms_cert_checksum($payload);
}

/** Normalise user-typed codes: uppercase, strip spaces. */
function lms_cert_code_normalize(string $code): string
{
    return strtoupper((string)preg_replace('/\s+/', '', trim($code)));
}

/** Format + checksum check only (DB lookup decides validity). */
function lms_cert_code_wellformed(string $code): bool
{
    $code = lms_cert_code_normalize($code);
    if (!preg_match('/^MV-([A-Z2-9]{4})-([A-Z2-9]{4})-([A-Z2-9]{4})-([A-Z2-9])$/', $code, $m)) {
        return false;
    }
    $payload = $m[1] . $m[2] . $m[3];
    foreach (str_split($payload) as $ch) {
        if (!str_contains(lms_cert_alphabet(), $ch)) {
            return false;
        }
    }
    return hash_equals(lms_cert_checksum($payload), $m[4]);
}

/**
 * Certificate eligibility: every lesson done AND every active
 * quiz passed (a course with no quizzes only needs lessons).
 */
function lms_certificate_eligible(array $progress, array $quizPassedFlags): bool
{
    if (empty($progress['complete'])) {
        return false;
    }
    foreach ($quizPassedFlags as $passed) {
        if (!$passed) {
            return false;
        }
    }
    return true;
}

/* ============================================================
 * 6. PURE: catalog filtering / stats (also used for demo data)
 * ============================================================ */

function lms_filter_courses(array $courses, string $query, string $level, string $category, string $lang): array
{
    $query = trim(mb_strtolower($query, 'UTF-8'));
    return array_values(array_filter($courses, static function ($c) use ($query, $level, $category, $lang) {
        if ($level !== '' && ($c['level'] ?? '') !== $level) {
            return false;
        }
        if ($category !== '' && ($c['category'] ?? '') !== $category) {
            return false;
        }
        if ($query !== '') {
            $hay = mb_strtolower(
                lms_field($c, 'title', $lang) . ' ' . lms_field($c, 'desc', $lang)
                . ' ' . ($c['title_en'] ?? '') . ' ' . ($c['category'] ?? ''),
                'UTF-8'
            );
            if (!str_contains($hay, $query)) {
                return false;
            }
        }
        return true;
    }));
}

/** Average of numbers, rounded; 0.0 for an empty list. */
function lms_average(array $numbers): float
{
    $numbers = array_values(array_filter($numbers, static fn($n) => $n !== null));
    return $numbers === [] ? 0.0 : round(array_sum($numbers) / count($numbers), 2);
}

/** Sample catalog shown (read-only) before schema.sql is imported. */
function lms_demo_courses(): array
{
    return [
        ['id' => 0, 'slug' => 'mechatronics-foundations', 'category' => 'mechatronics', 'level' => 'beginner',
         'title_ku' => 'بنەماکانی مێکاترۆنیکس', 'title_ar' => 'أساسيات الميكاترونكس', 'title_en' => 'Mechatronics Foundations',
         'desc_ku' => 'سێنسەر، ئەکتوەیتەر و مایکرۆکۆنتڕۆڵەر لە سفرەوە.', 'desc_ar' => 'الحساسات والمشغلات والمتحكمات من الصفر.',
         'desc_en' => 'Sensors, actuators and microcontrollers from zero.', 'price' => '', 'duration_hours' => 6,
         'lesson_count' => 4, 'student_count' => 0, 'instructor_name' => 'Suhaib Kh Shakir'],
        ['id' => 0, 'slug' => 'computer-vision', 'category' => 'vision', 'level' => 'intermediate',
         'title_ku' => 'بینینی کۆمپیوتەر: ئامێرەکان دەبینن', 'title_ar' => 'رؤية الحاسوب: آلات ترى', 'title_en' => 'Computer Vision: Machines That See',
         'desc_ku' => 'OpenCV و دۆزینەوەی شتەکان بە AI.', 'desc_ar' => 'OpenCV واكتشاف الأشياء بالذكاء الاصطناعي.',
         'desc_en' => 'OpenCV and AI object detection.', 'price' => '', 'duration_hours' => 8,
         'lesson_count' => 3, 'student_count' => 0, 'instructor_name' => 'Suhaib Kh Shakir'],
        ['id' => 0, 'slug' => 'robotics-arm', 'category' => 'robotics', 'level' => 'beginner',
         'title_ku' => 'ڕۆبۆتیک: لە ئاردوینۆوە تا قۆڵی ڕۆبۆت', 'title_ar' => 'الروبوتات: من أردوينو إلى ذراع روبوت', 'title_en' => 'Robotics: Arduino to Robot Arm',
         'desc_ku' => 'سێرڤۆ و کینیماتیک بە پراکتیکی.', 'desc_ar' => 'السيرفو والحركية عملياً.',
         'desc_en' => 'Servos and kinematics, hands-on.', 'price' => '', 'duration_hours' => 5,
         'lesson_count' => 2, 'student_count' => 0, 'instructor_name' => 'Mechavision Team'],
    ];
}

/* ============================================================
 * 7. DB layer — prepared statements, graceful when missing
 * ============================================================ */

function lms_tables(): array
{
    return ['mv_lms_instructors', 'mv_lms_courses', 'mv_lms_modules', 'mv_lms_lessons',
        'mv_lms_enrollments', 'mv_lms_progress', 'mv_lms_quizzes', 'mv_lms_questions',
        'mv_lms_attempts', 'mv_lms_assignments', 'mv_lms_submissions', 'mv_lms_certificates',
        'mv_lms_discussions', 'mv_lms_discussion_replies'];
}

function lms_ready(): bool
{
    if (!function_exists('db') || !function_exists('table_exists')) {
        return false;
    }
    try {
        return table_exists('mv_lms_courses') && table_exists('mv_lms_enrollments');
    } catch (Throwable $ex) {
        return false;
    }
}

/** Run a prepared query; returns [] / null instead of throwing. */
function lms_q(string $sql, array $params = []): array
{
    if (!lms_ready()) {
        return [];
    }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $ex) {
        return [];
    }
}

function lms_q1(string $sql, array $params = []): ?array
{
    $rows = lms_q($sql, $params);
    return $rows[0] ?? null;
}

function lms_exec(string $sql, array $params = []): bool
{
    if (!lms_ready()) {
        return false;
    }
    try {
        return db()->prepare($sql)->execute($params);
    } catch (Throwable $ex) {
        return false;
    }
}

function lms_courses(bool $publishedOnly = true): array
{
    $where = $publishedOnly ? "WHERE c.status = 'published'" : '';
    return lms_q(
        "SELECT c.*, i.name AS instructor_name,
                (SELECT COUNT(*) FROM mv_lms_lessons l WHERE l.course_id = c.id) AS lesson_count,
                (SELECT COUNT(*) FROM mv_lms_enrollments en WHERE en.course_id = c.id) AS student_count,
                (SELECT COALESCE(SUM(l2.duration_min),0) FROM mv_lms_lessons l2 WHERE l2.course_id = c.id) AS total_minutes
           FROM mv_lms_courses c
           LEFT JOIN mv_lms_instructors i ON i.id = c.instructor_id
           $where
          ORDER BY c.sort_order, c.id"
    );
}

function lms_course(int $id): ?array
{
    return lms_q1(
        'SELECT c.*, i.name AS instructor_name, i.specialty_ku, i.specialty_ar, i.specialty_en,
                i.bio_ku, i.bio_ar, i.bio_en
           FROM mv_lms_courses c LEFT JOIN mv_lms_instructors i ON i.id = c.instructor_id
          WHERE c.id = ?',
        [$id]
    );
}

function lms_modules(int $courseId): array
{
    return lms_q('SELECT * FROM mv_lms_modules WHERE course_id = ? ORDER BY sort_order, id', [$courseId]);
}

function lms_lessons(int $courseId): array
{
    return lms_q(
        'SELECT * FROM mv_lms_lessons WHERE course_id = ? ORDER BY sort_order, id',
        [$courseId]
    );
}

function lms_lesson(int $id): ?array
{
    return lms_q1('SELECT * FROM mv_lms_lessons WHERE id = ?', [$id]);
}

function lms_instructors(bool $activeOnly = true): array
{
    $where = $activeOnly ? 'WHERE is_active = 1' : '';
    return lms_q(
        "SELECT i.*, (SELECT COUNT(*) FROM mv_lms_courses c WHERE c.instructor_id = i.id AND c.status='published') AS course_count
           FROM mv_lms_instructors i $where ORDER BY i.sort_order, i.id"
    );
}

function lms_enrollment(int $courseId, string $email): ?array
{
    return lms_q1(
        'SELECT * FROM mv_lms_enrollments WHERE course_id = ? AND student_email = ?',
        [$courseId, lms_normalize_email($email)]
    );
}

function lms_enrollments_for_email(string $email): array
{
    return lms_q(
        'SELECT en.*, c.title_ku, c.title_ar, c.title_en, c.level, c.category
           FROM mv_lms_enrollments en JOIN mv_lms_courses c ON c.id = en.course_id
          WHERE en.student_email = ? ORDER BY en.enrolled_at DESC',
        [lms_normalize_email($email)]
    );
}

/** Enroll (idempotent). Returns ['enrollment'=>row,'created'=>bool] or null. */
function lms_enroll(int $courseId, string $name, string $email, string $phone = ''): ?array
{
    $email = lms_normalize_email($email);
    $existing = lms_enrollment($courseId, $email);
    if ($existing !== null) {
        return ['enrollment' => $existing, 'created' => false];
    }
    $ok = lms_exec(
        'INSERT INTO mv_lms_enrollments (course_id, student_name, student_email, phone) VALUES (?,?,?,?)',
        [$courseId, lms_clean_name($name), $email, substr(trim($phone), 0, 40)]
    );
    if (!$ok) {
        return null;
    }
    $row = lms_enrollment($courseId, $email);
    return $row === null ? null : ['enrollment' => $row, 'created' => true];
}

function lms_done_lesson_ids(int $enrollmentId): array
{
    $rows = lms_q('SELECT lesson_id FROM mv_lms_progress WHERE enrollment_id = ?', [$enrollmentId]);
    return array_map(static fn($r) => (int)$r['lesson_id'], $rows);
}

function lms_mark_lesson_done(int $enrollmentId, int $lessonId): bool
{
    return lms_exec(
        'INSERT IGNORE INTO mv_lms_progress (enrollment_id, lesson_id) VALUES (?,?)',
        [$enrollmentId, $lessonId]
    );
}

/** Full progress picture for one enrollment in its course. */
function lms_enrollment_progress(array $enrollment): array
{
    $lessons = lms_lessons((int)$enrollment['course_id']);
    $ids = array_map(static fn($l) => (int)$l['id'], $lessons);
    return lms_progress_from_ids($ids, lms_done_lesson_ids((int)$enrollment['id']));
}

function lms_quizzes(int $courseId, bool $activeOnly = true): array
{
    $where = $activeOnly ? 'AND is_active = 1' : '';
    return lms_q(
        "SELECT q.*, (SELECT COUNT(*) FROM mv_lms_questions qq WHERE qq.quiz_id = q.id) AS question_count
           FROM mv_lms_quizzes q WHERE q.course_id = ? $where ORDER BY q.sort_order, q.id",
        [$courseId]
    );
}

function lms_quiz(int $id): ?array
{
    return lms_q1('SELECT * FROM mv_lms_quizzes WHERE id = ?', [$id]);
}

/** Questions with JSON decoded into 'options' / 'correct' keys. */
function lms_questions(int $quizId): array
{
    $rows = lms_q('SELECT * FROM mv_lms_questions WHERE quiz_id = ? ORDER BY sort_order, id', [$quizId]);
    foreach ($rows as &$r) {
        $r['options'] = lms_decode_json_list($r['options_json'] ?? '[]');
        $r['correct'] = lms_decode_json_list($r['correct_json'] ?? '[]');
    }
    unset($r);
    return $rows;
}

function lms_attempts(int $quizId, int $enrollmentId): array
{
    return lms_q(
        'SELECT * FROM mv_lms_attempts WHERE quiz_id = ? AND enrollment_id = ? ORDER BY id',
        [$quizId, $enrollmentId]
    );
}

/** Score + store an attempt. Returns the lms_score_quiz result + attempt id. */
function lms_submit_attempt(array $quiz, int $enrollmentId, array $answers): ?array
{
    $questions = lms_questions((int)$quiz['id']);
    if ($questions === []) {
        return null;
    }
    $result = lms_score_quiz($questions, $answers, (int)$quiz['pass_percent']);
    $ok = lms_exec(
        'INSERT INTO mv_lms_attempts
            (quiz_id, enrollment_id, score_percent, earned_points, total_points, passed, answers_json, submitted_at)
         VALUES (?,?,?,?,?,?,?,NOW())',
        [(int)$quiz['id'], $enrollmentId, $result['percent'], $result['earned'], $result['total'],
         $result['passed'] ? 1 : 0, json_encode($answers, JSON_UNESCAPED_UNICODE)]
    );
    if (!$ok) {
        return null;
    }
    $result['attempt_id'] = (int)db()->lastInsertId();
    return $result;
}

function lms_assignments(int $courseId, bool $activeOnly = true): array
{
    $where = $activeOnly ? 'AND is_active = 1' : '';
    return lms_q(
        "SELECT * FROM mv_lms_assignments WHERE course_id = ? $where ORDER BY sort_order, id",
        [$courseId]
    );
}

function lms_assignment(int $id): ?array
{
    return lms_q1('SELECT * FROM mv_lms_assignments WHERE id = ?', [$id]);
}

function lms_submission(int $assignmentId, int $enrollmentId): ?array
{
    return lms_q1(
        'SELECT * FROM mv_lms_submissions WHERE assignment_id = ? AND enrollment_id = ?',
        [$assignmentId, $enrollmentId]
    );
}

/** Insert or replace a student's submission (resubmission clears grade). */
function lms_submit_assignment(int $assignmentId, int $enrollmentId, string $answer): bool
{
    return lms_exec(
        'INSERT INTO mv_lms_submissions (assignment_id, enrollment_id, answer_text)
         VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE answer_text = VALUES(answer_text),
                                 score = NULL, feedback = NULL, graded_at = NULL,
                                 submitted_at = NOW()',
        [$assignmentId, $enrollmentId, $answer]
    );
}

function lms_discussions(int $courseId, bool $includeHidden = false): array
{
    $where = $includeHidden ? '' : 'AND d.is_hidden = 0';
    return lms_q(
        "SELECT d.*, (SELECT COUNT(*) FROM mv_lms_discussion_replies r
                       WHERE r.discussion_id = d.id AND r.is_hidden = 0) AS reply_count
           FROM mv_lms_discussions d
          WHERE d.course_id = ? $where
          ORDER BY d.is_pinned DESC, d.created_at DESC",
        [$courseId]
    );
}

function lms_discussion(int $id): ?array
{
    return lms_q1('SELECT * FROM mv_lms_discussions WHERE id = ?', [$id]);
}

function lms_replies(int $discussionId, bool $includeHidden = false): array
{
    $where = $includeHidden ? '' : 'AND is_hidden = 0';
    return lms_q(
        "SELECT * FROM mv_lms_discussion_replies WHERE discussion_id = ? $where ORDER BY created_at, id",
        [$discussionId]
    );
}

function lms_certificate_for_enrollment(int $enrollmentId): ?array
{
    return lms_q1('SELECT * FROM mv_lms_certificates WHERE enrollment_id = ?', [$enrollmentId]);
}

/** Look a certificate up by its public verify code (valid ones only). */
function lms_certificate_by_code(string $code): ?array
{
    $code = lms_cert_code_normalize($code);
    if (!lms_cert_code_wellformed($code)) {
        return null;
    }
    return lms_q1(
        "SELECT cert.*, c.title_ku, c.title_ar, c.title_en
           FROM mv_lms_certificates cert JOIN mv_lms_courses c ON c.id = cert.course_id
          WHERE cert.verify_code = ? AND cert.status = 'valid'",
        [$code]
    );
}

/**
 * Issue a certificate if eligible and not already issued.
 * Returns the certificate row, or null when not eligible.
 * Retries on the (astronomically unlikely) code collision.
 */
function lms_issue_certificate(array $enrollment): ?array
{
    $existing = lms_certificate_for_enrollment((int)$enrollment['id']);
    if ($existing !== null) {
        return $existing;
    }
    $progress = lms_enrollment_progress($enrollment);
    $passedFlags = [];
    $quizPercents = [];
    foreach (lms_quizzes((int)$enrollment['course_id']) as $quiz) {
        $attempts = lms_attempts((int)$quiz['id'], (int)$enrollment['id']);
        $passedFlags[] = lms_has_passed($attempts);
        $quizPercents[] = lms_best_percent($attempts);
    }
    if (!lms_certificate_eligible($progress, $passedFlags)) {
        return null;
    }
    $assignmentPercents = [];
    foreach (lms_assignments((int)$enrollment['course_id']) as $a) {
        $sub = lms_submission((int)$a['id'], (int)$enrollment['id']);
        $assignmentPercents[] = $sub === null ? null
            : lms_score_percent($sub['score'] === null ? null : (float)$sub['score'], (int)$a['max_score']);
    }
    $final = lms_course_grade($quizPercents, $assignmentPercents) ?? 100.0;
    for ($try = 0; $try < 5; $try++) {
        $ok = lms_exec(
            'INSERT INTO mv_lms_certificates
                (enrollment_id, course_id, student_name, student_email, verify_code, final_percent)
             VALUES (?,?,?,?,?,?)',
            [(int)$enrollment['id'], (int)$enrollment['course_id'],
             (string)$enrollment['student_name'], (string)$enrollment['student_email'],
             lms_cert_code_generate(), $final]
        );
        if ($ok) {
            lms_exec(
                "UPDATE mv_lms_enrollments SET status = 'completed', completed_at = NOW() WHERE id = ?",
                [(int)$enrollment['id']]
            );
            return lms_certificate_for_enrollment((int)$enrollment['id']);
        }
    }
    return null;
}

/** Grade summary for one enrollment: quiz bests, assignment %, overall. */
function lms_grade_summary(array $enrollment): array
{
    $quizRows = [];
    foreach (lms_quizzes((int)$enrollment['course_id']) as $quiz) {
        $attempts = lms_attempts((int)$quiz['id'], (int)$enrollment['id']);
        $quizRows[] = [
            'quiz' => $quiz,
            'attempts' => count($attempts),
            'best' => lms_best_percent($attempts),
            'passed' => lms_has_passed($attempts),
        ];
    }
    $assignmentRows = [];
    foreach (lms_assignments((int)$enrollment['course_id']) as $a) {
        $sub = lms_submission((int)$a['id'], (int)$enrollment['id']);
        $assignmentRows[] = [
            'assignment' => $a,
            'submission' => $sub,
            'percent' => $sub === null ? null
                : lms_score_percent($sub['score'] === null ? null : (float)$sub['score'], (int)$a['max_score']),
        ];
    }
    $overall = lms_course_grade(
        array_map(static fn($r) => $r['best'], $quizRows),
        array_map(static fn($r) => $r['percent'], $assignmentRows)
    );
    return [
        'quizzes' => $quizRows,
        'assignments' => $assignmentRows,
        'overall' => $overall,
        'letter' => $overall === null ? null : lms_letter_grade($overall),
        'gpa' => $overall === null ? null : lms_gpa_points($overall),
    ];
}

/** Admin dashboard numbers; zeros when tables are missing. */
function lms_stats(): array
{
    $one = static function (string $sql): float {
        $row = lms_q1($sql);
        return $row === null ? 0.0 : (float)array_values($row)[0];
    };
    $enrollments = (int)$one('SELECT COUNT(*) FROM mv_lms_enrollments');
    $completed = (int)$one("SELECT COUNT(*) FROM mv_lms_enrollments WHERE status = 'completed'");
    return [
        'courses' => (int)$one('SELECT COUNT(*) FROM mv_lms_courses'),
        'published' => (int)$one("SELECT COUNT(*) FROM mv_lms_courses WHERE status = 'published'"),
        'lessons' => (int)$one('SELECT COUNT(*) FROM mv_lms_lessons'),
        'enrollments' => $enrollments,
        'students' => (int)$one('SELECT COUNT(DISTINCT student_email) FROM mv_lms_enrollments'),
        'certificates' => (int)$one("SELECT COUNT(*) FROM mv_lms_certificates WHERE status = 'valid'"),
        'attempts' => (int)$one('SELECT COUNT(*) FROM mv_lms_attempts'),
        'avg_score' => $one('SELECT COALESCE(AVG(score_percent),0) FROM mv_lms_attempts'),
        'pass_rate' => $one('SELECT COALESCE(AVG(passed)*100,0) FROM mv_lms_attempts'),
        'pending_submissions' => (int)$one('SELECT COUNT(*) FROM mv_lms_submissions WHERE score IS NULL'),
        'discussions' => (int)$one('SELECT COUNT(*) FROM mv_lms_discussions WHERE is_hidden = 0'),
        'completion_rate' => $enrollments > 0 ? round($completed / $enrollments * 100, 1) : 0.0,
    ];
}
