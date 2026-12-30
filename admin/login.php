<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $stmt = db()->prepare('SELECT * FROM admins WHERE username = ?');
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $admin = $stmt->fetch();
    if ($admin && password_verify($_POST['password'] ?? '', $admin['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$admin['id'];
        $_SESSION['admin_name'] = $admin['username'];
        header('Location: index.php');
        exit;
    }
    $error = 'ناوی بەکارهێنەر یان وشەی نهێنی هەڵەیە.';
}
?>
<!DOCTYPE html>
<html lang="ku" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>چوونەژوورەوە — Mechavision Admin</title>
<link rel="icon" href="../assets/img/logo.webp">
<link rel="stylesheet" href="admin.css">
</head>
<body>
<div class="login-wrap">
  <form class="box" method="post">
    <a class="brand" href="../index.php" style="justify-content:center"><img src="../assets/img/logo.webp" alt="">MECHA<b>VISION</b></a>
    <h1 style="text-align:center;font-size:1.3rem">پانێڵی ئەدمین</h1>
    <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <div class="field"><label>ناوی بەکارهێنەر</label><input name="username" required autocomplete="username"></div>
    <div class="field"><label>وشەی نهێنی</label><input name="password" type="password" required autocomplete="current-password"></div>
    <button class="btn" style="width:100%" type="submit">بچۆ ژوورەوە</button>
  </form>
</div>
</body>
</html>
