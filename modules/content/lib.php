<?php
/**
 * Mechavision — Content module library.
 * Pure helpers (slugify ku/ar/en, reading time, SEO scoring, A/B maths,
 * safe-HTML sanitising, landing-block rendering, calendar maths) plus
 * prepared-statement DB helpers. Every DB helper degrades gracefully to
 * an empty result when its table (or the whole DB layer) is missing, so
 * the public pages never fatal before schema.sql is imported.
 * All functions are prefixed cnt_ to avoid colliding with
 * includes/functions.php (which already defines slugify()/excerpt()).
 */
declare(strict_types=1);
/** Escape for HTML output; uses the platform e() when available. */
function cnt_e($v): string
{
    if (function_exists('e')) {
        return e($v);
    }
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
/** Translate $key from the module lang array with en -> key fallback. */
function cnt_t(array $L, string $lang, string $key): string
{
    if (isset($L[$lang][$key]) && $L[$lang][$key] !== '') {
        return (string)$L[$lang][$key];
    }
    if (isset($L['en'][$key])) {
        return (string)$L['en'][$key];
    }
    return $key;
}
/** Pick title_ku / title_ar / title_en style field with fallbacks. */
function cnt_field(array $row, string $base, string $lang): string
{
    foreach ([$lang, 'en', 'ku', 'ar'] as $l) {
        $v = trim((string)($row[$base . '_' . $l] ?? ''));
        if ($v !== '') {
            return $v;
        }
    }
    return trim((string)($row[$base] ?? ''));
}
/* ------------------------------------------------------------------ */
/* Slugify — Kurdish Sorani + Arabic + Latin transliteration           */
/* ------------------------------------------------------------------ */
/**
 * Letter map for Sorani Kurdish and Arabic script to Latin.
 * Sorani-specific letters: ڕ ڵ ڤ گ چ پ ژ ێ ۆ ە ڤ.
 * The result is a clean ASCII slug usable in URLs for all 3 languages.
 */
function cnt_translit_map(): array
{
    return [
        // Sorani Kurdish
        'ئ' => '', 'ا' => 'a', 'ب' => 'b', 'پ' => 'p', 'ت' => 't',
        'ج' => 'j', 'چ' => 'ch', 'ح' => 'h', 'خ' => 'kh', 'د' => 'd',
        'ر' => 'r', 'ڕ' => 'rr', 'ز' => 'z', 'ژ' => 'zh', 'س' => 's',
        'ش' => 'sh', 'ع' => '', 'غ' => 'gh', 'ف' => 'f', 'ڤ' => 'v',
        'ق' => 'q', 'ک' => 'k', 'گ' => 'g', 'ل' => 'l', 'ڵ' => 'll',
        'م' => 'm', 'ن' => 'n', 'و' => 'w', 'ۆ' => 'o', 'ە' => 'a',
        'ھ' => 'h', 'ه' => 'h', 'ی' => 'y', 'ێ' => 'e', 'ي' => 'y',
        'ؤ' => 'o', 'ء' => '', 'آ' => 'a', 'أ' => 'a', 'إ' => 'i',
        // Arabic additions
        'ث' => 'th', 'ذ' => 'dh', 'ص' => 's', 'ض' => 'd', 'ط' => 't',
        'ظ' => 'z', 'ة' => 'a', 'ى' => 'a', 'ك' => 'k', 'ؤ' => 'o',
        'ئ' => '', 'لآ' => 'la', 'لأ' => 'la', 'لإ' => 'li',
        // Arabic-Indic + Eastern Arabic digits
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        // Common Latin accents
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i',
        'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
        'ü' => 'u', 'ç' => 'c', 'ş' => 'sh', 'ğ' => 'gh', 'ı' => 'i',
        'ñ' => 'n', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
    ];
}
/**
 * Build a URL slug from any ku/ar/en title.
 * "چاوە زیندووەکە" -> "chawa-zyndwwaka" style, "رؤية حاسوبية" -> latin,
 * "AI Vision 2026!" -> "ai-vision-2026". Empty input falls back to a
 * dated slug so a post can always be saved.
 */
function cnt_slugify(string $s, int $maxLen = 120): string
{
    $s = trim($s);
    // Strip Arabic diacritics (harakat) and tatweel before mapping.
    $s = (string)preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
    $s = mb_strtolower($s, 'UTF-8');
    $s = strtr($s, cnt_translit_map());
    $s = (string)preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    if (strlen($s) > $maxLen) {
        $s = rtrim(substr($s, 0, $maxLen), '-');
        // Prefer cutting at a word boundary when one is nearby.
        $cut = strrpos($s, '-');
        if ($cut !== false && $cut > $maxLen - 25) {
            $s = substr($s, 0, $cut);
        }
    }
    return $s !== '' ? $s : 'post-' . date('Ymd-His');
}
/** True when $slug is already a clean slug (lowercase, hyphens, digits). */
function cnt_is_slug(string $slug): bool
{
    return (bool)preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
}
/* ------------------------------------------------------------------ */
/* Text metrics: words, reading time, excerpt                          */
/* ------------------------------------------------------------------ */
/** Plain text of an HTML fragment (tags + entities removed, ws folded). */
function cnt_plain(string $html): string
{
    $text = strip_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    return trim((string)preg_replace('/\s+/u', ' ', $text));
}
/**
 * Word count that works for Sorani/Arabic (space separated, ZWNJ aware)
 * and English. ZWNJ (U+200C) joins parts of one Kurdish word, so it is
 * removed rather than treated as a separator.
 */
function cnt_word_count(string $text): int
{
    $plain = cnt_plain($text);
    if ($plain === '') {
        return 0;
    }
    $plain = str_replace("\u{200C}", '', $plain);
    $parts = preg_split('/[\s\x{00A0}]+/u', $plain, -1, PREG_SPLIT_NO_EMPTY);
    return $parts === false ? 0 : count($parts);
}
/**
 * Reading time in whole minutes. Kurdish/Arabic readers average a bit
 * slower on screen, so ku/ar use 160 wpm and en 200 wpm; minimum 1.
 */
function cnt_reading_minutes(string $text, string $lang = 'ku'): int
{
    $wpm = ($lang === 'en') ? 200 : 160;
    return max(1, (int)ceil(cnt_word_count($text) / $wpm));
}
/** Reading-time label pieces: ['minutes'=>n,'words'=>n]. */
function cnt_reading_info(string $text, string $lang = 'ku'): array
{
    return [
        'words'   => cnt_word_count($text),
        'minutes' => cnt_reading_minutes($text, $lang),
    ];
}
/**
 * Excerpt cut on a word boundary (multibyte safe), with ellipsis only
 * when something was actually cut.
 */
function cnt_excerpt(string $text, int $len = 180): string
{
    $plain = cnt_plain($text);
    if (mb_strlen($plain, 'UTF-8') <= $len) {
        return $plain;
    }
    $cut = mb_substr($plain, 0, $len, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
    if ($space !== false && $space > $len * 0.6) {
        $cut = mb_substr($cut, 0, $space, 'UTF-8');
    }
    return rtrim($cut, " \t\n.,;:") . '…';
}
/** Sentence count (., !, ?, ؟, ۔) — used by readability checks. */
function cnt_sentence_count(string $text): int
{
    $plain = cnt_plain($text);
    if ($plain === '') {
        return 0;
    }
    $n = preg_match_all('/[.!?؟۔]+/u', $plain);
    return max(1, (int)$n);
}
/** Average words per sentence, 0.0 for empty text. */
function cnt_avg_sentence_words(string $text): float
{
    $sentences = cnt_sentence_count($text);
    if ($sentences === 0) {
        return 0.0;
    }
    return round(cnt_word_count($text) / $sentences, 1);
}
/* ------------------------------------------------------------------ */
/* Safe HTML — allow basic formatting only, strip everything else     */
/* ------------------------------------------------------------------ */
/** Tags allowed in post bodies / landing text blocks / popup bodies. */
function cnt_allowed_tags(): array
{
    return ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li',
            'a', 'h2', 'h3', 'h4', 'blockquote', 'code', 'pre', 'hr'];
}
/** True for hrefs that are safe to emit: http(s), mailto, tel, local. */
function cnt_safe_url(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }
    if (preg_match('/^(https?:\/\/|mailto:|tel:)/i', $url)) {
        return true;
    }
    // Local paths / anchors / query strings, but never protocol-relative
    // "//evil" or backslash tricks.
    if (str_starts_with($url, '//') || str_contains($url, '\\')) {
        return false;
    }
    return (bool)preg_match('/^[\/#?][^\s<>"\']*$/', $url)
        || (bool)preg_match('/^[a-z0-9_\-\.\/]+(?:\?[^\s<>"\']*)?$/i', $url);
}
/**
 * Sanitise author HTML: keeps basic formatting, drops scripts/styles/
 * iframes/event handlers/javascript: URLs entirely. Links get
 * rel="noopener" and only a validated href survives.
 */
function cnt_sanitize_html(string $html): string
{
    // Remove dangerous blocks with their content first.
    $html = (string)preg_replace(
        '#<(script|style|iframe|object|embed|form|noscript|svg|math)\b[^>]*>.*?</\1\s*>#is',
        '',
        $html
    );
    $html = (string)preg_replace('#<(script|style|iframe|object|embed|link|meta|base)\b[^>]*/?>#is', '', $html);
    $allowed = '<' . implode('><', cnt_allowed_tags()) . '>';
    $html = strip_tags($html, $allowed);
    // Rebuild every surviving tag keeping only safe attributes.
    $html = (string)preg_replace_callback(
        '/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i',
        static function (array $m): string {
            $tag = strtolower($m[2]);
            if ($m[1] === '/') {
                return '</' . $tag . '>';
            }
            if ($tag === 'br' || $tag === 'hr') {
                return '<' . $tag . '>';
            }
            if ($tag === 'a') {
                $href = '';
                if (preg_match('/href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[3], $hm)) {
                    $href = html_entity_decode($hm[1] ?? $hm[2] ?? $hm[3] ?? '', ENT_QUOTES, 'UTF-8');
                }
                if (!cnt_safe_url($href)) {
                    return '<a>';
                }
                return '<a href="' . cnt_e($href) . '" rel="noopener">';
            }
            return '<' . $tag . '>';
        },
        $html
    );
    return trim($html);
}
/**
 * Render a stored body: if it contains no tags, treat blank lines as
 * paragraphs; otherwise sanitise. Output is safe to echo directly.
 */
function cnt_render_body(string $body): string
{
    if (!preg_match('/<[a-z][^>]*>/i', $body)) {
        $paras = preg_split('/\n\s*\n/', trim($body)) ?: [];
        $out = [];
        foreach ($paras as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = '<p>' . nl2br(cnt_e($p)) . '</p>';
            }
        }
        return implode("\n", $out);
    }
    return cnt_sanitize_html($body);
}
/** Comment text: plain only, line breaks preserved, fully escaped. */
function cnt_render_comment(string $text): string
{
    return nl2br(cnt_e(trim($text)));
}
/* ------------------------------------------------------------------ */
/* SEO analyzer — title / meta / keywords / body scoring               */
/* ------------------------------------------------------------------ */
/** Normalise a keyword list from comma string or array to clean list. */
function cnt_keywords($keywords): array
{
    if (is_string($keywords)) {
        $keywords = preg_split('/[,،;]+/u', $keywords) ?: [];
    }
    $out = [];
    foreach ((array)$keywords as $k) {
        $k = trim(mb_strtolower(cnt_plain((string)$k), 'UTF-8'));
        if ($k !== '' && !in_array($k, $out, true)) {
            $out[] = $k;
        }
    }
    return $out;
}
/** Occurrences of $keyword in $text (case-insensitive, multibyte). */
function cnt_keyword_hits(string $text, string $keyword): int
{
    $hay = mb_strtolower(cnt_plain($text), 'UTF-8');
    $needle = mb_strtolower(trim($keyword), 'UTF-8');
    if ($needle === '' || $hay === '') {
        return 0;
    }
    return substr_count($hay, $needle);
}
/** Keyword density % of body words (phrase counts as its words). */
function cnt_keyword_density(string $body, string $keyword): float
{
    $words = cnt_word_count($body);
    if ($words === 0) {
        return 0.0;
    }
    $hits = cnt_keyword_hits($body, $keyword);
    $kwWords = max(1, cnt_word_count($keyword));
    return round($hits * $kwWords / $words * 100, 2);
}
/** One scored SEO check row. status: good | warn | bad. */
function cnt_seo_check(string $id, string $status, int $points, int $max, string $detail): array
{
    return ['id' => $id, 'status' => $status, 'points' => $points,
            'max' => $max, 'detail' => $detail];
}
/**
 * Score a page/post for SEO out of 100.
 * Input: title, meta (description), keywords (string|array), body,
 * slug, image (og/cover), lang. Returns:
 * ['score'=>0-100,'grade'=>'A'..'F','checks'=>[...],'words'=>n,
 *  'density'=>[kw=>%],'title_len'=>n,'meta_len'=>n]
 * Checks: title length (15), meta length (15), keyword in title (10),
 * keyword in meta (10), keyword in slug (5), body length (15),
 * keyword density (10), headings (5), links (5), image (5),
 * sentence readability (5).
 */
function cnt_seo_score(array $in): array
{
    $title = trim((string)($in['title'] ?? ''));
    $meta = trim((string)($in['meta'] ?? ''));
    $body = (string)($in['body'] ?? '');
    $slug = trim((string)($in['slug'] ?? ''));
    $image = trim((string)($in['image'] ?? ''));
    $keywords = cnt_keywords($in['keywords'] ?? '');
    $primary = $keywords[0] ?? '';
    $checks = [];
    // Title length: sweet spot 30-60 chars.
    $tl = mb_strlen($title, 'UTF-8');
    if ($tl === 0) {
        $checks[] = cnt_seo_check('title_missing', 'bad', 0, 15, '0');
    } elseif ($tl >= 30 && $tl <= 60) {
        $checks[] = cnt_seo_check('title_len', 'good', 15, 15, (string)$tl);
    } elseif ($tl >= 20 && $tl <= 70) {
        $checks[] = cnt_seo_check('title_len', 'warn', 10, 15, (string)$tl);
    } else {
        $checks[] = cnt_seo_check('title_len', 'bad', 5, 15, (string)$tl);
    }
    // Meta description: sweet spot 120-160 chars.
    $ml = mb_strlen($meta, 'UTF-8');
    if ($ml === 0) {
        $checks[] = cnt_seo_check('meta_missing', 'bad', 0, 15, '0');
    } elseif ($ml >= 120 && $ml <= 160) {
        $checks[] = cnt_seo_check('meta_len', 'good', 15, 15, (string)$ml);
    } elseif ($ml >= 70 && $ml <= 180) {
        $checks[] = cnt_seo_check('meta_len', 'warn', 10, 15, (string)$ml);
    } else {
        $checks[] = cnt_seo_check('meta_len', 'bad', 5, 15, (string)$ml);
    }
    // Primary keyword placement.
    if ($primary === '') {
        $checks[] = cnt_seo_check('keyword_missing', 'bad', 0, 10, '');
        $checks[] = cnt_seo_check('keyword_meta', 'bad', 0, 10, '');
        $checks[] = cnt_seo_check('keyword_slug', 'bad', 0, 5, '');
    } else {
        $inTitle = cnt_keyword_hits($title, $primary) > 0;
        $checks[] = cnt_seo_check('keyword_title', $inTitle ? 'good' : 'bad',
            $inTitle ? 10 : 0, 10, $primary);
        $inMeta = cnt_keyword_hits($meta, $primary) > 0;
        $checks[] = cnt_seo_check('keyword_meta', $inMeta ? 'good' : 'warn',
            $inMeta ? 10 : 3, 10, $primary);
        $kwSlug = cnt_slugify($primary);
        $inSlug = $slug !== '' && str_contains($slug, $kwSlug);
        $checks[] = cnt_seo_check('keyword_slug', $inSlug ? 'good' : 'warn',
            $inSlug ? 5 : 2, 5, $kwSlug);
    }
    // Body length.
    $words = cnt_word_count($body);
    if ($words >= 600) {
        $checks[] = cnt_seo_check('body_len', 'good', 15, 15, (string)$words);
    } elseif ($words >= 300) {
        $checks[] = cnt_seo_check('body_len', 'warn', 11, 15, (string)$words);
    } elseif ($words >= 120) {
        $checks[] = cnt_seo_check('body_len', 'warn', 7, 15, (string)$words);
    } else {
        $checks[] = cnt_seo_check('body_len', 'bad', $words > 0 ? 3 : 0, 15, (string)$words);
    }
    // Keyword density: healthy 0.5%-2.5%, stuffing above 3.5%.
    $density = [];
    foreach ($keywords as $kw) {
        $density[$kw] = cnt_keyword_density($body, $kw);
    }
    $pd = $primary !== '' ? ($density[$primary] ?? 0.0) : 0.0;
    if ($primary === '') {
        $checks[] = cnt_seo_check('density', 'bad', 0, 10, '0');
    } elseif ($pd >= 0.5 && $pd <= 2.5) {
        $checks[] = cnt_seo_check('density', 'good', 10, 10, (string)$pd);
    } elseif ($pd > 0 && $pd <= 3.5) {
        $checks[] = cnt_seo_check('density', 'warn', 6, 10, (string)$pd);
    } elseif ($pd > 3.5) {
        $checks[] = cnt_seo_check('density_stuffing', 'bad', 2, 10, (string)$pd);
    } else {
        $checks[] = cnt_seo_check('density', 'bad', 0, 10, '0');
    }
    // Structure: sub-headings, links, cover/og image, readability.
    $headings = (int)preg_match_all('/<h[23]\b/i', $body);
    $checks[] = cnt_seo_check('headings', $headings >= 2 ? 'good' : ($headings === 1 ? 'warn' : 'bad'),
        $headings >= 2 ? 5 : ($headings === 1 ? 3 : 0), 5, (string)$headings);
    $links = (int)preg_match_all('/<a\s[^>]*href=/i', $body);
    $checks[] = cnt_seo_check('links', $links >= 1 ? 'good' : 'warn',
        $links >= 1 ? 5 : 2, 5, (string)$links);
    $checks[] = cnt_seo_check('image', $image !== '' ? 'good' : 'warn',
        $image !== '' ? 5 : 1, 5, $image !== '' ? '1' : '0');
    $avg = cnt_avg_sentence_words($body);
    $readable = $avg > 0 && $avg <= 22;
    $checks[] = cnt_seo_check('readability', $readable ? 'good' : 'warn',
        $readable ? 5 : 2, 5, (string)$avg);
    $score = 0;
    $max = 0;
    foreach ($checks as $c) {
        $score += $c['points'];
        $max += $c['max'];
    }
    $score = $max > 0 ? (int)round($score / $max * 100) : 0;
    $grade = $score >= 85 ? 'A' : ($score >= 70 ? 'B' : ($score >= 55 ? 'C' : ($score >= 40 ? 'D' : 'F')));
    return [
        'score' => $score, 'grade' => $grade, 'checks' => $checks,
        'words' => $words, 'density' => $density,
        'title_len' => $tl, 'meta_len' => $ml,
        'keywords' => $keywords, 'avg_sentence' => $avg,
    ];
}
/** Meta description suggestion from body when none was written. */
function cnt_meta_suggest(string $body, int $len = 155): string
{
    return cnt_excerpt($body, $len);
}
/* ------------------------------------------------------------------ */
/* A/B tests — conversion + significance-lite (two-proportion z-test)  */
/* ------------------------------------------------------------------ */
/** Conversion rate % (0 when no visitors). */
function cnt_ab_rate(int $conversions, int $visitors): float
{
    if ($visitors <= 0) {
        return 0.0;
    }
    return round(max(0, $conversions) / $visitors * 100, 2);
}
/** Relative uplift % of B over A (null when A rate is 0). */
function cnt_ab_uplift(int $convA, int $visA, int $convB, int $visB): ?float
{
    $a = cnt_ab_rate($convA, $visA);
    if ($a <= 0) {
        return null;
    }
    return round((cnt_ab_rate($convB, $visB) - $a) / $a * 100, 1);
}
/** Standard normal CDF via erf approximation (Abramowitz-Stegun 7.1.26). */
function cnt_norm_cdf(float $z): float
{
    $sign = $z < 0 ? -1 : 1;
    $x = abs($z) / sqrt(2.0);
    $t = 1.0 / (1.0 + 0.3275911 * $x);
    $y = 1.0 - (((((1.061405429 * $t - 1.453152027) * $t) + 1.421413741) * $t
        - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x);
    $erf = $sign * $y;
    return 0.5 * (1.0 + $erf);
}
/**
 * Two-proportion z-test between variant A and B.
 * Returns ['z'=>float,'p'=>float,'confidence'=>%,'significant'=>bool,
 * 'winner'=>'a'|'b'|null,'rate_a'=>%,'rate_b'=>%].
 * "Significant" = two-tailed p < 0.05 (95% confidence). This is a
 * lite check for a small site, not a sequential-testing engine.
 */
function cnt_ab_significance(int $convA, int $visA, int $convB, int $visB): array
{
    $rateA = cnt_ab_rate($convA, $visA);
    $rateB = cnt_ab_rate($convB, $visB);
    $base = ['z' => 0.0, 'p' => 1.0, 'confidence' => 0.0,
             'significant' => false, 'winner' => null,
             'rate_a' => $rateA, 'rate_b' => $rateB];
    if ($visA <= 0 || $visB <= 0) {
        return $base;
    }
    $pA = $convA / $visA;
    $pB = $convB / $visB;
    $pPool = ($convA + $convB) / ($visA + $visB);
    $se = sqrt($pPool * (1 - $pPool) * (1 / $visA + 1 / $visB));
    if ($se <= 0) {
        return $base;
    }
    $z = ($pB - $pA) / $se;
    $p = 2 * (1 - cnt_norm_cdf(abs($z)));
    $p = max(0.0, min(1.0, $p));
    $significant = $p < 0.05;
    return [
        'z' => round($z, 3), 'p' => round($p, 4),
        'confidence' => round((1 - $p) * 100, 1),
        'significant' => $significant,
        'winner' => $significant ? ($pB > $pA ? 'b' : 'a') : null,
        'rate_a' => $rateA, 'rate_b' => $rateB,
    ];
}
/**
 * Deterministic weighted variant assignment: same visitor key always
 * lands in the same variant (sticky without a cookie), weights split
 * traffic. $variants = [['id'=>1,'weight'=>50],...]. Returns variant
 * row or null. Hash bucket is 0..9999 for fine weights.
 */
function cnt_ab_assign(array $variants, string $visitorKey): ?array
{
    $active = array_values(array_filter($variants,
        static fn($v) => (int)($v['weight'] ?? 0) > 0));
    if ($active === []) {
        return null;
    }
    $total = array_sum(array_map(static fn($v) => (int)$v['weight'], $active));
    $bucket = (int)(crc32($visitorKey) % 10000 + 10000) % 10000;
    $edge = 0;
    foreach ($active as $v) {
        $edge += (int)round((int)$v['weight'] / $total * 10000);
        if ($bucket < $edge) {
            return $v;
        }
    }
    return $active[count($active) - 1];
}
/** Sample size per variant to detect $mde relative lift at 95%/80%. */
function cnt_ab_sample_needed(float $baseRatePct, float $mdePct): int
{
    $p1 = max(0.0001, min(0.9999, $baseRatePct / 100));
    $p2 = max(0.0001, min(0.9999, $p1 * (1 + $mdePct / 100)));
    if (abs($p2 - $p1) < 1e-9) {
        return 0;
    }
    $zA = 1.96;   // 95% two-tailed
    $zB = 0.84;   // 80% power
    $pBar = ($p1 + $p2) / 2;
    $n = pow($zA * sqrt(2 * $pBar * (1 - $pBar))
        + $zB * sqrt($p1 * (1 - $p1) + $p2 * (1 - $p2)), 2)
        / pow($p2 - $p1, 2);
    return (int)ceil($n);
}
/* ------------------------------------------------------------------ */
/* Landing-page blocks (JSON) — validate, normalise, render            */
/* ------------------------------------------------------------------ */
/** Block types the builder supports. */
function cnt_block_types(): array
{
    return ['hero', 'heading', 'text', 'image', 'features', 'cta',
            'quote', 'faq', 'video', 'divider', 'stats', 'gallery'];
}
/** Default empty block of a type (used by the admin builder + seeds). */
function cnt_block_default(string $type): array
{
    $base = ['type' => $type, 'title_ku' => '', 'title_ar' => '', 'title_en' => '',
             'text_ku' => '', 'text_ar' => '', 'text_en' => ''];
    return match ($type) {
        'hero'     => $base + ['image' => '', 'cta_label_ku' => '', 'cta_label_ar' => '',
                               'cta_label_en' => '', 'cta_url' => ''],
        'image'    => $base + ['image' => '', 'alt_ku' => '', 'alt_ar' => '', 'alt_en' => ''],
        'features' => $base + ['items' => []],
        'cta'      => $base + ['cta_label_ku' => '', 'cta_label_ar' => '',
                               'cta_label_en' => '', 'cta_url' => ''],
        'quote'    => $base + ['author_ku' => '', 'author_ar' => '', 'author_en' => ''],
        'faq'      => $base + ['items' => []],
        'video'    => $base + ['video_url' => ''],
        'stats'    => $base + ['items' => []],
        'gallery'  => $base + ['images' => []],
        default    => $base,
    };
}
/**
 * Parse + validate blocks JSON from the admin builder.
 * Returns ['blocks'=>[...normalised...],'errors'=>[codes]].
 * Unknown types are dropped with an error note; text fields are kept
 * raw here and sanitised at render time.
 */
function cnt_parse_blocks(string $json): array
{
    $json = trim($json);
    if ($json === '') {
        return ['blocks' => [], 'errors' => []];
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return ['blocks' => [], 'errors' => ['invalid_json']];
    }
    $blocks = [];
    $errors = [];
    foreach ($data as $i => $raw) {
        if (!is_array($raw) || empty($raw['type'])) {
            $errors[] = 'block_' . $i . '_no_type';
            continue;
        }
        $type = strtolower((string)$raw['type']);
        if (!in_array($type, cnt_block_types(), true)) {
            $errors[] = 'block_' . $i . '_unknown_type';
            continue;
        }
        $block = cnt_block_default($type);
        foreach ($block as $key => $default) {
            if (array_key_exists($key, $raw)) {
                $block[$key] = $raw[$key];
            }
        }
        // Normalise repeating items to a list of plain arrays.
        foreach (['items', 'images'] as $listKey) {
            if (isset($block[$listKey])) {
                $items = [];
                foreach ((array)$block[$listKey] as $item) {
                    if (is_array($item)) {
                        $clean = [];
                        foreach ($item as $k => $v) {
                            $clean[(string)$k] = is_scalar($v) ? (string)$v : '';
                        }
                        $items[] = $clean;
                    } elseif (is_scalar($item)) {
                        $items[] = ['value' => (string)$item];
                    }
                }
                $block[$listKey] = array_slice($items, 0, 24);
            }
        }
        $blocks[] = $block;
        if (count($blocks) >= 40) {
            break;
        }
    }
    return ['blocks' => $blocks, 'errors' => $errors];
}
/** Encode blocks back to pretty JSON for the admin editor textarea. */
function cnt_blocks_json(array $blocks): string
{
    return (string)json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
/** YouTube/Vimeo embed URL from a watch URL, '' when not embeddable. */
function cnt_video_embed(string $url): string
{
    $url = trim($url);
    if (preg_match('#(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,20})#', $url, $m)) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1];
    }
    if (preg_match('#vimeo\.com/(\d+)#', $url, $m)) {
        return 'https://player.vimeo.com/video/' . $m[1];
    }
    return '';
}
/** Render one landing block to safe HTML in $lang. */
function cnt_render_block(array $b, string $lang): string
{
    $type = (string)($b['type'] ?? 'text');
    $title = cnt_field($b, 'title', $lang);
    $text = cnt_field($b, 'text', $lang);
    $h = '';
    switch ($type) {
        case 'hero':
            $h .= '<section class="cnt-block cnt-hero">';
            if (!empty($b['image']) && cnt_safe_url((string)$b['image'])) {
                $h .= '<img class="cnt-hero-img" src="' . cnt_e($b['image']) . '" alt="">';
            }
            if ($title !== '') {
                $h .= '<h1>' . cnt_e($title) . '</h1>';
            }
            if ($text !== '') {
                $h .= '<p class="cnt-lead">' . cnt_e($text) . '</p>';
            }
            $label = cnt_field($b, 'cta_label', $lang);
            if ($label !== '' && cnt_safe_url((string)($b['cta_url'] ?? ''))) {
                $h .= '<a class="cnt-btn" href="' . cnt_e($b['cta_url']) . '">' . cnt_e($label) . '</a>';
            }
            $h .= '</section>';
            break;
        case 'heading':
            $h .= '<section class="cnt-block">' . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '')
                . ($text !== '' ? '<p>' . cnt_e($text) . '</p>' : '') . '</section>';
            break;
        case 'text':
            $h .= '<section class="cnt-block cnt-prose">'
                . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '')
                . cnt_render_body($text) . '</section>';
            break;
        case 'image':
            $alt = cnt_field($b, 'alt', $lang);
            $h .= '<figure class="cnt-block cnt-figure">';
            if (!empty($b['image']) && cnt_safe_url((string)$b['image'])) {
                $h .= '<img src="' . cnt_e($b['image']) . '" alt="' . cnt_e($alt) . '" loading="lazy">';
            }
            if ($text !== '') {
                $h .= '<figcaption>' . cnt_e($text) . '</figcaption>';
            }
            $h .= '</figure>';
            break;
        case 'features':
            $h .= '<section class="cnt-block">'
                . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '')
                . '<div class="cnt-grid">';
            foreach ((array)($b['items'] ?? []) as $item) {
                $h .= '<article class="cnt-card">'
                    . (!empty($item['icon']) ? '<div class="cnt-icon">' . cnt_e(mb_substr((string)$item['icon'], 0, 4)) . '</div>' : '')
                    . '<h3>' . cnt_e(cnt_field($item, 'title', $lang)) . '</h3>'
                    . '<p>' . cnt_e(cnt_field($item, 'text', $lang)) . '</p></article>';
            }
            $h .= '</div></section>';
            break;
        case 'cta':
            $label = cnt_field($b, 'cta_label', $lang);
            $h .= '<section class="cnt-block cnt-cta">'
                . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '')
                . ($text !== '' ? '<p>' . cnt_e($text) . '</p>' : '');
            if ($label !== '' && cnt_safe_url((string)($b['cta_url'] ?? ''))) {
                $h .= '<a class="cnt-btn" href="' . cnt_e($b['cta_url']) . '">' . cnt_e($label) . '</a>';
            }
            $h .= '</section>';
            break;
        case 'quote':
            $author = cnt_field($b, 'author', $lang);
            $h .= '<blockquote class="cnt-block cnt-quote"><p>' . cnt_e($text) . '</p>'
                . ($author !== '' ? '<footer>' . cnt_e($author) . '</footer>' : '')
                . '</blockquote>';
            break;
        case 'faq':
            $h .= '<section class="cnt-block">'
                . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '');
            foreach ((array)($b['items'] ?? []) as $item) {
                $h .= '<details class="cnt-faq"><summary>'
                    . cnt_e(cnt_field($item, 'title', $lang)) . '</summary><p>'
                    . cnt_e(cnt_field($item, 'text', $lang)) . '</p></details>';
            }
            $h .= '</section>';
            break;
        case 'video':
            $embed = cnt_video_embed((string)($b['video_url'] ?? ''));
            $h .= '<section class="cnt-block">'
                . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '');
            if ($embed !== '') {
                $h .= '<div class="cnt-video"><iframe src="' . cnt_e($embed)
                    . '" loading="lazy" allowfullscreen title="' . cnt_e($title) . '"></iframe></div>';
            }
            $h .= '</section>';
            break;
        case 'stats':
            $h .= '<section class="cnt-block"><div class="cnt-stats">';
            foreach ((array)($b['items'] ?? []) as $item) {
                $h .= '<div class="cnt-stat"><strong>' . cnt_e($item['value'] ?? '') . '</strong>'
                    . '<span>' . cnt_e(cnt_field($item, 'title', $lang)) . '</span></div>';
            }
            $h .= '</div></section>';
            break;
        case 'gallery':
            $h .= '<section class="cnt-block">'
                . ($title !== '' ? '<h2>' . cnt_e($title) . '</h2>' : '')
                . '<div class="cnt-gallery">';
            foreach ((array)($b['images'] ?? []) as $img) {
                $src = is_array($img) ? (string)($img['src'] ?? $img['value'] ?? '') : (string)$img;
                if ($src !== '' && cnt_safe_url($src)) {
                    $h .= '<img src="' . cnt_e($src) . '" alt="" loading="lazy">';
                }
            }
            $h .= '</div></section>';
            break;
        case 'divider':
            $h .= '<hr class="cnt-divider">';
            break;
        default:
            $h .= '<section class="cnt-block">' . cnt_render_body($text) . '</section>';
    }
    return $h;
}
/** Render all blocks of a landing page. */
function cnt_render_blocks(array $blocks, string $lang): string
{
    $out = [];
    foreach ($blocks as $b) {
        if (is_array($b)) {
            $out[] = cnt_render_block($b, $lang);
        }
    }
    return implode("\n", $out);
}
/* ------------------------------------------------------------------ */
/* Popups / banners / redirects / comments — pure rules                */
/* ------------------------------------------------------------------ */
/**
 * Should a popup show now? Pure decision used by index.php (server
 * pick) and mirrored in module.js. $popup keys: is_active, starts_at,
 * ends_at, delay_seconds, frequency_days, trigger_type
 * (delay|scroll|exit|immediate), page_match ('' = everywhere).
 * $ctx: now (ts), last_seen (ts|null), path.
 */
function cnt_popup_should_show(array $popup, array $ctx): bool
{
    if (empty($popup['is_active'])) {
        return false;
    }
    $now = (int)($ctx['now'] ?? time());
    if (!empty($popup['starts_at']) && strtotime((string)$popup['starts_at']) > $now) {
        return false;
    }
    if (!empty($popup['ends_at']) && strtotime((string)$popup['ends_at']) < $now) {
        return false;
    }
    $match = trim((string)($popup['page_match'] ?? ''));
    $path = (string)($ctx['path'] ?? '');
    if ($match !== '' && !str_contains($path, $match)) {
        return false;
    }
    $lastSeen = $ctx['last_seen'] ?? null;
    $freqDays = max(0, (int)($popup['frequency_days'] ?? 0));
    if ($lastSeen !== null && $freqDays > 0
        && (int)$lastSeen + $freqDays * 86400 > $now) {
        return false;
    }
    return true;
}
/** Is a banner inside its active window right now? */
function cnt_banner_live(array $banner, ?int $now = null): bool
{
    if (empty($banner['is_active'])) {
        return false;
    }
    $now = $now ?? time();
    if (!empty($banner['starts_at']) && strtotime((string)$banner['starts_at']) > $now) {
        return false;
    }
    if (!empty($banner['ends_at']) && strtotime((string)$banner['ends_at']) < $now) {
        return false;
    }
    return true;
}
/**
 * Validate a redirect pair. Returns error code or '' when valid.
 * from must be a local path, to local or https, no self-loop.
 */
function cnt_redirect_error(string $from, string $to, int $code): string
{
    $from = trim($from);
    $to = trim($to);
    if ($from === '' || $to === '') {
        return 'empty';
    }
    if (!str_starts_with($from, '/') || str_starts_with($from, '//')
        || preg_match('/\s/', $from)) {
        return 'from_path';
    }
    if (!cnt_safe_url($to) || preg_match('/^(javascript|data|vbscript):/i', $to)) {
        return 'to_path';
    }
    if ($from === $to) {
        return 'loop';
    }
    if (!in_array($code, [301, 302, 307, 308], true)) {
        return 'code';
    }
    return '';
}
/**
 * Spam score for a comment 0..100 (higher = spammier). Heuristics:
 * links, repeated chars, ALL-CAPS, banned words, very short/long,
 * email-in-body. >= 60 auto-spam, 35-59 hold for moderation.
 */
function cnt_comment_spam_score(string $name, string $email, string $body): int
{
    $score = 0;
    $links = (int)preg_match_all('#https?://|www\.#i', $body);
    $score += min(45, $links * 15);
    if (preg_match('/(.)\1{7,}/u', $body)) {
        $score += 15;
    }
    $letters = preg_replace('/[^A-Za-z]/', '', $body) ?? '';
    if (strlen($letters) > 20 && $letters === strtoupper($letters)) {
        $score += 15;
    }
    $banned = ['viagra', 'casino', 'crypto giveaway', 'free money',
               'seo service', 'backlink', 'porn', 'lottery winner'];
    $lower = mb_strtolower($body, 'UTF-8');
    foreach ($banned as $w) {
        if (str_contains($lower, $w)) {
            $score += 25;
        }
    }
    if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/', $body)) {
        $score += 10;
    }
    $len = mb_strlen(trim($body), 'UTF-8');
    if ($len < 3) {
        $score += 20;
    } elseif ($len > 4000) {
        $score += 10;
    }
    if (preg_match('#https?://#i', $name)) {
        $score += 30;
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $score += 15;
    }
    return max(0, min(100, $score));
}
/** Moderation status a new comment should start in. */
function cnt_comment_initial_status(int $spamScore, bool $requireApproval): string
{
    if ($spamScore >= 60) {
        return 'spam';
    }
    if ($requireApproval || $spamScore >= 35) {
        return 'pending';
    }
    return 'approved';
}
/** Social platforms the hub knows icons/labels for. */
function cnt_social_platforms(): array
{
    return ['instagram', 'facebook', 'youtube', 'tiktok', 'x', 'telegram',
            'whatsapp', 'linkedin', 'github', 'website', 'email', 'phone'];
}
/** Short glyph label per platform (no external icon fonts). */
function cnt_social_glyph(string $platform): string
{
    return match (strtolower($platform)) {
        'instagram' => 'IG', 'facebook' => 'f', 'youtube' => '▶',
        'tiktok' => '♪', 'x' => '𝕏', 'telegram' => '✈',
        'whatsapp' => '☎', 'linkedin' => 'in', 'github' => 'GH',
        'email' => '@', 'phone' => '☎', default => '◉',
    };
}
/* ------------------------------------------------------------------ */
/* Content calendar maths                                              */
/* ------------------------------------------------------------------ */
/**
 * Month grid: weeks of 7 cells, Monday-first. Each cell:
 * ['date'=>'Y-m-d','day'=>int,'in_month'=>bool,'is_today'=>bool].
 */
function cnt_calendar_grid(int $year, int $month, ?string $today = null): array
{
    $today = $today ?? date('Y-m-d');
    $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $lead = (int)$first->format('N') - 1; // Monday = 1
    $start = $first->modify('-' . $lead . ' days');
    $weeks = [];
    $cursor = $start;
    for ($w = 0; $w < 6; $w++) {
        $week = [];
        for ($d = 0; $d < 7; $d++) {
            $date = $cursor->format('Y-m-d');
            $week[] = [
                'date' => $date,
                'day' => (int)$cursor->format('j'),
                'in_month' => (int)$cursor->format('n') === $month,
                'is_today' => $date === $today,
            ];
            $cursor = $cursor->modify('+1 day');
        }
        $weeks[] = $week;
        // Stop once the whole next week is outside the month.
        if ((int)$cursor->format('n') !== $month && $w >= 3) {
            break;
        }
    }
    return $weeks;
}
/** Prev/next month pair for calendar navigation. */
function cnt_calendar_nav(int $year, int $month): array
{
    $cur = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $prev = $cur->modify('-1 month');
    $next = $cur->modify('+1 month');
    return [
        'prev' => [(int)$prev->format('Y'), (int)$prev->format('n')],
        'next' => [(int)$next->format('Y'), (int)$next->format('n')],
        'label' => $cur->format('Y-m'),
    ];
}
/** Group dated items (each with a date-ish field) by Y-m-d. */
function cnt_group_by_date(array $items, string $field): array
{
    $out = [];
    foreach ($items as $item) {
        $raw = (string)($item[$field] ?? '');
        if ($raw === '') {
            continue;
        }
        $day = substr($raw, 0, 10);
        $out[$day][] = $item;
    }
    ksort($out);
    return $out;
}
/** Post status derived from schedule: scheduled posts go live by date. */
function cnt_post_is_live(array $post, ?int $now = null): bool
{
    $now = $now ?? time();
    $status = (string)($post['status'] ?? 'draft');
    if ($status === 'published') {
        return empty($post['published_at'])
            || strtotime((string)$post['published_at']) <= $now;
    }
    if ($status === 'scheduled') {
        return !empty($post['scheduled_at'])
            && strtotime((string)$post['scheduled_at']) <= $now;
    }
    return false;
}
/* ------------------------------------------------------------------ */
/* DB helpers — prepared statements, graceful when tables missing      */
/* ------------------------------------------------------------------ */
/** True when the platform DB layer exists and $table is present. */
function cnt_table(string $table): bool
{
    if (!function_exists('db') || !function_exists('table_exists')) {
        return false;
    }
    try {
        return table_exists($table);
    } catch (Throwable $ex) {
        return false;
    }
}
/** Run a prepared SELECT, [] on any failure (missing table etc.). */
function cnt_query(string $sql, array $params = []): array
{
    if (!function_exists('db')) {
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
/** Run a prepared SELECT for one row, null on failure / no row. */
function cnt_query_one(string $sql, array $params = []): ?array
{
    $rows = cnt_query($sql, $params);
    return $rows[0] ?? null;
}
/** Run a prepared write; returns affected rows, -1 on failure. */
function cnt_exec(string $sql, array $params = []): int
{
    if (!function_exists('db')) {
        return -1;
    }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    } catch (Throwable $ex) {
        return -1;
    }
}
/** Which module tables exist (for the admin setup notice). */
function cnt_tables_status(): array
{
    $tables = ['mv_cnt_posts', 'mv_cnt_categories', 'mv_cnt_tags',
               'mv_cnt_post_tags', 'mv_cnt_comments', 'mv_cnt_landing',
               'mv_cnt_popups', 'mv_cnt_banners', 'mv_cnt_ab_tests',
               'mv_cnt_ab_variants', 'mv_cnt_ab_events',
               'mv_cnt_social', 'mv_cnt_redirects', 'mv_cnt_calendar'];
    $out = [];
    foreach ($tables as $t) {
        $out[$t] = cnt_table($t);
    }
    return $out;
}
/** All module tables present? */
function cnt_installed(): bool
{
    return !in_array(false, cnt_tables_status(), true);
}
/* ---- Posts ---- */
/**
 * Public post list with filters: category slug, tag slug, search q,
 * featured only. Only live posts (published, or scheduled-and-due).
 */
function cnt_posts(array $opts = []): array
{
    if (!cnt_table('mv_cnt_posts')) {
        return [];
    }
    $limit = max(1, min(100, (int)($opts['limit'] ?? 24)));
    $offset = max(0, (int)($opts['offset'] ?? 0));
    $sql = 'SELECT p.*, c.slug AS category_slug,'
        . ' c.name_ku AS category_ku, c.name_ar AS category_ar, c.name_en AS category_en'
        . ' FROM mv_cnt_posts p'
        . ' LEFT JOIN mv_cnt_categories c ON c.id = p.category_id'
        . ' WHERE p.deleted_at IS NULL'
        . ' AND ((p.status = \'published\' AND (p.published_at IS NULL OR p.published_at <= NOW()))'
        . '      OR (p.status = \'scheduled\' AND p.scheduled_at IS NOT NULL AND p.scheduled_at <= NOW()))';
    $params = [];
    if (!empty($opts['category'])) {
        $sql .= ' AND c.slug = ?';
        $params[] = (string)$opts['category'];
    }
    if (!empty($opts['tag'])) {
        $sql .= ' AND p.id IN (SELECT pt.post_id FROM mv_cnt_post_tags pt'
            . ' JOIN mv_cnt_tags t ON t.id = pt.tag_id WHERE t.slug = ?)';
        $params[] = (string)$opts['tag'];
    }
    if (!empty($opts['q'])) {
        $sql .= ' AND (p.title_ku LIKE ? OR p.title_ar LIKE ? OR p.title_en LIKE ?'
            . ' OR p.body_ku LIKE ? OR p.body_ar LIKE ? OR p.body_en LIKE ?)';
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string)$opts['q']) . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    if (!empty($opts['featured'])) {
        $sql .= ' AND p.is_featured = 1';
    }
    $sql .= ' ORDER BY p.is_featured DESC, COALESCE(p.published_at, p.scheduled_at, p.created_at) DESC'
        . ' LIMIT ' . $limit . ' OFFSET ' . $offset;
    return cnt_query($sql, $params);
}
/** Count matching cnt_posts() filters (for pagination). */
function cnt_posts_count(array $opts = []): int
{
    if (!cnt_table('mv_cnt_posts')) {
        return 0;
    }
    $sql = 'SELECT COUNT(*) AS n FROM mv_cnt_posts p'
        . ' LEFT JOIN mv_cnt_categories c ON c.id = p.category_id'
        . ' WHERE p.deleted_at IS NULL'
        . ' AND ((p.status = \'published\' AND (p.published_at IS NULL OR p.published_at <= NOW()))'
        . '      OR (p.status = \'scheduled\' AND p.scheduled_at IS NOT NULL AND p.scheduled_at <= NOW()))';
    $params = [];
    if (!empty($opts['category'])) {
        $sql .= ' AND c.slug = ?';
        $params[] = (string)$opts['category'];
    }
    if (!empty($opts['tag'])) {
        $sql .= ' AND p.id IN (SELECT pt.post_id FROM mv_cnt_post_tags pt'
            . ' JOIN mv_cnt_tags t ON t.id = pt.tag_id WHERE t.slug = ?)';
        $params[] = (string)$opts['tag'];
    }
    if (!empty($opts['q'])) {
        $sql .= ' AND (p.title_ku LIKE ? OR p.title_ar LIKE ? OR p.title_en LIKE ?)';
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string)$opts['q']) . '%';
        array_push($params, $like, $like, $like);
    }
    $row = cnt_query_one($sql, $params);
    return (int)($row['n'] ?? 0);
}
/** One live post by slug (public), null when missing/not live. */
function cnt_post_by_slug(string $slug): ?array
{
    if (!cnt_table('mv_cnt_posts')) {
        return null;
    }
    $row = cnt_query_one(
        'SELECT p.*, c.slug AS category_slug, c.name_ku AS category_ku,'
        . ' c.name_ar AS category_ar, c.name_en AS category_en'
        . ' FROM mv_cnt_posts p LEFT JOIN mv_cnt_categories c ON c.id = p.category_id'
        . ' WHERE p.slug = ? AND p.deleted_at IS NULL LIMIT 1',
        [$slug]
    );
    if ($row === null || !cnt_post_is_live($row)) {
        return null;
    }
    return $row;
}
/** Increment a post's view counter (best effort). */
function cnt_post_hit(int $postId): void
{
    if (cnt_table('mv_cnt_posts')) {
        cnt_exec('UPDATE mv_cnt_posts SET views = views + 1 WHERE id = ?', [$postId]);
    }
}
/** Related posts: same category first, then newest, excluding self. */
function cnt_related_posts(array $post, int $limit = 3): array
{
    if (!cnt_table('mv_cnt_posts')) {
        return [];
    }
    $limit = max(1, min(12, $limit));
    return cnt_query(
        'SELECT p.* FROM mv_cnt_posts p WHERE p.deleted_at IS NULL AND p.id <> ?'
        . ' AND p.status = \'published\''
        . ' ORDER BY (p.category_id <=> ?) DESC,'
        . ' COALESCE(p.published_at, p.created_at) DESC LIMIT ' . $limit,
        [(int)$post['id'], $post['category_id'] ?? null]
    );
}
/** Prev/next live posts around $post by publish date. */
function cnt_post_neighbours(array $post): array
{
    if (!cnt_table('mv_cnt_posts')) {
        return ['prev' => null, 'next' => null];
    }
    $when = (string)($post['published_at'] ?? $post['created_at'] ?? date('Y-m-d H:i:s'));
    $prev = cnt_query_one(
        'SELECT id, slug, title_ku, title_ar, title_en FROM mv_cnt_posts'
        . ' WHERE deleted_at IS NULL AND status = \'published\' AND id <> ?'
        . ' AND COALESCE(published_at, created_at) < ?'
        . ' ORDER BY COALESCE(published_at, created_at) DESC LIMIT 1',
        [(int)$post['id'], $when]
    );
    $next = cnt_query_one(
        'SELECT id, slug, title_ku, title_ar, title_en FROM mv_cnt_posts'
        . ' WHERE deleted_at IS NULL AND status = \'published\' AND id <> ?'
        . ' AND COALESCE(published_at, created_at) > ?'
        . ' ORDER BY COALESCE(published_at, created_at) ASC LIMIT 1',
        [(int)$post['id'], $when]
    );
    return ['prev' => $prev, 'next' => $next];
}
/** Ensure a slug is unique in $table (appends -2, -3, ...). */
function cnt_unique_slug(string $table, string $slug, int $excludeId = 0): string
{
    $allowed = ['mv_cnt_posts', 'mv_cnt_categories', 'mv_cnt_tags', 'mv_cnt_landing'];
    if (!in_array($table, $allowed, true) || !cnt_table($table)) {
        return $slug;
    }
    $base = $slug;
    $n = 1;
    while (true) {
        $row = cnt_query_one(
            'SELECT id FROM ' . $table . ' WHERE slug = ? AND id <> ? LIMIT 1',
            [$slug, $excludeId]
        );
        if ($row === null) {
            return $slug;
        }
        $n++;
        $slug = $base . '-' . $n;
    }
}
/* ---- Categories & tags ---- */
function cnt_categories(bool $withCounts = false): array
{
    if (!cnt_table('mv_cnt_categories')) {
        return [];
    }
    $sql = 'SELECT c.*' . ($withCounts
        ? ', (SELECT COUNT(*) FROM mv_cnt_posts p WHERE p.category_id = c.id'
          . ' AND p.deleted_at IS NULL AND p.status = \'published\') AS post_count'
        : '')
        . ' FROM mv_cnt_categories c WHERE c.deleted_at IS NULL'
        . ' ORDER BY c.sort_order, c.id';
    return cnt_query($sql);
}
function cnt_tags(bool $withCounts = false): array
{
    if (!cnt_table('mv_cnt_tags')) {
        return [];
    }
    $sql = 'SELECT t.*' . ($withCounts
        ? ', (SELECT COUNT(*) FROM mv_cnt_post_tags pt WHERE pt.tag_id = t.id) AS post_count'
        : '')
        . ' FROM mv_cnt_tags t ORDER BY t.name_en, t.id';
    return cnt_query($sql);
}
/** Tags attached to a post. */
function cnt_post_tags(int $postId): array
{
    if (!cnt_table('mv_cnt_post_tags') || !cnt_table('mv_cnt_tags')) {
        return [];
    }
    return cnt_query(
        'SELECT t.* FROM mv_cnt_tags t'
        . ' JOIN mv_cnt_post_tags pt ON pt.tag_id = t.id'
        . ' WHERE pt.post_id = ? ORDER BY t.name_en',
        [$postId]
    );
}
/**
 * Replace a post's tags from a comma list of names (ku/ar/en mixed).
 * Creates missing tags (slug from name), removes detached ones.
 */
function cnt_sync_post_tags(int $postId, string $namesCsv): void
{
    if (!cnt_table('mv_cnt_tags') || !cnt_table('mv_cnt_post_tags')) {
        return;
    }
    $names = array_filter(array_map('trim',
        preg_split('/[,،;]+/u', $namesCsv) ?: []));
    $tagIds = [];
    foreach (array_slice($names, 0, 20) as $name) {
        $slug = cnt_slugify($name, 80);
        $row = cnt_query_one('SELECT id FROM mv_cnt_tags WHERE slug = ? LIMIT 1', [$slug]);
        if ($row === null) {
            cnt_exec('INSERT INTO mv_cnt_tags (slug, name_ku, name_ar, name_en) VALUES (?,?,?,?)',
                [$slug, $name, $name, $name]);
            $row = cnt_query_one('SELECT id FROM mv_cnt_tags WHERE slug = ? LIMIT 1', [$slug]);
        }
        if ($row !== null) {
            $tagIds[] = (int)$row['id'];
        }
    }
    cnt_exec('DELETE FROM mv_cnt_post_tags WHERE post_id = ?', [$postId]);
    foreach (array_unique($tagIds) as $tagId) {
        cnt_exec('INSERT IGNORE INTO mv_cnt_post_tags (post_id, tag_id) VALUES (?,?)',
            [$postId, $tagId]);
    }
}
/* ---- Comments ---- */
/** Approved comments for a post, oldest first (threading in the view). */
function cnt_comments(int $postId, string $status = 'approved'): array
{
    if (!cnt_table('mv_cnt_comments')) {
        return [];
    }
    return cnt_query(
        'SELECT * FROM mv_cnt_comments WHERE post_id = ? AND status = ?'
        . ' AND deleted_at IS NULL ORDER BY created_at ASC, id ASC',
        [$postId, $status]
    );
}
/** Approved comment count per post id (for list badges). */
function cnt_comment_counts(array $postIds): array
{
    if ($postIds === [] || !cnt_table('mv_cnt_comments')) {
        return [];
    }
    $ids = array_map('intval', $postIds);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = cnt_query(
        'SELECT post_id, COUNT(*) AS n FROM mv_cnt_comments'
        . ' WHERE status = \'approved\' AND deleted_at IS NULL'
        . ' AND post_id IN (' . $in . ') GROUP BY post_id',
        $ids
    );
    $out = [];
    foreach ($rows as $r) {
        $out[(int)$r['post_id']] = (int)$r['n'];
    }
    return $out;
}
/** Insert a comment; returns new id or 0. IP stored hashed only. */
function cnt_add_comment(int $postId, ?int $parentId, string $name,
                         string $email, string $body, string $ip,
                         bool $requireApproval = true): array
{
    if (!cnt_table('mv_cnt_comments')) {
        return ['id' => 0, 'status' => 'pending', 'spam' => 0];
    }
    $spam = cnt_comment_spam_score($name, $email, $body);
    $status = cnt_comment_initial_status($spam, $requireApproval);
    cnt_exec(
        'INSERT INTO mv_cnt_comments'
        . ' (post_id, parent_id, author_name, author_email, body, status, spam_score, ip_hash)'
        . ' VALUES (?,?,?,?,?,?,?,?)',
        [$postId, $parentId, mb_substr(trim($name), 0, 120),
         mb_substr(trim($email), 0, 160), mb_substr(trim($body), 0, 5000),
         $status, $spam, hash('sha256', $ip)]
    );
    $row = cnt_query_one('SELECT LAST_INSERT_ID() AS id');
    return ['id' => (int)($row['id'] ?? 0), 'status' => $status, 'spam' => $spam];
}
/* ---- Landing / popups / banners / social / redirects ---- */
function cnt_landing_by_slug(string $slug): ?array
{
    if (!cnt_table('mv_cnt_landing')) {
        return null;
    }
    $row = cnt_query_one(
        'SELECT * FROM mv_cnt_landing WHERE slug = ? AND is_active = 1'
        . ' AND deleted_at IS NULL LIMIT 1',
        [$slug]
    );
    if ($row !== null) {
        cnt_exec('UPDATE mv_cnt_landing SET views = views + 1 WHERE id = ?',
            [(int)$row['id']]);
    }
    return $row;
}
function cnt_live_popups(string $path): array
{
    if (!cnt_table('mv_cnt_popups')) {
        return [];
    }
    $rows = cnt_query(
        'SELECT * FROM mv_cnt_popups WHERE is_active = 1 AND deleted_at IS NULL'
        . ' ORDER BY priority DESC, id ASC'
    );
    return array_values(array_filter($rows,
        static fn($p) => cnt_popup_should_show($p, ['path' => $path])));
}
function cnt_live_banners(string $position): array
{
    if (!cnt_table('mv_cnt_banners')) {
        return [];
    }
    $rows = cnt_query(
        'SELECT * FROM mv_cnt_banners WHERE is_active = 1 AND position = ?'
        . ' AND deleted_at IS NULL ORDER BY sort_order, id',
        [$position]
    );
    return array_values(array_filter($rows,
        static fn($b) => cnt_banner_live($b)));
}
function cnt_social_links(): array
{
    if (!cnt_table('mv_cnt_social')) {
        return [];
    }
    return cnt_query(
        'SELECT * FROM mv_cnt_social WHERE is_active = 1 AND deleted_at IS NULL'
        . ' ORDER BY sort_order, id'
    );
}
/** Active redirect for a path from the module table, or null. */
function cnt_redirect_for(string $path): ?array
{
    if (!cnt_table('mv_cnt_redirects')) {
        return null;
    }
    $row = cnt_query_one(
        'SELECT * FROM mv_cnt_redirects WHERE from_path = ? AND is_active = 1'
        . ' AND deleted_at IS NULL LIMIT 1',
        [$path]
    );
    if ($row !== null) {
        cnt_exec('UPDATE mv_cnt_redirects SET hits = hits + 1 WHERE id = ?',
            [(int)$row['id']]);
    }
    return $row;
}
/* ---- A/B tests ---- */
/** Running test by key with its variants, or null. */
function cnt_ab_test(string $key): ?array
{
    if (!cnt_table('mv_cnt_ab_tests')) {
        return null;
    }
    $test = cnt_query_one(
        'SELECT * FROM mv_cnt_ab_tests WHERE test_key = ? AND status = \'running\''
        . ' AND deleted_at IS NULL LIMIT 1',
        [$key]
    );
    if ($test === null) {
        return null;
    }
    $test['variants'] = cnt_query(
        'SELECT * FROM mv_cnt_ab_variants WHERE test_id = ? ORDER BY id',
        [(int)$test['id']]
    );
    return $test;
}
/**
 * Record an A/B event ('view' or 'conversion') for a variant and bump
 * the variant counters. Visitor stored hashed only.
 */
function cnt_ab_record(int $variantId, string $event, string $visitorKey): bool
{
    if (!in_array($event, ['view', 'conversion'], true)
        || !cnt_table('mv_cnt_ab_variants')) {
        return false;
    }
    $col = $event === 'view' ? 'visitors' : 'conversions';
    $ok = cnt_exec(
        'UPDATE mv_cnt_ab_variants SET ' . $col . ' = ' . $col . ' + 1 WHERE id = ?',
        [$variantId]
    );
    if ($ok >= 0 && cnt_table('mv_cnt_ab_events')) {
        cnt_exec(
            'INSERT INTO mv_cnt_ab_events (variant_id, event_type, visitor_hash)'
            . ' VALUES (?,?,?)',
            [$variantId, $event, hash('sha256', $visitorKey)]
        );
    }
    return $ok >= 0;
}
/* ---- Calendar ---- */
/**
 * Calendar items for a month: scheduled/published posts + manual
 * calendar entries, grouped by Y-m-d. Each item gains 'kind' and
 * 'label_ku/ar/en' so the admin view stays simple.
 */
function cnt_calendar_month(int $year, int $month): array
{
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to = date('Y-m-t', strtotime($from));
    $items = [];
    if (cnt_table('mv_cnt_posts')) {
        $rows = cnt_query(
            'SELECT id, slug, title_ku, title_ar, title_en, status,'
            . ' COALESCE(scheduled_at, published_at) AS when_at'
            . ' FROM mv_cnt_posts WHERE deleted_at IS NULL'
            . ' AND COALESCE(scheduled_at, published_at) BETWEEN ? AND ?'
            . ' ORDER BY when_at',
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );
        foreach ($rows as $r) {
            $r['kind'] = 'post';
            $r['date'] = substr((string)$r['when_at'], 0, 10);
            $items[] = $r;
        }
    }
    if (cnt_table('mv_cnt_calendar')) {
        $rows = cnt_query(
            'SELECT * FROM mv_cnt_calendar WHERE deleted_at IS NULL'
            . ' AND event_date BETWEEN ? AND ? ORDER BY event_date, id',
            [$from, $to]
        );
        foreach ($rows as $r) {
            $r['kind'] = 'event';
            $r['date'] = substr((string)$r['event_date'], 0, 10);
            $items[] = $r;
        }
    }
    return cnt_group_by_date($items, 'date');
}
/** Dashboard counters for the admin overview (0s when not installed). */
function cnt_stats(): array
{
    $one = static function (string $table, string $where = '1=1'): int {
        if (!cnt_table($table)) {
            return 0;
        }
        $row = cnt_query_one('SELECT COUNT(*) AS n FROM ' . $table . ' WHERE ' . $where);
        return (int)($row['n'] ?? 0);
    };
    return [
        'posts'        => $one('mv_cnt_posts', 'deleted_at IS NULL'),
        'published'    => $one('mv_cnt_posts', "deleted_at IS NULL AND status='published'"),
        'drafts'       => $one('mv_cnt_posts', "deleted_at IS NULL AND status='draft'"),
        'scheduled'    => $one('mv_cnt_posts', "deleted_at IS NULL AND status='scheduled'"),
        'categories'   => $one('mv_cnt_categories', 'deleted_at IS NULL'),
        'tags'         => $one('mv_cnt_tags'),
        'pending'      => $one('mv_cnt_comments', "deleted_at IS NULL AND status='pending'"),
        'spam'         => $one('mv_cnt_comments', "deleted_at IS NULL AND status='spam'"),
        'landing'      => $one('mv_cnt_landing', 'deleted_at IS NULL'),
        'popups'       => $one('mv_cnt_popups', 'deleted_at IS NULL AND is_active=1'),
        'banners'      => $one('mv_cnt_banners', 'deleted_at IS NULL AND is_active=1'),
        'ab_running'   => $one('mv_cnt_ab_tests', "deleted_at IS NULL AND status='running'"),
        'social'       => $one('mv_cnt_social', 'deleted_at IS NULL'),
        'redirects'    => $one('mv_cnt_redirects', 'deleted_at IS NULL AND is_active=1'),
    ];
}
