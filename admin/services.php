<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'services','title'=>'خزمەتگوزارییەکان','required'=>['title_ku'],
 'fields'=>[['icon','ئایکۆن','text'],...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),['image','وێنە','image'],
 ['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['icon',''],['title_ku','ناونیشان'],['is_active','پیشاندان']]]);
