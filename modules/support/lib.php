<?php
/**
 * Mechavision Support — shared library.
 *
 * Two layers:
 */
if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
/* =====================================================================
 * Constants
 * ===================================================================== */
const SUP_PRIORITIES = ['low', 'medium', 'high', 'critical'];
const SUP_LEVELS     = ['low', 'medium', 'high'];          // impact / urgency
const SUP_STATUSES   = ['new', 'open', 'pending', 'waiting_customer', 'resolved', 'closed'];
const SUP_OPEN_STATUSES = ['new', 'open', 'pending', 'waiting_customer'];
const SUP_CHANNELS   = ['web', 'chat', 'admin', 'email'];
const SUP_LANGS      = ['ku', 'ar', 'en'];
/** Business window for business-hours SLA clocks (Iraq: Sun–Thu). */
const SUP_BIZ_START_HOUR = 9;    // 09:00
const SUP_BIZ_END_HOUR   = 17;   // 17:00
const SUP_BIZ_WEEKEND    = [5, 6]; // date('w'): 5 = Friday, 6 = Saturday
/** Default SLA minutes per priority, used when no policy row exists. */
const SUP_SLA_DEFAULTS = [
    'critical' => ['first' => 15,  'resolution' => 240,  'business' => 0],
    'high'     => ['first' => 60,  'resolution' => 480,  'business' => 1],
    'medium'   => ['first' => 240, 'resolution' => 1440, 'business' => 1],
    'low'      => ['first' => 480, 'resolution' => 4320, 'business' => 1],
];
/* =====================================================================
 * Small pure helpers
 * ===================================================================== */
function sup_lang(string $lang): string
{
    return in_array($lang, SUP_LANGS, true) ? $lang : 'ku';
}
/** Pick a *_ku / *_ar / *_en column with English then Kurdish fallback. */
function sup_field(array $row, string $base, string $lang): string
{
    $lang = sup_lang($lang);
    foreach ([$lang, 'en', 'ku', 'ar'] as $l) {
        $v = trim((string)($row[$base . '_' . $l] ?? ''));
        if ($v !== '') { return $v; }
    }
    return '';
}
function sup_clean(string $v, int $max = 255): string
{
    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
    return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}
function sup_clean_body(string $v, int $max = 8000): string
{
    $v = trim(str_replace("\r\n", "\n", $v));
    $v = preg_replace("/\n{4,}/", "\n\n\n", $v) ?? $v;
    return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}
function sup_valid_email(string $email): bool
{
    $email = trim($email);
    return $email !== ''
        && strlen($email) <= 190
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}
function sup_valid_phone(string $phone): bool
{
    $phone = trim($phone);
    if ($phone === '') {
        return true; // optional field
    }
    $digits = preg_replace('/\D/', '', $phone) ?? '';
    return strlen($digits) >= 7 && strlen($digits) <= 15
        && preg_match('/^[+0-9][0-9\s\-()]*$/', $phone) === 1;
}
/** a***@example.com — safe to show in lists/logs. */
function sup_mask_email(string $email): string
{
    $at = strpos($email, '@');
    if ($at === false || $at === 0) { return '***'; }
    return $email[0] . '***' . substr($email, $at);
}
function sup_slug(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-') ?: 'dept-' . substr(bin2hex(random_bytes(3)), 0, 6);
}
/** "2d 3h", "45m", "30s" — compact duration for SLA labels. */
function sup_format_duration(int $seconds): string
{
    $seconds = abs($seconds);
    if ($seconds < 60) { return $seconds . 's'; }
    $minutes = intdiv($seconds, 60);
    if ($minutes < 60) { return $minutes . 'm'; }
    $hours = intdiv($minutes, 60);
    $remM = $minutes % 60;
    if ($hours < 24) { return $remM > 0 ? $hours . 'h ' . $remM . 'm' : $hours . 'h'; }
    $days = intdiv($hours, 24);
    $remH = $hours % 24;
    return $remH > 0 ? $days . 'd ' . $remH . 'h' : $days . 'd';
}
/** Human "x ago" in the module language (no external i18n dependency). */
function sup_ago(?string $datetime, string $lang = 'en', ?int $now = null): string
{
    if (!$datetime) { return '—'; }
    $ts = strtotime($datetime);
    if ($ts === false) { return '—'; }
    $diff = ($now ?? time()) - $ts;
    $words = [
        'en' => ['now', 'm ago', 'h ago', 'd ago', 'in '],
        'ku' => ['ئێستا', 'خولەک پێش', 'کاتژمێر پێش', 'ڕۆژ پێش', 'دوای '],
        'ar' => ['الآن', 'د قبل', 'س قبل', 'ي قبل', 'بعد '],
    ][$lang] ?? ['now', 'm ago', 'h ago', 'd ago', 'in '];
    if (abs($diff) < 60) { return $words[0]; }
    $future = $diff < 0;
    $diff = abs($diff);
    if ($diff < 3600) { $txt = intdiv($diff, 60) . $words[1]; } elseif ($diff < 86400) {
        $txt = intdiv($diff, 3600) . $words[2];
    } else {
        $txt = intdiv($diff, 86400) . $words[3];
    }
    return $future ? $words[4] . sup_format_duration($diff) : $txt;
}
/** Pagination maths: returns [page, offset, pages] with page clamped. */
function sup_paginate(int $total, int $perPage, int $page): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return [$page, ($page - 1) * $perPage, $pages];
}
/**
 * Sliding-window rate limit over a list of timestamps.
 * Returns true when the action is allowed (fewer than $max hits inside
 * the last $windowSeconds). Pure: the caller stores the timestamps
 * (session array in index.php).
 */
function sup_rate_allowed(array $timestamps, int $max, int $windowSeconds, ?int $now = null): bool
{
    $now = $now ?? time();
    $recent = 0;
    foreach ($timestamps as $ts) {
        if ((int)$ts > $now - $windowSeconds && (int)$ts <= $now) { $recent++; }
    }
    return $recent < $max;
}
/* =====================================================================
 * Priority matrix: impact × urgency → priority
 * ===================================================================== */
/**
 * Classic ITIL-style matrix. Impact = how many people / how badly the
 * business is hurt; urgency = how fast it must be fixed.
 *
 */
function sup_priority_matrix(string $impact, string $urgency): string
{
    $impact = in_array($impact, SUP_LEVELS, true) ? $impact : 'medium';
    $urgency = in_array($urgency, SUP_LEVELS, true) ? $urgency : 'medium';
    $matrix = [
        'low'    => ['low' => 'low',    'medium' => 'low',    'high' => 'medium'],
        'medium' => ['low' => 'low',    'medium' => 'medium', 'high' => 'high'],
        'high'   => ['low' => 'medium', 'medium' => 'high',   'high' => 'critical'],
    ];
    return $matrix[$impact][$urgency];
}
function sup_priority_weight(string $priority): int
{
    return ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4][$priority] ?? 2;
}
function sup_is_open_status(string $status): bool
{
    return in_array($status, SUP_OPEN_STATUSES, true);
}
/**
 * Allowed status transitions. Resolved/closed tickets can be reopened
 * by a requester reply (handled in the page layer) or by an agent.
 */
function sup_allowed_transitions(string $from): array
{
    return [
        'new'              => ['open', 'pending', 'waiting_customer', 'resolved', 'closed'],
        'open'             => ['pending', 'waiting_customer', 'resolved', 'closed'],
        'pending'          => ['open', 'waiting_customer', 'resolved', 'closed'],
        'waiting_customer' => ['open', 'pending', 'resolved', 'closed'],
        'resolved'         => ['open', 'closed'],
        'closed'           => ['open'],
    ][$from] ?? [];
}
function sup_can_transition(string $from, string $to): bool
{
    if ($from === $to) {
        return true; // no-op save is fine
    }
    return in_array($to, sup_allowed_transitions($from), true);
}
/* =====================================================================
 * Ticket codes: MV-YYYY-XXXXXX-C  (C = check digit)
 * The alphabet excludes 0/O and 1/I/L look-alikes so codes survive being
 * read aloud or copied from a screenshot.
 * ===================================================================== */
const SUP_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
function sup_code_check_digit(string $body): int
{
    // body = year + 6 chars, e.g. "2026ABC234". Weighted sum mod 10.
    $sum = 0;
    $len = strlen($body);
    for ($i = 0; $i < $len; $i++) {
        $sum += ord($body[$i]) * ($i + 1);
    }
    return $sum % 10;
}
function sup_ticket_code(?int $year = null, ?callable $rand = null): string
{
    $year = $year ?? (int)date('Y');
    $rand = $rand ?? static fn(int $max): int => random_int(0, $max);
    $suffix = '';
    $alphaLen = strlen(SUP_CODE_ALPHABET);
    for ($i = 0; $i < 6; $i++) {
        $suffix .= SUP_CODE_ALPHABET[$rand($alphaLen - 1)];
    }
    $body = $year . $suffix;
    return 'MV-' . $year . '-' . $suffix . '-' . sup_code_check_digit($body);
}
/** Normalise user-typed codes: uppercase, strip spaces, add MV- if missing. */
function sup_normalise_code(string $code): string
{
    $code = strtoupper(trim(preg_replace('/\s+/', '', $code) ?? $code));
    if ($code !== '' && !str_starts_with($code, 'MV-')) { $code = 'MV-' . $code; }
    return $code;
}
function sup_ticket_code_valid(string $code): bool
{
    $code = sup_normalise_code($code);
    if (!preg_match('/^MV-(\d{4})-([A-Z0-9]{6})-(\d)$/', $code, $m)) { return false; }
    return sup_code_check_digit($m[1] . $m[2]) === (int)$m[3];
}
/* =====================================================================
 * SLA maths
 * ===================================================================== */
function sup_is_business_day(int $ts): bool
{
    return !in_array((int)date('w', $ts), SUP_BIZ_WEEKEND, true);
}
/**
 * Add $minutes of *business* time to a timestamp. The clock only runs
 * Sun–Thu between SUP_BIZ_START_HOUR and SUP_BIZ_END_HOUR. A start time
 * outside the window is first rolled forward to the next opening.
 */
function sup_add_business_minutes(int $start, int $minutes): int
{
    if ($minutes <= 0) { return $start; }
    $remaining = $minutes * 60;
    $t = $start;
    $guard = 0;
    while ($remaining > 0 && $guard++ < 10000) {
        $dayStart = strtotime(date('Y-m-d', $t) . ' ' . SUP_BIZ_START_HOUR . ':00:00', $t);
        $dayEnd = strtotime(date('Y-m-d', $t) . ' ' . SUP_BIZ_END_HOUR . ':00:00', $t);
        if (!sup_is_business_day($t) || $t >= $dayEnd) {
            // Roll to next day 09:00.
            $t = strtotime(date('Y-m-d', $t + 86400) . ' ' . SUP_BIZ_START_HOUR . ':00:00', $t);
            continue;
        }
        if ($t < $dayStart) { $t = $dayStart; }
        $available = $dayEnd - $t;
        if ($remaining <= $available) { return $t + $remaining; }
        $remaining -= $available;
        $t = $dayEnd;
    }
    return $t;
}
/**
 * Due timestamp for one SLA target.
 * $policy: ['first'=>minutes, 'resolution'=>minutes, 'business'=>0|1]
 * $which:  'first' | 'resolution'
 */
function sup_sla_due(int $createdTs, array $policy, string $which): int
{
    $minutes = max(1, (int)($policy[$which] ?? 240));
    if (!empty($policy['business'])) { return sup_add_business_minutes($createdTs, $minutes); }
    return $createdTs + $minutes * 60;
}
/** Both due dates for a new ticket, as 'Y-m-d H:i:s' strings for MySQL. */
function sup_sla_dues(int $createdTs, array $policy): array
{
    return [
        'first_response_due' => date('Y-m-d H:i:s', sup_sla_due($createdTs, $policy, 'first')),
        'resolution_due'     => date('Y-m-d H:i:s', sup_sla_due($createdTs, $policy, 'resolution')),
    ];
}
/**
 * Evaluate one SLA target.
 *
 * @param ?string $due       'Y-m-d H:i:s' deadline (null = no SLA)
 */
function sup_sla_state(?string $due, ?string $metAt, ?string $createdAt = null, ?int $now = null): array
{
    if (!$due || strtotime($due) === false) { return ['state' => 'none', 'seconds_left' => 0, 'percent' => 0.0, 'label_key' => 'sla_ok']; }
    $dueTs = strtotime($due);
    $now = $now ?? time();
    $createdTs = $createdAt && strtotime($createdAt) !== false ? strtotime($createdAt) : null;
    $window = $createdTs !== null ? max(1, $dueTs - $createdTs) : null;
    if ($metAt && strtotime($metAt) !== false) {
        $metTs = strtotime($metAt);
        $late = $metTs > $dueTs;
        return [
            'state' => $late ? 'met_late' : 'met',
            'seconds_left' => $dueTs - $metTs,
            'percent' => $window ? min(999.0, max(0.0, ($metTs - $createdTs) / $window * 100)) : 100.0,
            'label_key' => $late ? 'sla_met_late' : 'sla_met',
        ];
    }
    $left = $dueTs - $now;
    $percent = $window ? max(0.0, ($now - $createdTs) / $window * 100) : ($left < 0 ? 100.0 : 0.0);
    if ($left < 0) { $state = 'breached'; } elseif ($percent >= 75.0) {
        $state = 'warning';
    } else {
        $state = 'ok';
    }
    return [
        'state' => $state,
        'seconds_left' => $left,
        'percent' => min(999.0, $percent),
        'label_key' => 'sla_' . $state,
    ];
}
/**
 * Combined SLA picture for a ticket row: first-response + resolution,
 * plus the worst state (breached > warning > ok) for queue badges.
 */
function sup_ticket_sla(array $ticket, ?int $now = null): array
{
    $first = sup_sla_state(
        $ticket['first_response_due'] ?? null,
        $ticket['first_responded_at'] ?? null,
        $ticket['created_at'] ?? null,
        $now
    );
    $resolvedAt = $ticket['resolved_at'] ?? ($ticket['closed_at'] ?? null);
    $resolution = sup_sla_state(
        $ticket['resolution_due'] ?? null,
        $resolvedAt,
        $ticket['created_at'] ?? null,
        $now
    );
    $rank = ['breached' => 4, 'warning' => 3, 'met_late' => 2, 'ok' => 1, 'met' => 0, 'none' => 0];
    $worst = ($rank[$first['state']] ?? 0) >= ($rank[$resolution['state']] ?? 0)
        ? $first['state'] : $resolution['state'];
    // A resolved ticket is never "currently breached" for queue purposes.
    if (!sup_is_open_status((string)($ticket['status'] ?? 'open'))
        && in_array($worst, ['breached', 'warning'], true)) {
        $worst = $resolution['state'] === 'met_late' || $first['state'] === 'met_late'
            ? 'met_late' : 'met';
    }
    return ['first' => $first, 'resolution' => $resolution, 'worst' => $worst];
}
/**
 * Queue ordering score: higher = handle sooner. Breached tickets float
 * to the top, then warning, then priority weight, then oldest first.
 * Pure so admin.php and tests share the exact same ordering.
 */
function sup_queue_score(array $ticket, ?int $now = null): float
{
    $sla = sup_ticket_sla($ticket, $now);
    $score = sup_priority_weight((string)($ticket['priority'] ?? 'medium')) * 100.0;
    if ($sla['worst'] === 'breached') {
        $score += 10000.0;
        // More overdue = higher, capped so one ancient ticket cannot
        // permanently bury every new critical ticket.
        $overdue = max(
            -$sla['first']['seconds_left'],
            -$sla['resolution']['seconds_left'],
            0
        );
        $score += min(5000.0, $overdue / 60.0);
    } elseif ($sla['worst'] === 'warning') {
        $score += 5000.0 + min(1000.0, max($sla['first']['percent'], $sla['resolution']['percent']) * 4.0);
    }
    if (($ticket['status'] ?? '') === 'new') { $score += 250.0; }
    if (empty($ticket['agent_id'])) { $score += 100.0; }
    // Age tie-breaker: +1 per hour old, capped at a week.
    $created = strtotime((string)($ticket['created_at'] ?? '')) ?: ($now ?? time());
    $score += min(168.0, max(0.0, (($now ?? time()) - $created) / 3600.0));
    return $score;
}
/** Sort ticket rows into queue order (in place copy returned). */
function sup_sort_queue(array $tickets, ?int $now = null): array
{
    usort($tickets, static function (array $a, array $b) use ($now): int {
        $sa = sup_queue_score($a, $now);
        $sb = sup_queue_score($b, $now);
        if ($sa === $sb) { return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0); }
        return $sb <=> $sa;
    });
    return $tickets;
}
/* =====================================================================
 * Satisfaction (CSAT)
 * ===================================================================== */
/**
 * Summarise 1–5 scores.
 * @return array{count:int, avg:float, csat:float, distribution:array<int,int>}
 *   csat = % of scores >= 4. avg/csat are 0.0 when there are no scores.
 */
function sup_satisfaction(array $scores): array
{
    $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $sum = 0;
    $count = 0;
    $happy = 0;
    foreach ($scores as $s) {
        $s = (int)$s;
        if ($s < 1 || $s > 5) { continue; }
        $dist[$s]++;
        $sum += $s;
        $count++;
        if ($s >= 4) { $happy++; }
    }
    return [
        'count' => $count,
        'avg' => $count ? round($sum / $count, 2) : 0.0,
        'csat' => $count ? round($happy / $count * 100, 1) : 0.0,
        'distribution' => $dist,
    ];
}
function sup_stars(int $score): string
{
    $score = max(0, min(5, $score));
    return str_repeat('★', $score) . str_repeat('☆', 5 - $score);
}
/* =====================================================================
 * Agent assignment
 * ===================================================================== */
/**
 * Pick the best agent from rows shaped
 * ['id'=>, 'department_id'=>, 'is_online'=>, 'is_active'=>,
 *  'max_open'=>, 'open_count'=>].
 * Rules: active only, under max_open, department match preferred,
 * online preferred, then fewest open tickets. Returns agent id or null.
 */
function sup_pick_agent(array $agents, ?int $departmentId = null): ?int
{
    $best = null;
    $bestKey = null;
    foreach ($agents as $a) {
        if (empty($a['is_active'])) { continue; }
        $open = (int)($a['open_count'] ?? 0);
        $max = (int)($a['max_open'] ?? 10);
        if ($max > 0 && $open >= $max) { continue; }
        $deptMatch = ($departmentId !== null && (int)($a['department_id'] ?? 0) === $departmentId) ? 0 : 1;
        $online = !empty($a['is_online']) ? 0 : 1;
        // Lower tuple wins: dept match, online, load ratio, raw load, id.
        $key = [$deptMatch, $online, $max > 0 ? $open / $max : 0.0, $open, (int)$a['id']];
        if ($bestKey === null || $key < $bestKey) {
            $bestKey = $key;
            $best = (int)$a['id'];
        }
    }
    return $best;
}
/* =====================================================================
 * Canned replies + knowledge suggestions (pure parts)
 * ===================================================================== */
/** Replace {{name}} {{code}} {{agent}} {{department}} placeholders. */
function sup_render_canned(string $body, array $vars): string
{
    $map = [];
    foreach (['name', 'code', 'agent', 'department'] as $k) {
        $map['{{' . $k . '}}'] = (string)($vars[$k] ?? '');
    }
    return trim(strtr($body, $map));
}
/** Split text into lowercase search tokens (unicode letters/numbers). */
function sup_tokens(string $text): array
{
    $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $parts = preg_split('/[^\p{L}\p{N}]+/u', $text) ?: [];
    $stop = ['the', 'and', 'for', 'with', 'how', 'what', 'can', 'you', 'our', 'your',
             'لە', 'بۆ', 'کە', 'و', 'في', 'من', 'إلى', 'ما', 'هل'];
    $out = [];
    foreach ($parts as $p) {
        $len = function_exists('mb_strlen') ? mb_strlen($p) : strlen($p);
        if ($len >= 2 && !in_array($p, $stop, true)) { $out[$p] = true; }
    }
    return array_keys($out);
}
/**
 * Score KB rows against a query. Question matches weigh most, then
 * keywords, then answer text. Returns rows with '_score' added,
 * best first, zero-score rows dropped.
 */
function sup_kb_rank(array $articles, string $query, string $lang = 'en', int $limit = 5): array
{
    $tokens = sup_tokens($query);
    if ($tokens === []) { return []; }
    $scored = [];
    foreach ($articles as $row) {
        if (isset($row['is_active']) && empty($row['is_active'])) { continue; }
        $question = sup_tokens(sup_field($row, 'question', $lang) . ' ' . ($row['question_en'] ?? ''));
        $keywords = sup_tokens((string)($row['keywords'] ?? ''));
        $answer = sup_tokens(sup_field($row, 'answer', $lang));
        $score = 0;
        foreach ($tokens as $tok) {
            if (in_array($tok, $question, true)) { $score += 5; }
            if (in_array($tok, $keywords, true)) { $score += 3; }
            if (in_array($tok, $answer, true)) { $score += 1; }
            // Prefix match helps while the visitor is still typing.
            foreach ($question as $q) {
                if ($q !== $tok && str_starts_with($q, $tok) && strlen($tok) >= 3) {
                    $score += 2;
                    break;
                }
            }
        }
        if ($score > 0) {
            $row['_score'] = $score;
            $scored[] = $row;
        }
    }
    usort($scored, static fn(array $a, array $b): int =>
        ($b['_score'] <=> $a['_score']) ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0)));
    return array_slice($scored, 0, max(1, $limit));
}
/* =====================================================================
 * Live-chat queue maths (pure)
 * ===================================================================== */
/**
 * Position (1-based) of a waiting session among waiting sessions ordered
 * by creation, plus a rough wait estimate. $avgHandleMinutes is the
 * assumed agent handling time; $onlineAgents divides the wait.
 * Returns ['position'=>int, 'ahead'=>int, 'wait_minutes'=>int].
 * Position 0 means "not waiting" (active/ended/unknown).
 */
function sup_chat_queue_info(array $waitingSessions, int $sessionId, int $onlineAgents = 1, int $avgHandleMinutes = 6): array
{
    $waiting = array_values(array_filter(
        $waitingSessions,
        static fn(array $s): bool => ($s['status'] ?? 'waiting') === 'waiting'
    ));
    usort($waiting, static fn(array $a, array $b): int =>
        strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? ''))
            ?: ((int)$a['id'] <=> (int)$b['id']));
    foreach ($waiting as $i => $s) {
        if ((int)$s['id'] === $sessionId) {
            $ahead = $i;
            $agents = max(1, $onlineAgents);
            $wait = (int)ceil(($ahead + 1) / $agents) * max(1, $avgHandleMinutes);
            return ['position' => $i + 1, 'ahead' => $ahead, 'wait_minutes' => $wait];
        }
    }
    return ['position' => 0, 'ahead' => 0, 'wait_minutes' => 0];
}
/** A chat is stale when the visitor has been silent this long (seconds). */
const SUP_CHAT_STALE_SECONDS = 900;
function sup_chat_is_stale(array $session, ?int $now = null): bool
{
    if (($session['status'] ?? '') === 'ended') { return false; }
    $last = strtotime((string)($session['last_visitor_at'] ?? $session['created_at'] ?? ''));
    if ($last === false) { return false; }
    return (($now ?? time()) - $last) > SUP_CHAT_STALE_SECONDS;
}
/* =====================================================================
 * Statistics aggregation (pure, over ticket rows)
 * ===================================================================== */
/**
 * Aggregate stats from ticket rows (each may carry 'rating_score').
 * Averages are in minutes. Breached/at-risk count open tickets only.
 */
function sup_stats(array $tickets, ?int $now = null): array
{
    $now = $now ?? time();
    $byStatus = array_fill_keys(SUP_STATUSES, 0);
    $byPriority = array_fill_keys(SUP_PRIORITIES, 0);
    $byDept = [];
    $open = $breached = $atRisk = $unassigned = 0;
    $firstTimes = [];
    $resolutionTimes = [];
    $scores = [];
    $today = 0;
    $last7 = 0;
    $resolved7 = 0;
    foreach ($tickets as $t) {
        $status = (string)($t['status'] ?? 'new');
        $priority = (string)($t['priority'] ?? 'medium');
        if (isset($byStatus[$status])) { $byStatus[$status]++; }
        if (isset($byPriority[$priority])) { $byPriority[$priority]++; }
        $dept = (int)($t['department_id'] ?? 0);
        $byDept[$dept] = ($byDept[$dept] ?? 0) + 1;
        $created = strtotime((string)($t['created_at'] ?? '')) ?: null;
        if ($created !== null) {
            if (date('Y-m-d', $created) === date('Y-m-d', $now)) { $today++; }
            if ($created >= $now - 7 * 86400) { $last7++; }
        }
        if (!empty($t['first_responded_at']) && $created !== null) { $firstTimes[] = max(0, (strtotime($t['first_responded_at']) - $created) / 60); }
        if (!empty($t['resolved_at']) && $created !== null) {
            $resolutionTimes[] = max(0, (strtotime($t['resolved_at']) - $created) / 60);
            if (strtotime($t['resolved_at']) >= $now - 7 * 86400) { $resolved7++; }
        }
        if (isset($t['rating_score']) && $t['rating_score'] !== null) { $scores[] = (int)$t['rating_score']; }
        if (sup_is_open_status($status)) {
            $open++;
            if (empty($t['agent_id'])) { $unassigned++; }
            $worst = sup_ticket_sla($t, $now)['worst'];
            if ($worst === 'breached') { $breached++; } elseif ($worst === 'warning') {
                $atRisk++;
            }
        }
    }
    $avg = static fn(array $xs): float => $xs ? round(array_sum($xs) / count($xs), 1) : 0.0;
    return [
        'total' => count($tickets),
        'open' => $open,
        'breached' => $breached,
        'at_risk' => $atRisk,
        'unassigned' => $unassigned,
        'today' => $today,
        'last_7_days' => $last7,
        'resolved_7_days' => $resolved7,
        'by_status' => $byStatus,
        'by_priority' => $byPriority,
        'by_department' => $byDept,
        'avg_first_response_minutes' => $avg($firstTimes),
        'avg_resolution_minutes' => $avg($resolutionTimes),
        'satisfaction' => sup_satisfaction($scores),
    ];
}
/* =====================================================================
 * DB layer — prepared statements only, graceful when tables missing
 * ===================================================================== */
/**
 * PDO handle or null. Null when: no db() helper (CLI tests), DB access
 * disabled via $GLOBALS['sup_db_enabled'] = false, or the connection
 * helper is unavailable. Note core db() dies on connection failure;
 * that behaviour belongs to the platform and is not hidden here.
 */
function sup_db(): ?PDO
{
    if (($GLOBALS['sup_db_enabled'] ?? true) === false) { return null; }
    if (PHP_SAPI === 'cli' && empty($GLOBALS['sup_db_enabled'])) {
        return null; // tests run pure unless they opt in
    }
    if (!function_exists('db')) { return null; }
    try {
        return db();
    } catch (Throwable $ex) {
        return null;
    }
}
function sup_table(string $table): bool
{
    if (sup_db() === null) { return false; }
    if (function_exists('table_exists')) {
        try {
            return table_exists($table);
        } catch (Throwable $ex) {
            return false;
        }
    }
    return false;
}
/** True when the core tables exist; pages show an import notice otherwise. */
function sup_installed(): bool
{
    return sup_table('mv_sup_tickets')
        && sup_table('mv_sup_departments')
        && sup_table('mv_sup_messages');
}
/** Run a prepared SELECT, returning [] on any failure. */
function sup_query(string $sql, array $params = []): array
{
    $pdo = sup_db();
    if ($pdo === null) { return []; }
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $ex) {
        return [];
    }
}
function sup_query_one(string $sql, array $params = []): ?array
{
    $rows = sup_query($sql, $params);
    return $rows[0] ?? null;
}
/** Run a prepared write; returns affected rows or -1 on failure. */
function sup_execute(string $sql, array $params = []): int
{
    $pdo = sup_db();
    if ($pdo === null) { return -1; }
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    } catch (Throwable $ex) {
        return -1;
    }
}
/* ---------- Departments / policies / agents ---------- */
function sup_departments(bool $activeOnly = true): array
{
    if (!sup_table('mv_sup_departments')) { return []; }
    $sql = 'SELECT * FROM mv_sup_departments'
        . ($activeOnly ? ' WHERE is_active = 1' : '')
        . ' ORDER BY sort_order, id';
    return sup_query($sql);
}
function sup_department(int $id): ?array
{
    if (!sup_table('mv_sup_departments')) { return null; }
    return sup_query_one('SELECT * FROM mv_sup_departments WHERE id = ?', [$id]);
}
/** SLA policy for a priority as ['first'=>, 'resolution'=>, 'business'=>]. */
function sup_sla_policy(string $priority): array
{
    $priority = in_array($priority, SUP_PRIORITIES, true) ? $priority : 'medium';
    if (sup_table('mv_sup_sla_policies')) {
        $row = sup_query_one(
            'SELECT * FROM mv_sup_sla_policies WHERE priority = ? AND is_active = 1',
            [$priority]
        );
        if ($row) {
            return [
                'first' => max(1, (int)$row['first_response_minutes']),
                'resolution' => max(1, (int)$row['resolution_minutes']),
                'business' => (int)$row['business_hours_only'],
                'row' => $row,
            ];
        }
    }
    return SUP_SLA_DEFAULTS[$priority] + ['row' => null];
}
function sup_sla_policies(): array
{
    if (!sup_table('mv_sup_sla_policies')) { return []; }
    $rows = sup_query('SELECT * FROM mv_sup_sla_policies');
    $order = array_flip(SUP_PRIORITIES);
    usort($rows, static fn(array $a, array $b): int =>
        ($order[$a['priority']] ?? 9) <=> ($order[$b['priority']] ?? 9));
    return $rows;
}
/** Agents with their current open-ticket count attached. */
function sup_agents(bool $activeOnly = true): array
{
    if (!sup_table('mv_sup_agents')) { return []; }
    $sql = "SELECT a.*,
                   (SELECT COUNT(*) FROM mv_sup_tickets t
                     WHERE t.agent_id = a.id
                       AND t.status IN ('new','open','pending','waiting_customer')
                   ) AS open_count,
                   d.name_en AS dept_name_en, d.name_ku AS dept_name_ku, d.name_ar AS dept_name_ar
              FROM mv_sup_agents a
              LEFT JOIN mv_sup_departments d ON d.id = a.department_id"
        . ($activeOnly ? ' WHERE a.is_active = 1' : '')
        . ' ORDER BY a.is_online DESC, a.name, a.id';
    return sup_query($sql);
}
function sup_agent(int $id): ?array
{
    foreach (sup_agents(false) as $a) {
        if ((int)$a['id'] === $id) { return $a; }
    }
    return null;
}
/**
 * The agent row for the logged-in admin, creating one on first use so
 * assignment/chat work without a separate setup step. Name/email come
 * from the session when present; no password is ever stored here.
 */
function sup_current_agent(): ?array
{
    if (!sup_table('mv_sup_agents') || empty($_SESSION['admin_id'])) { return null; }
    $adminId = (int)$_SESSION['admin_id'];
    $row = sup_query_one('SELECT * FROM mv_sup_agents WHERE admin_id = ?', [$adminId]);
    if ($row) {
        sup_execute(
            'UPDATE mv_sup_agents SET last_seen_at = NOW() WHERE id = ?',
            [(int)$row['id']]
        );
        return $row;
    }
    $name = sup_clean((string)($_SESSION['admin_name'] ?? 'Admin'), 120);
    $email = sup_clean((string)($_SESSION['admin_email'] ?? ''), 190);
    if (sup_execute(
        'INSERT INTO mv_sup_agents (admin_id, name, email, is_online, last_seen_at)
         VALUES (?, ?, ?, 1, NOW())',
        [$adminId, $name !== '' ? $name : 'Admin', $email]
    ) < 0) {
        return null;
    }
    return sup_query_one('SELECT * FROM mv_sup_agents WHERE admin_id = ?', [$adminId]);
}
function sup_online_agent_count(): int
{
    if (!sup_table('mv_sup_agents')) { return 0; }
    $row = sup_query_one(
        'SELECT COUNT(*) AS c FROM mv_sup_agents WHERE is_active = 1 AND is_online = 1'
    );
    return (int)($row['c'] ?? 0);
}
/* ---------- Tickets ---------- */
/**
 * Create a ticket + first message. Priority comes from the impact ×
 * urgency matrix unless explicitly overridden. SLA due dates are stamped
 * now from the priority's policy. Returns the ticket row or null.
 */
function sup_create_ticket(array $in): ?array
{
    if (!sup_installed()) { return null; }
    $impact = in_array($in['impact'] ?? '', SUP_LEVELS, true) ? $in['impact'] : 'medium';
    $urgency = in_array($in['urgency'] ?? '', SUP_LEVELS, true) ? $in['urgency'] : 'medium';
    $priority = in_array($in['priority'] ?? '', SUP_PRIORITIES, true)
        ? $in['priority'] : sup_priority_matrix($impact, $urgency);
    $policy = sup_sla_policy($priority);
    $now = time();
    $dues = sup_sla_dues($now, $policy);
    $channel = in_array($in['channel'] ?? '', SUP_CHANNELS, true) ? $in['channel'] : 'web';
    // Retry on the (rare) code collision; UNIQUE(code) is the guard.
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = sup_ticket_code();
        $ok = sup_execute(
            'INSERT INTO mv_sup_tickets
                (code, department_id, agent_id, requester_name, requester_email,
                 requester_phone, subject, impact, urgency, priority, status,
                 channel, lang, first_response_due, resolution_due,
                 last_reply_at, last_reply_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW())',
            [
                $code,
                !empty($in['department_id']) ? (int)$in['department_id'] : null,
                !empty($in['agent_id']) ? (int)$in['agent_id'] : null,
                sup_clean((string)($in['name'] ?? ''), 120),
                sup_clean((string)($in['email'] ?? ''), 190),
                sup_clean((string)($in['phone'] ?? ''), 40),
                sup_clean((string)($in['subject'] ?? ''), 255),
                $impact,
                $urgency,
                $priority,
                'new',
                $channel,
                sup_lang((string)($in['lang'] ?? 'ku')),
                $dues['first_response_due'],
                $dues['resolution_due'],
                'requester',
            ]
        );
        if ($ok >= 0) {
            $ticket = sup_ticket_by_code($code);
            if ($ticket) {
                sup_add_message(
                    (int)$ticket['id'],
                    'requester',
                    (string)$ticket['requester_name'],
                    (string)($in['body'] ?? ''),
                    false
                );
                sup_log_event((int)$ticket['id'], (string)$ticket['requester_name'], 'created', $channel);
                return sup_ticket((int)$ticket['id']);
            }
        }
    }
    return null;
}
function sup_ticket(int $id): ?array
{
    if (!sup_table('mv_sup_tickets')) { return null; }
    return sup_query_one(
        'SELECT t.*, d.name_en AS dept_name_en, d.name_ku AS dept_name_ku,
                d.name_ar AS dept_name_ar, a.name AS agent_name,
                r.score AS rating_score, r.comment AS rating_comment
           FROM mv_sup_tickets t
           LEFT JOIN mv_sup_departments d ON d.id = t.department_id
           LEFT JOIN mv_sup_agents a ON a.id = t.agent_id
           LEFT JOIN mv_sup_ratings r ON r.ticket_id = t.id
          WHERE t.id = ?',
        [$id]
    );
}
function sup_ticket_by_code(string $code): ?array
{
    if (!sup_table('mv_sup_tickets')) { return null; }
    $row = sup_query_one(
        'SELECT id FROM mv_sup_tickets WHERE code = ?',
        [sup_normalise_code($code)]
    );
    return $row ? sup_ticket((int)$row['id']) : null;
}
/**
 * Public tracking lookup: code AND email must both match. The check
 * digit is verified first so typos fail fast without a DB hit, and the
 * email comparison is case-insensitive.
 */
function sup_ticket_for_requester(string $code, string $email): ?array
{
    if (!sup_ticket_code_valid($code) || !sup_valid_email($email)) { return null; }
    $ticket = sup_ticket_by_code($code);
    if (!$ticket) { return null; }
    return strcasecmp((string)$ticket['requester_email'], trim($email)) === 0
        ? $ticket : null;
}
function sup_ticket_messages(int $ticketId, bool $includeInternal): array
{
    if (!sup_table('mv_sup_messages')) { return []; }
    $sql = 'SELECT * FROM mv_sup_messages WHERE ticket_id = ?'
        . ($includeInternal ? '' : ' AND is_internal = 0')
        . ' ORDER BY created_at, id';
    return sup_query($sql, [$ticketId]);
}
/**
 * Add a message and maintain ticket timestamps:
 *  - first agent (non-internal) reply stamps first_responded_at,
 *  - requester reply on a resolved/closed ticket reopens it,
 *  - agent reply moves new → open.
 */
function sup_add_message(int $ticketId, string $authorType, string $authorName, string $body, bool $internal = false): bool
{
    if (!sup_table('mv_sup_messages')) { return false; }
    $body = sup_clean_body($body);
    if ($body === '') { return false; }
    $authorType = in_array($authorType, ['requester', 'agent', 'system'], true)
        ? $authorType : 'requester';
    if (sup_execute(
        'INSERT INTO mv_sup_messages (ticket_id, author_type, author_name, body, is_internal)
         VALUES (?, ?, ?, ?, ?)',
        [$ticketId, $authorType, sup_clean($authorName, 120), $body, $internal ? 1 : 0]
    ) < 0) {
        return false;
    }
    if (!$internal) {
        sup_execute(
            'UPDATE mv_sup_tickets SET last_reply_at = NOW(), last_reply_by = ? WHERE id = ?',
            [$authorType, $ticketId]
        );
    }
    if ($authorType === 'agent' && !$internal) {
        sup_execute(
            'UPDATE mv_sup_tickets
                SET first_responded_at = COALESCE(first_responded_at, NOW()),
                    status = IF(status = ?, ?, status)
              WHERE id = ?',
            ['new', 'open', $ticketId]
        );
    }
    if ($authorType === 'requester') {
        sup_execute(
            'UPDATE mv_sup_tickets
                SET status = ?, resolved_at = NULL, closed_at = NULL
              WHERE id = ? AND status IN (?, ?)',
            ['open', $ticketId, 'resolved', 'closed']
        );
    }
    return true;
}
/**
 * Filtered ticket list for the admin queue. $filters keys: status,
 * priority, department_id, agent_id ('unassigned' allowed), search,
 * breached (bool, applied in PHP via SLA maths), open_only (bool).
 * Rows come back in queue order (sup_sort_queue).
 */
function sup_tickets(array $filters = [], int $limit = 300): array
{
    if (!sup_table('mv_sup_tickets')) { return []; }
    $where = [];
    $params = [];
    if (!empty($filters['open_only'])) { $where[] = "t.status IN ('new','open','pending','waiting_customer')"; }
    if (!empty($filters['status']) && in_array($filters['status'], SUP_STATUSES, true)) {
        $where[] = 't.status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['priority']) && in_array($filters['priority'], SUP_PRIORITIES, true)) {
        $where[] = 't.priority = ?';
        $params[] = $filters['priority'];
    }
    if (!empty($filters['department_id'])) {
        $where[] = 't.department_id = ?';
        $params[] = (int)$filters['department_id'];
    }
    if (($filters['agent_id'] ?? '') === 'unassigned') { $where[] = 't.agent_id IS NULL'; } elseif (!empty($filters['agent_id'])) {
        $where[] = 't.agent_id = ?';
        $params[] = (int)$filters['agent_id'];
    }
    if (!empty($filters['search'])) {
        $where[] = '(t.code LIKE ? OR t.subject LIKE ? OR t.requester_name LIKE ? OR t.requester_email LIKE ?)';
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string)$filters['search']) . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $sql = 'SELECT t.*, d.name_en AS dept_name_en, d.name_ku AS dept_name_ku,
                   d.name_ar AS dept_name_ar, a.name AS agent_name,
                   r.score AS rating_score
              FROM mv_sup_tickets t
              LEFT JOIN mv_sup_departments d ON d.id = t.department_id
              LEFT JOIN mv_sup_agents a ON a.id = t.agent_id
              LEFT JOIN mv_sup_ratings r ON r.ticket_id = t.id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY t.created_at DESC LIMIT ' . max(1, min(1000, $limit));
    $rows = sup_query($sql, $params);
    if (!empty($filters['breached'])) {
        $rows = array_values(array_filter(
            $rows,
            static fn(array $t): bool => sup_ticket_sla($t)['worst'] === 'breached'
        ));
    }
    return sup_sort_queue($rows);
}
/** Change status with transition guard + resolved/closed stamps. */
function sup_set_status(int $ticketId, string $status, string $actor = ''): bool
{
    $ticket = sup_ticket($ticketId);
    if (!$ticket || !in_array($status, SUP_STATUSES, true)) { return false; }
    if (!sup_can_transition((string)$ticket['status'], $status)) { return false; }
    $sets = 'status = ?';
    $params = [$status];
    if ($status === 'resolved') { $sets .= ', resolved_at = NOW(), closed_at = NULL'; } elseif ($status === 'closed') {
        $sets .= ', closed_at = NOW(), resolved_at = COALESCE(resolved_at, NOW())';
    } elseif (sup_is_open_status($status)) {
        $sets .= ', resolved_at = NULL, closed_at = NULL';
    }
    $params[] = $ticketId;
    $ok = sup_execute("UPDATE mv_sup_tickets SET $sets WHERE id = ?", $params) >= 0;
    if ($ok && $actor !== '') { sup_log_event($ticketId, $actor, 'status', $ticket['status'] . ' → ' . $status); }
    return $ok;
}
/** Assign (or unassign with null). Returns false for unknown agent. */
function sup_assign(int $ticketId, ?int $agentId, string $actor = ''): bool
{
    if ($agentId !== null && !sup_agent($agentId)) { return false; }
    $ok = sup_execute(
        'UPDATE mv_sup_tickets SET agent_id = ? WHERE id = ?',
        [$agentId, $ticketId]
    ) >= 0;
    if ($ok && $actor !== '') { sup_log_event($ticketId, $actor, 'assigned', $agentId ? 'agent #' . $agentId : 'unassigned'); }
    return $ok;
}
/** Auto-assign to the least-loaded suitable agent. Returns agent id|null. */
function sup_auto_assign(int $ticketId, string $actor = 'system'): ?int
{
    $ticket = sup_ticket($ticketId);
    if (!$ticket) { return null; }
    $agentId = sup_pick_agent(
        sup_agents(true),
        !empty($ticket['department_id']) ? (int)$ticket['department_id'] : null
    );
    if ($agentId === null) { return null; }
    return sup_assign($ticketId, $agentId, $actor) ? $agentId : null;
}
/** Change priority; SLA dues are recomputed from creation time. */
function sup_set_priority(int $ticketId, string $priority, string $actor = ''): bool
{
    $ticket = sup_ticket($ticketId);
    if (!$ticket || !in_array($priority, SUP_PRIORITIES, true)) { return false; }
    $created = strtotime((string)$ticket['created_at']) ?: time();
    $dues = sup_sla_dues($created, sup_sla_policy($priority));
    $ok = sup_execute(
        'UPDATE mv_sup_tickets SET priority = ?, first_response_due = ?, resolution_due = ?
          WHERE id = ?',
        [$priority, $dues['first_response_due'], $dues['resolution_due'], $ticketId]
    ) >= 0;
    if ($ok && $actor !== '') { sup_log_event($ticketId, $actor, 'priority', $ticket['priority'] . ' → ' . $priority); }
    return $ok;
}
function sup_log_event(?int $ticketId, string $actor, string $action, string $details = ''): void
{
    if (!sup_table('mv_sup_events')) { return; }
    sup_execute(
        'INSERT INTO mv_sup_events (ticket_id, actor, action, details) VALUES (?, ?, ?, ?)',
        [$ticketId, sup_clean($actor, 120), sup_clean($action, 80), sup_clean($details, 500)]
    );
}
function sup_ticket_events(int $ticketId): array
{
    if (!sup_table('mv_sup_events')) { return []; }
    return sup_query(
        'SELECT * FROM mv_sup_events WHERE ticket_id = ? ORDER BY created_at DESC, id DESC LIMIT 50',
        [$ticketId]
    );
}
/* ---------- Ratings ---------- */
/** Save/replace the satisfaction rating for a ticket (score 1–5). */
function sup_rate_ticket(int $ticketId, int $score, string $comment = ''): bool
{
    if (!sup_table('mv_sup_ratings') || $score < 1 || $score > 5) { return false; }
    return sup_execute(
        'INSERT INTO mv_sup_ratings (ticket_id, score, comment) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE score = VALUES(score), comment = VALUES(comment)',
        [$ticketId, $score, sup_clean($comment, 500)]
    ) >= 0;
}
function sup_recent_ratings(int $limit = 20): array
{
    if (!sup_table('mv_sup_ratings')) { return []; }
    return sup_query(
        'SELECT r.*, t.code, t.subject FROM mv_sup_ratings r
           JOIN mv_sup_tickets t ON t.id = r.ticket_id
          ORDER BY r.created_at DESC LIMIT ' . max(1, min(100, $limit))
    );
}
/* ---------- Canned replies / knowledge base ---------- */
function sup_canned(?int $departmentId = null, bool $activeOnly = true): array
{
    if (!sup_table('mv_sup_canned')) { return []; }
    $sql = 'SELECT * FROM mv_sup_canned WHERE 1 = 1';
    $params = [];
    if ($activeOnly) { $sql .= ' AND is_active = 1'; }
    if ($departmentId !== null) {
        $sql .= ' AND (department_id IS NULL OR department_id = ?)';
        $params[] = $departmentId;
    }
    return sup_query($sql . ' ORDER BY usage_count DESC, id', $params);
}
function sup_canned_used(int $id): void
{
    if (sup_table('mv_sup_canned')) { sup_execute('UPDATE mv_sup_canned SET usage_count = usage_count + 1 WHERE id = ?', [$id]); }
}
function sup_kb_articles(bool $activeOnly = true): array
{
    if (!sup_table('mv_sup_kb')) { return []; }
    return sup_query(
        'SELECT * FROM mv_sup_kb' . ($activeOnly ? ' WHERE is_active = 1' : '')
        . ' ORDER BY sort_order, id'
    );
}
/** FAQ search + subject suggestions share this ranked lookup. */
function sup_kb_search(string $query, string $lang, int $limit = 5): array
{
    $articles = sup_kb_articles(true);
    if (trim($query) === '') { return array_slice($articles, 0, max(1, $limit)); }
    return sup_kb_rank($articles, $query, $lang, $limit);
}
function sup_kb_viewed(int $id): void
{
    if (sup_table('mv_sup_kb')) { sup_execute('UPDATE mv_sup_kb SET views = views + 1 WHERE id = ?', [$id]); }
}
function sup_kb_helpful(int $id): void
{
    if (sup_table('mv_sup_kb')) { sup_execute('UPDATE mv_sup_kb SET helpful = helpful + 1 WHERE id = ?', [$id]); }
}
/* ---------- Live chat (polling) ---------- */
/**
 * Start a chat session. The code acts as the visitor's bearer token for
 * polling (stored in their session by index.php); it is not a password
 * and grants access to that one conversation only.
 */
function sup_chat_start(string $name, string $email, ?int $departmentId, string $lang, string $firstMessage): ?array
{
    if (!sup_table('mv_sup_chat_sessions')) { return null; }
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = 'CH-' . strtoupper(bin2hex(random_bytes(6)));
        $ok = sup_execute(
            'INSERT INTO mv_sup_chat_sessions
                (code, department_id, visitor_name, visitor_email, status, lang, last_visitor_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [
                $code,
                $departmentId,
                sup_clean($name, 120),
                sup_clean($email, 190),
                'waiting',
                sup_lang($lang),
            ]
        );
        if ($ok >= 0) {
            $session = sup_chat_by_code($code);
            if ($session) {
                if (trim($firstMessage) !== '') { sup_chat_post((int)$session['id'], 'visitor', $name, $firstMessage); }
                return sup_chat_by_code($code);
            }
        }
    }
    return null;
}
function sup_chat_by_code(string $code): ?array
{
    if (!sup_table('mv_sup_chat_sessions')) { return null; }
    return sup_query_one(
        'SELECT s.*, a.name AS agent_name, d.name_en AS dept_name_en,
                d.name_ku AS dept_name_ku, d.name_ar AS dept_name_ar
           FROM mv_sup_chat_sessions s
           LEFT JOIN mv_sup_agents a ON a.id = s.agent_id
           LEFT JOIN mv_sup_departments d ON d.id = s.department_id
          WHERE s.code = ?',
        [trim($code)]
    );
}
function sup_chat(int $id): ?array
{
    if (!sup_table('mv_sup_chat_sessions')) { return null; }
    $row = sup_query_one('SELECT code FROM mv_sup_chat_sessions WHERE id = ?', [$id]);
    return $row ? sup_chat_by_code((string)$row['code']) : null;
}
/** Messages after $sinceId (the polling cursor). Oldest first. */
function sup_chat_messages(int $sessionId, int $sinceId = 0, int $limit = 100): array
{
    if (!sup_table('mv_sup_chat_messages')) { return []; }
    return sup_query(
        'SELECT * FROM mv_sup_chat_messages WHERE session_id = ? AND id > ?
          ORDER BY id ASC LIMIT ' . max(1, min(500, $limit)),
        [$sessionId, $sinceId]
    );
}
function sup_chat_post(int $sessionId, string $sender, string $name, string $body): bool
{
    if (!sup_table('mv_sup_chat_messages')) { return false; }
    $body = sup_clean_body($body, 4000);
    if ($body === '') { return false; }
    $sender = in_array($sender, ['visitor', 'agent', 'system'], true) ? $sender : 'visitor';
    if (sup_execute(
        'INSERT INTO mv_sup_chat_messages (session_id, sender, sender_name, body)
         VALUES (?, ?, ?, ?)',
        [$sessionId, $sender, sup_clean($name, 120), $body]
    ) < 0) {
        return false;
    }
    if ($sender === 'visitor') { sup_execute('UPDATE mv_sup_chat_sessions SET last_visitor_at = NOW() WHERE id = ?', [$sessionId]); } elseif ($sender === 'agent') {
        sup_execute('UPDATE mv_sup_chat_sessions SET last_agent_at = NOW() WHERE id = ?', [$sessionId]);
    }
    return true;
}
/** Waiting + active sessions for the admin chat queue, oldest first. */
function sup_chat_queue(): array
{
    if (!sup_table('mv_sup_chat_sessions')) { return []; }
    return sup_query(
        "SELECT s.*, a.name AS agent_name, d.name_en AS dept_name_en,
                d.name_ku AS dept_name_ku, d.name_ar AS dept_name_ar,
                (SELECT COUNT(*) FROM mv_sup_chat_messages m WHERE m.session_id = s.id) AS msg_count
           FROM mv_sup_chat_sessions s
           LEFT JOIN mv_sup_agents a ON a.id = s.agent_id
           LEFT JOIN mv_sup_departments d ON d.id = s.department_id
          WHERE s.status IN ('waiting','active')
          ORDER BY FIELD(s.status, 'waiting', 'active'), s.created_at, s.id"
    );
}
function sup_chat_waiting(): array
{
    return array_values(array_filter(
        sup_chat_queue(),
        static fn(array $s): bool => $s['status'] === 'waiting'
    ));
}
/** Agent accepts a waiting chat. Fails if another agent took it first. */
function sup_chat_accept(int $sessionId, int $agentId): bool
{
    if (!sup_table('mv_sup_chat_sessions')) { return false; }
    $changed = sup_execute(
        "UPDATE mv_sup_chat_sessions SET status = 'active', agent_id = ?, last_agent_at = NOW()
          WHERE id = ? AND status = 'waiting'",
        [$agentId, $sessionId]
    );
    return $changed > 0;
}
function sup_chat_end(int $sessionId, string $byName = ''): bool
{
    if (!sup_table('mv_sup_chat_sessions')) { return false; }
    $changed = sup_execute(
        "UPDATE mv_sup_chat_sessions SET status = 'ended', ended_at = NOW()
          WHERE id = ? AND status <> 'ended'",
        [$sessionId]
    );
    if ($changed > 0 && $byName !== '') { sup_chat_post($sessionId, 'system', $byName, '— chat ended —'); }
    return $changed > 0;
}
/**
 * Convert a chat into a ticket (transcript becomes the first message)
 * and link the two. Returns the ticket or null.
 */
function sup_chat_to_ticket(int $sessionId, string $actor = ''): ?array
{
    $session = sup_chat($sessionId);
    if (!$session) { return null; }
    if (!empty($session['ticket_id'])) { return sup_ticket((int)$session['ticket_id']); }
    $lines = [];
    foreach (sup_chat_messages($sessionId, 0, 200) as $m) { $lines[] = '[' . $m['created_at'] . '] ' . $m['sender_name'] . ': ' . $m['body']; }
    $ticket = sup_create_ticket([
        'name' => $session['visitor_name'],
        'email' => $session['visitor_email'],
        'department_id' => $session['department_id'],
        'agent_id' => $session['agent_id'],
        'subject' => 'Live chat — ' . $session['visitor_name'],
        'body' => $lines ? implode("\n", $lines) : '(empty chat)',
        'channel' => 'chat',
        'lang' => $session['lang'],
        'impact' => 'medium',
        'urgency' => 'medium',
    ]);
    if ($ticket) {
        sup_execute(
            'UPDATE mv_sup_chat_sessions SET ticket_id = ? WHERE id = ?',
            [(int)$ticket['id'], $sessionId]
        );
        sup_log_event((int)$ticket['id'], $actor !== '' ? $actor : 'system', 'from_chat', (string)$session['code']);
    }
    return $ticket;
}
/* ---------- Stats from DB ---------- */
/** All tickets (bounded) fed through the pure aggregator. */
function sup_stats_db(int $limit = 2000): array
{
    if (!sup_table('mv_sup_tickets')) { return sup_stats([]); }
    $rows = sup_query(
        'SELECT t.*, r.score AS rating_score FROM mv_sup_tickets t
           LEFT JOIN mv_sup_ratings r ON r.ticket_id = t.id
          ORDER BY t.created_at DESC LIMIT ' . max(1, min(5000, $limit))
    );
    return sup_stats($rows);
}
