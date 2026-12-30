<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        db()->prepare('DELETE FROM projects WHERE id=?')->execute([(int)$_POST['id']]);
        flash('ok', 'پڕۆژەکە سڕایەوە.');
    } else {
        $data = [
            trim($_POST['title_ku'] ?? ''), trim($_POST['title_ar'] ?? ''), trim($_POST['title_en'] ?? ''),
            trim($_POST['desc_ku'] ?? ''), trim($_POST['desc_ar'] ?? ''), trim($_POST['desc_en'] ?? ''),
            trim($_POST['category'] ?? ''),
            in_array($_POST['status'] ?? '', ['live', 'concept', 'dev'], true) ? $_POST['status'] : 'concept',
            (int)($_POST['sort_order'] ?? 0),
            isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($data[0] === '' && $data[2] === '') {
            flash('err', 'ناونیشان بە کوردی یان ئینگلیزی پێویستە.');
        } elseif ($action === 'update') {
            $data[] = (int)$_POST['id'];
            db()->prepare('UPDATE projects SET title_ku=?,title_ar=?,title_en=?,desc_ku=?,desc_ar=?,desc_en=?,category=?,status=?,sort_order=?,is_active=? WHERE id=?')
                ->execute($data);
            flash('ok', 'پڕۆژەکە نوێکرایەوە.');
        } else {
            db()->prepare('INSERT INTO projects (title_ku,title_ar,title_en,desc_ku,desc_ar,desc_en,category,status,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute($data);
            flash('ok', 'پڕۆژەکە زیاد کرا.');
        }
    }
    header('Location: projects.php');
    exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM projects WHERE id=?');
    $stmt->execute([(int)$_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$rows = db()->query('SELECT * FROM projects ORDER BY sort_order, id')->fetchAll();
admin_header('پڕۆژەکان');
?>
<form class="box" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
  <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
  <h2 style="margin-top:0"><?= $edit ? 'دەستکاری پڕۆژە' : 'پڕۆژەی نوێ' ?></h2>
  <div class="frow">
    <div class="field"><label>ناونیشان (کوردی)</label><input name="title_ku" value="<?= e($edit['title_ku'] ?? '') ?>"></div>
    <div class="field"><label>العنوان (عربي)</label><input name="title_ar" value="<?= e($edit['title_ar'] ?? '') ?>"></div>
    <div class="field"><label>Title (English)</label><input name="title_en" value="<?= e($edit['title_en'] ?? '') ?>"></div>
  </div>
  <div class="frow">
    <div class="field"><label>وەسف (کوردی)</label><textarea name="desc_ku" rows="3"><?= e($edit['desc_ku'] ?? '') ?></textarea></div>
    <div class="field"><label>الوصف (عربي)</label><textarea name="desc_ar" rows="3"><?= e($edit['desc_ar'] ?? '') ?></textarea></div>
    <div class="field"><label>Description (English)</label><textarea name="desc_en" rows="3"><?= e($edit['desc_en'] ?? '') ?></textarea></div>
  </div>
  <div class="frow">
    <div class="field"><label>پۆل (Category)</label><input name="category" value="<?= e($edit['category'] ?? '') ?>" placeholder="AI Vision"></div>
    <div class="field"><label>دۆخ</label>
      <select name="status">
        <?php foreach (['live' => 'زیندوو', 'dev' => 'لە گەشەپێداندا', 'concept' => 'بیرۆکە'] as $v => $label): ?>
        <option value="<?= $v ?>" <?= (($edit['status'] ?? 'concept') === $v) ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label>ڕیزبەندی</label><input name="sort_order" type="number" value="<?= e($edit['sort_order'] ?? 0) ?>"></div>
  </div>
  <div class="field"><label><input type="checkbox" name="is_active" style="width:auto" <?= (!$edit || $edit['is_active']) ? 'checked' : '' ?>> لە وێبسایتەکەدا پیشان بدرێت</label></div>
  <button class="btn" type="submit"><?= $edit ? 'هەڵبگرە' : 'زیاد بکە' ?></button>
  <?php if ($edit): ?><a class="btn ghost" href="projects.php">پاشگەزبوونەوە</a><?php endif; ?>
</form>

<table>
  <tr><th>ناونیشان</th><th>پۆل</th><th>دۆخ</th><th>پیشاندان</th><th>کردار</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= e($r['title_ku'] ?: $r['title_en']) ?></td>
    <td><?= e($r['category']) ?></td><td><?= e($r['status']) ?></td>
    <td><?= $r['is_active'] ? 'بەڵێ' : 'نا' ?></td>
    <td style="white-space:nowrap">
      <a class="btn small ghost" href="projects.php?edit=<?= (int)$r['id'] ?>">دەستکاری</a>
      <form method="post" style="display:inline" onsubmit="return confirm('دڵنیایت لە سڕینەوە؟')">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn small danger" type="submit">بسڕەوە</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php admin_footer(); ?>
