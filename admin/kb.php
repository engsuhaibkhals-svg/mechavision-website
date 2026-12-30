<?php
require_once __DIR__ . '/includes/crud.php';
if (($_GET['tab'] ?? '') === 'cats') {
    echo '<p style="padding:10px 36px"><a href="kb.php">← وتارەکان</a></p>';
    run_crud(['table'=>'kb_categories','title'=>'پۆلەکانی بنکەی زانین','required'=>['name_ku'],
     'fields'=>[...tri('name','ناو'),['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
     'list'=>[['name_ku','ناو'],['sort_order','ڕیزبەندی']]]);
} else {
    $cats=[]; foreach(db()->query('SELECT id,name_ku,name_en FROM kb_categories WHERE deleted_at IS NULL ORDER BY sort_order') as $c) $cats[$c['id']]=$c['name_ku']?:$c['name_en'];
    echo '<p style="padding:10px 36px"><a href="kb.php?tab=cats">پۆلەکان بەڕێوەببە ←</a></p>';
    run_crud(['table'=>'kb_articles','title'=>'بنکەی زانین','required'=>['title_ku'],
     'fields'=>[['category_id','پۆل','select',$cats],...tri('title','ناونیشان'),...tri('body','دەق','textarea'),['is_active','پیشان بدرێت','checkbox']],
     'list'=>[['title_ku','ناونیشان'],['category_id','پۆل']]]);
}
