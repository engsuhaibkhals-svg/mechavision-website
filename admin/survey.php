<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
$rows=db()->query('SELECT * FROM survey_responses ORDER BY id DESC')->fetchAll();
admin_header('ئەنجامی ڕاپرسی');
foreach([['q1','چۆن ئێمەیان ناسی؟'],['q2','پێویستی سەرەکی'],['rating','هەڵسەنگاندن ★']] as [$col,$label]):
 $counts=[];foreach($rows as $r)$counts[$r[$col]]=($counts[$r[$col]]??0)+1;arsort($counts);$max=max(1,max($counts?:[1])); ?>
<h2><?= $label ?></h2>
<?php foreach($counts as $k=>$v): ?><div class="bar-row"><span><?= e((string)$k) ?></span>
<div class="bar-track"><div class="bar-fill" style="width:<?= round($v/$max*100) ?>%"></div></div><b><?= $v ?></b></div><?php endforeach; endforeach; ?>
<h2>وەڵامەکان (<?= count($rows) ?>)</h2>
<table><tr><th>Q1</th><th>Q2</th><th>★</th><th>تێبینی</th><th>بەروار</th></tr>
<?php foreach($rows as $r): ?><tr><td><?= e($r['q1']) ?></td><td><?= e($r['q2']) ?></td><td><?= (int)$r['rating'] ?></td>
<td><?= e(excerpt($r['comment']??'',90)) ?></td><td><?= e($r['created_at']) ?></td></tr><?php endforeach; ?></table>
<?php admin_footer(); ?>