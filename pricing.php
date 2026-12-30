<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'pricing.php');
$plans=db()->query('SELECT * FROM pricing_plans WHERE is_active=1 AND deleted_at IS NULL ORDER BY sort_order,id')->fetchAll();
$pageTitle=cf('pricing_title',$lang).' — Mechavision';
require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">◆</p><h1><?= e(cf('pricing_title',$lang)) ?></h1><p class="sub"><?= e(cf('pricing_sub',$lang)) ?></p></div></section>
<section><div class="wrap"><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">
<?php foreach($plans as $pl): ?><article class="card price-card reveal <?= $pl['is_popular']?'gold':'' ?>">
<?php if($pl['is_popular']): ?><span class="popular-tag"><?= e($t['popular']) ?></span><?php endif; ?>
<h3><?= e(field($pl,'name',$lang)) ?></h3><p class="price"><?= e($pl['price']) ?></p><p><?= e($t['per_project']) ?></p>
<ul><?php foreach(explode('|',field($pl,'features',$lang)) as $f): if(trim($f)!==''): ?><li>◉ <?= e(trim($f)) ?></li><?php endif; endforeach; ?></ul>
<a class="btn <?= $pl['is_popular']?'btn-red':'btn-ghost' ?>" href="index.php?lang=<?= e($lang) ?>#contact"><?= e($t['choose_plan']) ?></a></article><?php endforeach; ?>
</div>
<div style="overflow-x:auto;margin-top:44px"><table style="width:100%;border-collapse:collapse;background:var(--panel)">
<tr><th style="padding:14px;text-align:start"><?= e($t['pricing_title']) ?></th><?php foreach($plans as $pl): ?><th style="padding:14px"><?= e(field($pl,'name',$lang)) ?><br><?= e($pl['price']) ?></th><?php endforeach; ?></tr>
<?php $all=[]; foreach($plans as $pl) foreach(explode('|',field($pl,'features',$lang)) as $f) if(trim($f)!=='') $all[trim($f)]=1;
foreach(array_keys($all) as $f): ?><tr><td style="padding:12px;border-top:1px solid var(--line)"><?= e($f) ?></td>
<?php foreach($plans as $pl): ?><td style="padding:12px;border-top:1px solid var(--line);text-align:center"><?= in_array($f,array_map('trim',explode('|',field($pl,'features',$lang))),true)?'◉':'—' ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</table></div></div></section>
<?php require __DIR__.'/includes/footer.php'; ?>