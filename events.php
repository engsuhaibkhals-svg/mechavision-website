<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'events.php'); $flash=take_flash();
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();
 $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');$eid=(int)($_POST['event_id']??0);
 if($name!==''&&filter_var($email,FILTER_VALIDATE_EMAIL)&&$eid){
  $st=db()->prepare('SELECT seats,(SELECT COUNT(*) FROM event_registrations WHERE event_id=events.id) AS taken FROM events WHERE id=? AND is_active=1 AND deleted_at IS NULL');
  $st->execute([$eid]);$ev=$st->fetch();
  if($ev&&(int)$ev['taken']<(int)$ev['seats']){db()->prepare('INSERT INTO event_registrations (event_id,name,email,phone) VALUES (?,?,?,?)')->execute([$eid,$name,$email,trim($_POST['phone']??'')]);
   fire_webhook('event.register',['event_id'=>$eid,'email'=>$email]);flash('ok',$t['register_ok']);}
  else flash('err',$t['form_error']);
 } else flash('err',$t['form_error']);
 header('Location: events.php?lang='.$lang);exit;}
$events=db()->query('SELECT *,(SELECT COUNT(*) FROM event_registrations WHERE event_id=events.id) AS taken FROM events WHERE is_active=1 AND deleted_at IS NULL ORDER BY event_date')->fetchAll();
$pageTitle=cf('events_title',$lang).' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">◉</p><h1><?= e(cf('events_title',$lang)) ?></h1><p class="sub"><?= e(cf('events_sub',$lang)) ?></p></div></section>
<section><div class="wrap">
<?php if($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))">
<?php foreach($events as $ev): $left=max(0,(int)$ev['seats']-(int)$ev['taken']); ?>
<article class="card reveal"><?php if(!empty($ev['image'])): ?><img class="post-img" src="<?= e($ev['image']) ?>" alt=""><?php endif; ?>
<p class="cat"><?= e($ev['event_date']?date('Y-m-d H:i',strtotime($ev['event_date'])):'') ?> · <?= e($ev['location']) ?> · <?= $left ?> <?= e($t['seats_left']) ?></p>
<h3><?= e(field($ev,'title',$lang)) ?></h3><p><?= e(field($ev,'desc',$lang)) ?></p>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
<div class="field"><input name="name" required placeholder="<?= e($t['form_name']) ?>"></div>
<div class="field"><input name="email" type="email" required placeholder="<?= e($t['form_email']) ?>"></div>
<button class="btn btn-red" type="submit" <?= $left===0?'disabled':'' ?>><?= e($t['register']) ?></button></form></article>
<?php endforeach; ?></div></div></section>
<?php require __DIR__.'/includes/footer.php'; ?>