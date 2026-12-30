<?php
require_once __DIR__ . '/includes/auth.php'; require_owner();
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$a=$_POST['action']??'';
 if($a==='create'){
  $u=trim($_POST['username']??'');$p=$_POST['password']??'';
  $role=in_array($_POST['role']??'',['owner','editor'],true)?$_POST['role']:'editor';
  if($u===''||strlen($p)<8)flash('err','ناو و وشەی نهێنی 8+ پیت پێویستە.');
  else{try{db()->prepare('INSERT INTO admins (username,password_hash,role) VALUES (?,?,?)')->execute([$u,password_hash($p,PASSWORD_DEFAULT),$role]);
   log_activity('admin_create',"$u ($role)");flash('ok','ئەدمینەکە زیاد کرا.');}catch(Throwable $ex){flash('err','ئەم ناوە هەیە.');}}
 } elseif($a==='role'){
  if((int)$_POST['id']===(int)$_SESSION['admin_id'])flash('err','ڕۆڵی خۆت ناگۆڕدرێت.');
  else{db()->prepare('UPDATE admins SET role=? WHERE id=?')->execute([$_POST['role']==='owner'?'owner':'editor',(int)$_POST['id']]);flash('ok','ڕۆڵەکە گۆڕدرا.');}
 } elseif($a==='delete'){
  if((int)$_POST['id']===(int)$_SESSION['admin_id'])flash('err','خۆت ناسڕدرێیتەوە.');
  else{db()->prepare('DELETE FROM admins WHERE id=?')->execute([(int)$_POST['id']]);log_activity('admin_delete',(string)$_POST['id']);flash('ok','سڕایەوە.');}
 }
 header('Location: users.php');exit;}
$rows=db()->query('SELECT id,username,role,totp_enabled,created_at FROM admins ORDER BY id')->fetchAll();
admin_header('ئەدمینەکان و ڕۆڵەکان'); ?>
<p style="color:var(--muted)">Owner هەموو شتێک دەکات؛ Editor ناوەڕۆک بەڕێوەدەبات بەڵام ڕێکخستن، باکئەپ و ئەدمینەکان نابینێت.</p>
<form class="box" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<h2 style="margin-top:0">ئەدمینی نوێ</h2><div class="frow">
<div class="field"><label>ناوی بەکارهێنەر</label><input name="username" required></div>
<div class="field"><label>وشەی نهێنی (8+)</label><input name="password" type="password" required minlength="8"></div>
<div class="field"><label>ڕۆڵ</label><select name="role"><option value="editor">Editor</option><option value="owner">Owner</option></select></div></div>
<button class="btn" type="submit">زیاد بکە</button></form>
<table><tr><th>ناو</th><th>ڕۆڵ</th><th>2FA</th><th>بەروار</th><th>کردار</th></tr>
<?php foreach($rows as $r): ?><tr><td><?= e($r['username']) ?></td><td>
<form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="role">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="role" style="width:auto">
<option value="owner" <?= $r['role']==='owner'?'selected':'' ?>>Owner</option>
<option value="editor" <?= $r['role']==='editor'?'selected':'' ?>>Editor</option></select>
<button class="btn small" type="submit">هەڵبگرە</button></form></td>
<td><?= $r['totp_enabled']?'✓ چالاک':'—' ?></td><td><?= e($r['created_at']) ?></td>
<td><form method="post" onsubmit="return confirm('بسڕمەوە؟')"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small danger">بسڕەوە</button></form></td></tr><?php endforeach; ?></table>
<?php admin_footer(); ?>