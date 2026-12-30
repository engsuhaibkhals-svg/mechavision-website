<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'partners','title'=>'هاوبەشەکان','required'=>['name'],
 'fields'=>[['name','ناو','text'],['logo','لۆگۆ','image'],['url','لینک','text'],['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['logo','لۆگۆ','image'],['name','ناو'],['url','لینک']]]);
