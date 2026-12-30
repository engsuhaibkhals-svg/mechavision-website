<?php
require_once __DIR__ . '/includes/auth.php'; require_admin();
$q=trim($_GET['q']??'');$results=[];
if($q!==''){$like='%'.$q.'%';
 $defs=[['projects','title_ku','projects.php'],['services','title_ku','services.php'],['team','name','team.php'],
 ['posts','title_ku','posts.php'],['messages','name','messages.php'],['users','name','clients.php'],
 ['bookings','name','bookings.php'],['jobs','title_ku','jobs.php'],['events','title_ku','events.php'],
 ['courses','title_ku','courses.php'],['custom_fields','field_key','site-editor.php'],['invoices','client_name','invoices.php']];
 foreach($defs as [$tbl,$col,$page]){if(!table_exists($tbl))continue;
  $st=db()->prepare("SELECT id,$col AS label FROM $tbl WHERE $col LIKE ? LIMIT 8");$st->execute([$like]);
  foreach($st->fetchAll() as $r)$results[]=[$tbl,$r['label'],$page.'?edit='.(int)$r['id']];}}
admin_header('گەڕانی گشتی لە ئەدمین'); ?>
<form method="get" style="display:flex;gap:10px;margin-bottom:22px">
<input name="q" value="<?= e($q) ?>" placeholder="بەدوای هەموو شتێکدا بگەڕێ…" autofocus>
<button class="btn" type="submit">بگەڕێ</button></form>
<?php foreach($results as [$tbl,$label,$url]): ?>
<p style="padding:12px;border:1px solid var(--line);border-radius:12px;margin-bottom:10px">
<span class="pill"><?= e($tbl) ?></span> <a href="<?= e($url) ?>"><?= e((string)$label) ?></a></p>
<?php endforeach; if($q!==''&&!$results): ?><p style="color:var(--muted)">هیچ نەدۆزرایەوە.</p><?php endif; ?>
<?php admin_footer(); ?>