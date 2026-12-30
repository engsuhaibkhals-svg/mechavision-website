<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$a=$_POST['action']??'';
 if($a==='status'){db()->prepare('UPDATE bookings SET status=? WHERE id=?')->execute([$_POST['status']??'new',(int)$_POST['id']]);flash('ok','دۆخی حیجزەکە گۆڕدرا.');}
 if($a==='delete'){db()->prepare('DELETE FROM bookings WHERE id=?')->execute([(int)$_POST['id']]);flash('ok','سڕایەوە.');}
 header('Location: bookings.php');exit;}
$rows=db()->query('SELECT * FROM bookings ORDER BY book_date,book_time')->fetchAll();
$regs=db()->query('SELECT er.*,e.title_ku FROM event_registrations er LEFT JOIN events e ON e.id=er.event_id ORDER BY er.id DESC LIMIT 30')->fetchAll();
$enr=db()->query('SELECT en.*,c.title_ku FROM enrollments en LEFT JOIN courses c ON c.id=en.course_id ORDER BY en.id DESC LIMIT 30')->fetchAll();
$apps=db()->query('SELECT a.*,j.title_ku FROM applications a LEFT JOIN jobs j ON j.id=a.job_id ORDER BY a.id DESC LIMIT 30')->fetchAll();
admin_header('حیجزەکان'); ?>
<table><tr><th>ناو</th><th>ئیمەیڵ</th><th>بەروار</th><th>کات</th><th>بابەت</th><th>دۆخ</th><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['book_date']) ?></td>
<td><?= e($r['book_time']) ?></td><td><?= e($r['topic']) ?></td><td>
<form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<select name="status" style="width:auto"><?php foreach(['new'=>'نوێ','confirmed'=>'پشتڕاستکراو','done'=>'تەواو','cancelled'=>'هەڵوەشاوە'] as $k=>$l): ?>
<option value="<?= $k ?>" <?= $r['status']===$k?'selected':'' ?>><?= $l ?></option><?php endforeach; ?></select>
<button class="btn small" type="submit">هەڵبگرە</button></form></td>
<td><form method="post" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small danger">بسڕەوە</button></form></td></tr><?php endforeach; ?></table>
<h2>تۆماربووانی ڕووداوەکان</h2>
<table><tr><th>ڕووداو</th><th>ناو</th><th>ئیمەیڵ</th><th>بەروار</th></tr>
<?php foreach($regs as $r): ?><tr><td><?= e($r['title_ku']??'') ?></td><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['created_at']) ?></td></tr><?php endforeach; ?></table>
<h2>بەشداربووانی کۆرسەکان</h2>
<table><tr><th>کۆرس</th><th>ناو</th><th>ئیمەیڵ</th><th>بەروار</th></tr>
<?php foreach($enr as $r): ?><tr><td><?= e($r['title_ku']??'') ?></td><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['created_at']) ?></td></tr><?php endforeach; ?></table>
<h2>داواکاری کارەکان</h2>
<table><tr><th>کار</th><th>ناو</th><th>ئیمەیڵ</th><th>تەلەفۆن</th><th>نامە</th></tr>
<?php foreach($apps as $r): ?><tr><td><?= e($r['title_ku']??'') ?></td><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td>
<td><?= e($r['phone']) ?></td><td><?= e(excerpt($r['cover']??'',100)) ?></td></tr><?php endforeach; ?></table>
<?php admin_footer(); ?>