<?php
require_once __DIR__ . '/includes/auth.php'; require_owner();
if(($_GET['action']??'')==='backup'){
 header('Content-Type: application/sql; charset=UTF-8');
 header('Content-Disposition: attachment; filename="mechavision-backup-'.date('Ymd-His').'.sql"');
 echo "-- Mechavision backup ".date('c')."\nSET FOREIGN_KEY_CHECKS=0;\n";
 $tables=db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 foreach($tables as $tbl){
  $create=db()->query("SHOW CREATE TABLE `$tbl`")->fetch();
  echo "\nDROP TABLE IF EXISTS `$tbl`;\n".$create['Create Table'].";\n";
  foreach(db()->query("SELECT * FROM `$tbl`") as $row){
   $vals=array_map(fn($v)=>$v===null?'NULL':db()->quote((string)$v),array_values($row));
   echo "INSERT INTO `$tbl` VALUES (".implode(',',$vals).");\n";
  }
 }
 log_activity('backup','database export'); exit;
}
if(($_GET['action']??'')==='export_json'){
 header('Content-Type: application/json; charset=UTF-8');
 header('Content-Disposition: attachment; filename="mechavision-content.json"');
 $out=[];
 foreach(['custom_fields','projects','services','team','posts','testimonials','partners','pricing_plans','settings'] as $tbl)
  if(table_exists($tbl))$out[$tbl]=db()->query("SELECT * FROM $tbl")->fetchAll();
 echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
 log_activity('export_json','content'); exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='import_json'){
 csrf_check();
 $data=json_decode(file_get_contents($_FILES['json_file']['tmp_name']??''),true);
 if(!is_array($data))flash('err','فایلەکە JSON ـی دروست نییە.');
 else{$n=0;
  foreach(['custom_fields','projects','services','team','posts','testimonials','partners','pricing_plans'] as $tbl){
   if(empty($data[$tbl])||!is_array($data[$tbl]))continue;
   $cols=[];foreach(db()->query("SHOW COLUMNS FROM $tbl") as $c)$cols[]=$c['Field'];
   foreach($data[$tbl] as $row){$row=array_intersect_key($row,array_flip($cols));unset($row['id']);
    if(!$row)continue;$ks=array_keys($row);
    try{db()->prepare("INSERT INTO $tbl (".implode(',',$ks).") VALUES (".implode(',',array_fill(0,count($ks),'?')).")")->execute(array_values($row));$n++;}catch(Throwable $ex){}}
  }
  log_activity('import_json',"$n rows");flash('ok',"$n تۆمار هاوردە کرا.");}
 header('Location: health.php');exit;
}
admin_header('تەندروستی سیستەم');
$tables=db()->query('SHOW TABLE STATUS')->fetchAll();
$totalRows=0;$totalSize=0;foreach($tables as $t){$totalRows+=(int)$t['Rows'];$totalSize+=(int)$t['Data_length']+(int)$t['Index_length'];}
$uploadDir=__DIR__.'/../assets/uploads';$upSize=0;$upCount=0;
foreach(glob($uploadDir.'/*')?:[] as $f)if(is_file($f)){$upSize+=filesize($f);$upCount++;}
?>
<div class="cards">
<div class="card"><b><?= e(PHP_VERSION) ?></b><span>PHP</span></div>
<div class="card"><b><?= e(db()->query('SELECT VERSION()')->fetchColumn()) ?></b><span>MySQL / MariaDB</span></div>
<div class="card"><b><?= count($tables) ?></b><span>خشتە</span></div>
<div class="card"><b><?= number_format($totalRows) ?></b><span>تۆمار</span></div>
<div class="card"><b><?= number_format($totalSize/1024,0) ?> KB</b><span>قەبارەی داتابەیس</span></div>
<div class="card"><b><?= $upCount ?> / <?= number_format($upSize/1024,0) ?> KB</b><span>وێنە ئاپلۆدکراوەکان</span></div>
<div class="card"><b><?= is_writable($uploadDir)?'✓':'✗' ?></b><span>فۆڵدەری uploads دەستکاری دەکرێت</span></div>
<div class="card"><b><?= e(ini_get('upload_max_filesize')) ?></b><span>زۆرترین قەبارەی ئاپلۆد</span></div>
</div>
<p style="margin:24px 0;display:flex;gap:10px;flex-wrap:wrap">
<a class="btn" href="health.php?action=backup">⬇ باکئەپی داتابەیس (SQL)</a>
<a class="btn ghost" href="health.php?action=export_json">⬇ ئێکسپۆرتی ناوەڕۆک (JSON)</a></p>
<form class="box" method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="import_json">
<h2 style="margin-top:0">هاوردەکردنی ناوەڕۆک (JSON)</h2>
<div class="field"><input type="file" name="json_file" accept=".json,application/json" required></div>
<button class="btn" type="submit">هاوردە بکە</button></form>
<h2>خشتەکان</h2>
<table><tr><th>خشتە</th><th>تۆمار</th><th>قەبارە</th></tr>
<?php foreach($tables as $t): ?><tr><td style="direction:ltr;text-align:left"><?= e($t['Name']) ?></td>
<td><?= number_format((int)$t['Rows']) ?></td><td><?= number_format(((int)$t['Data_length']+(int)$t['Index_length'])/1024,1) ?> KB</td></tr><?php endforeach; ?></table>
<?php admin_footer(); ?>