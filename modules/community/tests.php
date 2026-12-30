<?php
/**
 * Mechavision Community — CLI tests for the pure logic in lib.php.
 * Usage:  php modules/community/tests.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}
require_once __DIR__ . '/lib.php';
$passed = 0;
$failed = 0;
$failures = [];
function check(string $name, bool $condition): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        echo "  ✓ {$name}\n";
    } else {
        $failed++;
        $failures[] = $name;
        echo "  ✗ {$name}\n";
    }
}
function checkEq(string $name, mixed $expected, mixed $actual): void
{
    check(
        $name . ' (expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true) . ')',
        $expected === $actual
    );
}
echo "Mechavision Community tests\n";
echo "\nPoints\n";
checkEq('topic award', 15, com_points_for('topic'));
checkEq('reply award', 5, com_points_for('reply'));
checkEq('register award', 10, com_points_for('register'));
checkEq('poll vote award', 2, com_points_for('poll_vote'));
checkEq('unknown action is 0', 0, com_points_for('does_not_exist'));
check('all awards are non-negative', array_reduce(
    ['register', 'topic', 'reply', 'group_post', 'poll_create', 'poll_vote',
     'event_rsvp', 'event_create', 'group_create', 'group_join',
     'like_received', 'daily_login', 'profile_done'],
    static fn($ok, $a) => $ok && com_points_for($a) > 0,
    true
));
echo "\nLevels\n";
checkEq('0 points = level 1', 1, com_level_for_points(0));
checkEq('negative points clamp to level 1', 1, com_level_for_points(-500));
checkEq('49 points still level 1', 1, com_level_for_points(49));
checkEq('50 points = level 2', 2, com_level_for_points(50));
checkEq('149 points = level 2', 2, com_level_for_points(149));
checkEq('150 points = level 3', 3, com_level_for_points(150));
checkEq('700 points = level 5', 5, com_level_for_points(700));
checkEq('8000 points = max level', com_max_level(), com_level_for_points(8000));
checkEq('huge points stay at max level', com_max_level(), com_level_for_points(999999));
checkEq('thresholds are strictly increasing', true, (function () {
    $prev = -1;
    foreach (com_level_thresholds() as $min) {
        if ($min <= $prev && $prev !== -1) return false;
        $prev = $min;
    }
    return true;
})());
checkEq('points to next from 0', 50, com_points_to_next_level(0));
checkEq('points to next from 40', 10, com_points_to_next_level(40));
checkEq('points to next at max level', 0, com_points_to_next_level(8000));
checkEq('progress at level floor', 0, com_level_progress(50));
checkEq('progress halfway through level 2', 50, com_level_progress(100));
checkEq('progress at max level', 100, com_level_progress(9000));
check('progress always within 0..100', (function () {
    foreach ([0, 10, 49, 50, 99, 150, 349, 700, 1999, 5000, 7999, 8000] as $p) {
        $v = com_level_progress($p);
        if ($v < 0 || $v > 100) return false;
    }
    return true;
})());
checkEq('level name key', 'level_name_3', com_level_name_key(3));
checkEq('level name key clamps high', 'level_name_' . com_max_level(), com_level_name_key(99));
checkEq('level name key clamps low', 'level_name_1', com_level_name_key(0));
echo "\nBadges\n";
checkEq('no activity earns nothing (late member)', [], com_earned_badges([
    'member_id' => 999, 'topics' => 0, 'replies' => 0, 'likes_received' => 0,
    'polls_voted' => 0, 'events_rsvp' => 0, 'groups_joined' => 0,
    'points' => 0, 'days_member' => 0,
]));
checkEq('first topic badge', ['first_topic'], com_earned_badges([
    'member_id' => 999, 'topics' => 1,
]));
check('early member badge for id <= 50',
    in_array('early_member', com_earned_badges(['member_id' => 50]), true));
check('no early member badge for id 51',
    !in_array('early_member', com_earned_badges(['member_id' => 51]), true));
check('no early member badge without id',
    !in_array('early_member', com_earned_badges([]), true));
$power = com_earned_badges([
    'member_id' => 1, 'topics' => 60, 'replies' => 150, 'likes_received' => 80,
    'polls_voted' => 20, 'events_rsvp' => 9, 'groups_joined' => 5,
    'points' => 3000, 'days_member' => 400,
]);
checkEq('power user earns every badge', count(com_badge_rules()), count($power));
check('badge thresholds are exact (24 replies, no reply_25)',
    !in_array('reply_25', com_earned_badges(['member_id' => 999, 'replies' => 24]), true));
check('badge thresholds are exact (25 replies earns reply_25)',
    in_array('reply_25', com_earned_badges(['member_id' => 999, 'replies' => 25]), true));
checkEq('new badges diff', ['b', 'c'], com_new_badges(['a', 'b', 'c'], ['a']));
checkEq('new badges empty when all held', [], com_new_badges(['a'], ['a', 'b']));
foreach (com_badge_rules() as $code => $rule) {
    check("badge {$code} has icon/metric/threshold",
        isset($rule['icon'], $rule['metric'], $rule['threshold']));
}
echo "\nPolls\n";
$empty = com_poll_results([
    ['id' => 1, 'label' => 'A', 'votes' => 0],
    ['id' => 2, 'label' => 'B', 'votes' => 0],
]);
checkEq('empty poll total', 0, $empty['total']);
checkEq('empty poll percent', 0.0, $empty['options'][0]['percent']);
checkEq('empty poll has no winner', false, $empty['options'][0]['is_winner']);
$poll = com_poll_results([
    ['id' => 1, 'label' => 'Robotics', 'votes' => 30],
    ['id' => 2, 'label' => 'Vision', 'votes' => 10],
    ['id' => 3, 'label' => 'Web', 'votes' => 10],
]);
checkEq('poll total', 50, $poll['total']);
checkEq('winner percent', 60.0, $poll['options'][0]['percent']);
checkEq('loser percent', 20.0, $poll['options'][1]['percent']);
checkEq('winner flagged', true, $poll['options'][0]['is_winner']);
checkEq('loser not flagged', false, $poll['options'][1]['is_winner']);
$sum = array_sum(array_column($poll['options'], 'percent'));
check('percents sum to ~100', abs($sum - 100.0) < 0.2);
$tie = com_poll_results([
    ['id' => 1, 'label' => 'A', 'votes' => 5],
    ['id' => 2, 'label' => 'B', 'votes' => 5],
]);
check('tie flags both winners',
    $tie['options'][0]['is_winner'] && $tie['options'][1]['is_winner']);
checkEq('negative votes clamp to 0', 0, com_poll_results([
    ['id' => 1, 'label' => 'A', 'votes' => -3],
])['total']);
checkEq('open poll, no deadline', true, com_poll_is_open('open', null, 1000));
checkEq('closed poll', false, com_poll_is_open('closed', null, 1000));
checkEq('hidden poll', false, com_poll_is_open('hidden', null, 1000));
checkEq('open poll before deadline', true,
    com_poll_is_open('open', '2030-01-01 00:00:00', strtotime('2029-01-01')));
checkEq('open poll after deadline', false,
    com_poll_is_open('open', '2020-01-01 00:00:00', strtotime('2021-01-01')));
checkEq('clean options trims/dedupes', ['Yes', 'No'],
    com_clean_poll_options([' Yes ', '', 'No', 'Yes', '  ']));
checkEq('clean options caps at 8', 8,
    count(com_clean_poll_options(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j'])));
echo "\nPasswords & validation\n";
$hash = com_hash_password('correct horse battery');
check('hash is not the plaintext', $hash !== 'correct horse battery');
check('hash verifies', com_verify_password('correct horse battery', $hash));
check('wrong password rejected', !com_verify_password('wrong password', $hash));
check('empty hash rejected', !com_verify_password('anything', ''));
check('two hashes of same password differ (salted)',
    com_hash_password('same-password') !== com_hash_password('same-password'));
check('fresh hash needs no rehash', !com_password_needs_rehash($hash));
check('valid username', com_valid_username('shada_2026'));
check('username too short', !com_valid_username('ab'));
check('username uppercase rejected (stored lowercase)', !com_valid_username('Shada'));
check('username with space rejected', !com_valid_username('sha da'));
check('username starting with underscore rejected', !com_valid_username('_shada'));
check('valid email', com_valid_email('member@example.com'));
check('invalid email', !com_valid_email('not-an-email'));
check('password 7 chars rejected', !com_valid_password('1234567'));
check('password 8 chars accepted', com_valid_password('12345678'));
checkEq('good registration has no errors', [],
    com_validate_registration('shada_2026', 'a@b.com', 'password1', 'password1'));
check('mismatched passwords flagged', in_array(
    'password_mismatch',
    com_validate_registration('shada_2026', 'a@b.com', 'password1', 'password2'),
    true
));
check('bad username flagged', in_array(
    'username_invalid',
    com_validate_registration('NO!', 'a@b.com', 'password1', 'password1'),
    true
));
echo "\nHelpers\n";
checkEq('slug basic', 'ai-vision-team', com_slug('AI Vision Team!'));
checkEq('slug collapses symbols', 'c-robotics', com_slug('C++ & Robotics'));
check('slug fallback non-empty', com_slug('!!!') !== '');
checkEq('excerpt short text untouched', 'hello', com_excerpt('hello', 160));
check('excerpt truncates with ellipsis',
    str_ends_with(com_excerpt(str_repeat('word ', 60), 50), '…'));
checkEq('initial from name', 'S', com_initial('shada'));
checkEq('initial fallback', '◉', com_initial(''));
$hue = com_avatar_hue('shada');
check('avatar hue in range', $hue >= 0 && $hue < 360);
checkEq('avatar hue deterministic', $hue, com_avatar_hue('SHADA'));
checkEq('rank medals', '🥇 1', com_rank_label(1));
checkEq('rank plain', '7', com_rank_label(7));
$now = strtotime('2026-12-30 12:00:00');
checkEq('time ago now (en)', 'just now', com_time_ago('2026-12-30 11:59:30', 'en', $now));
checkEq('time ago minutes (en)', '30 min ago', com_time_ago('2026-12-30 11:30:00', 'en', $now));
checkEq('time ago hours (en)', '5 h ago', com_time_ago('2026-12-30 07:00:00', 'en', $now));
checkEq('time ago days (en)', '3 d ago', com_time_ago('2026-12-27 12:00:00', 'en', $now));
checkEq('time ago old date', '2025-01-15', com_time_ago('2025-01-15 12:00:00', 'en', $now));
checkEq('time ago null', '', com_time_ago(null, 'en', $now));
check('time ago ku non-empty', com_time_ago('2026-12-30 11:00:00', 'ku', $now) !== '');
check('active member can post', com_can_post(['status' => 'active'], $now));
check('banned member cannot post', !com_can_post(['status' => 'banned'], $now));
check('muted member cannot post', !com_can_post([
    'status' => 'active', 'muted_until' => '2026-12-31 00:00:00',
], $now));
check('expired mute can post', com_can_post([
    'status' => 'active', 'muted_until' => '2026-12-29 00:00:00',
], $now));
checkEq('local picks ku', 'ناو', com_local(
    ['name_ku' => 'ناو', 'name_ar' => 'اسم', 'name_en' => 'Name'], 'name', 'ku'));
checkEq('local falls back to en', 'Name', com_local(
    ['name_ku' => '', 'name_ar' => '', 'name_en' => 'Name'], 'name', 'ku'));
checkEq('local falls back to ku', 'ناو', com_local(
    ['name_ku' => 'ناو', 'name_ar' => '', 'name_en' => ''], 'name', 'ar'));
echo "\nLanguages\n";
$langs = require __DIR__ . '/lang.php';
checkEq('three languages', ['ku', 'ar', 'en'], array_keys($langs));
$kuKeys = array_keys($langs['ku']);
check('at least 80 keys', count($kuKeys) >= 80);
checkEq('ar keys match ku', $kuKeys, array_keys($langs['ar']));
checkEq('en keys match ku', $kuKeys, array_keys($langs['en']));
foreach ($langs as $code => $strings) {
    $empty = array_filter($strings, static fn($v) => trim((string)$v) === '');
    check("{$code} has no empty strings", $empty === []);
}
for ($lvl = 1; $lvl <= com_max_level(); $lvl++) {
    check("level_name_{$lvl} exists in all languages",
        isset($langs['ku']["level_name_{$lvl}"],
              $langs['ar']["level_name_{$lvl}"],
              $langs['en']["level_name_{$lvl}"]));
}
echo "\nSchema\n";
$schema = (string)file_get_contents(__DIR__ . '/schema.sql');
foreach (com_table_names() as $table) {
    check("schema creates {$table}",
        str_contains($schema, "CREATE TABLE IF NOT EXISTS {$table}"));
}
check('schema uses utf8mb4_unicode_ci',
    substr_count($schema, 'utf8mb4_unicode_ci') >= count(com_table_names()));
check('schema seeds categories', str_contains($schema, "INSERT IGNORE INTO mv_com_categories"));
check('schema seeds badges', str_contains($schema, "INSERT IGNORE INTO mv_com_badges"));
check('schema seeds NO members', !str_contains($schema, 'INSERT IGNORE INTO mv_com_members')
    && !str_contains($schema, 'INSERT INTO mv_com_members'));
check('schema has no password values',
    !preg_match('/password_hash[^)]*VALUES/i', $schema));
foreach (array_keys(com_badge_rules()) as $code) {
    check("schema seeds badge {$code}", str_contains($schema, "'{$code}'"));
}
echo "\n----------------------------------------\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n";
    foreach ($failures as $name) {
        echo "  - {$name}\n";
    }
    exit(1);
}
echo "All community tests passed.\n";
exit(0);
