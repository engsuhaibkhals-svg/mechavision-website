<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
http_response_code(404); public_guard($lang,$t,'404.php');
$pageTitle=$t['not_found_title']; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero" style="min-height:80vh"><div class="wrap">
<div class="eye-zone"><div class="eye-frame"><div class="eye open" id="eye"><div class="iris" id="iris"><span class="glint"></span></div><div class="scan"></div><div class="lid top"></div><div class="lid bottom"></div></div></div></div>
<h1><?= e($t['not_found_title']) ?></h1><p class="sub"><?= e($t['not_found_text']) ?></p>
<p><a class="btn btn-red" href="index.php?lang=<?= e($lang) ?>"><?= e($t['go_home']) ?></a>
<a class="btn btn-ghost" href="search.php?lang=<?= e($lang) ?>"><?= e($t['nav_search']) ?></a></p>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>