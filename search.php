<?php
require_once __DIR__ . '/includes/functions.php';
$lang=current_lang(); $t=load_lang($lang); $GLOBALS['lang']=$lang; $GLOBALS['t']=$t;
public_guard($lang,$t,'search.php');
$q=trim($_GET['q']??''); $results=[];
if($q!==''){
 $like='%'.$q.'%';
 $defs=[
  ['projects','title','desc','project.php?id=','projects_title'],
  ['services','title','desc','index.php#services','services_title'],
  ['posts','title','body','post.php?slug=','blog_title'],
  ['jobs','title','desc','careers.php','careers_title'],
  ['events','title','desc','events.php','events_title'],
  ['courses','title','desc','courses.php','courses_title'],
  ['kb_articles','title','body','kb.php','kb_title'],
 ];
 foreach($defs as [$tbl,$tf,$bf,$url,$labelKey]){
  if(!table_exists($tbl)) continue;
  $where="({$tf}_ku LIKE ? OR {$tf}_ar LIKE ? OR {$tf}_en LIKE ? OR {$bf}_ku LIKE ? OR {$bf}_ar LIKE ? OR {$bf}_en LIKE ?)";
  if(column_exists($tbl,'deleted_at')) $where.=' AND deleted_at IS NULL';
  $st=db()->prepare("SELECT * FROM $tbl WHERE $where LIMIT 10");
  $st->execute([$like,$like,$like,$like,$like,$like]);
  foreach($st->fetchAll() as $r){
   $link=$url.(str_ends_with($url,'id=')?(int)$r['id']:(str_ends_with($url,'slug=')?urlencode($r['slug']):'')).(str_contains($url,'?')?'&':'?').'lang='.$lang;
   $results[]=['label'=>$t[$labelKey]??$tbl,'title'=>field($r,$tf,$lang),'desc'=>excerpt(field($r,$bf,$lang),140),'url'=>$link];
  }
 }
 $st=db()->prepare('SELECT * FROM team WHERE deleted_at IS NULL AND (name LIKE ? OR role_ku LIKE ? OR role_en LIKE ?) LIMIT 10');
 $st->execute([$like,$like,$like]);
 foreach($st->fetchAll() as $r) $results[]=['label'=>$t['team_title'],'title'=>$r['name'],'desc'=>field($r,'role',$lang),'url'=>'index.php?lang='.$lang.'#team'];
}
$pageTitle=$t['search_title'].' — Mechavision'; require __DIR__.'/includes/header.php'; ?>
<section class="page-hero"><div class="wrap"><p class="kicker">⌕</p><h1><?= e($t['search_title']) ?></h1>
<form method="get" style="max-width:620px;margin:26px auto 0;display:flex;gap:10px">
<input type="hidden" name="lang" value="<?= e($lang) ?>">
<input name="q" value="<?= e($q) ?>" placeholder="<?= e($t['search_placeholder']) ?>" autofocus>
<button class="btn btn-red" type="submit"><?= e($t['search_btn']) ?></button></form></div></section>
<section><div class="wrap" style="max-width:860px">
<?php if($q!==''&&!$results): ?><p style="text-align:center;color:var(--muted)"><?= e($t['search_none']) ?></p><?php endif; ?>
<?php foreach($results as $r): ?><article class="card" style="margin-bottom:16px"><p class="cat"><?= e($r['label']) ?></p>
<h3><a href="<?= e($r['url']) ?>"><?= e($r['title']) ?></a></h3><p><?= e($r['desc']) ?></p></article><?php endforeach; ?>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>