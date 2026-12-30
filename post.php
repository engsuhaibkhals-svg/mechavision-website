<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'post.php');
$st=db()->prepare('SELECT * FROM posts WHERE slug=? AND is_published=1 AND deleted_at IS NULL');
$st->execute([$_GET['slug']??'']); $po=$st->fetch();
if(!$po){http_response_code(404); $pageTitle='404'; require __DIR__.'/includes/header.php';
 echo '<section class="page-hero"><div class="wrap"><h1>'.e($t['not_found_title']).'</h1><p><a class="btn btn-red" href="blog.php?lang='.e($lang).'">'.e($t['back_blog']).'</a></p></div></section>';
 require __DIR__.'/includes/footer.php'; exit;}
$pageTitle=field($po,'title',$lang).' — Mechavision'; $pageDesc=field($po,'excerpt',$lang)?:excerpt(field($po,'body',$lang));
if(!empty($po['image'])) $ogImage=$po['image'];
require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="cat"><?= e(date('Y-m-d',strtotime($po['published_at']))) ?></p>
<h1><?= e(field($po,'title',$lang)) ?></h1></div></section>
<section><div class="wrap prose">
<?php if(!empty($po['image'])): ?><img class="post-img" style="height:auto;max-height:460px" src="<?= e($po['image']) ?>" alt=""><?php endif; ?>
<?php foreach(preg_split('/\r?\n\r?\n/',field($po,'body',$lang)) as $para): if(trim($para)!==''): ?><p><?= nl2br(e(trim($para))) ?></p><?php endif; endforeach; ?>
<p style="margin-top:30px"><a class="btn btn-ghost" href="blog.php?lang=<?= e($lang) ?>"><?= e($t['back_blog']) ?></a></p>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>