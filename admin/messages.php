<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        db()->prepare('DELETE FROM messages WHERE id=?')->execute([(int)$_POST['id']]);
        flash('ok', 'داواکارییەکە سڕایەوە.');
    }
    header('Location: messages.php');
    exit;
}

$view = null;
if (isset($_GET['id'])) {
    $stmt = db()->prepare('SELECT * FROM messages WHERE id=?');
    $stmt->execute([(int)$_GET['id']]);
    $view = $stmt->fetch() ?: null;
    if ($view && !$view['is_read']) {
        db()->prepare('UPDATE messages SET is_read=1 WHERE id=?')->execute([(int)$view['id']]);
        $view['is_read'] = 1;
    }
}
$rows = db()->query('SELECT * FROM messages ORDER BY id DESC')->fetchAll();
admin_header('داواکاری پڕۆژەکان');
?>
<?php if ($view): ?>
<div class="card" style="margin-bottom:26px">
  <h2 style="margin-top:0"><?= e($view['name']) ?></h2>
  <p><b>ئیمەیڵ:</b> <a href="mailto:<?= e($view['email']) ?>"><?= e($view['email']) ?></a>
  <?php if ($view['phone'] !== ''): ?> · <b>تەلەفۆن:</b> <?= e($view['phone']) ?><?php endif; ?></p>
  <p><b>جۆری پڕۆژە:</b> <?= e($view['project_type']) ?>
  <?php if ($view['budget'] !== ''): ?> · <b>بودجە:</b> <?= e($view['budget']) ?><?php endif; ?>
  · <b>بەروار:</b> <?= e($view['created_at']) ?></p>
  <p style="margin-top:14px;white-space:pre-wrap"><?= e($view['message']) ?></p>
</div>
<?php endif; ?>

<?php if (!$rows): ?><p style="color:var(--muted)">هێشتا هیچ داواکارییەک نییە.</p>
<?php else: ?>
<table>
  <tr><th>ناو</th><th>ئیمەیڵ</th><th>جۆر</th><th>بەروار</th><th>کردار</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr class="<?= $r['is_read'] ? '' : 'unread' ?>">
    <td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td>
    <td><?= e($r['project_type']) ?></td><td><?= e($r['created_at']) ?></td>
    <td style="white-space:nowrap">
      <a class="btn small ghost" href="messages.php?id=<?= (int)$r['id'] ?>">بکەرەوە</a>
      <form method="post" style="display:inline" onsubmit="return confirm('دڵنیایت لە سڕینەوە؟')">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn small danger" type="submit">بسڕەوە</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php admin_footer(); ?>
