<?php
/** Expects: $lang, $t ; optional $pageTitle, $pageDesc, $ogImage, $bodyClass */
$GLOBALS['lang'] = $lang; $GLOBALS['t'] = $t;
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$hex = fn($k,$d) => preg_match('/^#[0-9a-fA-F]{6}$/', cf($k,'en',$d)) ? cf($k,'en',$d) : $d;
$accent=$hex('accent_color','#e8102e'); $accent2=$hex('accent_color_2','#ff2b47');
$gold=$hex('gold_color','#c9a227'); $bgc=$hex('bg_color','#050506');
$logo=cf('logo','en','assets/img/logo.webp'); $favicon=cf('favicon','en',$logo);
$seoTitle=$pageTitle ?? cf('seo_title',$lang); $seoDesc=$pageDesc ?? cf('seo_description',$lang);
$og=$ogImage ?? cf('og_image','en',$logo);
$menuExtra=[];
foreach (preg_split('/\r?\n/', setting('menu_extra','')) as $line) {
    $p=array_map('trim',explode('|',$line));
    if (count($p)>=2 && $p[0]!=='' && $p[1]!=='') $menuExtra[]=$p;
}
$nav=[
 ['index.php?lang='.$lang.'#home',$t['nav_home']],['index.php?lang='.$lang.'#services',$t['nav_services']],
 ['index.php?lang='.$lang.'#projects',$t['nav_projects']],['pricing.php?lang='.$lang,$t['nav_pricing']],
 ['blog.php?lang='.$lang,$t['nav_blog']],['events.php?lang='.$lang,$t['nav_events']],
 ['courses.php?lang='.$lang,$t['nav_courses']],['careers.php?lang='.$lang,$t['nav_careers']],
 ['kb.php?lang='.$lang,$t['nav_kb']],['modules/index.php?lang='.$lang,$t['nav_modules'] ?? '◉ Platform'],['index.php?lang='.$lang.'#contact',$t['nav_contact']],
];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($seoTitle) ?></title>
<meta name="description" content="<?= e($seoDesc) ?>">
<meta name="keywords" content="<?= e(cf('seo_keywords','en')) ?>">
<meta property="og:title" content="<?= e($seoTitle) ?>"><meta property="og:description" content="<?= e($seoDesc) ?>">
<meta property="og:type" content="website"><meta property="og:image" content="<?= e(base_url().'/'.ltrim($og,'/')) ?>">
<meta name="twitter:card" content="summary_large_image">
<?php foreach (['ku','ar','en'] as $hl): ?><link rel="alternate" hreflang="<?= $hl ?>" href="<?= e(base_url().'/'.basename($_SERVER['SCRIPT_NAME']??'index.php').'?lang='.$hl) ?>"><?php endforeach; ?>
<link rel="icon" href="<?= e($favicon) ?>"><link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="<?= e($accent) ?>">
<link rel="stylesheet" href="assets/css/style.css">
<style>:root{--red:<?= e($accent) ?>;--red2:<?= e($accent2) ?>;--gold:<?= e($gold) ?>;--bg:<?= e($bgc) ?>}</style>
</head>
<body class="<?= e($bodyClass ?? '') ?>" data-lang="<?= e($lang) ?>">
<div id="preloader" aria-hidden="true"><div class="pre-eye"><span></span></div><p>MECHA<b>VISION</b></p></div>
<div id="cursorGlow" aria-hidden="true"></div><div id="progressBar" aria-hidden="true"></div>
<?php if (cf_bool('announcement_on',false)): ?><div class="announce"><a href="<?= e(cf('announcement_url','en','#contact')) ?>"><?= e(cf('announcement_text',$lang)) ?></a></div><?php endif; ?>
<header><div class="wrap nav">
<a class="brand" href="index.php?lang=<?= e($lang) ?>"><img src="<?= e($logo) ?>" alt="<?= e(cf('site_name','en','Mechavision')) ?>"><?= e(strtoupper(cf('site_name','en','Mechavision'))) ?></a>
<button class="burger" id="burger" aria-label="Menu">☰</button>
<nav class="nav-links" id="navLinks">
<?php foreach ($nav as [$url,$label]): ?><a href="<?= e($url) ?>"><?= e($label) ?></a><?php endforeach; ?>
<?php foreach ($menuExtra as $p): ?><a href="<?= e($p[1]) ?>"><?= e($p[0]) ?></a><?php endforeach; ?>
</nav>
<div class="nav-tools">
<a class="tool-btn" href="search.php?lang=<?= e($lang) ?>" title="<?= e($t['nav_search']) ?>">⌕</a>
<a class="tool-btn portal-btn" href="portal.php?lang=<?= e($lang) ?>"><?= e($t['nav_portal']) ?></a>
<div class="langs"><a href="?lang=ku" class="<?= $lang==='ku'?'on':'' ?>">کوردی</a><a href="?lang=ar" class="<?= $lang==='ar'?'on':'' ?>">العربية</a><a href="?lang=en" class="<?= $lang==='en'?'on':'' ?>">EN</a></div>
</div></div></header>
<main>
