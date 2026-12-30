<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'press.php');
$pageTitle=cf('press_title',$lang).' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">◉</p><h1><?= e(cf('press_title',$lang)) ?></h1><p class="sub"><?= e(cf('press_sub',$lang)) ?></p></div></section>
<section><div class="wrap prose">
<img src="<?= e(cf('logo','en','assets/img/logo.webp')) ?>" alt="Mechavision" style="width:180px;border-radius:24px;display:block;margin:0 auto 26px">
<h2 style="color:#fff"><?= e($t['press_facts']) ?></h2>
<p><b><?= e(cf('site_name','en','Mechavision')) ?></b> — <?= e(cf('slogan',$lang)) ?></p>
<p><?= e(cf('about_text',$lang)) ?></p>
<p><?= e(cf('contact_email','en',setting('email'))) ?> <?= e(cf('contact_phone','en',setting('phone'))) ?> · <?= e(cf('contact_city',$lang)) ?></p>
<p style="display:flex;gap:10px;flex-wrap:wrap"><a class="btn btn-red" href="<?= e(cf('logo','en','assets/img/logo.webp')) ?>" download><?= e($t['download']) ?> Logo</a>
<a class="btn btn-ghost" href="index.php?lang=<?= e($lang) ?>#contact"><?= e($t['nav_contact']) ?></a></p>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>