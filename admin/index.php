<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
$count=fn($sql)=>(int)db()->query($sql)->fetchColumn();
admin_header('داشبۆرد');
$cards=[
 ['پڕۆژە',$count('SELECT COUNT(*) FROM projects WHERE deleted_at IS NULL')],
 ['خزمەتگوزاری',$count('SELECT COUNT(*) FROM services WHERE deleted_at IS NULL')],
 ['ئەندامی تیم',$count('SELECT COUNT(*) FROM team WHERE deleted_at IS NULL')],
 ['پۆستی بلۆگ',$count('SELECT COUNT(*) FROM posts WHERE deleted_at IS NULL')],
 ['داواکاری نەخوێندراوە',$count('SELECT COUNT(*) FROM messages WHERE is_read=0 AND deleted_at IS NULL')],
 ['کۆی داواکاری',$count('SELECT COUNT(*) FROM messages WHERE deleted_at IS NULL')],
 ['حیجزی نوێ',$count("SELECT COUNT(*) FROM bookings WHERE status='new'")],
 ['بەشداربووی هەواڵنامە',$count('SELECT COUNT(*) FROM subscribers')],
 ['کڕیاری تۆمارکراو',$count('SELECT COUNT(*) FROM users')],
 ['سەردانی ئەمڕۆ',table_exists('page_views')?$count('SELECT COUNT(*) FROM page_views WHERE DATE(created_at)=CURDATE()'):0],
 ['فیڵدی دەستکاریکراو',$count('SELECT COUNT(*) FROM custom_fields')],
 ['پسوڵەکان',$count('SELECT COUNT(*) FROM invoices')],
];
?>
<div class="cards"><?php foreach($cards as [$l,$v]): ?><div class="card"><b><?= $v ?></b><span><?= e($l) ?></span></div><?php endforeach; ?></div>
<p style="margin:22px 0"><a class="btn" href="site-editor.php">🎨 دەستکاری هەموو سایتەکە</a>
<a class="btn ghost" href="../index.php" target="_blank">وێبسایتەکە ببینە ↗</a></p>
<h2>پایپلاینی داواکارییەکان</h2>
<?php $st=db()->query('SELECT status,COUNT(*) c FROM messages WHERE deleted_at IS NULL GROUP BY status')->fetchAll();
$map=[];foreach($st as $r)$map[$r['status']]=(int)$r['c'];$max=max(1,max($map?:[1]));
foreach(['new'=>'نوێ','reviewing'=>'پێداچوونەوە','accepted'=>'قبوڵکراو','in_progress'=>'جێبەجێکردن','done'=>'تەواو','rejected'=>'داخراو'] as $k=>$l): ?>
<div class="bar-row"><span><?= $l ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= round(($map[$k]??0)/$max*100) ?>%"></div></div><b><?= $map[$k]??0 ?></b></div>
<?php endforeach; ?>
<h2>دوایین داواکارییەکان</h2>
<?php $rows=db()->query('SELECT * FROM messages WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 5')->fetchAll(); ?>
<?php if(!$rows): ?><p style="color:var(--muted)">هێشتا هیچ داواکارییەک نییە.</p><?php else: ?>
<table><tr><th>ناو</th><th>جۆر</th><th>دۆخ</th><th>بەروار</th><th></th></tr>
<?php foreach($rows as $r): ?><tr class="<?= $r['is_read']?'':'unread' ?>"><td><?= e($r['name']) ?></td>
<td><?= e($r['project_type']) ?></td><td><?= e($r['status']) ?></td><td><?= e($r['created_at']) ?></td>
<td><a class="btn small ghost" href="messages.php?id=<?= (int)$r['id'] ?>">بکەرەوە</a></td></tr><?php endforeach; ?></table><?php endif; ?>
<h2>دوایین پۆستەکان</h2>
<?php $rows=db()->query('SELECT * FROM posts WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 5')->fetchAll(); ?>
<table><tr><th>ناونیشان</th><th>بەروار</th><th></th></tr>
<?php foreach($rows as $r): ?><tr><td><?= e($r['title_ku']?:$r['title_en']) ?></td><td><?= e($r['published_at']) ?></td>
<td><a class="btn small ghost" href="posts.php?edit=<?= (int)$r['id'] ?>">دەستکاری</a></td></tr><?php endforeach; ?></table>
<?php admin_footer(); ?>