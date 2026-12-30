<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'portal.php');
$error=''; $flash=take_flash();

if (($_GET['action']??'')==='logout') { unset($_SESSION['client_id'],$_SESSION['client_name']); header('Location: portal.php?lang='.$lang); exit; }

if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check(); $action=$_POST['action']??'';
    if ($action==='register') {
        $name=trim($_POST['name']??''); $email=trim($_POST['email']??''); $pass=$_POST['password']??'';
        if ($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<8) $error=$t['form_error'];
        else {
            $st=db()->prepare('SELECT id FROM users WHERE email=?'); $st->execute([$email]);
            if ($st->fetch()) $error=$t['form_error'];
            else {
                db()->prepare('INSERT INTO users (name,email,phone,password_hash) VALUES (?,?,?,?)')
                    ->execute([$name,$email,trim($_POST['phone']??''),password_hash($pass,PASSWORD_DEFAULT)]);
                $_SESSION['client_id']=(int)db()->lastInsertId(); $_SESSION['client_name']=$name;
                fire_webhook('client.register',['email'=>$email]);
                flash('ok',$t['portal_register_ok']); header('Location: portal.php?lang='.$lang); exit;
            }
        }
    } elseif ($action==='login') {
        $email=trim($_POST['email']??'');
        if (login_locked('client',$email)) $error='🔒 15 min';
        else {
            $st=db()->prepare('SELECT * FROM users WHERE email=?'); $st->execute([$email]); $u=$st->fetch();
            if ($u && password_verify($_POST['password']??'',$u['password_hash'])) {
                record_login_attempt('client',$email,true); session_regenerate_id(true);
                $_SESSION['client_id']=(int)$u['id']; $_SESSION['client_name']=$u['name'];
                header('Location: portal.php?lang='.$lang); exit;
            }
            record_login_attempt('client',$email,false); $error=$t['portal_login_err'];
        }
    } elseif ($action==='reply' && !empty($_SESSION['client_id'])) {
        $mid=(int)($_POST['message_id']??0); $body=trim($_POST['body']??'');
        $st=db()->prepare('SELECT id FROM messages WHERE id=? AND user_id=?'); $st->execute([$mid,(int)$_SESSION['client_id']]);
        if ($st->fetch() && $body!=='') {
            db()->prepare("INSERT INTO client_messages (message_id,sender,body) VALUES (?,'client',?)")->execute([$mid,$body]);
            db()->prepare('UPDATE messages SET is_read=0 WHERE id=?')->execute([$mid]);
            fire_webhook('client.reply',['message_id'=>$mid]);
        }
        header('Location: portal.php?lang='.$lang.'&id='.$mid); exit;
    }
}
$pageTitle=$t['portal_title'].' — Mechavision';
require __DIR__.'/includes/header.php';
?>
<section class="page-hero"><div class="wrap"><p class="kicker">◉</p><h1><?= e($t['portal_title']) ?></h1>
<?php if(!empty($_SESSION['client_id'])): ?><p class="sub"><?= e($t['portal_welcome']) ?>، <?= e($_SESSION['client_name']??'') ?> ·
<a href="portal.php?action=logout&lang=<?= e($lang) ?>"><?= e($t['portal_logout']) ?></a></p><?php endif; ?>
</div></section>
<section><div class="wrap">
<?php if($flash): ?><div class="alert ok" style="max-width:760px;margin:0 auto 20px"><?= e($flash['msg']) ?></div><?php endif; ?>
<?php if($error): ?><div class="alert err" style="max-width:760px;margin:0 auto 20px"><?= e($error) ?></div><?php endif; ?>

<?php if(empty($_SESSION['client_id'])): ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));max-width:900px;margin:0 auto">
<form class="form-box" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="login">
<h3 style="margin-bottom:16px"><?= e($t['portal_login']) ?></h3>
<div class="field"><label><?= e($t['form_email']) ?></label><input name="email" type="email" required></div>
<div class="field"><label>Password</label><input name="password" type="password" required autocomplete="current-password"></div>
<button class="btn btn-red" type="submit" style="width:100%"><?= e($t['portal_login']) ?></button></form>
<form class="form-box" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="register">
<h3 style="margin-bottom:16px"><?= e($t['portal_register']) ?></h3>
<div class="field"><label><?= e($t['form_name']) ?></label><input name="name" required maxlength="120"></div>
<div class="field"><label><?= e($t['form_email']) ?></label><input name="email" type="email" required maxlength="160"></div>
<div class="field"><label><?= e($t['form_phone']) ?></label><input name="phone" maxlength="40"></div>
<div class="field"><label>Password (8+)</label><input name="password" type="password" required minlength="8" autocomplete="new-password"></div>
<button class="btn btn-ghost" type="submit" style="width:100%"><?= e($t['portal_register']) ?></button></form>
</div>
<?php else:
 $st=db()->prepare('SELECT * FROM messages WHERE user_id=? AND deleted_at IS NULL ORDER BY id DESC');
 $st->execute([(int)$_SESSION['client_id']]); $mine=$st->fetchAll();
 $view=null;
 if(isset($_GET['id'])){ $st=db()->prepare('SELECT * FROM messages WHERE id=? AND user_id=?');
   $st->execute([(int)$_GET['id'],(int)$_SESSION['client_id']]); $view=$st->fetch()?:null; }
?>
<div style="max-width:900px;margin:0 auto">
<p style="margin-bottom:20px"><a class="btn btn-red" href="index.php?lang=<?= e($lang) ?>#contact"><?= e($t['portal_new_request']) ?></a></p>
<?php if($view): $pct=progress_for_status($view['status']);
 $thread=db()->prepare('SELECT * FROM client_messages WHERE message_id=? ORDER BY id'); $thread->execute([(int)$view['id']]); $thread=$thread->fetchAll(); ?>
<article class="card" style="margin-bottom:24px">
<p class="cat">#<?= (int)$view['id'] ?> · <?= e($t['type_'.$view['project_type']]??$view['project_type']) ?> · <?= e($view['created_at']) ?></p>
<h3><?= e($t['portal_status']) ?>: <?= e($t['status_'.$view['status']]) ?></h3>
<div class="pipeline"><?php foreach(['new','reviewing','accepted','in_progress','done'] as $s):
 $order=['new'=>1,'reviewing'=>2,'accepted'=>3,'in_progress'=>4,'done'=>5,'rejected'=>0];
 $cls=$order[$view['status']]>$order[$s]?'done':($view['status']===$s?'now':''); ?>
<span class="<?= $cls ?>"><?= e($t['status_'.$s]) ?></span><?php endforeach; ?></div>
<p><?= e($t['portal_progress']) ?> <?= $pct ?>%</p>
<div class="progress-track"><div class="progress-fill" style="width:<?= $pct ?>%"></div></div>
<p style="margin-top:16px;white-space:pre-wrap"><?= e($view['message']) ?></p>
<?php if($view['budget']!==''): ?><p><b><?= e($t['form_budget']) ?>:</b> <?= e($view['budget']) ?></p><?php endif; ?>
<h4 style="margin-top:24px"><?= e($t['portal_messages']) ?></h4>
<div class="thread"><?php foreach($thread as $m): ?>
<div class="msg <?= e($m['sender']) ?>"><small style="color:var(--muted)"><?= e($m['sender']) ?> · <?= e($m['created_at']) ?></small><br><?= nl2br(e($m['body'])) ?></div>
<?php endforeach; ?></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reply"><input type="hidden" name="message_id" value="<?= (int)$view['id'] ?>">
<div class="field"><textarea name="body" rows="3" required placeholder="<?= e($t['portal_reply']) ?>…"></textarea></div>
<button class="btn btn-red" type="submit"><?= e($t['portal_reply']) ?></button></form>
</article>
<?php endif; ?>
<h2 style="margin-bottom:16px"><?= e($t['portal_my_requests']) ?></h2>
<?php if(!$mine): ?><p style="color:var(--muted)"><?= e($t['portal_no_requests']) ?></p><?php endif; ?>
<?php foreach($mine as $r): ?><article class="card" style="margin-bottom:14px">
<p class="cat">#<?= (int)$r['id'] ?> · <?= e($r['created_at']) ?></p>
<h3><a href="portal.php?lang=<?= e($lang) ?>&id=<?= (int)$r['id'] ?>"><?= e($t['type_'.$r['project_type']]??$r['project_type']) ?></a>
<span class="badge dev"><?= e($t['status_'.$r['status']]) ?></span></h3>
<p><?= e(excerpt($r['message'],140)) ?></p>
<div class="progress-track" style="margin-top:12px"><div class="progress-fill" style="width:<?= progress_for_status($r['status']) ?>%"></div></div>
</article><?php endforeach; ?>
</div>
<?php endif; ?>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>
