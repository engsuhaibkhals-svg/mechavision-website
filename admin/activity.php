<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD']==='POST') { csrf_check();
 if(($_POST['action']??'')==='delete'){db()->prepare('DELETE FROM activity_log WHERE id=?')->execute([(int)$_POST['id']]);log_activity('delete','activity_log #'.$_POST['id']);flash('ok','سڕایەوە.');}
 if(($_POST['action']??'')==='bulk_delete'){foreach(array_map('intval',$_POST['ids']??[]) as $id)db()->prepare('DELETE FROM activity_log WHERE id=?')->execute([$id]);flash('ok','سڕانەوە.');}
 header('Location: activity.php'); exit; }
$rows=db()->query('SELECT * FROM activity_log ORDER BY id DESC')->fetchAll();
admin_header('چالاکییەکانی ئەدمین');
?>

<form method="post" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete">
<div class="bulk-bar"><button class="btn small danger" type="submit">سڕینەوەی هەڵبژێردراوەکان</button><span style="color:var(--muted)"><?= count($rows) ?> تۆمار</span></div>
<table><tr><th></th><th>ئەدمین</th><th>کردار</th><th>وردەکاری</th><th>بەروار</th><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" style="width:auto"></td><td><?= e(excerpt((string)($r['admin_name']??''),80)) ?></td><td><?= e(excerpt((string)($r['action']??''),80)) ?></td><td><?= e(excerpt((string)($r['details']??''),80)) ?></td><td><?= e(excerpt((string)($r['created_at']??''),80)) ?></td>
<td><button class="btn small danger" type="submit" form="del<?= (int)$r['id'] ?>">بسڕەوە</button></td></tr><?php endforeach; ?></table></form>
<?php foreach($rows as $r): ?><form method="post" id="del<?= (int)$r['id'] ?>" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?>
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"></form><?php endforeach; ?>
<?php admin_footer(); ?>