<?php
require_once __DIR__ . '/includes/auth.php';
require_owner();

$keys = [
 'site_name'=>'ناوی سایت','slogan'=>'دروشم','email'=>'ئیمەیڵی پەیوەندی','phone'=>'تەلەفۆنی پەیوەندی',
 'city'=>'شار','stat_projects'=>'ژمارەی پڕۆژە لە ئامارەکەدا','whatsapp'=>'ژمارەی واتساپ (9647xxxxxxxx)',
 'social_github'=>'GitHub','social_instagram'=>'Instagram','social_linkedin'=>'LinkedIn',
 'social_youtube'=>'YouTube','social_telegram'=>'Telegram',
 'api_key'=>'کلیلی API (بەتاڵ = API داخراوە)','webhook_url'=>'Webhook URL',
 'footer_note'=>'تێبینی فووتەر',
];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check(); $a=$_POST['action']??'save';
    if ($a==='password') {
        $st=db()->prepare('SELECT password_hash FROM admins WHERE id=?');$st->execute([(int)$_SESSION['admin_id']]);
        $hash=$st->fetchColumn();$new=$_POST['new_password']??'';
        if(!password_verify($_POST['current_password']??'',(string)$hash))flash('err','وشەی نهێنی ئێستا هەڵەیە.');
        elseif(strlen($new)<8)flash('err','وشەی نهێنی نوێ دەبێت لانیکەم 8 پیت بێت.');
        elseif($new!==($_POST['confirm_password']??''))flash('err','وشەی نهێنی نوێ و دووبارەکەی یەک نین.');
        else{db()->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),(int)$_SESSION['admin_id']]);
            log_activity('password_change','');flash('ok','وشەی نهێنی گۆڕدرا.');}
    } elseif ($a==='totp_enable') {
        $secret=$_SESSION['totp_pending']??'';
        if($secret!==''&&totp_verify($secret,$_POST['totp_code']??'')){
            db()->prepare('UPDATE admins SET totp_secret=?,totp_enabled=1 WHERE id=?')->execute([$secret,(int)$_SESSION['admin_id']]);
            unset($_SESSION['totp_pending']);log_activity('totp_enable','');flash('ok','2FA چالاک کرا.');
        } else flash('err','کۆدی 2FA هەڵەیە.');
    } elseif ($a==='totp_disable') {
        db()->prepare('UPDATE admins SET totp_secret=NULL,totp_enabled=0 WHERE id=?')->execute([(int)$_SESSION['admin_id']]);
        log_activity('totp_disable','');flash('ok','2FA ناچالاک کرا.');
    } elseif ($a==='redirect_add') {
        try{db()->prepare('INSERT INTO redirects (from_path,to_path,code) VALUES (?,?,?)')
            ->execute([trim($_POST['from_path']??''),trim($_POST['to_path']??''),(int)($_POST['code']??302)]);
            flash('ok','ڕیدایرێکتەکە زیاد کرا.');}catch(Throwable $ex){flash('err','هەڵە — لەوانەیە ئەم ڕێڕەوە هەبێت.');}
    } elseif ($a==='redirect_delete') {
        db()->prepare('UPDATE redirects SET deleted_at=NOW() WHERE id=?')->execute([(int)$_POST['id']]);flash('ok','سڕایەوە.');
    } elseif ($a==='ip_block') {
        try{db()->prepare('INSERT INTO ip_blocklist (ip,reason) VALUES (?,?)')->execute([trim($_POST['ip']??''),trim($_POST['reason']??'')]);
            flash('ok','IP ـەکە بلۆک کرا.');}catch(Throwable $ex){flash('err','هەڵە — لەوانەیە بلۆک کرابێت.');}
    } elseif ($a==='ip_unblock') {
        db()->prepare('DELETE FROM ip_blocklist WHERE id=?')->execute([(int)$_POST['id']]);flash('ok','بلۆکەکە لابرا.');
    } elseif ($a==='gen_api_key') {
        $k=bin2hex(random_bytes(24));
        db()->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')
            ->execute(['api_key',$k]);log_activity('api_key_generate','');flash('ok','کلیلی API نوێ دروست کرا.');
    } else {
        $stmt=db()->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        foreach($keys as $k=>$label)$stmt->execute([$k,trim($_POST[$k]??'')]);
        $stmt->execute(['maintenance_mode',isset($_POST['maintenance_mode'])?'1':'0']);
        $stmt->execute(['menu_extra',trim($_POST['menu_extra']??'')]);
        // sync contact/social into custom fields too
        $sync=['email'=>'contact_email','phone'=>'contact_phone','city'=>'contact_city','whatsapp'=>'whatsapp_number',
               'social_github'=>'social_github','social_instagram'=>'social_instagram','social_linkedin'=>'social_linkedin',
               'social_youtube'=>'social_youtube','social_telegram'=>'social_telegram','site_name'=>'site_name','slogan'=>'slogan'];
        if(table_exists('custom_fields'))foreach($sync as $sk=>$ck){
            if(isset($_POST[$sk]))db()->prepare('UPDATE custom_fields SET value_en=? WHERE field_key=?')->execute([trim($_POST[$sk]),$ck]);
        }
        log_activity('settings_save','');flash('ok','ڕێکخستنەکان هەڵگیران.');
    }
    header('Location: settings.php');exit;
}
$me=db()->prepare('SELECT * FROM admins WHERE id=?');$me->execute([(int)$_SESSION['admin_id']]);$me=$me->fetch();
if(empty($me['totp_enabled'])&&empty($_SESSION['totp_pending']))$_SESSION['totp_pending']=totp_secret();
$redirects=table_exists('redirects')?db()->query('SELECT * FROM redirects WHERE deleted_at IS NULL ORDER BY id DESC')->fetchAll():[];
$blocked=table_exists('ip_blocklist')?db()->query('SELECT * FROM ip_blocklist ORDER BY id DESC')->fetchAll():[];
$webhooks=table_exists('webhook_log')?db()->query('SELECT * FROM webhook_log ORDER BY id DESC LIMIT 10')->fetchAll():[];
admin_header('ڕێکخستنەکان');
?>
<p style="color:var(--muted)">بۆ دەق و ڕەنگ و وێنەی سایتەکە بڕۆ بۆ <a href="site-editor.php">🎨 دەستکاری سایت</a>.</p>
<form class="box" method="post"><?= csrf_field() ?>
<?php foreach($keys as $k=>$label): ?>
<div class="field"><label><?= e($label) ?></label><input name="<?= e($k) ?>" value="<?= e(setting($k)) ?>" <?= in_array($k,['api_key','webhook_url'],true)?'style="direction:ltr;text-align:left"':'' ?>></div>
<?php endforeach; ?>
<div class="field"><label>مینیووی زیادە — هەر دێڕێک: ناو|لینک</label>
<textarea name="menu_extra" rows="3" placeholder="YouTube|https://youtube.com/..."><?= e(setting('menu_extra')) ?></textarea></div>
<div class="field"><label class="switch"><input type="checkbox" name="maintenance_mode" style="width:auto" <?= setting('maintenance_mode')==='1'?'checked':'' ?>>
دۆخی چاکسازی (سایتەکە دادەخرێت بۆ سەردانکەران)</label></div>
<button class="btn" type="submit">هەڵبگرە</button>
<button class="btn ghost" type="submit" form="genkey">کلیلی API نوێ دروست بکە</button>
</form>
<form method="post" id="genkey"><?= csrf_field() ?><input type="hidden" name="action" value="gen_api_key"></form>
<p style="color:var(--muted)">API: <code style="direction:ltr">api.php?resource=projects</code> بە هێدەری <code style="direction:ltr">X-API-Key</code>
(projects, services, posts, team, events, courses, jobs, pricing)</p>

<div class="box"><h2 style="margin-top:0">ڕیدایرێکتەکان</h2>
<form method="post" style="display:flex;gap:10px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="redirect_add">
<input name="from_path" required placeholder="/old-page" style="width:auto;direction:ltr">
<input name="to_path" required placeholder="/new-page" style="width:auto;direction:ltr">
<select name="code" style="width:auto"><option value="302">302</option><option value="301">301</option></select>
<button class="btn" type="submit">زیاد بکە</button></form>
<table style="margin-top:16px"><tr><th>لە</th><th>بۆ</th><th>کۆد</th><th></th></tr>
<?php foreach($redirects as $r): ?><tr><td style="direction:ltr;text-align:left"><?= e($r['from_path']) ?></td>
<td style="direction:ltr;text-align:left"><?= e($r['to_path']) ?></td><td><?= (int)$r['code'] ?></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="redirect_delete">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small danger">بسڕەوە</button></form></td></tr><?php endforeach; ?></table></div>

<div class="box"><h2 style="margin-top:0">بلۆککردنی IP</h2>
<form method="post" style="display:flex;gap:10px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="ip_block">
<input name="ip" required placeholder="1.2.3.4" style="width:auto;direction:ltr">
<input name="reason" placeholder="هۆکار" style="width:auto">
<button class="btn danger" type="submit">بلۆک بکە</button></form>
<table style="margin-top:16px"><tr><th>IP</th><th>هۆکار</th><th>بەروار</th><th></th></tr>
<?php foreach($blocked as $r): ?><tr><td style="direction:ltr;text-align:left"><?= e($r['ip']) ?></td><td><?= e($r['reason']) ?></td><td><?= e($r['created_at']) ?></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ip_unblock">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small ghost">بلۆک لاببە</button></form></td></tr><?php endforeach; ?></table></div>

<div class="box"><h2 style="margin-top:0">دوایین Webhook ـەکان</h2>
<table><tr><th>ڕووداو</th><th>دۆخ</th><th>بەروار</th></tr>
<?php foreach($webhooks as $r): ?><tr><td><?= e($r['event']) ?></td><td><?= (int)$r['status_code'] ?></td><td><?= e($r['created_at']) ?></td></tr><?php endforeach; ?></table></div>

<form class="box" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
<h2 style="margin-top:0">گۆڕینی وشەی نهێنی ئەدمین</h2>
<div class="field"><label>وشەی نهێنی ئێستا</label><input name="current_password" type="password" required autocomplete="current-password"></div>
<div class="field"><label>وشەی نهێنی نوێ (لانیکەم 8 پیت)</label><input name="new_password" type="password" required autocomplete="new-password"></div>
<div class="field"><label>دووبارەی وشەی نهێنی نوێ</label><input name="confirm_password" type="password" required autocomplete="new-password"></div>
<button class="btn" type="submit">وشەی نهێنی بگۆڕە</button></form>

<div class="box"><h2 style="margin-top:0">پشتڕاستکردنەوەی دوو هەنگاو (2FA / TOTP)</h2>
<?php if(!empty($me['totp_enabled'])): ?>
<p>✓ 2FA چالاکە بۆ هەژمارەکەت.</p>
<form method="post" onsubmit="return confirm('2FA ناچالاک بکەم؟')"><?= csrf_field() ?><input type="hidden" name="action" value="totp_disable">
<button class="btn danger" type="submit">2FA ناچالاک بکە</button></form>
<?php else: $secret=$_SESSION['totp_pending']; ?>
<p>ئەم نهێنییە لە ئەپی Authenticator ـەکەتدا زیاد بکە (Google Authenticator / Authy)، پاشان کۆدەکە بنووسە:</p>
<p style="direction:ltr;text-align:left;font-size:1.2rem;letter-spacing:.15em"><b><?= e($secret) ?></b></p>
<p style="direction:ltr;text-align:left;color:var(--muted);word-break:break-all">otpauth://totp/Mechavision:<?= e($me['username']) ?>?secret=<?= e($secret) ?>&issuer=Mechavision</p>
<form method="post" style="display:flex;gap:10px"><?= csrf_field() ?><input type="hidden" name="action" value="totp_enable">
<input name="totp_code" required placeholder="123456" style="width:160px;direction:ltr;text-align:center" maxlength="6">
<button class="btn" type="submit">2FA چالاک بکە</button></form>
<?php endif; ?></div>
<?php admin_footer(); ?>
