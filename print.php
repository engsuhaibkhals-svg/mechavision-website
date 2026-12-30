<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
$st=db()->prepare('SELECT * FROM projects WHERE id=?'); $st->execute([(int)($_GET['id']??0)]); $p=$st->fetch();
if(!$p){http_response_code(404);die('404');} ?>
<!DOCTYPE html><html lang="<?= e($lang) ?>" dir="<?= is_rtl($lang)?'rtl':'ltr' ?>"><head><meta charset="UTF-8">
<title><?= e(field($p,'title',$lang)) ?> — Mechavision</title>
<style>body{font-family:Tahoma,Arial,sans-serif;color:#111;max-width:800px;margin:40px auto;padding:0 24px;line-height:1.8}
h1{border-bottom:4px solid #e8102e;padding-bottom:12px}.cat{color:#e8102e;letter-spacing:.15em;text-transform:uppercase}
img{max-width:100%;border-radius:12px}@media print{button{display:none}}</style></head><body>
<p class="cat">MECHAVISION · <?= e($p['category']) ?> · <?= e($t['status_'.$p['status']]) ?></p>
<h1><?= e(field($p,'title',$lang)) ?></h1>
<?php if(!empty($p['image'])): ?><img src="<?= e($p['image']) ?>" alt=""><?php endif; ?>
<p><?= nl2br(e(field($p,'desc',$lang))) ?></p>
<?php foreach([['challenge',$t['challenge']],['solution',$t['solution']],['result',$t['result']]] as [$f,$label]):
 $v=field($p,$f,$lang); if($v!==''): ?><h2><?= e($label) ?></h2><p><?= nl2br(e($v)) ?></p><?php endif; endforeach; ?>
<p><b>Mechavision — We build machines that see.</b> <?= e(cf('contact_email','en',setting('email'))) ?></p>
<button onclick="window.print()"><?= e($t['print_sheet']) ?></button>
<script>if(new URLSearchParams(location.search).get('auto')==='1')window.print()</script>
</body></html>