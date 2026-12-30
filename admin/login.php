<?php
require_once __DIR__ . '/includes/auth.php';
if (!empty($_SESSION['admin_id'])) { header('Location: index.php'); exit; }
$error=''; $needTotp=false;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    if (!empty($_SESSION['totp_admin_id'])) {
        $st=db()->prepare('SELECT * FROM admins WHERE id=?');$st->execute([(int)$_SESSION['totp_admin_id']]);$admin=$st->fetch();
        if ($admin && totp_verify($admin['totp_secret']??'', $_POST['totp_code']??'')) {
            unset($_SESSION['totp_admin_id']); session_regenerate_id(true);
            $_SESSION['admin_id']=(int)$admin['id'];$_SESSION['admin_name']=$admin['username'];
            $_SESSION['admin_role']=$admin['role']??'owner';
            record_login_attempt('admin',$admin['username'],true);log_activity('login','2FA');
            header('Location: index.php');exit;
        }
        $error='کۆدی 2FA هەڵەیە.';$needTotp=true;
    } else {
        $username=trim($_POST['username']??'');
        if (login_locked('admin',$username)) $error='🔒 زۆر هەوڵی هەڵە — 15 خولەک چاوەڕێ بکە.';
        else {
            $st=db()->prepare('SELECT * FROM admins WHERE username=?');$st->execute([$username]);$admin=$st->fetch();
            if ($admin && password_verify($_POST['password']??'',$admin['password_hash'])) {
                if (!empty($admin['totp_enabled'])) { $_SESSION['totp_admin_id']=(int)$admin['id']; $needTotp=true; }
                else {
                    record_login_attempt('admin',$username,true);session_regenerate_id(true);
                    $_SESSION['admin_id']=(int)$admin['id'];$_SESSION['admin_name']=$admin['username'];
                    $_SESSION['admin_role']=$admin['role']??'owner';log_activity('login','');
                    header('Location: index.php');exit;
                }
            } else { record_login_attempt('admin',$username,false); $error='ناوی بەکارهێنەر یان وشەی نهێنی هەڵەیە.'; }
        }
    }
}
?>
<!DOCTYPE html><html lang="ku" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>چوونەژوورەوە — Mechavision Admin</title><link rel="icon" href="../assets/img/logo.webp"><link rel="stylesheet" href="admin.css"></head>
<body><div class="login-wrap"><form class="box" method="post">
<a class="brand" href="../index.php" style="justify-content:center"><img src="../assets/img/logo.webp" alt="">MECHA<b>VISION</b></a>
<h1 style="text-align:center;font-size:1.3rem">پانێڵی ئەدمین</h1>
<?php if($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
<?= csrf_field() ?>
<?php if($needTotp): ?>
<div class="field"><label>کۆدی 2FA لە ئەپی Authenticator</label>
<input name="totp_code" required maxlength="6" style="direction:ltr;text-align:center;font-size:1.3rem;letter-spacing:.3em" autofocus></div>
<button class="btn" style="width:100%" type="submit">پشتڕاست بکەرەوە</button>
<?php else: ?>
<div class="field"><label>ناوی بەکارهێنەر</label><input name="username" required autocomplete="username"></div>
<div class="field"><label>وشەی نهێنی</label><input name="password" type="password" required autocomplete="current-password"></div>
<button class="btn" style="width:100%" type="submit">بچۆ ژوورەوە</button>
<?php endif; ?>
</form></div></body></html>
