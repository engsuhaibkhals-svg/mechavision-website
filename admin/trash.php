<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
$tables=['projects'=>'پڕۆژەکان','services'=>'خزمەتگوزاری','team'=>'تیم','posts'=>'بلۆگ','messages'=>'داواکاری',
 'testimonials'=>'هەڵسەنگاندن','partners'=>'هاوبەش','gallery'=>'گەلەری','jobs'=>'کار','events'=>'ڕووداو',
 'courses'=>'کۆرس','resources'=>'سەرچاوە','awards'=>'خەڵات','pricing_plans'=>'پلانی نرخ','coupons'=>'کوپۆن',
 'kb_categories'=>'پۆلی زانین','kb_articles'=>'وتاری زانین','contract_templates'=>'گرێبەست','redirects'=>'ڕیدایرێکت'];
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();
 $tbl=$_POST['table']??'';$id=(int)$_POST['id'];
 if(isset($tables[$tbl])){
  if(($_POST['action']??'')==='restore'){db()->prepare("UPDATE $tbl SET deleted_at=NULL WHERE id=?")->execute([$id]);flash('ok','گەڕێنرایەوە.');}
  if(($_POST['action']??'')==='purge'){db()->prepare("DELETE FROM $tbl WHERE id=?")->execute([$id]);flash('ok','بە تەواوی سڕایەوە.');}
  log_activity('trash_'.$_POST['action'],"$tbl #$id");}
 header('Location: trash.php');exit;}
admin_header('سەبەتەی سڕاوەکان');
foreach($tables as $tbl=>$label){if(!table_exists($tbl)||!column_exists($tbl,'deleted_at'))continue;
 $rows=db()->query("SELECT * FROM $tbl WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC")->fetchAll();
 if(!$rows)continue; ?>
<h2><?= e($label) ?> (<?= count($rows) ?>)</h2>
<table><tr><th>#</th><th>ناو</th><th>کاتی سڕینەوە</th><th>کردار</th></tr>
<?php foreach($rows as $r): $name=$r['title_ku']??$r['name']??$r['name_ku']??$r['code']??$r['from_path']??('#'.$r['id']); ?>
<tr><td><?= (int)$r['id'] ?></td><td><?= e(excerpt((string)$name,70)) ?></td><td><?= e($r['deleted_at']) ?></td>
<td style="white-space:nowrap">
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="table" value="<?= e($tbl) ?>">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="restore">
<button class="btn small" type="submit">بگەڕێنەرەوە</button></form>
<form method="post" style="display:inline" onsubmit="return confirm('بە تەواوی و هەمیشەیی بسڕمەوە؟')"><?= csrf_field() ?>
<input type="hidden" name="table" value="<?= e($tbl) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<input type="hidden" name="action" value="purge"><button class="btn small danger" type="submit">سڕینەوەی هەمیشەیی</button></form>
</td></tr><?php endforeach; ?></table>
<?php } admin_footer(); ?>