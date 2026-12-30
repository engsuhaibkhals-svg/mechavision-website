<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

$count = fn(string $sql): int => (int)db()->query($sql)->fetchColumn();
admin_header('داشبۆرد');
?>
<div class="cards">
  <div class="card"><b><?= $count('SELECT COUNT(*) FROM projects') ?></b><span>پڕۆژە</span></div>
  <div class="card"><b><?= $count('SELECT COUNT(*) FROM services') ?></b><span>خزمەتگوزاری</span></div>
  <div class="card"><b><?= $count('SELECT COUNT(*) FROM team') ?></b><span>ئەندامی تیم</span></div>
  <div class="card"><b><?= $count('SELECT COUNT(*) FROM messages WHERE is_read=0') ?></b><span>داواکاری نەخوێندراوە</span></div>
  <div class="card"><b><?= $count('SELECT COUNT(*) FROM messages') ?></b><span>کۆی داواکارییەکان</span></div>
</div>

<h2>دوایین داواکارییەکان</h2>
<?php $rows = db()->query('SELECT * FROM messages ORDER BY id DESC LIMIT 5')->fetchAll(); ?>
<?php if (!$rows): ?><p style="color:var(--muted)">هێشتا هیچ داواکارییەک نییە.</p>
<?php else: ?>
<table>
  <tr><th>ناو</th><th>جۆر</th><th>بەروار</th><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr class="<?= $r['is_read'] ? '' : 'unread' ?>">
    <td><?= e($r['name']) ?></td><td><?= e($r['project_type']) ?></td><td><?= e($r['created_at']) ?></td>
    <td><a class="btn small ghost" href="messages.php?id=<?= (int)$r['id'] ?>">بکەرەوە</a></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php admin_footer(); ?>
