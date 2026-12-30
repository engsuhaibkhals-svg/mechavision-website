<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
if(($_GET['export']??'')==='csv'){header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="mechavision-subscribers.csv"');echo "\xEF\xBB\xBF";$o=fopen('php://output','w');
fputcsv($o,['id','email','lang','created_at']);foreach(db()->query('SELECT * FROM subscribers ORDER BY id DESC') as $r)fputcsv($o,array_map(fn($c)=>$r[$c]??'',['id','email','lang','created_at']));fclose($o);exit;}
if ($_SERVER['REQUEST_METHOD']==='POST') { csrf_check();
 if(($_POST['action']??'')==='delete'){db()->prepare('DELETE FROM subscribers WHERE id=?')->execute([(int)$_POST['id']]);log_activity('delete','subscribers #'.$_POST['id']);flash('ok','سڕایەوە.');}
 if(($_POST['action']??'')==='bulk_delete'){foreach(array_map('intval',$_POST['ids']??[]) as $id)db()->prepare('DELETE FROM subscribers WHERE id=?')->execute([$id]);flash('ok','سڕانەوە.');}
 header('Location: subscribers.php'); exit; }
$rows=db()->query('SELECT * FROM subscribers ORDER BY id DESC')->fetchAll();
admin_header('بەشداربووانی هەواڵنامە');
?>
<p style="margin-bottom:14px"><a class="btn small" href="?export=csv">⬇ CSV</a></p>
<form method="post" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete">
<div class="bulk-bar"><button class="btn small danger" type="submit">سڕینەوەی هەڵبژێردراوەکان</button><span style="color:var(--muted)"><?= count($rows) ?> تۆمار</span></div>
<table><tr><th></th><th>ئیمەیڵ</th><th>زمان</th><th>بەروار</th><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" style="width:auto"></td><td><?= e(excerpt((string)($r['email']??''),80)) ?></td><td><?= e(excerpt((string)($r['lang']??''),80)) ?></td><td><?= e(excerpt((string)($r['created_at']??''),80)) ?></td>
<td><button class="btn small danger" type="submit" form="del<?= (int)$r['id'] ?>">بسڕەوە</button></td></tr><?php endforeach; ?></table></form>
<?php foreach($rows as $r): ?><form method="post" id="del<?= (int)$r['id'] ?>" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?>
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"></form><?php endforeach; ?>
<?php admin_footer(); ?>