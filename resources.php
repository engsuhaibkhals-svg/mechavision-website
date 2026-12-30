<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'resources.php');
$rows=db()->query('SELECT * FROM resources WHERE is_active=1 AND deleted_at IS NULL ORDER BY id')->fetchAll();
$pageTitle=cf('resources_title',$lang).' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">▦</p><h1><?= e(cf('resources_title',$lang)) ?></h1><p class="sub"><?= e(cf('resources_sub',$lang)) ?></p></div></section>
<section><div class="wrap"><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">
<?php foreach($rows as $r): ?><article class="card reveal"><p class="cat"><?= e($r['kind']) ?></p>
<h3><?= e(field($r,'title',$lang)) ?></h3><p><?= e(field($r,'desc',$lang)) ?></p>
<p style="margin-top:16px"><a class="btn btn-red" href="<?= e($r['file_url']) ?>"><?= e($t['download']) ?></a></p></article><?php endforeach; ?>
</div></div></section>
<?php require __DIR__.'/includes/footer.php'; ?>