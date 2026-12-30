<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'careers.php'); $flash=take_flash();
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();
 $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');
 if($name!==''&&filter_var($email,FILTER_VALIDATE_EMAIL)){
  db()->prepare('INSERT INTO applications (job_id,name,email,phone,cover) VALUES (?,?,?,?,?)')
   ->execute([($_POST['job_id']??'')!==''?(int)$_POST['job_id']:null,$name,$email,trim($_POST['phone']??''),trim($_POST['cover']??'')]);
  fire_webhook('application.new',['email'=>$email]);flash('ok',$t['apply_ok']);
 } else flash('err',$t['form_error']);
 header('Location: careers.php?lang='.$lang);exit;}
$jobs=db()->query('SELECT * FROM jobs WHERE is_active=1 AND deleted_at IS NULL ORDER BY id DESC')->fetchAll();
$pageTitle=cf('careers_title',$lang).' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">⬡</p><h1><?= e(cf('careers_title',$lang)) ?></h1><p class="sub"><?= e(cf('careers_sub',$lang)) ?></p></div></section>
<section><div class="wrap">
<?php if($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
<?php if(!$jobs): ?><p style="text-align:center;color:var(--muted)"><?= e($t['no_jobs']) ?></p><?php endif; ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
<?php foreach($jobs as $j): ?><article class="card reveal">
<p class="cat"><?= e($j['location']) ?> · <?= e($j['job_type']) ?></p><h3><?= e(field($j,'title',$lang)) ?></h3><p><?= e(field($j,'desc',$lang)) ?></p>
<details style="margin-top:16px"><summary><?= e($t['apply_title']) ?></summary>
<form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int)$j['id'] ?>">
<div class="field"><input name="name" required placeholder="<?= e($t['form_name']) ?>"></div>
<div class="field"><input name="email" type="email" required placeholder="<?= e($t['form_email']) ?>"></div>
<div class="field"><input name="phone" placeholder="<?= e($t['form_phone']) ?>"></div>
<div class="field"><textarea name="cover" rows="4" placeholder="<?= e($t['cover_letter']) ?>"></textarea></div>
<button class="btn btn-red" type="submit"><?= e($t['apply_btn']) ?></button></form></details></article><?php endforeach; ?>
</div></div></section>
<?php require __DIR__.'/includes/footer.php'; ?>