<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();
 $email=trim($_POST['email']??'');
 if(filter_var($email,FILTER_VALIDATE_EMAIL)&&table_exists('subscribers')){
  db()->prepare('INSERT INTO subscribers (email,lang) VALUES (?,?) ON DUPLICATE KEY UPDATE lang=VALUES(lang)')->execute([$email,$lang]);
  $_SESSION['news_flash']=$t['newsletter_ok']; fire_webhook('subscriber.new',['email'=>$email]);
 } else $_SESSION['news_flash']=$t['newsletter_err'];}
$back=$_SERVER['HTTP_REFERER']??('index.php?lang='.$lang);
header('Location: '.$back); exit;