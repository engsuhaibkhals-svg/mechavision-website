<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'courses','title'=>'کۆرسەکان','required'=>['title_ku'],
 'fields'=>[...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),['lessons','ژمارەی وانە','number'],
 ['price','نرخ','text'],['image','وێنە','image'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['title_ku','ناونیشان'],['lessons','وانە'],['price','نرخ']]]);
