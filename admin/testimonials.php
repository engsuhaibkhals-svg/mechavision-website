<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'testimonials','title'=>'هەڵسەنگاندنەکان','required'=>['name'],
 'fields'=>[['name','ناو','text'],['company','کۆمپانیا/شوێن','text'],...tri('text','دەق','textarea'),
 ['rating','هەڵسەنگاندن 1-5','number'],['image','وێنە','image'],['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['name','ناو'],['company','کۆمپانیا'],['rating','★'],['is_active','پیشاندان']]]);
