<?php
/**
 * Mechavision content module — CLI tests for lib.php pure helpers.
 * Run: php tests.php   (exit 0 = all pass, 1 = failures)
 * No DB needed: DB helpers must degrade gracefully without tables.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/lib.php';
$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  ok   $name\n";
    } else {
        $fail++;
        echo "  FAIL $name" . ($extra !== '' ? " — $extra" : '') . "\n";
    }
}
function eq(string $name, $got, $want): void
{
    check($name, $got === $want,
        'got ' . var_export($got, true) . ' want ' . var_export($want, true));
}
echo "Slugify (ku/ar/en)\n";
eq('english slug', cnt_slugify('AI Vision 2026!'), 'ai-vision-2026');
eq('kurdish slug is ascii', cnt_is_slug(cnt_slugify('چاوە زیندووەکە')), true);
check('kurdish slug non-empty', strlen(cnt_slugify('میکافیژن ڕۆبۆتیک')) > 3,
    cnt_slugify('میکافیژن ڕۆبۆتیک'));
eq('arabic slug is ascii', cnt_is_slug(cnt_slugify('رؤية حاسوبية ذكية')), true);
check('arabic digits mapped', str_contains(cnt_slugify('عام ٢٠٢٦'), '2026'),
    cnt_slugify('عام ٢٠٢٦'));
check('empty slug falls back', str_starts_with(cnt_slugify('   '), 'post-'));
check('slug length capped', strlen(cnt_slugify(str_repeat('word ', 60))) <= 120);
eq('accents folded', cnt_slugify('Café Über'), 'cafe-uber');
echo "Text metrics\n";
eq('word count en', cnt_word_count('We build machines that see'), 5);
eq('word count ku', cnt_word_count('ئێمە ئامێر دروست دەکەین'), 4);
eq('word count strips tags', cnt_word_count('<p>Hello <b>world</b></p>'), 2);
eq('reading minutes min 1', cnt_reading_minutes('short', 'en'), 1);
check('reading minutes en 400w = 2',
    cnt_reading_minutes(str_repeat('word ', 400), 'en') === 2);
check('reading minutes ku slower',
    cnt_reading_minutes(str_repeat('وشە ', 400), 'ku') === 3);
$ex = cnt_excerpt(str_repeat('Mechavision sees the world. ', 20), 60);
check('excerpt cut with ellipsis', str_ends_with($ex, '…') && mb_strlen($ex) <= 61, $ex);
eq('excerpt short untouched', cnt_excerpt('hello world', 60), 'hello world');
eq('sentences', cnt_sentence_count('One. Two! Three?'), 3);
echo "Safe HTML\n";
$dirty = '<p onclick="x()">Hi <script>alert(1)</script>'
    . '<a href="javascript:alert(1)">bad</a> '
    . '<a href="https://example.com">good</a> <strong>bold</strong></p>';
$clean = cnt_sanitize_html($dirty);
check('script removed', !str_contains($clean, 'alert(1)</script>')
    && !str_contains($clean, '<script'), $clean);
check('event handler removed', !str_contains($clean, 'onclick'), $clean);
check('javascript href removed', !str_contains($clean, 'javascript:'), $clean);
check('https link kept with noopener',
    str_contains($clean, 'href="https://example.com"')
    && str_contains($clean, 'rel="noopener"'), $clean);
check('strong kept', str_contains($clean, '<strong>bold</strong>'), $clean);
check('iframe removed',
    !str_contains(cnt_sanitize_html('<iframe src="https://evil"></iframe>ok'), 'iframe'));
eq('safe url https', cnt_safe_url('https://example.com/x'), true);
eq('safe url local', cnt_safe_url('/blog/post'), true);
eq('unsafe url js', cnt_safe_url('javascript:alert(1)'), false);
eq('unsafe url protocol-relative', cnt_safe_url('//evil.com'), false);
check('plain body paragraphs',
    str_contains(cnt_render_body("One\n\nTwo"), '<p>One</p>'));
check('comment escaped',
    str_contains(cnt_render_comment('<b>x</b>'), '&lt;b&gt;'));
echo "SEO analyzer\n";
$goodBody = '<h2>Computer vision</h2><p>'
    . str_repeat('Computer vision helps machines see the world clearly. ', 60)
    . '</p><h2>Robotics</h2><p>See <a href="https://example.com">more</a>.</p>';
$seo = cnt_seo_score([
    'title' => 'Computer vision systems for smart robotics teams',
    'meta' => 'Computer vision systems by Mechavision: cameras, AI and '
        . 'robotics that see, think and act for factories and labs today.',
    'keywords' => 'computer vision, robotics',
    'body' => $goodBody,
    'slug' => 'computer-vision-systems',
    'image' => 'cover.jpg',
]);
check('good page scores high', $seo['score'] >= 80, (string)$seo['score']);
check('grade A or B', in_array($seo['grade'], ['A', 'B'], true), $seo['grade']);
$bad = cnt_seo_score(['title' => '', 'meta' => '', 'keywords' => '',
    'body' => 'tiny', 'slug' => '', 'image' => '']);
check('empty page scores low', $bad['score'] < 40, (string)$bad['score']);
eq('keywords parsed', cnt_keywords('AI, robotics, AI'), ['ai', 'robotics']);
check('density sane', cnt_keyword_density($goodBody, 'computer vision') > 0);
$stuffed = cnt_seo_score(['title' => 'x', 'meta' => 'y',
    'keywords' => 'robot', 'body' => str_repeat('robot ', 200),
    'slug' => 'robot', 'image' => '']);
$stuffCheck = array_filter($stuffed['checks'],
    static fn($c) => $c['id'] === 'density_stuffing');
check('stuffing detected', $stuffCheck !== []);
echo "A/B maths\n";
eq('rate', cnt_ab_rate(25, 200), 12.5);
eq('rate zero visitors', cnt_ab_rate(5, 0), 0.0);
eq('uplift', cnt_ab_uplift(10, 100, 15, 100), 50.0);
eq('uplift null base', cnt_ab_uplift(0, 100, 15, 100), null);
$sig = cnt_ab_significance(50, 1000, 80, 1000);
check('clear winner significant', $sig['significant'] && $sig['winner'] === 'b',
    json_encode($sig));
$nosig = cnt_ab_significance(50, 1000, 52, 1000);
check('tiny diff not significant', !$nosig['significant']
    && $nosig['winner'] === null, json_encode($nosig));
check('confidence in range', $sig['confidence'] > 95 && $sig['confidence'] <= 100);
$variants = [['id' => 1, 'weight' => 50], ['id' => 2, 'weight' => 50]];
$a1 = cnt_ab_assign($variants, 'visitor-abc');
$a2 = cnt_ab_assign($variants, 'visitor-abc');
eq('assignment sticky', $a1['id'], $a2['id']);
$counts = [1 => 0, 2 => 0];
for ($i = 0; $i < 2000; $i++) {
    $counts[cnt_ab_assign($variants, 'v' . $i)['id']]++;
}
check('assignment roughly 50/50', $counts[1] > 850 && $counts[1] < 1150,
    json_encode($counts));
$weighted = [['id' => 1, 'weight' => 90], ['id' => 2, 'weight' => 10]];
$wc = [1 => 0, 2 => 0];
for ($i = 0; $i < 2000; $i++) {
    $wc[cnt_ab_assign($weighted, 'w' . $i)['id']]++;
}
check('weighted assignment skewed', $wc[1] > 1600, json_encode($wc));
eq('assign empty', cnt_ab_assign([], 'x'), null);
check('sample needed positive', cnt_ab_sample_needed(5.0, 10.0) > 1000);
check('bigger MDE needs fewer',
    cnt_ab_sample_needed(5.0, 20.0) < cnt_ab_sample_needed(5.0, 10.0));
echo "Landing blocks\n";
$parsed = cnt_parse_blocks('[{"type":"hero","title_en":"Hello",'
    . '"cta_label_en":"Go","cta_url":"index.php"},'
    . '{"type":"nope"},{"type":"faq","items":[{"title_en":"Q?","text_en":"A."}]}]');
eq('valid blocks kept', count($parsed['blocks']), 2);
check('unknown type noted', $parsed['errors'] !== []);
eq('invalid json', cnt_parse_blocks('{oops')['errors'], ['invalid_json']);
$html = cnt_render_blocks($parsed['blocks'], 'en');
check('hero rendered', str_contains($html, '<h1>Hello</h1>'), $html);
check('faq rendered', str_contains($html, 'Q?'), $html);
$xss = cnt_render_block(['type' => 'text', 'title_en' => '<script>x</script>',
    'text_en' => '<p>ok</p><script>alert(1)</script>'], 'en');
check('block xss stripped', !str_contains($xss, '<script'), $xss);
eq('youtube embed', cnt_video_embed('https://youtu.be/abcdefghijk'),
    'https://www.youtube-nocookie.com/embed/abcdefghijk');
eq('bad video', cnt_video_embed('https://evil.example/v'), '');
echo "Popups / banners / redirects / comments\n";
$now = strtotime('2026-12-30 12:00:00');
check('popup shows', cnt_popup_should_show(
    ['is_active' => 1, 'frequency_days' => 7],
    ['now' => $now, 'path' => 'view=blog']));
check('popup frequency cap', !cnt_popup_should_show(
    ['is_active' => 1, 'frequency_days' => 7],
    ['now' => $now, 'path' => '', 'last_seen' => $now - 86400]));
check('popup page match', !cnt_popup_should_show(
    ['is_active' => 1, 'page_match' => 'landing'],
    ['now' => $now, 'path' => 'view=blog']));
check('popup future start hidden', !cnt_popup_should_show(
    ['is_active' => 1, 'starts_at' => '2027-01-01 00:00:00'],
    ['now' => $now, 'path' => '']));
check('banner live window', cnt_banner_live(
    ['is_active' => 1, 'ends_at' => '2027-01-01 00:00:00'], $now));
check('banner expired', !cnt_banner_live(
    ['is_active' => 1, 'ends_at' => '2026-01-01 00:00:00'], $now));
eq('redirect ok', cnt_redirect_error('/old', '/new', 301), '');
check('redirect loop caught', cnt_redirect_error('/a', '/a', 301) !== '');
check('redirect js caught', cnt_redirect_error('/a', 'javascript:x', 302) !== '');
check('redirect bad code', cnt_redirect_error('/a', '/b', 200) !== '');
check('spammy comment scores high',
    cnt_comment_spam_score('http://spam.example', 'bad',
        'FREE MONEY casino https://a.example https://b.example') >= 60);
check('normal comment scores low',
    cnt_comment_spam_score('Shada', 'a@b.com',
        'Great article, thanks for sharing this work!') < 35);
eq('spam status', cnt_comment_initial_status(80, true), 'spam');
eq('pending status', cnt_comment_initial_status(10, true), 'pending');
eq('approved status', cnt_comment_initial_status(10, false), 'approved');
echo "Calendar + post liveness\n";
$grid = cnt_calendar_grid(2026, 12, '2026-12-30');
check('grid weeks 4-6', count($grid) >= 4 && count($grid) <= 6);
eq('grid week has 7 days', count($grid[0]), 7);
$foundToday = false;
$foundFirst = false;
foreach ($grid as $week) {
    foreach ($week as $cell) {
        if ($cell['is_today']) {
            $foundToday = $cell['date'] === '2026-12-30';
        }
        if ($cell['date'] === '2026-12-01' && $cell['in_month']) {
            $foundFirst = true;
        }
    }
}
check('today marked', $foundToday);
check('first of month present', $foundFirst);
$nav = cnt_calendar_nav(2026, 12);
eq('next month rolls year', $nav['next'], [2027, 1]);
eq('prev month', $nav['prev'], [2026, 11]);
check('published live', cnt_post_is_live(
    ['status' => 'published', 'published_at' => '2026-01-01 00:00:00'], $now));
check('future scheduled not live', !cnt_post_is_live(
    ['status' => 'scheduled', 'scheduled_at' => '2027-01-01 00:00:00'], $now));
check('due scheduled live', cnt_post_is_live(
    ['status' => 'scheduled', 'scheduled_at' => '2026-01-01 00:00:00'], $now));
check('draft not live', !cnt_post_is_live(['status' => 'draft'], $now));
echo "Lang + graceful DB\n";
$L = require __DIR__ . '/lang.php';
foreach (['ku', 'ar', 'en'] as $l) {
    check("lang $l 80+ keys", count($L[$l]) >= 80, (string)count($L[$l]));
}
eq('lang key parity ku=en', count($L['ku']), count($L['en']));
eq('lang key parity ar=en', count($L['ar']), count($L['en']));
eq('cnt_t fallback', cnt_t($L, 'ku', 'no_such_key'), 'no_such_key');
eq('field fallback to en',
    cnt_field(['title_ku' => '', 'title_en' => 'Hello'], 'title', 'ku'), 'Hello');
eq('posts empty without DB', cnt_posts(), []);
eq('stats zero without DB', cnt_stats()['posts'], 0);
eq('installed false without DB', cnt_installed(), false);
echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
