<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'pricing_plans','title'=>'پلانی نرخەکان','required'=>['name_ku'],
 'fields'=>[...tri('name','ناو'),['price','نرخ','text'],...tri('features','تایبەتمەندییەکان (بە | جیابکەرەوە)','textarea'),
 ['is_popular','زۆرترین هەڵبژێردراو','checkbox'],['sort_order','ڕیزبەندی','number'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['name_ku','ناو'],['price','نرخ'],['is_popular','★']]]);
