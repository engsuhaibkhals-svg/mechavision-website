<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

$keys = [
    'site_name' => 'ناوی سایت', 'slogan' => 'دروشم', 'email' => 'ئیمەیڵی پەیوەندی',
    'phone' => 'تەلەفۆنی پەیوەندی', 'city' => 'شار', 'stat_projects' => 'ژمارەی پڕۆژە لە ئامارەکەدا',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'password') {
        $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id=?');
        $stmt->execute([(int)$_SESSION['admin_id']]);
        $hash = $stmt->fetchColumn();
        $new = $_POST['new_password'] ?? '';
        if (!password_verify($_POST['current_password'] ?? '', (string)$hash)) {
            flash('err', 'وشەی نهێنی ئێستا هەڵەیە.');
        } elseif (strlen($new) < 8) {
            flash('err', 'وشەی نهێنی نوێ دەبێت لانیکەم 8 پیت بێت.');
        } elseif ($new !== ($_POST['confirm_password'] ?? '')) {
            flash('err', 'وشەی نهێنی نوێ و دووبارەکەی یەک نین.');
        } else {
            db()->prepare('UPDATE admins SET password_hash=? WHERE id=?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), (int)$_SESSION['admin_id']]);
            flash('ok', 'وشەی نهێنی گۆڕدرا.');
        }
    } else {
        $stmt = db()->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?,?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($keys as $k => $label) {
            $stmt->execute([$k, trim($_POST[$k] ?? '')]);
        }
        flash('ok', 'ڕێکخستنەکان هەڵگیران.');
    }
    header('Location: settings.php');
    exit;
}

admin_header('ڕێکخستنەکان');
?>
<form class="box" method="post">
  <?= csrf_field() ?>
  <?php foreach ($keys as $k => $label): ?>
  <div class="field"><label><?= e($label) ?></label><input name="<?= e($k) ?>" value="<?= e(setting($k)) ?>"></div>
  <?php endforeach; ?>
  <button class="btn" type="submit">هەڵبگرە</button>
</form>

<form class="box" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="password">
  <h2 style="margin-top:0">گۆڕینی وشەی نهێنی ئەدمین</h2>
  <div class="field"><label>وشەی نهێنی ئێستا</label><input name="current_password" type="password" required autocomplete="current-password"></div>
  <div class="field"><label>وشەی نهێنی نوێ (لانیکەم 8 پیت)</label><input name="new_password" type="password" required autocomplete="new-password"></div>
  <div class="field"><label>دووبارەی وشەی نهێنی نوێ</label><input name="confirm_password" type="password" required autocomplete="new-password"></div>
  <button class="btn" type="submit">وشەی نهێنی بگۆڕە</button>
</form>
<?php admin_footer(); ?>
