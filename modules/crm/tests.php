<?php
/**
 * Mechavision CRM — CLI tests. Run: php tests.php
 * Real assertions on the pure logic + file/schema/lang contracts.
 * Exit code 0 = all pass, 1 = a failure. No database needed.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
require_once __DIR__ . '/lib.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "PASS  {$name}\n";
    } else {
        $fail++;
        echo "FAIL  {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}
function eq(string $name, mixed $got, mixed $want): void
{
    check($name, $got === $want,
        'got ' . var_export($got, true) . ', want ' . var_export($want, true));
}
function near(string $name, float $got, float $want, float $eps = 0.01): void
{
    check($name, abs($got - $want) <= $eps, "got {$got}, want {$want}");
}

/* ---- stages ---- */
eq('7 stages', count(crm_stages()), 7);
eq('won probability', crm_stage_probability('won'), 100);
eq('lost probability', crm_stage_probability('lost'), 0);
check('proposal is open', crm_stage_is_open('proposal'));
check('won is closed', !crm_stage_is_open('won'));
eq('next after new', crm_next_stage('new'), 'contacted');
eq('next after negotiation', crm_next_stage('negotiation'), null);
eq('unknown stage prob', crm_stage_probability('nope'), 0);

/* ---- normalisation ---- */
eq('email normalised', crm_normalize_email('  A@B.COM '), 'a@b.com');
check('valid email', crm_valid_email('shada@mechavision.example'));
check('invalid email', !crm_valid_email('not-an-email'));
eq('iraqi phone to intl', crm_normalize_phone('0750 123 4567'), '+9647501234567');
eq('intl phone kept', crm_normalize_phone('+964 750-123-4567'), '+9647501234567');
check('empty phone allowed', crm_valid_phone(''));
check('short phone rejected', !crm_valid_phone('123'));
eq('whatsapp link', crm_whatsapp_link('07501234567'), 'https://wa.me/9647501234567');
eq('tags parsed+deduped', crm_parse_tags('Vision, VIP ,vision'), ['vision', 'vip']);
eq('money USD', crm_money(1234.5), '$1,234.50');
eq('quote number', crm_quote_number(7, 2026), 'MV-Q-2026-0007');

/* ---- validation ---- */
[$clean, $errors] = crm_validate_lead([
    'name' => 'Aram', 'email' => 'ARAM@Example.com', 'phone' => '07501234567',
    'project_type' => 'vision', 'budget' => '15000', 'timeline' => 'now',
    'source' => 'referral', 'consent' => 1,
]);
eq('valid lead: no errors', $errors, []);
eq('valid lead: email lowered', $clean['email'], 'aram@example.com');
eq('valid lead: budget float', $clean['budget'], 15000.0);
[, $bad] = crm_validate_lead(['name' => '', 'email' => 'x', 'consent' => 0]);
check('invalid lead flags name/email/consent',
    in_array('name', $bad, true) && in_array('email', $bad, true)
    && in_array('consent', $bad, true));
[$fallback] = crm_validate_lead(['name' => 'A', 'email' => 'a@b.co',
    'project_type' => 'hack', 'timeline' => 'whenever', 'consent' => 1]);
eq('unknown type falls back', $fallback['project_type'], 'other');
eq('unknown timeline falls back', $fallback['timeline'], 'later');

/* ---- scoring ---- */
$hot = ['budget' => 25000, 'timeline' => 'now', 'company' => 'Factory',
    'phone' => '+9647500000000', 'message' => str_repeat('detail ', 70),
    'employees' => 120, 'project_type' => 'vision', 'source' => 'referral',
    'returning' => true];
$hotScore = crm_score_lead($hot);
check('hot lead scores >= 90', $hotScore >= 90, "score {$hotScore}");
eq('hot grade', crm_score_grade($hotScore), 'hot');
$cold = ['budget' => 0, 'timeline' => 'later', 'company' => '', 'phone' => '',
    'message' => '', 'employees' => 0, 'project_type' => 'other', 'source' => 'social'];
check('cold lead scores < 10', crm_score_lead($cold) < 10);
eq('grade boundary 70', crm_score_grade(70), 'hot');
eq('grade boundary 69', crm_score_grade(69), 'warm');
eq('grade boundary 40', crm_score_grade(40), 'warm');
eq('grade boundary 39', crm_score_grade(39), 'cold');
$breakdown = crm_score_breakdown($hot);
eq('breakdown sums to score (capped)',
    crm_score_lead($hot), (int)min(100, array_sum($breakdown)));
eq('budget signal max', $breakdown['budget'], 30);
eq('hot response hours', crm_response_hours(90), 8);
eq('cold follow-up +7d', crm_suggest_follow_up(10, strtotime('2026-01-01')), '2026-01-08');
eq('decay 3 weeks = -6',
    crm_decayed_score(80, '2026-01-01', 'new', strtotime('2026-01-22')), 74);
eq('won lead does not decay',
    crm_decayed_score(80, '2025-01-01', 'won', strtotime('2026-01-01')), 80);

/* ---- pipeline math ---- */
$deals = [
    ['stage' => 'new', 'value' => 1000],                       // 10% -> 100
    ['stage' => 'proposal', 'value' => 10000],                 // 65% -> 6500
    ['stage' => 'negotiation', 'value' => 20000, 'probability' => 50], // override -> 10000
    ['stage' => 'won', 'value' => 40000],
    ['stage' => 'lost', 'value' => 500],
];
$pipe = crm_pipeline_math($deals);
near('open value', $pipe['open_value'], 31000);
near('weighted pipeline', $pipe['weighted'], 16600);
near('won value', $pipe['won_value'], 40000);
near('win rate 1/2', $pipe['win_rate'], 50.0);
near('forecast = weighted + won', $pipe['forecast'], 56600);
eq('open count', $pipe['open_count'], 3);
eq('stage count proposal', $pipe['stages']['proposal']['count'], 1);
$empty = crm_pipeline_math([]);
near('empty pipeline weighted', $empty['weighted'], 0);
near('empty win rate', $empty['win_rate'], 0);

/* ---- funnel ---- */
$funnel = crm_funnel(['new' => 40, 'contacted' => 20, 'qualified' => 10,
    'proposal' => 6, 'negotiation' => 3, 'won' => 1, 'lost' => 5]);
eq('funnel top reached', $funnel['rows'][0]['reached'], 80);
eq('funnel won reached', $funnel['rows'][5]['reached'], 1);
near('funnel overall %', $funnel['overall'], 1.3, 0.05);
eq('funnel lost counted', $funnel['lost'], 5);
check('weakest step found', $funnel['weakest'] !== null);
$f2 = crm_funnel(['new' => 0, 'won' => 10]);
near('funnel step with zero prev safe', $f2['rows'][1]['step'], 100.0);

/* ---- group stats ---- */
$src = crm_source_stats([
    ['source' => 'website', 'budget' => 100, 'stage' => 'won'],
    ['source' => 'website', 'budget' => 300, 'stage' => 'lost'],
    ['source' => 'referral', 'budget' => 900, 'stage' => 'new'],
]);
eq('source groups sorted by count', $src[0]['key'], 'website');
near('source win rate', $src[0]['win_rate'], 50.0);
near('source share', $src[0]['share'], 66.7, 0.05);
$dist = crm_score_distribution([['score' => 90], ['score' => 50], ['score' => 10]]);
eq('distribution hot/warm/cold', [$dist['hot'], $dist['warm'], $dist['cold']], [1, 1, 1]);
near('distribution avg', $dist['avg'], 50.0);
near('avg cycle days', crm_avg_cycle_days([
    ['stage' => 'won', 'created_at' => '2026-01-01', 'closed_at' => '2026-01-11'],
    ['stage' => 'new', 'created_at' => '2026-01-01', 'closed_at' => '2026-03-01'],
]), 10.0);

/* ---- quotations ---- */
$totals = crm_quotation_totals([
    ['description' => 'Camera', 'qty' => 6, 'unit_price' => 900],
    ['description' => 'PC', 'qty' => 1, 'unit_price' => 2800, 'discount_pct' => 10],
], 5, 0);
near('quote subtotal with line discount', $totals['subtotal'], 5400 + 2520);
near('quote discount 5%', $totals['discount'], 396.0);
near('quote total', $totals['total'], 7524.0);
$taxed = crm_quotation_totals([['qty' => 2, 'unit_price' => 100]], 0, 10);
near('quote tax 10%', $taxed['tax'], 20.0);
near('quote taxed total', $taxed['total'], 220.0);
$clamped = crm_quotation_totals([['qty' => -5, 'unit_price' => -100]], 500, 500);
near('negative/clamped quote is zero', $clamped['total'], 0.0);
$items = crm_items_from_post([
    'item_desc' => ['Camera', '', 'PC'], 'item_qty' => ['2', '1', '1'],
    'item_price' => ['900', '0', '2800'], 'item_disc' => ['0', '0', '5'],
]);
eq('builder drops blank rows', count($items), 2);
eq('builder keeps description', $items[0]['description'], 'Camera');
check('expired quote detected', crm_quote_is_expired(
    ['status' => 'sent', 'valid_until' => '2020-01-01'], strtotime('2026-01-01')));
check('accepted quote never expires', !crm_quote_is_expired(
    ['status' => 'accepted', 'valid_until' => '2020-01-01'], strtotime('2026-01-01')));
eq('effective status expired', crm_quote_effective_status(
    ['status' => 'sent', 'valid_until' => '2020-01-01'], strtotime('2026-01-01')), 'expired');

/* ---- segments ---- */
$contact = ['stage' => 'proposal', 'score' => 88, 'budget' => 15000,
    'city' => 'Erbil', 'project_type' => 'vision', 'tags' => ['factory', 'vip']];
check('rule gte', crm_rule_match($contact, ['field' => 'score', 'op' => 'gte', 'value' => '70']));
check('rule eq case-insensitive', crm_rule_match($contact, ['field' => 'city', 'op' => 'eq', 'value' => 'erbil']));
check('rule contains', crm_rule_match($contact, ['field' => 'city', 'op' => 'contains', 'value' => 'rb']));
check('rule has_tag', crm_rule_match($contact, ['field' => 'tags', 'op' => 'has_tag', 'value' => 'vip']));
check('rule not_has_tag', crm_rule_match($contact, ['field' => 'tags', 'op' => 'not_has_tag', 'value' => 'school']));
check('rule in list', crm_rule_match($contact, ['field' => 'stage', 'op' => 'in', 'value' => 'proposal,negotiation']));
check('rule empty', crm_rule_match(['company' => ''], ['field' => 'company', 'op' => 'empty', 'value' => '']));
$rules = [['field' => 'score', 'op' => 'gte', 'value' => '70'],
          ['field' => 'tags', 'op' => 'has_tag', 'value' => 'factory']];
check('segment AND match', crm_segment_match($contact, $rules));
check('segment AND reject', !crm_segment_match(
    array_merge($contact, ['score' => 10]), $rules));
eq('segment filter count', count(crm_segment_filter(
    [$contact, array_merge($contact, ['score' => 5])], $rules)), 1);
eq('empty rules match everyone', crm_segment_match($contact, []), true);
eq('rules json decoded', count(crm_segment_rules(json_encode($rules))), 2);
eq('bad rules json safe', crm_segment_rules('{broken'), []);
check('rule_from_input valid', crm_rule_from_input('score', 'gte', '70') !== null);
eq('rule_from_input rejects field', crm_rule_from_input('password', 'eq', 'x'), null);
eq('rule_from_input needs value', crm_rule_from_input('score', 'gte', ''), null);

/* ---- campaigns & follow-ups ---- */
$camp = crm_campaign_stats(100, 40, 10, 5, 1);
eq('campaign delivered', $camp['delivered'], 95);
near('campaign open rate', $camp['open_rate'], 42.1, 0.05);
near('campaign click-to-open', $camp['click_to_open'], 25.0);
near('campaign zero-safe', crm_campaign_stats(0, 0, 0, 0, 0)['open_rate'], 0);
$now = strtotime('2026-06-15 12:00:00');
eq('bucket overdue', crm_followup_bucket('2026-06-14', $now), 'overdue');
eq('bucket today', crm_followup_bucket('2026-06-15', $now), 'today');
eq('bucket tomorrow', crm_followup_bucket('2026-06-16', $now), 'tomorrow');
eq('bucket week', crm_followup_bucket('2026-06-20', $now), 'week');
eq('bucket none', crm_followup_bucket(null, $now), 'none');
check('overdue open only', crm_is_overdue('2026-06-01', 'open', $now)
    && !crm_is_overdue('2026-06-01', 'done', $now));
$sorted = crm_sort_by_due([
    ['due_at' => '2026-06-20'], ['due_at' => '2026-06-01'], ['due_at' => '2026-06-15'],
], $now);
eq('sort puts overdue first', $sorted[0]['due_at'], '2026-06-01');
eq('age bucket fresh', crm_lead_age_bucket('2026-06-14', $now), 'fresh');
eq('age bucket dormant', crm_lead_age_bucket('2025-01-01', $now), 'dormant');
$timeline = crm_merge_timeline(
    [['created_at' => '2026-01-02', 'type' => 'call', 'title' => 'Call']],
    [['id' => 3, 'created_at' => '2026-01-03', 'total' => 500, 'currency' => 'USD', 'status' => 'sent']],
    [['created_at' => '2026-01-01', 'title' => 'Deal', 'stage' => 'new']]
);
eq('timeline newest first', $timeline[0]['type'], 'quote');
eq('timeline merges all', count($timeline), 3);

/* ---- contracts: lang parity, schema, files, no passwords ---- */
$lang = require __DIR__ . '/lang.php';
foreach (['ku', 'ar', 'en'] as $code) {
    check("lang {$code} has 80+ keys", count($lang[$code] ?? []) >= 80,
        (string)count($lang[$code] ?? []));
}
eq('lang key parity ku=en', array_keys($lang['ku']), array_keys($lang['en']));
eq('lang key parity ar=en', array_keys($lang['ar']), array_keys($lang['en']));
$schema = (string)file_get_contents(__DIR__ . '/schema.sql');
foreach (crm_tables() as $table) {
    check("schema creates {$table}",
        str_contains($schema, 'CREATE TABLE IF NOT EXISTS ' . $table));
}
check('schema InnoDB utf8mb4', str_contains($schema, 'ENGINE=InnoDB')
    && str_contains($schema, 'utf8mb4_unicode_ci'));
check('schema has no password column', !preg_match('/^\\s*password\\s+/mi', $schema));
foreach (['index.php', 'admin.php', 'lib.php', 'lang.php', 'module.css',
          'module.js', 'schema.sql', 'README.md'] as $file) {
    check("file exists {$file}", is_file(__DIR__ . '/' . $file));
}
$admin = (string)file_get_contents(__DIR__ . '/admin.php');
check('admin checks session', str_contains($admin, "\$_SESSION['admin_id']"));
check('admin redirects to login', str_contains($admin, '../../admin/login.php'));
check('admin CSRF on POST', str_contains($admin, 'csrf_check()'));
$index = (string)file_get_contents(__DIR__ . '/index.php');
check('public CSRF on POST', str_contains($index, 'csrf_check()'));
check('public honeypot', str_contains($index, "name=\"website\""));
foreach (['index.php', 'admin.php', 'lib.php'] as $file) {
    $src = (string)file_get_contents(__DIR__ . '/' . $file);
    check("{$file}: no raw query interpolation of POST",
        !preg_match('/query\s*\([^)]*\$_(POST|GET)/', $src));
}

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
