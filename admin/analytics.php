<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
admin_header('ئانالیتیکس');
if(!table_exists('page_views')){echo '<p>خشتەی page_views نییە — upgrade.sql هاوردە بکە.</p>';admin_footer();exit;}
$days=db()->query("SELECT DATE(created_at) d,COUNT(*) c FROM page_views WHERE created_at>=CURDATE()-INTERVAL 13 DAY GROUP BY DATE(created_at) ORDER BY d")->fetchAll();
$map=[];foreach($days as $r)$map[$r['d']]=(int)$r['c'];$max=max(1,max($map?:[1])); ?>
<h2>سەردانەکانی 14 ڕۆژی ڕابردوو</h2>
<?php for($i=13;$i>=0;$i--): $d=date('Y-m-d',strtotime("-$i days")); ?>
<div class="bar-row"><span><?= $d ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= round(($map[$d]??0)/$max*100) ?>%"></div></div><b><?= $map[$d]??0 ?></b></div>
<?php endfor; ?>
<h2>زۆرترین پەڕەکان</h2>
<?php $rows=db()->query('SELECT path,COUNT(*) c FROM page_views GROUP BY path ORDER BY c DESC LIMIT 10')->fetchAll();
$max=max(1,max(array_column($rows,'c')?:[1])); foreach($rows as $r): ?>
<div class="bar-row"><span style="direction:ltr;text-align:left"><?= e($r['path']) ?></span>
<div class="bar-track"><div class="bar-fill" style="width:<?= round($r['c']/$max*100) ?>%"></div></div><b><?= (int)$r['c'] ?></b></div><?php endforeach; ?>
<h2>زمانەکان</h2>
<?php $rows=db()->query('SELECT lang,COUNT(*) c FROM page_views GROUP BY lang ORDER BY c DESC')->fetchAll();
$max=max(1,max(array_column($rows,'c')?:[1])); foreach($rows as $r): ?>
<div class="bar-row"><span><?= e($r['lang']) ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= round($r['c']/$max*100) ?>%"></div></div><b><?= (int)$r['c'] ?></b></div><?php endforeach; ?>
<p style="color:var(--muted);margin-top:18px">کۆی سەردانەکان: <?= (int)db()->query('SELECT COUNT(*) FROM page_views')->fetchColumn() ?> ·
ئەمڕۆ: <?= (int)db()->query('SELECT COUNT(*) FROM page_views WHERE DATE(created_at)=CURDATE()')->fetchColumn() ?></p>
<?php admin_footer(); ?>