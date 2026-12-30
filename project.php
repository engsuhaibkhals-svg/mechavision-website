<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'project.php');
$st=db()->prepare('SELECT * FROM projects WHERE id=? AND is_active=1 AND deleted_at IS NULL');
$st->execute([(int)($_GET['id']??0)]); $p=$st->fetch();
if(!$p){http_response_code(404); require __DIR__.'/includes/header.php';
 echo '<section class="page-hero"><div class="wrap"><h1>'.e($t['not_found_title']).'</h1></div></section>';
 require __DIR__.'/includes/footer.php'; exit;}
$pageTitle=field($p,'title',$lang).' — Mechavision'; $pageDesc=excerpt(field($p,'desc',$lang));
if(!empty($p['image'])) $ogImage=$p['image'];
require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="cat"><?= e($p['category']) ?> · <?= e($t['case_study']) ?></p>
<h1><?= e(field($p,'title',$lang)) ?></h1><p class="sub"><?= e(field($p,'desc',$lang)) ?></p>
<p><span class="badge <?= e($p['status']) ?>"><?= e($t['status_'.$p['status']]) ?></span></p></div></section>
<section><div class="wrap prose">
<?php if(!empty($p['image'])): ?><img class="post-img" style="height:auto;max-height:480px" src="<?= e($p['image']) ?>" alt=""><?php endif; ?>
<?php foreach([['challenge',$t['challenge']],['solution',$t['solution']],['result',$t['result']]] as [$f,$label]):
 $v=field($p,$f,$lang); if($v!==''): ?><h2 style="color:#fff;margin:28px 0 10px"><?= e($label) ?></h2><p><?= nl2br(e($v)) ?></p><?php endif; endforeach; ?>
<p style="margin-top:30px;display:flex;gap:10px;flex-wrap:wrap"><a class="btn btn-red" href="index.php?lang=<?= e($lang) ?>#contact"><?= e($t['hero_cta1']) ?></a>
<a class="btn btn-ghost" href="print.php?id=<?= (int)$p['id'] ?>&lang=<?= e($lang) ?>" target="_blank"><?= e($t['print_sheet']) ?></a></p>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>