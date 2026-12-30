<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'blog.php');
$posts=table_exists('posts')?db()->query('SELECT * FROM posts WHERE is_published=1 AND deleted_at IS NULL ORDER BY published_at DESC')->fetchAll():[];
$pageTitle=cf('blog_title',$lang).' — Mechavision';
require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">✎</p><h1><?= e(cf('blog_title',$lang)) ?></h1><p class="sub"><?= e(cf('blog_sub',$lang)) ?></p></div></section>
<section><div class="wrap">
<?php if(!$posts): ?><p style="text-align:center;color:var(--muted)"><?= e($t['no_posts']) ?></p><?php endif; ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))">
<?php foreach($posts as $po): ?><article class="card reveal">
<?php if(!empty($po['image'])): ?><img class="post-img" src="<?= e($po['image']) ?>" alt=""><?php endif; ?>
<p class="cat"><?= e(date('Y-m-d',strtotime($po['published_at']))) ?></p><h3><?= e(field($po,'title',$lang)) ?></h3>
<p><?= e(field($po,'excerpt',$lang)?:excerpt(field($po,'body',$lang))) ?></p>
<p style="margin-top:14px"><a href="post.php?slug=<?= e($po['slug']) ?>&lang=<?= e($lang) ?>"><?= e($t['read_more']) ?> ←</a></p></article><?php endforeach; ?>
</div></div></section>
<?php require __DIR__.'/includes/footer.php'; ?>