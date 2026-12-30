<?php
/**
 * Mechavision Community — shared library.
 *
 */
const MV_COM_SESSION_KEY = 'mv_com_member_id';
const MV_COM_MAX_BODY = 8000;
const MV_COM_MAX_TITLE = 190;
const MV_COM_MAX_MESSAGE = 4000;
/* =====================================================================
 * Pure: points & levels
 * ===================================================================== */
/** Points awarded per action. Single source of truth for the economy. */
function com_points_for(string $action): int
{
    $map = [
        'register'      => 10,
        'topic'         => 15,
        'reply'         => 5,
        'group_post'    => 5,
        'poll_create'   => 10,
        'poll_vote'     => 2,
        'event_rsvp'    => 3,
        'event_create'  => 10,
        'group_create'  => 10,
        'group_join'    => 2,
        'like_received' => 1,
        'daily_login'   => 2,
        'profile_done'  => 5,
    ];
    return $map[$action] ?? 0;
}
/** Level thresholds: level => minimum points required. Level 1 starts at 0. */
function com_level_thresholds(): array
{
    return [
        1 => 0,
        2 => 50,
        3 => 150,
        4 => 350,
        5 => 700,
        6 => 1200,
        7 => 2000,
        8 => 3200,
        9 => 5000,
        10 => 8000,
    ];
}
function com_max_level(): int { return max(array_keys(com_level_thresholds())); }
/** Level for a points total. Negative points clamp to level 1. */
function com_level_for_points(int $points): int
{
    $level = 1;
    foreach (com_level_thresholds() as $lvl => $min) {
        if ($points >= $min) {
            $level = $lvl;
        }
    }
    return $level;
}
/** Points still needed to reach the next level (0 at max level). */
function com_points_to_next_level(int $points): int
{
    $level = com_level_for_points($points);
    $thresholds = com_level_thresholds();
    if ($level >= com_max_level()) { return 0; }
    return max(0, $thresholds[$level + 1] - $points);
}
/**
 * Progress through the current level as 0..100 (for progress bars).
 * At max level this is always 100.
 */
function com_level_progress(int $points): int
{
    $level = com_level_for_points($points);
    $thresholds = com_level_thresholds();
    if ($level >= com_max_level()) { return 100; }
    $floor = $thresholds[$level];
    $ceil = $thresholds[$level + 1];
    if ($ceil <= $floor) { return 100; }
    $pct = (int)floor((($points - $floor) / ($ceil - $floor)) * 100);
    return max(0, min(100, $pct));
}
/** Translation key for a level name, e.g. com_level_name_key(3) = 'level_name_3'. */
function com_level_name_key(int $level): string
{
    $level = max(1, min(com_max_level(), $level));
    return 'level_name_' . $level;
}
/* =====================================================================
 * Pure: badge rules
 * ===================================================================== */
/**
 * Badge catalogue: code => [icon, metric, threshold].
 * Metrics come from com_member_stats(): topics, replies, likes_received,
 */
function com_badge_rules(): array
{
    return [
        'first_topic'   => ['icon' => '◉', 'metric' => 'topics',         'threshold' => 1],
        'topic_10'      => ['icon' => '⬢', 'metric' => 'topics',         'threshold' => 10],
        'topic_50'      => ['icon' => '⬣', 'metric' => 'topics',         'threshold' => 50],
        'first_reply'   => ['icon' => '↩', 'metric' => 'replies',        'threshold' => 1],
        'reply_25'      => ['icon' => '✦', 'metric' => 'replies',        'threshold' => 25],
        'reply_100'     => ['icon' => '✧', 'metric' => 'replies',        'threshold' => 100],
        'liked_10'      => ['icon' => '♥', 'metric' => 'likes_received', 'threshold' => 10],
        'liked_50'      => ['icon' => '❤', 'metric' => 'likes_received', 'threshold' => 50],
        'voter_10'      => ['icon' => '☑', 'metric' => 'polls_voted',    'threshold' => 10],
        'event_5'       => ['icon' => '⚑', 'metric' => 'events_rsvp',    'threshold' => 5],
        'group_3'       => ['icon' => '⚇', 'metric' => 'groups_joined',  'threshold' => 3],
        'points_500'    => ['icon' => '◆', 'metric' => 'points',         'threshold' => 500],
        'points_2000'   => ['icon' => '◇', 'metric' => 'points',         'threshold' => 2000],
        'veteran_365'   => ['icon' => '♛', 'metric' => 'days_member',    'threshold' => 365],
        'early_member'  => ['icon' => '☀', 'metric' => 'member_id',      'threshold' => 0],
    ];
}
/**
 * Which badge codes a stats array earns. Pure: same input, same output.
 * 'early_member' is special: earned when member_id <= 50 (threshold ignored).
 */
function com_earned_badges(array $stats): array
{
    $earned = [];
    foreach (com_badge_rules() as $code => $rule) {
        if ($code === 'early_member') {
            $id = (int)($stats['member_id'] ?? 0);
            if ($id > 0 && $id <= 50) {
                $earned[] = $code;
            }
            continue;
        }
        $value = (int)($stats[$rule['metric']] ?? 0);
        if ($value >= $rule['threshold']) {
            $earned[] = $code;
        }
    }
    return $earned;
}
/** Badges in $earned that are not yet in $alreadyHeld (newly won badges). */
function com_new_badges(array $earned, array $alreadyHeld): array { return array_values(array_diff($earned, $alreadyHeld)); }
/* =====================================================================
 * Pure: poll maths
 * ===================================================================== */
/**
 * Turn raw vote counts into display rows with percentages.
 *
 */
function com_poll_results(array $options): array
{
    $total = 0;
    $max = 0;
    foreach ($options as $opt) {
        $v = max(0, (int)($opt['votes'] ?? 0));
        $total += $v;
        $max = max($max, $v);
    }
    $rows = [];
    foreach ($options as $opt) {
        $v = max(0, (int)($opt['votes'] ?? 0));
        $rows[] = [
            'id' => (int)($opt['id'] ?? 0),
            'label' => (string)($opt['label'] ?? ''),
            'votes' => $v,
            'percent' => $total > 0 ? round(($v / $total) * 100, 1) : 0.0,
            'is_winner' => $total > 0 && $v === $max,
        ];
    }
    return ['total' => $total, 'options' => $rows];
}
/** Is a poll open for voting right now? $endsAt may be null (no deadline). */
function com_poll_is_open(string $status, ?string $endsAt, ?int $now = null): bool
{
    if ($status !== 'open') { return false; }
    if ($endsAt === null || $endsAt === '') { return true; }
    $end = strtotime($endsAt);
    if ($end === false) { return true; }
    return $end > ($now ?? time());
}
/* =====================================================================
 * Pure: passwords & validation (no plaintext ever stored)
 * ===================================================================== */
/** Hash a member password with PHP's current default algorithm. */
function com_hash_password(string $plain): string { return password_hash($plain, PASSWORD_DEFAULT); }
/** Verify a login attempt against a stored hash. */
function com_verify_password(string $plain, string $hash): bool
{
    if ($hash === '') { return false; }
    return password_verify($plain, $hash);
}
/** True when an old hash should be upgraded after a successful login. */
function com_password_needs_rehash(string $hash): bool { return $hash !== '' && password_needs_rehash($hash, PASSWORD_DEFAULT); }
/** Username rule: 3-30 chars, lowercase letters/digits/underscore, starts alnum. */
function com_valid_username(string $username): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9_]{2,29}$/', $username); }
function com_valid_email(string $email): bool { return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
/** Password rule: at least 8 chars, at most 200 (hashing DoS guard). */
function com_valid_password(string $password): bool
{
    $len = strlen($password);
    return $len >= 8 && $len <= 200;
}
/**
 * Validate a registration payload.
 * @return string[] list of lang keys describing problems (empty = valid)
 */
function com_validate_registration(string $username, string $email, string $pass, string $confirm): array
{
    $errors = [];
    if (!com_valid_username($username)) {
        $errors[] = 'username_invalid';
    }
    if (!com_valid_email($email)) {
        $errors[] = 'email_invalid';
    }
    if (!com_valid_password($pass)) {
        $errors[] = 'password_short';
    }
    if ($pass !== $confirm) {
        $errors[] = 'password_mismatch';
    }
    return $errors;
}
/** Clean a poll option list: trim, drop empties/dupes, cap at 8. */
function com_clean_poll_options(array $raw): array
{
    $out = [];
    foreach ($raw as $opt) {
        $opt = trim((string)$opt);
        if ($opt === '' || mb_strlen($opt) > 190) {
            continue;
        }
        if (!in_array($opt, $out, true)) {
            $out[] = $opt;
        }
        if (count($out) >= 8) {
            break;
        }
    }
    return $out;
}
/** URL-safe slug for groups/categories (falls back to a timestamp slug). */
function com_slug(string $text): string
{
    $s = strtolower(trim($text));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string)$s, '-');
    return $s !== '' ? substr($s, 0, 120) : 'item-' . date('YmdHis');
}
/** Plain-text excerpt, multibyte safe. */
function com_excerpt(string $text, int $len = 160): string
{
    $text = trim((string)preg_replace('/\s+/u', ' ', strip_tags($text)));
    if (mb_strlen($text) > $len) { return mb_substr($text, 0, $len) . '…'; }
    return $text;
}
/** Avatar initial for a display name / username (first visible character). */
function com_initial(string $name): string
{
    $name = trim($name);
    return $name === '' ? '◉' : mb_strtoupper(mb_substr($name, 0, 1));
}
/** Deterministic avatar hue (0-359) from a username, for CSS colouring. */
function com_avatar_hue(string $seed): int { return abs(crc32(strtolower($seed))) % 360; }
/** Relative time label in ku/ar/en. $now injectable for tests. */
function com_time_ago(?string $datetime, string $lang = 'ku', ?int $now = null): string
{
    if ($datetime === null || $datetime === '') { return ''; }
    $ts = strtotime($datetime);
    if ($ts === false) { return ''; }
    $diff = max(0, ($now ?? time()) - $ts);
    $units = [
        'ku' => ['now' => 'ئێستا', 'm' => 'خولەک پێشتر', 'h' => 'کاتژمێر پێشتر', 'd' => 'ڕۆژ پێشتر'],
        'ar' => ['now' => 'الآن', 'm' => 'دقيقة مضت', 'h' => 'ساعة مضت', 'd' => 'يوم مضى'],
        'en' => ['now' => 'just now', 'm' => 'min ago', 'h' => 'h ago', 'd' => 'd ago'],
    ];
    $u = $units[$lang] ?? $units['en'];
    if ($diff < 60) { return $u['now']; }
    if ($diff < 3600) { return intdiv($diff, 60) . ' ' . $u['m']; }
    if ($diff < 86400) { return intdiv($diff, 3600) . ' ' . $u['h']; }
    if ($diff < 86400 * 30) { return intdiv($diff, 86400) . ' ' . $u['d']; }
    return date('Y-m-d', $ts);
}
/** Can this member post? Banned members and active mutes cannot. */
function com_can_post(array $member, ?int $now = null): bool
{
    if (($member['status'] ?? 'active') === 'banned') { return false; }
    $mutedUntil = $member['muted_until'] ?? null;
    if ($mutedUntil) {
        $ts = strtotime((string)$mutedUntil);
        if ($ts !== false && $ts > ($now ?? time())) { return false; }
    }
    return true;
}
/** Rank label with medal for the top three leaderboard places. */
function com_rank_label(int $rank): string
{
    return match ($rank) {
        1 => '🥇 1',
        2 => '🥈 2',
        3 => '🥉 3',
        default => (string)$rank,
    };
}
/* =====================================================================
 * DB layer — prepared statements, graceful when schema is missing
 * ===================================================================== */
/** All community tables, for install checks and admin stats. */
function com_table_names(): array
{
    return [
        'mv_com_members', 'mv_com_categories', 'mv_com_topics', 'mv_com_posts',
        'mv_com_likes', 'mv_com_badges', 'mv_com_member_badges', 'mv_com_points_log',
        'mv_com_groups', 'mv_com_group_members', 'mv_com_group_posts',
        'mv_com_polls', 'mv_com_poll_options', 'mv_com_poll_votes',
        'mv_com_events', 'mv_com_event_rsvps', 'mv_com_messages', 'mv_com_reports',
    ];
}
/** True when the core tables exist (schema.sql has been imported). */
function com_tables_ready(): bool
{
    if (!function_exists('table_exists')) { return false; }
    return table_exists('mv_com_members')
        && table_exists('mv_com_categories')
        && table_exists('mv_com_topics')
        && table_exists('mv_com_posts');
}
/** Run a prepared query and return all rows; [] on any failure. */
function com_all(string $sql, array $params = []): array
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $ex) {
        return [];
    }
}
/** Run a prepared query and return the first row, or null. */
function com_one(string $sql, array $params = []): ?array
{
    $rows = com_all($sql, $params);
    return $rows[0] ?? null;
}
/** Run a prepared write; returns affected rows (0 on failure). */
function com_exec(string $sql, array $params = []): int
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    } catch (Throwable $ex) {
        return 0;
    }
}
/** Prepared scalar (COUNT etc.); 0 on failure. */
function com_scalar(string $sql, array $params = []): int
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}
/* ---------- members & auth ---------- */
function com_member_by_id(int $id): ?array
{
    if ($id <= 0) { return null; }
    return com_one('SELECT * FROM mv_com_members WHERE id = ?', [$id]);
}
function com_member_by_username(string $username): ?array
{
    return com_one('SELECT * FROM mv_com_members WHERE username = ?', [strtolower(trim($username))]);
}
function com_member_by_email(string $email): ?array
{
    return com_one('SELECT * FROM mv_com_members WHERE email = ?', [strtolower(trim($email))]);
}
/** Currently logged-in community member (separate from admin session). */
function com_current_member(): ?array
{
    $id = (int)($_SESSION[MV_COM_SESSION_KEY] ?? 0);
    if ($id <= 0 || !com_tables_ready()) { return null; }
    $member = com_member_by_id($id);
    if ($member === null || ($member['status'] ?? '') === 'banned') {
        unset($_SESSION[MV_COM_SESSION_KEY]);
        return null;
    }
    return $member;
}
function com_login_member(array $member): void
{
    session_regenerate_id(true);
    $_SESSION[MV_COM_SESSION_KEY] = (int)$member['id'];
    com_exec('UPDATE mv_com_members SET last_seen_at = NOW() WHERE id = ?', [(int)$member['id']]);
}
function com_logout_member(): void
{
    unset($_SESSION[MV_COM_SESSION_KEY]);
    session_regenerate_id(true);
}
/**
 * Register a member. Returns [memberRow|null, errorLangKey|null].
 * Password is only ever stored as a password_hash() value.
 */
function com_register_member(string $username, string $displayName, string $email, string $password): array
{
    $username = strtolower(trim($username));
    $email = strtolower(trim($email));
    $displayName = trim($displayName) !== '' ? trim($displayName) : $username;
    if (com_member_by_username($username) !== null) { return [null, 'username_taken']; }
    if (com_member_by_email($email) !== null) { return [null, 'email_taken']; }
    $ok = com_exec(
        'INSERT INTO mv_com_members (username, display_name, email, password_hash, points, level, status, role, created_at, last_seen_at)
         VALUES (?, ?, ?, ?, 0, 1, ?, ?, NOW(), NOW())',
        [$username, mb_substr($displayName, 0, 120), $email, com_hash_password($password), 'active', 'member']
    );
    if ($ok === 0) { return [null, 'username_taken']; }
    $member = com_member_by_username($username);
    if ($member !== null) {
        com_award_points((int)$member['id'], 'register');
        $member = com_member_by_id((int)$member['id']);
    }
    return [$member, null];
}
/**
 * Attempt a login by username or email.
 * Returns [memberRow|null, errorLangKey|null]. Upgrades stale hashes.
 */
function com_attempt_login(string $identity, string $password): array
{
    $identity = strtolower(trim($identity));
    $member = str_contains($identity, '@')
        ? com_member_by_email($identity)
        : com_member_by_username($identity);
    if ($member === null || !com_verify_password($password, (string)$member['password_hash'])) {
        return [null, 'invalid_credentials'];
    }
    if (($member['status'] ?? '') === 'banned') { return [null, 'banned']; }
    if (com_password_needs_rehash((string)$member['password_hash'])) {
        com_exec(
            'UPDATE mv_com_members SET password_hash = ? WHERE id = ?',
            [com_hash_password($password), (int)$member['id']]
        );
    }
    // One daily-login bonus per calendar day.
    $today = com_scalar(
        "SELECT COUNT(*) FROM mv_com_points_log WHERE member_id = ? AND action = 'daily_login' AND DATE(created_at) = CURDATE()",
        [(int)$member['id']]
    );
    if ($today === 0) {
        com_award_points((int)$member['id'], 'daily_login');
    }
    return [com_member_by_id((int)$member['id']), null];
}
/* ---------- points, levels, badges (DB) ---------- */
/**
 * Award (or, with $override, deduct) points, log them, refresh the stored
 * level and grant any newly earned badges.
 */
function com_award_points(int $memberId, string $action, ?int $override = null, string $note = ''): array
{
    $delta = $override ?? com_points_for($action);
    $member = com_member_by_id($memberId);
    if ($member === null) { return ['points' => 0, 'level' => 1, 'new_badges' => []]; }
    if ($delta !== 0) {
        com_exec(
            'INSERT INTO mv_com_points_log (member_id, action, points, note, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$memberId, substr($action, 0, 60), $delta, mb_substr($note, 0, 190)]
        );
        com_exec(
            'UPDATE mv_com_members SET points = GREATEST(0, points + ?) WHERE id = ?',
            [$delta, $memberId]
        );
    }
    $fresh = com_member_by_id($memberId);
    $points = (int)($fresh['points'] ?? 0);
    $level = com_level_for_points($points);
    if ($level !== (int)($fresh['level'] ?? 1)) {
        com_exec('UPDATE mv_com_members SET level = ? WHERE id = ?', [$level, $memberId]);
    }
    $newBadges = com_sync_badges($memberId);
    return ['points' => $points, 'level' => $level, 'new_badges' => $newBadges];
}
/** Activity metrics that feed the badge rules. */
function com_member_stats(int $memberId): array
{
    $member = com_member_by_id($memberId);
    $created = $member['created_at'] ?? null;
    $days = 0;
    if ($created) {
        $ts = strtotime((string)$created);
        if ($ts !== false) {
            $days = max(0, (int)floor((time() - $ts) / 86400));
        }
    }
    return [
        'member_id' => $memberId,
        'points' => (int)($member['points'] ?? 0),
        'topics' => com_scalar("SELECT COUNT(*) FROM mv_com_topics WHERE member_id = ? AND status <> 'hidden'", [$memberId]),
        'replies' => com_scalar("SELECT COUNT(*) FROM mv_com_posts WHERE member_id = ? AND status <> 'hidden'", [$memberId]),
        'likes_received' => com_scalar(
            'SELECT COUNT(*) FROM mv_com_likes l JOIN mv_com_topics t ON t.id = l.topic_id WHERE t.member_id = ?',
            [$memberId]
        ) + com_scalar(
            'SELECT COUNT(*) FROM mv_com_likes l JOIN mv_com_posts p ON p.id = l.post_id WHERE p.member_id = ?',
            [$memberId]
        ),
        'polls_voted' => com_scalar('SELECT COUNT(*) FROM mv_com_poll_votes WHERE member_id = ?', [$memberId]),
        'events_rsvp' => com_scalar("SELECT COUNT(*) FROM mv_com_event_rsvps WHERE member_id = ? AND status = 'yes'", [$memberId]),
        'groups_joined' => com_scalar('SELECT COUNT(*) FROM mv_com_group_members WHERE member_id = ?', [$memberId]),
        'days_member' => $days,
    ];
}
/** Badge codes a member already holds. */
function com_member_badge_codes(int $memberId): array
{
    $rows = com_all(
        'SELECT b.code FROM mv_com_member_badges mb JOIN mv_com_badges b ON b.id = mb.badge_id WHERE mb.member_id = ?',
        [$memberId]
    );
    return array_map(static fn($r) => (string)$r['code'], $rows);
}
/**
 * Grant every badge the member has earned but does not hold yet.
 * @return string[] newly granted badge codes
 */
function com_sync_badges(int $memberId): array
{
    if (!table_exists('mv_com_badges') || !table_exists('mv_com_member_badges')) { return []; }
    $earned = com_earned_badges(com_member_stats($memberId));
    $new = com_new_badges($earned, com_member_badge_codes($memberId));
    $granted = [];
    foreach ($new as $code) {
        $badge = com_one('SELECT id FROM mv_com_badges WHERE code = ? AND is_active = 1', [$code]);
        if ($badge === null) {
            continue;
        }
        $ok = com_exec(
            'INSERT IGNORE INTO mv_com_member_badges (member_id, badge_id, awarded_at) VALUES (?, ?, NOW())',
            [$memberId, (int)$badge['id']]
        );
        if ($ok > 0) {
            $granted[] = $code;
        }
    }
    return $granted;
}
/** Full badge rows for a member (for profile display), oldest first. */
function com_member_badges(int $memberId): array
{
    return com_all(
        'SELECT b.*, mb.awarded_at FROM mv_com_member_badges mb
         JOIN mv_com_badges b ON b.id = mb.badge_id
         WHERE mb.member_id = ? ORDER BY mb.awarded_at ASC',
        [$memberId]
    );
}
/** Leaderboard: top members by points (banned members excluded). */
function com_leaderboard(int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    return com_all(
        "SELECT id, username, display_name, points, level, role, created_at, last_seen_at
         FROM mv_com_members WHERE status <> 'banned'
         ORDER BY points DESC, created_at ASC LIMIT {$limit}"
    );
}
/** A member's rank (1-based) by points, or 0 when not found/banned. */
function com_member_rank(int $memberId): int
{
    $member = com_member_by_id($memberId);
    if ($member === null || ($member['status'] ?? '') === 'banned') { return 0; }
    return com_scalar(
        "SELECT COUNT(*) + 1 FROM mv_com_members WHERE status <> 'banned' AND points > ?",
        [(int)$member['points']]
    );
}
/* ---------- forum ---------- */
function com_categories(): array
{
    return com_all(
        "SELECT c.*,
            (SELECT COUNT(*) FROM mv_com_topics t WHERE t.category_id = c.id AND t.status <> 'hidden') AS topic_count,
            (SELECT COUNT(*) FROM mv_com_posts p JOIN mv_com_topics t2 ON t2.id = p.topic_id
              WHERE t2.category_id = c.id AND p.status <> 'hidden') AS post_count
         FROM mv_com_categories c WHERE c.is_active = 1 ORDER BY c.sort_order ASC, c.id ASC"
    );
}
function com_category_by_id(int $id): ?array
{
    return com_one('SELECT * FROM mv_com_categories WHERE id = ?', [$id]);
}
function com_topics(?int $categoryId = null, int $limit = 30, int $offset = 0, string $search = ''): array
{
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    $where = ["t.status <> 'hidden'"];
    $params = [];
    if ($categoryId !== null && $categoryId > 0) {
        $where[] = 't.category_id = ?';
        $params[] = $categoryId;
    }
    if (trim($search) !== '') {
        $where[] = '(t.title LIKE ? OR t.body LIKE ?)';
        $like = '%' . trim($search) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $sql = 'SELECT t.*, m.username, m.display_name, m.level AS member_level,
                c.name_ku, c.name_ar, c.name_en, c.slug AS category_slug,
                (SELECT COUNT(*) FROM mv_com_posts p WHERE p.topic_id = t.id AND p.status <> \'hidden\') AS reply_count,
                (SELECT COUNT(*) FROM mv_com_likes l WHERE l.topic_id = t.id) AS like_count
            FROM mv_com_topics t
            JOIN mv_com_members m ON m.id = t.member_id
            JOIN mv_com_categories c ON c.id = t.category_id
            WHERE ' . implode(' AND ', $where) . "
            ORDER BY t.is_pinned DESC, t.last_post_at DESC, t.id DESC
            LIMIT {$limit} OFFSET {$offset}";
    return com_all($sql, $params);
}
function com_topic_by_id(int $id): ?array
{
    return com_one(
        'SELECT t.*, m.username, m.display_name, m.level AS member_level, m.points AS member_points,
                c.name_ku, c.name_ar, c.name_en, c.slug AS category_slug,
                (SELECT COUNT(*) FROM mv_com_likes l WHERE l.topic_id = t.id) AS like_count
         FROM mv_com_topics t
         JOIN mv_com_members m ON m.id = t.member_id
         JOIN mv_com_categories c ON c.id = t.category_id
         WHERE t.id = ?',
        [$id]
    );
}
function com_topic_posts(int $topicId, int $limit = 100): array
{
    $limit = max(1, min(200, $limit));
    return com_all(
        "SELECT p.*, m.username, m.display_name, m.level AS member_level, m.points AS member_points,
                (SELECT COUNT(*) FROM mv_com_likes l WHERE l.post_id = p.id) AS like_count
         FROM mv_com_posts p JOIN mv_com_members m ON m.id = p.member_id
         WHERE p.topic_id = ? AND p.status <> 'hidden'
         ORDER BY p.id ASC LIMIT {$limit}",
        [$topicId]
    );
}
/** Simple anti-spam: how many topics+replies in the last $minutes. */
function com_recent_post_count(int $memberId, int $minutes = 5): int
{
    $minutes = max(1, min(60, $minutes));
    return com_scalar(
        "SELECT (SELECT COUNT(*) FROM mv_com_topics WHERE member_id = ? AND created_at > NOW() - INTERVAL {$minutes} MINUTE)
              + (SELECT COUNT(*) FROM mv_com_posts WHERE member_id = ? AND created_at > NOW() - INTERVAL {$minutes} MINUTE)",
        [$memberId, $memberId]
    );
}
/* ---------- groups ---------- */
function com_groups(int $limit = 30): array
{
    $limit = max(1, min(100, $limit));
    return com_all(
        "SELECT g.*, m.username AS owner_username, m.display_name AS owner_name,
            (SELECT COUNT(*) FROM mv_com_group_members gm WHERE gm.group_id = g.id) AS member_count,
            (SELECT COUNT(*) FROM mv_com_group_posts gp WHERE gp.group_id = g.id AND gp.status <> 'hidden') AS post_count
         FROM mv_com_groups g JOIN mv_com_members m ON m.id = g.owner_id
         WHERE g.status <> 'hidden' ORDER BY member_count DESC, g.id DESC LIMIT {$limit}"
    );
}
function com_group_by_id(int $id): ?array
{
    return com_one(
        'SELECT g.*, m.username AS owner_username, m.display_name AS owner_name,
            (SELECT COUNT(*) FROM mv_com_group_members gm WHERE gm.group_id = g.id) AS member_count
         FROM mv_com_groups g JOIN mv_com_members m ON m.id = g.owner_id WHERE g.id = ?',
        [$id]
    );
}
function com_is_group_member(int $groupId, int $memberId): bool
{
    return com_scalar(
        'SELECT COUNT(*) FROM mv_com_group_members WHERE group_id = ? AND member_id = ?',
        [$groupId, $memberId]
    ) > 0;
}
function com_group_posts(int $groupId, int $limit = 50): array
{
    $limit = max(1, min(100, $limit));
    return com_all(
        "SELECT gp.*, m.username, m.display_name, m.level AS member_level
         FROM mv_com_group_posts gp JOIN mv_com_members m ON m.id = gp.member_id
         WHERE gp.group_id = ? AND gp.status <> 'hidden'
         ORDER BY gp.id DESC LIMIT {$limit}",
        [$groupId]
    );
}
function com_group_members(int $groupId, int $limit = 50): array
{
    $limit = max(1, min(100, $limit));
    return com_all(
        "SELECT m.id, m.username, m.display_name, m.points, m.level, gm.role AS group_role, gm.joined_at
         FROM mv_com_group_members gm JOIN mv_com_members m ON m.id = gm.member_id
         WHERE gm.group_id = ? AND m.status <> 'banned'
         ORDER BY gm.role DESC, m.points DESC LIMIT {$limit}",
        [$groupId]
    );
}
/* ---------- polls ---------- */
function com_polls(int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    return com_all(
        "SELECT p.*, m.username, m.display_name,
            (SELECT COUNT(*) FROM mv_com_poll_votes v WHERE v.poll_id = p.id) AS vote_count
         FROM mv_com_polls p JOIN mv_com_members m ON m.id = p.member_id
         WHERE p.status <> 'hidden' ORDER BY p.id DESC LIMIT {$limit}"
    );
}
function com_poll_by_id(int $id): ?array
{
    return com_one(
        'SELECT p.*, m.username, m.display_name FROM mv_com_polls p
         JOIN mv_com_members m ON m.id = p.member_id WHERE p.id = ?',
        [$id]
    );
}
/** Options with vote counts, ready for com_poll_results(). */
function com_poll_options(int $pollId): array
{
    $rows = com_all(
        'SELECT o.id, o.label,
            (SELECT COUNT(*) FROM mv_com_poll_votes v WHERE v.option_id = o.id) AS votes
         FROM mv_com_poll_options o WHERE o.poll_id = ? ORDER BY o.sort_order ASC, o.id ASC',
        [$pollId]
    );
    return array_map(static fn($r) => [
        'id' => (int)$r['id'],
        'label' => (string)$r['label'],
        'votes' => (int)$r['votes'],
    ], $rows);
}
function com_member_poll_vote(int $pollId, int $memberId): ?int
{
    $row = com_one(
        'SELECT option_id FROM mv_com_poll_votes WHERE poll_id = ? AND member_id = ?',
        [$pollId, $memberId]
    );
    return $row === null ? null : (int)$row['option_id'];
}
/* ---------- events ---------- */
function com_events(int $limit = 20, bool $upcomingOnly = false): array
{
    $limit = max(1, min(100, $limit));
    $where = "e.status <> 'hidden'";
    if ($upcomingOnly) {
        $where .= ' AND e.starts_at >= NOW()';
    }
    return com_all(
        "SELECT e.*, m.username, m.display_name,
            (SELECT COUNT(*) FROM mv_com_event_rsvps r WHERE r.event_id = e.id AND r.status = 'yes') AS yes_count,
            (SELECT COUNT(*) FROM mv_com_event_rsvps r WHERE r.event_id = e.id AND r.status = 'maybe') AS maybe_count
         FROM mv_com_events e JOIN mv_com_members m ON m.id = e.member_id
         WHERE {$where} ORDER BY e.starts_at ASC LIMIT {$limit}"
    );
}
function com_event_by_id(int $id): ?array
{
    return com_one(
        "SELECT e.*, m.username, m.display_name,
            (SELECT COUNT(*) FROM mv_com_event_rsvps r WHERE r.event_id = e.id AND r.status = 'yes') AS yes_count,
            (SELECT COUNT(*) FROM mv_com_event_rsvps r WHERE r.event_id = e.id AND r.status = 'maybe') AS maybe_count
         FROM mv_com_events e JOIN mv_com_members m ON m.id = e.member_id WHERE e.id = ?",
        [$id]
    );
}
function com_event_attendees(int $eventId, int $limit = 50): array
{
    $limit = max(1, min(100, $limit));
    return com_all(
        "SELECT m.id, m.username, m.display_name, m.level, r.status AS rsvp_status, r.created_at
         FROM mv_com_event_rsvps r JOIN mv_com_members m ON m.id = r.member_id
         WHERE r.event_id = ? AND r.status IN ('yes','maybe')
         ORDER BY FIELD(r.status,'yes','maybe'), r.id ASC LIMIT {$limit}",
        [$eventId]
    );
}
function com_member_rsvp(int $eventId, int $memberId): ?string
{
    $row = com_one(
        'SELECT status FROM mv_com_event_rsvps WHERE event_id = ? AND member_id = ?',
        [$eventId, $memberId]
    );
    return $row === null ? null : (string)$row['status'];
}
/* ---------- private messages (lite) ---------- */
function com_unread_count(int $memberId): int
{
    if (!table_exists('mv_com_messages')) { return 0; }
    return com_scalar(
        'SELECT COUNT(*) FROM mv_com_messages WHERE recipient_id = ? AND is_read = 0 AND deleted_by_recipient = 0',
        [$memberId]
    );
}
/** Conversation list: latest message per partner, with unread counts. */
function com_conversations(int $memberId): array
{
    return com_all(
        'SELECT partner_id, m.username, m.display_name,
                MAX(msg.id) AS last_id,
                (SELECT body FROM mv_com_messages WHERE id = MAX(msg.id)) AS last_body,
                (SELECT created_at FROM mv_com_messages WHERE id = MAX(msg.id)) AS last_at,
                SUM(CASE WHEN msg.recipient_id = ? AND msg.is_read = 0 THEN 1 ELSE 0 END) AS unread
         FROM (
            SELECT id, sender_id, recipient_id, is_read,
                   CASE WHEN sender_id = ? THEN recipient_id ELSE sender_id END AS partner_id
            FROM mv_com_messages
            WHERE (sender_id = ? AND deleted_by_sender = 0)
               OR (recipient_id = ? AND deleted_by_recipient = 0)
         ) msg
         JOIN mv_com_members m ON m.id = msg.partner_id
         GROUP BY partner_id, m.username, m.display_name
         ORDER BY last_id DESC',
        [$memberId, $memberId, $memberId, $memberId]
    );
}
/** Full thread with one partner; marks incoming messages read. */
function com_thread(int $memberId, int $partnerId, int $limit = 100): array
{
    $limit = max(1, min(200, $limit));
    $rows = com_all(
        "SELECT * FROM mv_com_messages
         WHERE ((sender_id = ? AND recipient_id = ? AND deleted_by_sender = 0)
             OR (sender_id = ? AND recipient_id = ? AND deleted_by_recipient = 0))
         ORDER BY id ASC LIMIT {$limit}",
        [$memberId, $partnerId, $partnerId, $memberId]
    );
    com_exec(
        'UPDATE mv_com_messages SET is_read = 1 WHERE sender_id = ? AND recipient_id = ? AND is_read = 0',
        [$partnerId, $memberId]
    );
    return $rows;
}
/* ---------- shared stats ---------- */
function com_community_stats(): array
{
    if (!com_tables_ready()) {
        return ['members' => 0, 'topics' => 0, 'posts' => 0, 'groups' => 0,
                'polls' => 0, 'events' => 0, 'active_24h' => 0];
    }
    return [
        'members' => com_scalar("SELECT COUNT(*) FROM mv_com_members WHERE status <> 'banned'"),
        'topics' => com_scalar("SELECT COUNT(*) FROM mv_com_topics WHERE status <> 'hidden'"),
        'posts' => com_scalar("SELECT COUNT(*) FROM mv_com_posts WHERE status <> 'hidden'"),
        'groups' => table_exists('mv_com_groups')
            ? com_scalar("SELECT COUNT(*) FROM mv_com_groups WHERE status <> 'hidden'") : 0,
        'polls' => table_exists('mv_com_polls')
            ? com_scalar("SELECT COUNT(*) FROM mv_com_polls WHERE status <> 'hidden'") : 0,
        'events' => table_exists('mv_com_events')
            ? com_scalar("SELECT COUNT(*) FROM mv_com_events WHERE status <> 'hidden' AND starts_at >= NOW()") : 0,
        'active_24h' => com_scalar(
            'SELECT COUNT(*) FROM mv_com_members WHERE last_seen_at > NOW() - INTERVAL 24 HOUR'
        ),
    ];
}
/** Pick a ku/ar/en column from a row with English fallback. */
function com_local(array $row, string $base, string $lang): string
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    if ($v === '') {
        $v = trim((string)($row[$base . '_en'] ?? ''));
    }
    if ($v === '') {
        $v = trim((string)($row[$base . '_ku'] ?? ''));
    }
    return $v;
}
/* =====================================================================
 * Layout (own layout — Living Eye black / red / silver, RTL aware)
 * ===================================================================== */
function com_lang(): array
{
    static $all = null;
    if ($all === null) {
        $all = require __DIR__ . '/lang.php';
    }
    $lang = function_exists('current_lang') ? current_lang() : 'ku';
    return [$lang, $all[$lang] ?? $all['en']];
}
/** Translate helper bound to a strings array. */
function com_t(array $t, string $key): string { return (string)($t[$key] ?? $key); }
function com_url(array $params = []): string
{
    $qs = http_build_query(array_filter($params, static fn($v) => $v !== null && $v !== ''));
    return 'index.php' . ($qs !== '' ? '?' . $qs : '');
}
function com_head(string $title, string $lang, array $t, ?array $member, int $unread = 0): void
{
    $dir = (function_exists('is_rtl') && is_rtl($lang)) ? 'rtl' : 'ltr';
    $nav = [
        ['home', com_t($t, 'forum')],
        ['leaderboard', com_t($t, 'leaderboard')],
        ['groups', com_t($t, 'groups')],
        ['polls', com_t($t, 'polls')],
        ['events', com_t($t, 'events')],
        ['members', com_t($t, 'members')],
    ];
    $view = (string)($_GET['view'] ?? 'home');
    ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e(com_t($t, 'title')) ?></title>
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="module.css">
</head>
<body>
<header class="com-header">
  <div class="com-wrap com-nav">
    <a class="com-brand" href="index.php"><span class="com-eye" aria-hidden="true"></span>MECHA<b>VISION</b>
      <small><?= e(com_t($t, 'title')) ?></small></a>
    <nav class="com-links" aria-label="Community">
      <?php foreach ($nav as [$v, $label]): ?>
        <a href="<?= e(com_url(['view' => $v, 'lang' => $lang])) ?>"
           class="<?= $view === $v ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php if ($member !== null): ?>
        <a href="<?= e(com_url(['view' => 'messages', 'lang' => $lang])) ?>"
           class="<?= $view === 'messages' ? 'on' : '' ?>"><?= e(com_t($t, 'messages')) ?>
          <?php if ($unread > 0): ?><span class="com-pill"><?= (int)$unread ?></span><?php endif; ?></a>
      <?php endif; ?>
    </nav>
    <div class="com-langs">
      <?php foreach (['ku' => 'کوردی', 'ar' => 'عربي', 'en' => 'EN'] as $code => $label): ?>
        <a href="<?= e(com_url(['view' => $view, 'lang' => $code])) ?>"
           class="<?= $lang === $code ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="com-auth">
      <?php if ($member !== null): ?>
        <a class="com-member-chip" href="<?= e(com_url(['view' => 'profile', 'lang' => $lang])) ?>">
          <span class="com-avatar" style="--hue:<?= com_avatar_hue((string)$member['username']) ?>"><?= e(com_initial((string)$member['display_name'])) ?></span>
          <span><?= e($member['display_name']) ?><small><?= (int)$member['points'] ?> <?= e(com_t($t, 'points')) ?> · <?= e(com_t($t, 'level')) ?> <?= (int)$member['level'] ?></small></span>
        </a>
        <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-inline-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="logout">
          <button type="submit" class="com-btn com-btn-ghost com-btn-sm"><?= e(com_t($t, 'logout')) ?></button>
        </form>
      <?php else: ?>
        <a class="com-btn com-btn-ghost com-btn-sm" href="<?= e(com_url(['view' => 'login', 'lang' => $lang])) ?>"><?= e(com_t($t, 'login')) ?></a>
        <a class="com-btn com-btn-red com-btn-sm" href="<?= e(com_url(['view' => 'register', 'lang' => $lang])) ?>"><?= e(com_t($t, 'register')) ?></a>
      <?php endif; ?>
    </div>
  </div>
</header>
<main class="com-wrap com-main">
<?php
    $flash = function_exists('take_flash') ? take_flash() : null;
    if ($flash !== null) {
        echo '<div class="com-alert ' . e($flash['type']) . '" role="status">' . e($flash['msg']) . '</div>';
    }
}
function com_foot(array $t): void
{
    ?>
</main>
<footer class="com-footer">
  <div class="com-wrap">
    <p><span class="com-eye sm" aria-hidden="true"></span> <?= e(com_t($t, 'footer')) ?></p>
    <p class="com-muted"><?= e(com_t($t, 'tagline')) ?> · <a href="../../index.php"><?= e(com_t($t, 'home')) ?></a></p>
  </div>
</footer>
<script src="module.js" defer></script>
</body>
</html>
<?php
}
/** Level progress bar + label block used on profiles and leaderboard. */
function com_level_bar(array $t, int $points): string
{
    $level = com_level_for_points($points);
    $progress = com_level_progress($points);
    $toNext = com_points_to_next_level($points);
    $html = '<div class="com-level"><div class="com-level-head"><span>'
        . e(com_t($t, 'level')) . ' ' . $level . ' · '
        . e(com_t($t, com_level_name_key($level))) . '</span><span class="com-muted">'
        . number_format($points) . ' ' . e(com_t($t, 'points'));
    if ($toNext > 0) {
        $html .= ' · ' . number_format($toNext) . ' ' . e(com_t($t, 'next_level'));
    }
    $html .= '</span></div><div class="com-bar" role="progressbar" aria-valuenow="' . $progress
        . '" aria-valuemin="0" aria-valuemax="100"><span style="width:' . $progress . '%"></span></div></div>';
    return $html;
}
/** Badge chips for a member (rows from com_member_badges()). */
function com_badge_chips(array $badges, string $lang): string
{
    if ($badges === []) { return ''; }
    $html = '<div class="com-badges">';
    foreach ($badges as $badge) {
        $name = com_local($badge, 'name', $lang);
        $desc = com_local($badge, 'description', $lang);
        $html .= '<span class="com-badge" title="' . e($desc) . '">'
            . e($badge['icon'] ?? '◉') . ' ' . e($name) . '</span>';
    }
    return $html . '</div>';
}
/* ---------- shared render blocks (index + admin) ---------- */
function com_member_link(array $row, string $lang): string
{
    $id = (int)($row['member_id'] ?? $row['id'] ?? 0);
    $name = (string)($row['display_name'] ?? $row['username'] ?? '');
    return '<a class="com-author" href="' . e(com_url(['view' => 'member', 'id' => $id, 'lang' => $lang])) . '">'
        . '<span class="com-avatar sm" style="--hue:' . com_avatar_hue((string)($row['username'] ?? $name)) . '">'
        . e(com_initial($name)) . '</span>' . e($name) . '</a>';
}
function com_topic_card(array $topic, string $lang, array $t): void
{
    $catName = com_local($topic, 'name', $lang);
    ?>
<article class="com-card com-topic-card">
  <div class="com-topic-main">
    <h3>
      <?php if (!empty($topic['is_pinned'])): ?><span class="com-tag pin">📌 <?= e(com_t($t, 'pinned')) ?></span><?php endif; ?>
      <?php if (($topic['status'] ?? '') === 'locked'): ?><span class="com-tag lock">🔒 <?= e(com_t($t, 'locked')) ?></span><?php endif; ?>
      <a href="<?= e(com_url(['view' => 'topic', 'id' => (int)$topic['id'], 'lang' => $lang])) ?>"><?= e($topic['title']) ?></a>
    </h3>
    <p class="com-muted"><?= e(com_excerpt((string)$topic['body'], 180)) ?></p>
    <p class="com-meta">
      <?= com_member_link($topic, $lang) ?>
      <span>· <?= e(com_t($t, 'level')) ?> <?= (int)($topic['member_level'] ?? 1) ?></span>
      <span>· <?= e(com_time_ago((string)$topic['last_post_at'], $lang)) ?></span>
      <a class="com-tag" href="<?= e(com_url(['view' => 'category', 'id' => (int)$topic['category_id'], 'lang' => $lang])) ?>"><?= e($catName) ?></a>
    </p>
  </div>
  <div class="com-topic-nums">
    <span><b><?= (int)($topic['reply_count'] ?? 0) ?></b><small><?= e(com_t($t, 'replies')) ?></small></span>
    <span><b><?= (int)($topic['views'] ?? 0) ?></b><small><?= e(com_t($t, 'views')) ?></small></span>
    <span><b><?= (int)($topic['like_count'] ?? 0) ?></b><small><?= e(com_t($t, 'likes')) ?></small></span>
  </div>
</article>
<?php
}
function com_poll_block(array $poll, ?array $member, string $lang, array $t, bool $compact = false): void
{
    $options = com_poll_options((int)$poll['id']);
    $results = com_poll_results($options);
    $myVote = $member !== null ? com_member_poll_vote((int)$poll['id'], (int)$member['id']) : null;
    $open = com_poll_is_open((string)$poll['status'], $poll['ends_at'] ?? null);
    ?>
<section class="com-card com-poll" data-poll>
  <h3><a href="<?= e(com_url(['view' => 'poll', 'id' => (int)$poll['id'], 'lang' => $lang])) ?>"><?= e($poll['question']) ?></a></h3>
  <p class="com-meta"><?= com_member_link($poll, $lang) ?>
    <span>· <?= (int)$results['total'] ?> <?= e(com_t($t, 'votes')) ?></span>
    <?php if (!$open): ?><span class="com-tag lock"><?= e(com_t($t, 'poll_closed')) ?></span><?php endif; ?>
    <?php if (!empty($poll['ends_at'])): ?><span>· <?= e(com_t($t, 'poll_ends')) ?> <?= e(date('Y-m-d H:i', strtotime((string)$poll['ends_at']))) ?></span><?php endif; ?>
  </p>
  <?php if ($member !== null && $open && $myVote === null && !$compact): ?>
    <form method="post" action="index.php?lang=<?= e($lang) ?>" class="com-poll-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="poll_vote">
      <input type="hidden" name="poll_id" value="<?= (int)$poll['id'] ?>">
      <?php foreach ($results['options'] as $opt): ?>
        <label class="com-poll-choice">
          <input type="radio" name="option_id" value="<?= (int)$opt['id'] ?>" required>
          <span><?= e($opt['label']) ?></span>
        </label>
      <?php endforeach; ?>
      <button type="submit" class="com-btn com-btn-red com-btn-sm"><?= e(com_t($t, 'vote')) ?></button>
    </form>
  <?php else: ?>
    <div class="com-poll-results">
      <?php foreach ($results['options'] as $opt): ?>
        <div class="com-poll-row <?= $opt['is_winner'] ? 'winner' : '' ?> <?= $myVote === $opt['id'] ? 'mine' : '' ?>">
          <div class="com-poll-label"><span><?= e($opt['label']) ?><?= $myVote === $opt['id'] ? ' ✓' : '' ?></span>
            <b data-poll-pct><?= e(number_format((float)$opt['percent'], 1)) ?>%</b></div>
          <div class="com-bar poll"><span data-poll-bar style="width:<?= e((string)$opt['percent']) ?>%"></span></div>
          <small class="com-muted"><?= (int)$opt['votes'] ?> <?= e(com_t($t, 'votes')) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($myVote !== null): ?><p class="com-muted">✓ <?= e(com_t($t, 'voted')) ?></p><?php endif; ?>
    <?php if ($member === null && $open): ?>
      <p><a class="com-btn com-btn-ghost com-btn-sm" href="<?= e(com_url(['view' => 'login', 'lang' => $lang])) ?>"><?= e(com_t($t, 'login')) ?></a></p>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php
}
function com_event_card(array $event, string $lang, array $t): void
{
    ?>
<article class="com-card com-event-card">
  <div class="com-event-date">
    <b><?= e(date('d', strtotime((string)$event['starts_at']))) ?></b>
    <small><?= e(date('M Y', strtotime((string)$event['starts_at']))) ?></small>
    <small><?= e(date('H:i', strtotime((string)$event['starts_at']))) ?></small>
  </div>
  <div>
    <h3><a href="<?= e(com_url(['view' => 'event', 'id' => (int)$event['id'], 'lang' => $lang])) ?>"><?= e($event['title']) ?></a></h3>
    <p class="com-muted"><?= e(com_excerpt((string)$event['description'], 160)) ?></p>
    <p class="com-meta">
      <?php if (!empty($event['location'])): ?><span>📍 <?= e($event['location']) ?></span><?php endif; ?>
      <span>· <?= (int)($event['yes_count'] ?? 0) ?> <?= e(com_t($t, 'attendees')) ?></span>
      <?php if ((int)($event['capacity'] ?? 0) > 0): ?>
        <span>· <?= e(com_t($t, 'capacity')) ?> <?= (int)$event['capacity'] ?></span>
      <?php endif; ?>
      <span>· <?= com_member_link($event, $lang) ?></span>
    </p>
  </div>
</article>
<?php
}
