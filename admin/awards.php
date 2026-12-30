<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'awards','title'=>'خەڵاتەکان','required'=>['title_ku'],
 'fields'=>[...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),['year','ساڵ','text'],['image','وێنە','image'],
 ['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['title_ku','ناونیشان'],['year','ساڵ']]]);
