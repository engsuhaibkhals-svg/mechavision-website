<?php
/**
 * Mechavision content module — public front end.
 *   index.php?view=blog            post list (category/tag/search/page)
 *   index.php?view=post&slug=...   single post + comments
 *   index.php?view=landing&slug=.. landing page from JSON blocks
 *   index.php?view=social          social links hub
 *   index.php?view=ab&test=key     A/B variant render + conversion
 *   index.php?beacon=kind&id=n     counter beacons (popup/banner/social/ab)
 * Own layout (Living Eye), RTL for ku/ar, graceful before schema import.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';
$lang = current_lang();
$L = require __DIR__ . '/lang.php';
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$t = static fn(string $k): string => cnt_t($L, $lang, $k);
$view = (string)($_GET['view'] ?? 'blog');
/* ---- Beacons: fire-and-forget counters, no output ---- */
if (isset($_GET['beacon'])) {
    $kind = (string)$_GET['beacon'];
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $map = [
            'popup_view'   => ['mv_cnt_popups', 'views'],
            'popup_click'  => ['mv_cnt_popups', 'clicks'],
            'banner_click' => ['mv_cnt_banners', 'clicks'],
            'social_click' => ['mv_cnt_social', 'clicks'],
        ];
        if (isset($map[$kind]) && cnt_table($map[$kind][0])) {
            cnt_exec('UPDATE ' . $map[$kind][0] . ' SET ' . $map[$kind][1]
                . ' = ' . $map[$kind][1] . ' + 1 WHERE id = ?', [$id]);
        } elseif ($kind === 'ab_convert') {
            $visitor = ($_COOKIE['cnt_visitor'] ?? '') ?: session_id();
            cnt_ab_record($id, 'conversion', (string)$visitor);
        }
    }
    http_response_code(204);
    exit;
}
/* ---- Module redirects (?go=/old-path or exact module path hit) ---- */
if (isset($_GET['go'])) {
    $target = cnt_redirect_for((string)$_GET['go']);
    if ($target !== null && cnt_safe_url((string)$target['to_path'])) {
        $code = in_array((int)$target['code'], [301, 302, 307, 308], true)
            ? (int)$target['code'] : 302;
        header('Location: ' . $target['to_path'], true, $code);
        exit;
    }
}
/** Stable anonymous visitor key for A/B stickiness (cookie, hashed server-side). */
function cnt_visitor_key(): string
{
    if (empty($_COOKIE['cnt_visitor'])) {
        $key = bin2hex(random_bytes(16));
        setcookie('cnt_visitor', $key, time() + 86400 * 365, '/', '', false, true);
        $_COOKIE['cnt_visitor'] = $key;
    }
    return (string)$_COOKIE['cnt_visitor'];
}
/** Page shell head with SEO/OG meta. */
function cnt_head(string $title, string $meta, string $lang, string $dir,
                  string $ogImage = '', string $keywords = ''): void
{
    echo '<!DOCTYPE html><html lang="' . e($lang) . '" dir="' . e($dir) . '"><head>'
        . '<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . '</title>'
        . '<meta name="description" content="' . e($meta) . '">';
    if ($keywords !== '') {
        echo '<meta name="keywords" content="' . e($keywords) . '">';
    }
    echo '<meta property="og:title" content="' . e($title) . '">'
        . '<meta property="og:description" content="' . e($meta) . '">'
        . '<meta property="og:type" content="website">';
    if ($ogImage !== '') {
        echo '<meta property="og:image" content="' . e($ogImage) . '">';
    }
    echo '<link rel="stylesheet" href="module.css"></head><body class="cnt-body">';
}
/** Top bar with module nav + language switcher. */
function cnt_topbar(callable $t, string $lang, string $view): void
{
    $links = ['blog' => $t('blog'), 'social' => $t('social_hub')];
    echo '<header class="cnt-topbar"><div class="cnt-wrap cnt-topbar-in">'
        . '<a class="cnt-brand" href="../../index.php"><span class="cnt-eye">◉</span> MECHA<b>VISION</b></a>'
        . '<nav class="cnt-nav">';
    foreach ($links as $v => $label) {
        echo '<a href="index.php?view=' . e($v) . '&lang=' . e($lang) . '"'
            . ($view === $v ? ' class="on"' : '') . '>' . e($label) . '</a>';
    }
    echo '<a href="../../index.php?lang=' . e($lang) . '">' . e($t('view_site')) . '</a></nav>'
        . '<div class="cnt-langs">';
    foreach (['ku' => 'KU', 'ar' => 'AR', 'en' => 'EN'] as $code => $label) {
        $qs = $_GET;
        $qs['lang'] = $code;
        echo '<a href="index.php?' . e(http_build_query($qs)) . '"'
            . ($lang === $code ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    echo '</div></div></header>';
}
/** Live top banners + first matching popup (JS handles trigger/cap). */
function cnt_promo(callable $t, string $lang, string $path): void
{
    foreach (cnt_live_banners('top') as $b) {
        $title = cnt_field($b, 'title', $lang);
        $body = cnt_field($b, 'body', $lang);
        $label = cnt_field($b, 'cta_label', $lang);
        $bg = preg_match('/^#[0-9a-f]{6}$/i', (string)$b['bg_color'])
            ? $b['bg_color'] : '#101013';
        echo '<div class="cnt-banner" data-cnt-banner="' . (int)$b['id']
            . '" style="background:' . e($bg) . '"><p><strong>' . e($title)
            . '</strong> ' . e($body) . '</p>';
        if ($label !== '' && cnt_safe_url((string)$b['cta_url'])) {
            echo '<a class="cnt-btn cnt-btn-sm" data-cnt-cta href="'
                . e($b['cta_url']) . '">' . e($label) . '</a>';
        }
        echo '<button class="cnt-x" data-cnt-close aria-label="' . e($t('close'))
            . '">×</button></div>';
    }
    $popups = cnt_live_popups($path);
    if ($popups !== []) {
        $p = $popups[0];
        $title = cnt_field($p, 'title', $lang);
        $body = cnt_field($p, 'body', $lang);
        $label = cnt_field($p, 'cta_label', $lang);
        echo '<div class="cnt-popup-back" data-cnt-popup="' . (int)$p['id']
            . '" data-trigger="' . e($p['trigger_type'])
            . '" data-delay="' . (int)$p['delay_seconds']
            . '" data-scroll="' . (int)$p['scroll_percent']
            . '" data-frequency="' . (int)$p['frequency_days'] . '">'
            . '<div class="cnt-popup" role="dialog" aria-modal="true">'
            . '<button class="cnt-x" data-cnt-close aria-label="' . e($t('close')) . '">×</button>';
        if (!empty($p['image']) && cnt_safe_url((string)$p['image'])) {
            echo '<img src="' . e($p['image']) . '" alt="">';
        }
        echo '<h2>' . e($title) . '</h2><p>' . e($body) . '</p>';
        if ($label !== '' && cnt_safe_url((string)$p['cta_url'])) {
            echo '<a class="cnt-btn" data-cnt-cta href="' . e($p['cta_url'])
                . '">' . e($label) . '</a>';
        }
        echo '</div></div>';
    }
}
function cnt_foot(callable $t): void
{
    echo '<footer class="cnt-footer"><div class="cnt-wrap">◉ Mechavision — '
        . e($t('blog_sub')) . '</div></footer>'
        . '<script src="module.js" defer></script></body></html>';
}
function cnt_not_found(callable $t, string $lang, string $dir): void
{
    http_response_code(404);
    cnt_head($t('not_found') . ' — Mechavision', $t('not_found_text'), $lang, $dir);
    cnt_topbar($t, $lang, '');
    echo '<main class="cnt-wrap"><div class="cnt-empty"><h1>404</h1><p>'
        . e($t('not_found_text')) . '</p><p><a class="cnt-btn" href="index.php?view=blog&lang='
        . e($lang) . '">' . e($t('back_blog')) . '</a></p></div></main>';
    cnt_foot($t);
    exit;
}
/* ============================ BLOG LIST ============================ */
if ($view === 'blog') {
    $category = trim((string)($_GET['category'] ?? ''));
    $tag = trim((string)($_GET['tag'] ?? ''));
    $q = trim((string)($_GET['q'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 9;
    $opts = ['category' => $category, 'tag' => $tag, 'q' => $q,
             'limit' => $perPage, 'offset' => ($page - 1) * $perPage];
    $posts = cnt_posts($opts);
    $total = cnt_posts_count($opts);
    $pages = max(1, (int)ceil($total / $perPage));
    $categories = cnt_categories(true);
    $tags = cnt_tags(true);
    $counts = cnt_comment_counts(array_column($posts, 'id'));
    cnt_head($t('blog') . ' — Mechavision', $t('blog_sub'), $lang, $dir);
    cnt_topbar($t, $lang, 'blog');
    cnt_promo($t, $lang, 'view=blog');
    echo '<main><section class="cnt-hero"><div class="cnt-wrap">'
        . '<p class="cnt-kicker">◉ ' . e($t('module_name')) . '</p>'
        . '<h1>' . e($t('blog')) . '</h1><p class="cnt-lead">'
        . e($t('blog_sub')) . '</p></div></section>'
        . '<div class="cnt-wrap"><div class="cnt-toolbar"><div class="cnt-chips">'
        . '<a class="cnt-chip' . ($category === '' ? ' on' : '')
        . '" href="index.php?view=blog&lang=' . e($lang) . '">' . e($t('all_posts')) . '</a>';
    foreach ($categories as $c) {
        echo '<a class="cnt-chip' . ($category === $c['slug'] ? ' on' : '')
            . '" href="index.php?view=blog&category=' . e($c['slug'])
            . '&lang=' . e($lang) . '">' . e(cnt_field($c, 'name', $lang))
            . ' (' . (int)($c['post_count'] ?? 0) . ')</a>';
    }
    echo '</div><form class="cnt-search" method="get" action="index.php">'
        . '<input type="hidden" name="view" value="blog">'
        . '<input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input class="cnt-input" type="search" name="q" value="' . e($q)
        . '" placeholder="' . e($t('search_ph')) . '">'
        . '<button class="cnt-btn cnt-btn-sm" type="submit">' . e($t('search'))
        . '</button></form></div>';
    if ($posts === []) {
        echo '<p class="cnt-empty">' . e($t('no_posts')) . '</p>';
    }
    echo '<div class="cnt-grid">';
    foreach ($posts as $p) {
        $title = cnt_field($p, 'title', $lang);
        $excerpt = cnt_field($p, 'excerpt', $lang)
            ?: cnt_excerpt(cnt_field($p, 'body', $lang));
        $minutes = cnt_reading_minutes(cnt_field($p, 'body', $lang), $lang);
        $when = (string)($p['published_at'] ?? $p['scheduled_at'] ?? $p['created_at']);
        echo '<article class="cnt-card">';
        if (!empty($p['cover_image']) && cnt_safe_url((string)$p['cover_image'])) {
            echo '<img class="cnt-cover" src="' . e($p['cover_image'])
                . '" alt="" loading="lazy">';
        }
        echo '<p class="cnt-cat">' . e(cnt_field($p, 'category', $lang)) . '</p>'
            . '<h2><a href="index.php?view=post&slug=' . e($p['slug'])
            . '&lang=' . e($lang) . '">' . e($title) . '</a></h2>';
        if (!empty($p['is_featured'])) {
            echo '<span class="cnt-badge cnt-badge-red">★ ' . e($t('featured')) . '</span> ';
        }
        echo '<p class="cnt-excerpt">' . e($excerpt) . '</p>'
            . '<div class="cnt-meta"><span>' . e(substr($when, 0, 10)) . '</span>'
            . '<span>' . $minutes . ' ' . e($t('min_read')) . '</span>'
            . '<span>◉ ' . (int)$p['views'] . ' ' . e($t('views')) . '</span>'
            . '<span>✎ ' . (int)($counts[(int)$p['id']] ?? 0) . '</span></div>'
            . '<p style="margin-top:14px"><a class="cnt-btn cnt-btn-sm cnt-btn-ghost" '
            . 'href="index.php?view=post&slug=' . e($p['slug']) . '&lang='
            . e($lang) . '">' . e($t('read_more')) . '</a></p></article>';
    }
    echo '</div>';
    if ($tags !== []) {
        echo '<div class="cnt-tagrow">';
        foreach ($tags as $tg) {
            echo '<a class="cnt-chip' . ($tag === $tg['slug'] ? ' on' : '')
                . '" href="index.php?view=blog&tag=' . e($tg['slug']) . '&lang='
                . e($lang) . '">#' . e(cnt_field($tg, 'name', $lang)) . '</a>';
        }
        echo '</div>';
    }
    if ($pages > 1) {
        echo '<nav class="cnt-pager">';
        for ($i = 1; $i <= $pages; $i++) {
            $qs = ['view' => 'blog', 'lang' => $lang, 'page' => $i,
                   'category' => $category, 'tag' => $tag, 'q' => $q];
            echo $i === $page
                ? '<span class="on">' . $i . '</span>'
                : '<a href="index.php?' . e(http_build_query($qs)) . '">' . $i . '</a>';
        }
        echo '</nav>';
    }
    echo '</div></main>';
    cnt_foot($t);
    exit;
}
/* ============================ SINGLE POST ============================ */
if ($view === 'post') {
    $slug = trim((string)($_GET['slug'] ?? ''));
    $post = $slug !== '' ? cnt_post_by_slug($slug) : null;
    if ($post === null) {
        cnt_not_found($t, $lang, $dir);
    }
    // Comment submit (CSRF + honeypot + spam scoring in lib).
    $flash = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && ($_POST['action'] ?? '') === 'comment') {
        csrf_check();
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            $flash = ['ok', $t('comment_thanks')]; // honeypot: pretend success
        } elseif (empty($post['allow_comments'])) {
            $flash = ['err', $t('error')];
        } else {
            $name = trim((string)($_POST['author_name'] ?? ''));
            $email = trim((string)($_POST['author_email'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            $parent = (int)($_POST['parent_id'] ?? 0) ?: null;
            if ($name === '' || $body === ''
                || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                $flash = ['err', $t('fill_required')];
            } else {
                $res = cnt_add_comment((int)$post['id'], $parent, $name,
                    $email, $body, (string)($_SERVER['REMOTE_ADDR'] ?? ''), true);
                $flash = $res['status'] === 'spam'
                    ? ['warn', $t('comment_spam')]
                    : ['ok', $t('comment_pending')];
            }
        }
    }
    cnt_post_hit((int)$post['id']);
    $title = cnt_field($post, 'title', $lang);
    $body = cnt_field($post, 'body', $lang);
    $seoTitle = trim((string)$post['seo_title']) ?: $title;
    $seoMeta = trim((string)$post['seo_meta'])
        ?: (cnt_field($post, 'excerpt', $lang) ?: cnt_meta_suggest($body));
    $og = trim((string)$post['og_image']) ?: (string)$post['cover_image'];
    $info = cnt_reading_info($body, $lang);
    $postTags = cnt_post_tags((int)$post['id']);
    $comments = cnt_comments((int)$post['id']);
    $related = cnt_related_posts($post, 3);
    $nb = cnt_post_neighbours($post);
    $when = (string)($post['published_at'] ?? $post['created_at']);
    cnt_head($seoTitle . ' — Mechavision', $seoMeta, $lang, $dir, $og,
        (string)$post['seo_keywords']);
    cnt_topbar($t, $lang, 'blog');
    cnt_promo($t, $lang, 'view=post&slug=' . $slug);
    echo '<main class="cnt-wrap"><article class="cnt-article">'
        . '<p class="cnt-cat">' . e(cnt_field($post, 'category', $lang)) . '</p>'
        . '<h1>' . e($title) . '</h1>'
        . '<div class="cnt-meta"><span>' . e($post['author']) . '</span>'
        . '<span>' . e(substr($when, 0, 10)) . '</span>'
        . '<span>' . $info['minutes'] . ' ' . e($t('min_read'))
        . ' · ' . $info['words'] . ' ' . e($t('words')) . '</span>'
        . '<span>◉ ' . ((int)$post['views'] + 1) . ' ' . e($t('views')) . '</span></div>';
    if (!empty($post['cover_image']) && cnt_safe_url((string)$post['cover_image'])) {
        echo '<img class="cnt-cover" src="' . e($post['cover_image']) . '" alt="">';
    }
    echo '<div class="cnt-prose">' . cnt_render_body($body) . '</div>';
    if ($postTags !== []) {
        echo '<div class="cnt-tagrow">';
        foreach ($postTags as $tg) {
            echo '<a class="cnt-chip" href="index.php?view=blog&tag='
                . e($tg['slug']) . '&lang=' . e($lang) . '">#'
                . e(cnt_field($tg, 'name', $lang)) . '</a>';
        }
        echo '</div>';
    }
    echo '<div class="cnt-share"><button class="cnt-btn cnt-btn-sm cnt-btn-ghost" '
        . 'data-share="">↗ ' . e($t('share')) . '</button>'
        . '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" target="_blank" rel="noopener" '
        . 'href="https://t.me/share/url?url=' . e(urlencode($slug)) . '&text='
        . e(urlencode($title)) . '">Telegram</a>'
        . '<a class="cnt-btn cnt-btn-sm cnt-btn-ghost" target="_blank" rel="noopener" '
        . 'href="https://wa.me/?text=' . e(urlencode($title)) . '">WhatsApp</a></div>';
    echo '<nav class="cnt-neighbours">';
    foreach (['prev' => $t('prev_post'), 'next' => $t('next_post')] as $k => $label) {
        if (!empty($nb[$k])) {
            echo '<a href="index.php?view=post&slug=' . e($nb[$k]['slug'])
                . '&lang=' . e($lang) . '"><small>' . e($label) . '</small>'
                . e(cnt_field($nb[$k], 'title', $lang)) . '</a>';
        } else {
            echo '<span></span>';
        }
    }
    echo '</nav></article>';
    // Comments (one reply level visually).
    echo '<section class="cnt-comments"><h2>' . e($t('comments'))
        . ' (' . count($comments) . ')</h2>';
    if ($flash !== null) {
        echo '<div class="cnt-flash cnt-flash-' . e($flash[0]) . '">'
            . e($flash[1]) . '</div>';
    }
    if ($comments === []) {
        echo '<p class="cnt-empty">' . e($t('no_comments')) . '</p>';
    }
    foreach ($comments as $c) {
        $initial = mb_substr(trim((string)$c['author_name']), 0, 1, 'UTF-8');
        echo '<div class="cnt-comment' . (!empty($c['parent_id']) ? ' reply' : '') . '">'
            . '<div class="cnt-comment-head"><span class="cnt-avatar">'
            . e($initial !== '' ? $initial : '◉') . '</span><strong>'
            . e($c['author_name']) . '</strong><time>'
            . e(substr((string)$c['created_at'], 0, 16)) . '</time></div>'
            . '<p>' . cnt_render_comment((string)$c['body']) . '</p>'
            . '<button class="cnt-chip" data-reply-to="' . (int)$c['id'] . '">'
            . e($t('reply')) . '</button></div>';
    }
    if (!empty($post['allow_comments'])) {
        echo '<form class="cnt-form" method="post" action="index.php?view=post&slug='
            . e($slug) . '&lang=' . e($lang) . '">'
            . csrf_field()
            . '<input type="hidden" name="action" value="comment">'
            . '<input type="hidden" name="parent_id" id="cnt-parent-id" value="">'
            . '<input class="cnt-honeypot" type="text" name="website" tabindex="-1" autocomplete="off">'
            . '<h3>' . e($t('leave_comment')) . '</h3>'
            . '<div class="cnt-form-2">'
            . '<div class="cnt-field"><label>' . e($t('your_name')) . '</label>'
            . '<input class="cnt-input" name="author_name" required maxlength="120"></div>'
            . '<div class="cnt-field"><label>' . e($t('your_email')) . '</label>'
            . '<input class="cnt-input" type="email" name="author_email" maxlength="160"></div></div>'
            . '<div class="cnt-field"><label>' . e($t('your_comment')) . '</label>'
            . '<textarea class="cnt-textarea" id="cnt-comment-body" name="body" '
            . 'rows="4" required maxlength="5000"></textarea></div>'
            . '<button class="cnt-btn" type="submit">' . e($t('send_comment'))
            . '</button></form>';
    }
    echo '</section>';
    if ($related !== []) {
        echo '<section style="padding-bottom:60px"><h2>' . e($t('related'))
            . '</h2><div class="cnt-grid" style="padding-bottom:0">';
        foreach ($related as $r) {
            echo '<article class="cnt-card"><h3><a href="index.php?view=post&slug='
                . e($r['slug']) . '&lang=' . e($lang) . '">'
                . e(cnt_field($r, 'title', $lang)) . '</a></h3>'
                . '<p class="cnt-excerpt">'
                . e(cnt_excerpt(cnt_field($r, 'body', $lang), 120)) . '</p></article>';
        }
        echo '</div></section>';
    }
    echo '</main>';
    cnt_foot($t);
    exit;
}
/* ============================ LANDING PAGE ============================ */
if ($view === 'landing') {
    $slug = trim((string)($_GET['slug'] ?? ''));
    $page = $slug !== '' ? cnt_landing_by_slug($slug) : null;
    if ($page === null) {
        cnt_not_found($t, $lang, $dir);
    }
    $parsed = cnt_parse_blocks((string)($page['blocks_json'] ?? ''));
    $title = cnt_field($page, 'title', $lang);
    $seoTitle = trim((string)$page['seo_title']) ?: $title;
    cnt_head($seoTitle . ' — Mechavision', (string)$page['seo_meta'],
        $lang, $dir, (string)$page['og_image'], (string)$page['seo_keywords']);
    cnt_topbar($t, $lang, '');
    cnt_promo($t, $lang, 'view=landing&slug=' . $slug);
    echo '<main class="cnt-wrap">'
        . cnt_render_blocks($parsed['blocks'], $lang) . '</main>';
    cnt_foot($t);
    exit;
}
/* ============================ SOCIAL HUB ============================ */
if ($view === 'social') {
    $links = cnt_social_links();
    cnt_head($t('social_hub') . ' — Mechavision', $t('social_sub'), $lang, $dir);
    cnt_topbar($t, $lang, 'social');
    echo '<main><section class="cnt-hero"><div class="cnt-wrap">'
        . '<p class="cnt-kicker">◉ Mechavision</p><h1>' . e($t('social_hub'))
        . '</h1><p class="cnt-lead">' . e($t('social_sub')) . '</p></div></section>'
        . '<div class="cnt-wrap"><div class="cnt-social">';
    if ($links === []) {
        echo '<p class="cnt-empty">' . e($t('no_social')) . '</p>';
    }
    foreach ($links as $link) {
        if (!cnt_safe_url((string)$link['url'])) {
            continue;
        }
        $label = cnt_field($link, 'label', $lang) ?: (string)$link['platform'];
        echo '<a class="cnt-social-link" data-cnt-social="' . (int)$link['id']
            . '" href="' . e($link['url']) . '" target="_blank" rel="noopener">'
            . '<span class="cnt-glyph">' . e(cnt_social_glyph((string)$link['platform']))
            . '</span><span>' . e($label) . '</span>'
            . '<span class="cnt-go">↗</span></a>';
    }
    echo '</div></div></main>';
    cnt_foot($t);
    exit;
}
/* ============================ A/B VARIANT ============================ */
if ($view === 'ab') {
    $key = trim((string)($_GET['test'] ?? ''));
    $test = $key !== '' ? cnt_ab_test($key) : null;
    if ($test === null || empty($test['variants'])) {
        cnt_not_found($t, $lang, $dir);
    }
    // Cookie wins (returning visitor), else sticky hash assignment.
    $cookieVariant = (int)($_COOKIE['cnt_ab_' . $key] ?? 0);
    $variant = null;
    foreach ($test['variants'] as $v) {
        if ((int)$v['id'] === $cookieVariant) {
            $variant = $v;
            break;
        }
    }
    if ($variant === null) {
        $variant = cnt_ab_assign($test['variants'],
            $key . ':' . cnt_visitor_key());
        if ($variant !== null) {
            cnt_ab_record((int)$variant['id'], 'view', cnt_visitor_key());
        }
    }
    if ($variant === null) {
        cnt_not_found($t, $lang, $dir);
    }
    $content = cnt_field($variant, 'content', $lang);
    $label = cnt_field($variant, 'cta_label', $lang);
    cnt_head($test['name'] . ' — Mechavision', (string)$test['goal'], $lang, $dir);
    cnt_topbar($t, $lang, '');
    echo '<main class="cnt-wrap"><section class="cnt-block cnt-cta" '
        . 'data-ab-test="' . e($key) . '" data-ab-variant="'
        . (int)$variant['id'] . '">'
        . '<p class="cnt-kicker">◉ ' . e($test['name']) . '</p>'
        . '<div class="cnt-prose">' . cnt_render_body($content) . '</div>';
    if ($label !== '' && cnt_safe_url((string)$variant['cta_url'])) {
        echo '<a class="cnt-btn" data-ab-convert="' . (int)$variant['id']
            . '" href="' . e($variant['cta_url']) . '">' . e($label) . '</a>';
    }
    echo '</section></main>';
    cnt_foot($t);
    exit;
}
cnt_not_found($t, $lang, $dir);
