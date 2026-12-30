<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'team','title'=>'تیمەکە','required'=>['name'],
 'fields'=>[['name','ناو','text'],...tri('role','ڕۆڵ'),...tri('bio','دەربارە','textarea'),['image','وێنە','image'],
 ['social_url','لینکی سۆشیال','text'],['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['image','وێنە','image'],['name','ناو'],['role_ku','ڕۆڵ'],['is_active','پیشاندان']]]);
