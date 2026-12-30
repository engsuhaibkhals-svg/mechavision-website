<?php
/**
 * Mechavision Support — CLI tests for the pure functions in lib.php.
 *
 * Run:  php tests.php
 * Exit code 0 = all passed, 1 = at least one failure.
 * No database, no web server, no config needed: lib.php keeps DB access
 * disabled under CLI unless $GLOBALS['sup_db_enabled'] is set.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/lib.php';
$passed = 0;
$failed = 0;
function check(string $name, bool $cond): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  ok   $name\n";
    } else {
        $failed++;
        echo "  FAIL $name\n";
    }
}
function check_eq(string $name, $expected, $actual): void
{
    $same = $expected === $actual;
    if (!$same) {
        echo '       expected: ' . var_export($expected, true) . "\n";
        echo '       actual:   ' . var_export($actual, true) . "\n";
    }
    check($name, $same);
}
echo "Priority matrix\n";
check_eq('high x high = critical', 'critical', sup_priority_matrix('high', 'high'));
check_eq('high x medium = high', 'high', sup_priority_matrix('high', 'medium'));
check_eq('medium x high = high', 'high', sup_priority_matrix('medium', 'high'));
check_eq('medium x medium = medium', 'medium', sup_priority_matrix('medium', 'medium'));
check_eq('low x high = medium', 'medium', sup_priority_matrix('low', 'high'));
check_eq('high x low = medium', 'medium', sup_priority_matrix('high', 'low'));
check_eq('low x low = low', 'low', sup_priority_matrix('low', 'low'));
check_eq('low x medium = low', 'low', sup_priority_matrix('low', 'medium'));
check_eq('medium x low = low', 'low', sup_priority_matrix('medium', 'low'));
check_eq('garbage input falls back to medium', 'medium', sup_priority_matrix('x', 'y'));
check('critical outweighs low', sup_priority_weight('critical') > sup_priority_weight('low'));
echo "Status transitions\n";
check('new -> open allowed', sup_can_transition('new', 'open'));
check('open -> resolved allowed', sup_can_transition('open', 'resolved'));
check('resolved -> open (reopen) allowed', sup_can_transition('resolved', 'open'));
check('closed -> resolved not allowed', !sup_can_transition('closed', 'resolved'));
check('closed -> open allowed', sup_can_transition('closed', 'open'));
check('same status is a no-op', sup_can_transition('open', 'open'));
check('unknown status has no transitions', sup_allowed_transitions('bogus') === []);
check('new is open', sup_is_open_status('new'));
check('resolved is not open', !sup_is_open_status('resolved'));
echo "Ticket codes\n";
$seq = [0, 1, 2, 3, 4, 5];
$i = 0;
$code = sup_ticket_code(2026, static function () use (&$i, $seq): int {
    return $seq[$i++ % count($seq)];
});
check('generated code has MV-YYYY-XXXXXX-C shape',
    preg_match('/^MV-2026-[A-Z0-9]{6}-\d$/', $code) === 1);
check('generated code validates', sup_ticket_code_valid($code));
check('seeded demo code validates', sup_ticket_code_valid('MV-2026-DEMO01-9'));
check('wrong check digit rejected', !sup_ticket_code_valid('MV-2026-DEMO01-3'));
check('lowercase + spaces normalised', sup_ticket_code_valid(' mv-2026-demo01-9 '));
check('missing MV- prefix normalised', sup_normalise_code('2026-DEMO01-9') === 'MV-2026-DEMO01-9');
check('garbage code rejected', !sup_ticket_code_valid('hello'));
check('empty code rejected', !sup_ticket_code_valid(''));
$random = sup_ticket_code();
check('random code validates', sup_ticket_code_valid($random));
check('alphabet has no look-alikes',
    !str_contains(SUP_CODE_ALPHABET, '0') && !str_contains(SUP_CODE_ALPHABET, 'O')
    && !str_contains(SUP_CODE_ALPHABET, '1') && !str_contains(SUP_CODE_ALPHABET, 'I'));
echo "SLA due dates (wall clock)\n";
$created = strtotime('2026-12-28 10:00:00'); // Monday
$policy = ['first' => 60, 'resolution' => 240, 'business' => 0];
check_eq('first response +60m', '2026-12-28 11:00:00',
    date('Y-m-d H:i:s', sup_sla_due($created, $policy, 'first')));
check_eq('resolution +240m', '2026-12-28 14:00:00',
    date('Y-m-d H:i:s', sup_sla_due($created, $policy, 'resolution')));
$dues = sup_sla_dues($created, $policy);
check_eq('dues array keys', ['first_response_due', 'resolution_due'], array_keys($dues));
echo "SLA due dates (business hours Sun-Thu 09:00-17:00)\n";
// 2026-12-31 is a Thursday; 2027-01-01 Fri, 01-02 Sat, 01-03 Sun.
$thu1630 = strtotime('2026-12-31 16:30:00');
check('2026-12-31 is Thursday', date('D', $thu1630) === 'Thu');
check_eq('Thu 16:30 + 60 biz min = Sun 09:30', '2027-01-03 09:30:00',
    date('Y-m-d H:i:s', sup_add_business_minutes($thu1630, 60)));
check_eq('Thu 16:30 + 30 biz min = Thu 17:00', '2026-12-31 17:00:00',
    date('Y-m-d H:i:s', sup_add_business_minutes($thu1630, 30)));
$fri = strtotime('2027-01-01 12:00:00');
check_eq('Friday start rolls to Sunday opening', '2027-01-03 10:00:00',
    date('Y-m-d H:i:s', sup_add_business_minutes($fri, 60)));
$early = strtotime('2026-12-28 07:00:00'); // Monday before opening
check_eq('before opening starts at 09:00', '2026-12-28 10:00:00',
    date('Y-m-d H:i:s', sup_add_business_minutes($early, 60)));
$mon9 = strtotime('2026-12-28 09:00:00');
check_eq('full business day = 480 min to 17:00', '2026-12-28 17:00:00',
    date('Y-m-d H:i:s', sup_add_business_minutes($mon9, 480)));
check_eq('zero minutes is identity', $mon9, sup_add_business_minutes($mon9, 0));
check('Sunday is a business day', sup_is_business_day(strtotime('2027-01-03 10:00:00')));
check('Friday is weekend', !sup_is_business_day($fri));
check('Saturday is weekend', !sup_is_business_day(strtotime('2027-01-02 10:00:00')));
echo "SLA state / breach calculation\n";
$now = strtotime('2026-12-28 12:00:00');
$s = sup_sla_state('2026-12-28 14:00:00', null, '2026-12-28 10:00:00', $now);
check_eq('half consumed = ok', 'ok', $s['state']);
check_eq('seconds left', 7200, $s['seconds_left']);
check('percent ~50', abs($s['percent'] - 50.0) < 0.01);
$s = sup_sla_state('2026-12-28 12:30:00', null, '2026-12-28 10:00:00', $now);
check_eq('>=75% consumed = warning', 'warning', $s['state']);
$s = sup_sla_state('2026-12-28 11:00:00', null, '2026-12-28 10:00:00', $now);
check_eq('past due unmet = breached', 'breached', $s['state']);
check_eq('breached seconds_left negative', -3600, $s['seconds_left']);
$s = sup_sla_state('2026-12-28 11:00:00', '2026-12-28 10:30:00', '2026-12-28 10:00:00', $now);
check_eq('met in time', 'met', $s['state']);
$s = sup_sla_state('2026-12-28 11:00:00', '2026-12-28 11:30:00', '2026-12-28 10:00:00', $now);
check_eq('met late', 'met_late', $s['state']);
$s = sup_sla_state(null, null, null, $now);
check_eq('no due date = none', 'none', $s['state']);
$s = sup_sla_state('2026-12-28 11:00:00', null, null, $now);
check_eq('breach without created_at still detected', 'breached', $s['state']);
echo "Ticket SLA combination\n";
$ticket = [
    'status' => 'open', 'priority' => 'high',
    'created_at' => '2026-12-28 10:00:00',
    'first_response_due' => '2026-12-28 11:00:00', 'first_responded_at' => null,
    'resolution_due' => '2026-12-28 18:00:00', 'resolved_at' => null,
];
check_eq('unanswered past first-response = breached', 'breached',
    sup_ticket_sla($ticket, $now)['worst']);
$ticket['first_responded_at'] = '2026-12-28 10:30:00';
check_eq('answered in time, resolution ok', 'ok', sup_ticket_sla($ticket, $now)['worst']);
$ticket['status'] = 'resolved';
$ticket['resolved_at'] = '2026-12-28 11:30:00';
check_eq('resolved ticket worst = met', 'met', sup_ticket_sla($ticket, $now)['worst']);
$ticket['resolved_at'] = '2026-12-28 19:00:00';
check_eq('resolved late = met_late, not breached', 'met_late',
    sup_ticket_sla($ticket, $now)['worst']);
echo "Queue ordering\n";
$base = [
    'status' => 'open', 'agent_id' => 1,
    'created_at' => '2026-12-28 10:00:00',
    'first_response_due' => '2026-12-28 11:00:00', 'first_responded_at' => '2026-12-28 10:30:00',
    'resolution_due' => '2026-12-29 10:00:00', 'resolved_at' => null,
];
$low = array_merge($base, ['id' => 1, 'priority' => 'low']);
$critical = array_merge($base, ['id' => 2, 'priority' => 'critical']);
$breachedLow = array_merge($base, ['id' => 3, 'priority' => 'low',
    'first_responded_at' => null, 'resolution_due' => '2026-12-28 11:00:00']);
$sorted = sup_sort_queue([$low, $critical, $breachedLow], $now);
check_eq('breached first, then critical, then low', [3, 2, 1],
    array_map(static fn($r) => $r['id'], $sorted));
check('unassigned scores higher than assigned',
    sup_queue_score(array_merge($base, ['id' => 9, 'priority' => 'medium', 'agent_id' => null]), $now)
    > sup_queue_score(array_merge($base, ['id' => 9, 'priority' => 'medium']), $now));
echo "Satisfaction\n";
$sat = sup_satisfaction([5, 4, 5, 3, 1]);
check_eq('count', 5, $sat['count']);
check_eq('avg', 3.6, $sat['avg']);
check_eq('csat % >=4', 60.0, $sat['csat']);
check_eq('distribution', [1 => 1, 2 => 0, 3 => 1, 4 => 1, 5 => 2], $sat['distribution']);
$sat = sup_satisfaction([]);
check_eq('empty avg is 0', 0.0, $sat['avg']);
check_eq('empty csat is 0', 0.0, $sat['csat']);
$sat = sup_satisfaction([5, 5, 9, 0, -1]);
check_eq('out-of-range scores ignored', 2, $sat['count']);
check_eq('stars', '★★★☆☆', sup_stars(3));
check_eq('stars clamp high', '★★★★★', sup_stars(9));
echo "Agent assignment\n";
$agents = [
    ['id' => 1, 'department_id' => 2, 'is_online' => 1, 'is_active' => 1, 'max_open' => 10, 'open_count' => 0],
    ['id' => 2, 'department_id' => 1, 'is_online' => 1, 'is_active' => 1, 'max_open' => 10, 'open_count' => 5],
    ['id' => 3, 'department_id' => 1, 'is_online' => 0, 'is_active' => 1, 'max_open' => 10, 'open_count' => 0],
    ['id' => 4, 'department_id' => 1, 'is_online' => 1, 'is_active' => 0, 'max_open' => 10, 'open_count' => 0],
];
check_eq('department match + online wins over idle other-dept', 2, sup_pick_agent($agents, 1));
check_eq('no department: online least loaded', 1, sup_pick_agent($agents, null));
$full = [
    ['id' => 1, 'department_id' => 1, 'is_online' => 1, 'is_active' => 1, 'max_open' => 2, 'open_count' => 2],
];
check_eq('agent at max_open is skipped', null, sup_pick_agent($full, 1));
check_eq('no agents = null', null, sup_pick_agent([], 1));
$ratio = [
    ['id' => 1, 'department_id' => 1, 'is_online' => 1, 'is_active' => 1, 'max_open' => 10, 'open_count' => 5],
    ['id' => 2, 'department_id' => 1, 'is_online' => 1, 'is_active' => 1, 'max_open' => 4, 'open_count' => 1],
];
check_eq('load ratio beats raw count', 2, sup_pick_agent($ratio, 1));
echo "Canned replies\n";
check_eq('placeholders replaced', 'Hello Sara, ticket MV-1 by Agent',
    sup_render_canned('Hello {{name}}, ticket {{code}} by {{agent}}',
        ['name' => 'Sara', 'code' => 'MV-1', 'agent' => 'Agent']));
check_eq('missing placeholder becomes empty', 'Hello',
    sup_render_canned('Hello {{name}}', []));
echo "Knowledge suggestions\n";
$kb = [
    ['id' => 1, 'is_active' => 1, 'question_en' => 'How long does a website take?',
     'answer_en' => 'One to three weeks.', 'keywords' => 'website duration'],
    ['id' => 2, 'is_active' => 1, 'question_en' => 'How do I pay an invoice?',
     'answer_en' => 'Open a billing ticket.', 'keywords' => 'pay invoice billing'],
    ['id' => 3, 'is_active' => 0, 'question_en' => 'Website secret',
     'answer_en' => 'Hidden.', 'keywords' => 'website'],
];
$ranked = sup_kb_rank($kb, 'website take how long', 'en');
check('website question ranked first', ($ranked[0]['id'] ?? 0) === 1);
check('inactive article excluded',
    !in_array(3, array_map(static fn($r) => $r['id'], $ranked), true));
$ranked = sup_kb_rank($kb, 'pay invoice', 'en');
check_eq('invoice question found', 2, $ranked[0]['id'] ?? 0);
check_eq('no match = empty', [], sup_kb_rank($kb, 'spaceship banana', 'en'));
check_eq('empty query = empty', [], sup_kb_rank($kb, '', 'en'));
$ranked = sup_kb_rank($kb, 'webs', 'en');
check('prefix match while typing works', ($ranked[0]['id'] ?? 0) === 1);
check('tokens drop stopwords', !in_array('the', sup_tokens('the website'), true));
echo "Chat queue maths\n";
$waiting = [
    ['id' => 10, 'status' => 'waiting', 'created_at' => '2026-12-28 10:00:00'],
    ['id' => 11, 'status' => 'waiting', 'created_at' => '2026-12-28 10:01:00'],
    ['id' => 12, 'status' => 'waiting', 'created_at' => '2026-12-28 10:02:00'],
    ['id' => 13, 'status' => 'active',  'created_at' => '2026-12-28 09:59:00'],
];
$info = sup_chat_queue_info($waiting, 11, 1, 6);
check_eq('position is 1-based among waiting', 2, $info['position']);
check_eq('ahead count', 1, $info['ahead']);
check_eq('wait estimate with 1 agent', 12, $info['wait_minutes']);
$info = sup_chat_queue_info($waiting, 12, 2, 6);
check_eq('two agents halve the wait', 12, $info['wait_minutes']);
check_eq('active session has no position', 0,
    sup_chat_queue_info($waiting, 13)['position']);
check('stale chat detected', sup_chat_is_stale(
    ['status' => 'waiting', 'last_visitor_at' => '2026-12-28 10:00:00'],
    strtotime('2026-12-28 10:20:00')));
check('fresh chat not stale', !sup_chat_is_stale(
    ['status' => 'active', 'last_visitor_at' => '2026-12-28 10:00:00'],
    strtotime('2026-12-28 10:05:00')));
check('ended chat never stale', !sup_chat_is_stale(
    ['status' => 'ended', 'last_visitor_at' => '2026-12-28 10:00:00'],
    strtotime('2026-12-29 10:00:00')));
echo "Validation & formatting\n";
check('valid email', sup_valid_email('a@b.com'));
check('invalid email', !sup_valid_email('not-an-email'));
check('empty email invalid', !sup_valid_email(''));
check('phone optional', sup_valid_phone(''));
check('phone with + and spaces', sup_valid_phone('+964 750 123 4567'));
check('phone too short', !sup_valid_phone('123'));
check_eq('mask email', 's***@example.com', sup_mask_email('sara@example.com'));
check_eq('slug', 'technical-support', sup_slug('Technical Support!'));
check_eq('duration minutes', '45m', sup_format_duration(2700));
check_eq('duration hours', '2h 30m', sup_format_duration(9000));
check_eq('duration days', '2d 3h', sup_format_duration(2 * 86400 + 3 * 3600));
check_eq('field fallback to english', 'Hello',
    sup_field(['name_en' => 'Hello', 'name_ku' => ''], 'name', 'ku'));
check_eq('field picks kurdish', 'سڵاو',
    sup_field(['name_en' => 'Hello', 'name_ku' => 'سڵاو'], 'name', 'ku'));
check_eq('clean collapses whitespace', 'a b c', sup_clean("  a\n b\t c "));
check_eq('paginate clamps page', [3, 20, 3], sup_paginate(25, 10, 99));
check('rate limit allows under max', sup_rate_allowed([100, 110], 3, 60, 120));
check('rate limit blocks at max', !sup_rate_allowed([100, 110, 115], 3, 60, 120));
check('rate limit ignores old hits', sup_rate_allowed([10, 20, 30], 3, 60, 1000));
echo "Statistics aggregation\n";
$rows = [
    ['status' => 'open', 'priority' => 'high', 'department_id' => 1, 'agent_id' => null,
     'created_at' => '2026-12-28 09:00:00', 'first_response_due' => '2026-12-28 10:00:00',
     'first_responded_at' => null, 'resolution_due' => '2026-12-28 17:00:00',
     'resolved_at' => null, 'rating_score' => null],
    ['status' => 'resolved', 'priority' => 'low', 'department_id' => 2, 'agent_id' => 1,
     'created_at' => '2026-12-27 09:00:00', 'first_response_due' => '2026-12-27 17:00:00',
     'first_responded_at' => '2026-12-27 10:00:00', 'resolution_due' => '2026-12-30 09:00:00',
     'resolved_at' => '2026-12-27 15:00:00', 'rating_score' => 5],
    ['status' => 'closed', 'priority' => 'low', 'department_id' => 2, 'agent_id' => 1,
     'created_at' => '2026-12-20 09:00:00', 'first_response_due' => '2026-12-20 17:00:00',
     'first_responded_at' => '2026-12-20 11:00:00', 'resolution_due' => '2026-12-23 09:00:00',
     'resolved_at' => '2026-12-21 09:00:00', 'rating_score' => 4],
];
$stats = sup_stats($rows, $now);
check_eq('total', 3, $stats['total']);
check_eq('open count', 1, $stats['open']);
check_eq('breached open count', 1, $stats['breached']);
check_eq('unassigned count', 1, $stats['unassigned']);
check_eq('today count', 1, $stats['today']);
check_eq('by priority low', 2, $stats['by_priority']['low']);
check_eq('by department', [1 => 1, 2 => 2], $stats['by_department']);
check_eq('avg first response minutes', 90.0, $stats['avg_first_response_minutes']);
check_eq('csat from rows', 100.0, $stats['satisfaction']['csat']);
check_eq('empty stats are zeroed', 0, sup_stats([])['total']);
echo "Language file\n";
$L = require __DIR__ . '/lang.php';
check('three languages present', isset($L['ku'], $L['ar'], $L['en']));
check('at least 80 keys', count($L['en']) >= 80);
check('key sets identical across languages',
    array_keys($L['en']) === array_keys($L['ku'])
    && array_keys($L['en']) === array_keys($L['ar']));
$empty = 0;
foreach ($L as $strings) {
    foreach ($strings as $v) {
        if (trim($v) === '') $empty++;
    }
}
check_eq('no empty translations', 0, $empty);
echo "DB layer stays off under CLI\n";
check_eq('sup_db null in tests', null, sup_db());
check_eq('sup_installed false without DB', false, sup_installed());
check_eq('sup_departments empty without DB', [], sup_departments());
check_eq('sla policy falls back to defaults', 15, sup_sla_policy('critical')['first']);
check_eq('kb search empty without DB', [], sup_kb_search('website', 'en'));
echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
