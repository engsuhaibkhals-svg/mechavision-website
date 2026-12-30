<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'projects','title'=>'پڕۆژەکان','required'=>['title_ku'],
 'fields'=>[...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),...tri('challenge','ئاڵەنگاری','textarea'),...tri('solution','چارەسەر','textarea'),...tri('result','ئەنجام','textarea'),
 ['category','پۆل','text'],['image','وێنە','image'],['status','دۆخ','select',['live'=>'زیندوو','dev'=>'لە گەشەپێداندا','concept'=>'بیرۆکە']],
 ['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['image','وێنە','image'],['title_ku','ناونیشان'],['category','پۆل'],['status','دۆخ'],['is_active','پیشاندان']]]);
