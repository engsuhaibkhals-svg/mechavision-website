<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        db()->prepare('DELETE FROM team WHERE id=?')->execute([(int)$_POST['id']]);
        flash('ok', 'ئەندامەکە سڕایەوە.');
    } else {
        $data = [
            trim($_POST['name'] ?? ''),
            trim($_POST['role_ku'] ?? ''), trim($_POST['role_ar'] ?? ''), trim($_POST['role_en'] ?? ''),
            trim($_POST['bio_ku'] ?? ''), trim($_POST['bio_ar'] ?? ''), trim($_POST['bio_en'] ?? ''),
            (int)($_POST['sort_order'] ?? 0), isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($data[0] === '') {
            flash('err', 'ناو پێویستە.');
        } elseif ($action === 'update') {
            $data[] = (int)$_POST['id'];
            db()->prepare('UPDATE team SET name=?,role_ku=?,role_ar=?,role_en=?,bio_ku=?,bio_ar=?,bio_en=?,sort_order=?,is_active=? WHERE id=?')->execute($data);
            flash('ok', 'ئەندامەکە نوێکرایەوە.');
        } else {
            db()->prepare('INSERT INTO team (name,role_ku,role_ar,role_en,bio_ku,bio_ar,bio_en,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?)')->execute($data);
            flash('ok', 'ئەندامەکە زیاد کرا.');
        }
    }
    header('Location: team.php');
    exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM team WHERE id=?');
    $stmt->execute([(int)$_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$rows = db()->query('SELECT * FROM team ORDER BY sort_order, id')->fetchAll();
admin_header('تیمەکە');
?>
<form class="box" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
  <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
  <h2 style="margin-top:0"><?= $edit ? 'دەستکاری ئەندام' : 'ئەندامی نوێ' ?></h2>
  <div class="frow">
    <div class="field"><label>ناو</label><input name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
    <div class="field"><label>ڕیزبەندی</label><input name="sort_order" type="number" value="<?= e($edit['sort_order'] ?? 0) ?>"></div>
    <div class="field"><label><input type="checkbox" name="is_active" style="width:auto" <?= (!$edit || $edit['is_active']) ? 'checked' : '' ?>> پیشان بدرێت</label></div>
  </div>
  <div class="frow">
    <div class="field"><label>ڕۆڵ (کوردی)</label><input name="role_ku" value="<?= e($edit['role_ku'] ?? '') ?>"></div>
    <div class="field"><label>الدور (عربي)</label><input name="role_ar" value="<?= e($edit['role_ar'] ?? '') ?>"></div>
    <div class="field"><label>Role (English)</label><input name="role_en" value="<?= e($edit['role_en'] ?? '') ?>"></div>
  </div>
  <div class="frow">
    <div class="field"><label>دەربارە (کوردی)</label><textarea name="bio_ku" rows="3"><?= e($edit['bio_ku'] ?? '') ?></textarea></div>
    <div class="field"><label>نبذة (عربي)</label><textarea name="bio_ar" rows="3"><?= e($edit['bio_ar'] ?? '') ?></textarea></div>
    <div class="field"><label>Bio (English)</label><textarea name="bio_en" rows="3"><?= e($edit['bio_en'] ?? '') ?></textarea></div>
  </div>
  <button class="btn" type="submit"><?= $edit ? 'هەڵبگرە' : 'زیاد بکە' ?></button>
  <?php if ($edit): ?><a class="btn ghost" href="team.php">پاشگەزبوونەوە</a><?php endif; ?>
</form>

<table>
  <tr><th>ناو</th><th>ڕۆڵ</th><th>پیشاندان</th><th>کردار</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= e($r['name']) ?></td><td><?= e($r['role_ku'] ?: $r['role_en']) ?></td>
    <td><?= $r['is_active'] ? 'بەڵێ' : 'نا' ?></td>
    <td style="white-space:nowrap">
      <a class="btn small ghost" href="team.php?edit=<?= (int)$r['id'] ?>">دەستکاری</a>
      <form method="post" style="display:inline" onsubmit="return confirm('دڵنیایت لە سڕینەوە؟')">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn small danger" type="submit">بسڕەوە</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php admin_footer(); ?>
