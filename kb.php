<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'kb.php');
$cats=db()->query('SELECT * FROM kb_categories WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id')->fetchAll();
$arts=db()->query('SELECT * FROM kb_articles WHERE is_active=1 AND deleted_at IS NULL ORDER BY id')->fetchAll();
$pageTitle=cf('kb_title',$lang).' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">?</p><h1><?= e(cf('kb_title',$lang)) ?></h1><p class="sub"><?= e(cf('kb_sub',$lang)) ?></p></div></section>
<section><div class="wrap" style="max-width:860px">
<?php foreach($cats as $c): ?><h2 style="margin:30px 0 16px"><?= e(field($c,'name',$lang)) ?></h2>
<?php foreach($arts as $a): if((int)$a['category_id']===(int)$c['id']): ?>
<details><summary><?= e(field($a,'title',$lang)) ?></summary><p><?= nl2br(e(field($a,'body',$lang))) ?></p></details>
<?php endif; endforeach; endforeach; ?>
<?php $uncat=array_filter($arts,fn($a)=>empty($a['category_id'])); if($uncat): ?><h2 style="margin:30px 0 16px">—</h2>
<?php foreach($uncat as $a): ?><details><summary><?= e(field($a,'title',$lang)) ?></summary><p><?= nl2br(e(field($a,'body',$lang))) ?></p></details><?php endforeach; endif; ?>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>