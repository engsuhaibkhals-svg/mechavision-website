<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'courses.php'); $flash=take_flash();
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();
 $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');$cid=(int)($_POST['course_id']??0);
 if($name!==''&&filter_var($email,FILTER_VALIDATE_EMAIL)&&$cid){
  db()->prepare('INSERT INTO enrollments (course_id,name,email,phone) VALUES (?,?,?,?)')->execute([$cid,$name,$email,trim($_POST['phone']??'')]);
  fire_webhook('course.enroll',['course_id'=>$cid,'email'=>$email]);flash('ok',$t['enroll_ok']);
 } else flash('err',$t['form_error']);
 header('Location: courses.php?lang='.$lang);exit;}
$courses=db()->query('SELECT * FROM courses WHERE is_active=1 AND deleted_at IS NULL ORDER BY id')->fetchAll();
$pageTitle=cf('courses_title',$lang).' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">⚙</p><h1><?= e(cf('courses_title',$lang)) ?></h1><p class="sub"><?= e(cf('courses_sub',$lang)) ?></p></div></section>
<section><div class="wrap">
<?php if($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))">
<?php foreach($courses as $c): ?><article class="card reveal">
<?php if(!empty($c['image'])): ?><img class="post-img" src="<?= e($c['image']) ?>" alt=""><?php endif; ?>
<p class="cat"><?= (int)$c['lessons'] ?> <?= e($t['lessons']) ?> · <?= e($c['price']) ?></p>
<h3><?= e(field($c,'title',$lang)) ?></h3><p><?= e(field($c,'desc',$lang)) ?></p>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>">
<div class="field"><input name="name" required placeholder="<?= e($t['form_name']) ?>"></div>
<div class="field"><input name="email" type="email" required placeholder="<?= e($t['form_email']) ?>"></div>
<button class="btn btn-red" type="submit"><?= e($t['enroll']) ?></button></form></article><?php endforeach; ?>
</div></div></section>
<?php require __DIR__.'/includes/footer.php'; ?>