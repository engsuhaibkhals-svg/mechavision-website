<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'gallery','title'=>'گەلەری',
 'fields'=>[['image','وێنە','image'],...tri('caption','سەردێڕ'),['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['image','وێنە','image'],['caption_ku','سەردێڕ']]]);
