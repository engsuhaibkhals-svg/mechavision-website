<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'posts','title'=>'بلۆگ','required'=>['title_ku'],'slug_from'=>'title_en',
 'fields'=>[...tri('title','ناونیشان'),['slug','Slug (بەتاڵ=خۆکار)','text'],...tri('excerpt','پوختە','textarea'),...tri('body','دەق','textarea'),
 ['image','وێنە','image'],['is_published','بڵاوکراوە','checkbox']],
 'list'=>[['image','وێنە','image'],['title_ku','ناونیشان'],['slug','Slug'],['is_published','بڵاوکراوە']]]);
