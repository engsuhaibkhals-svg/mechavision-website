<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'resources','title'=>'سەرچاوەکان','required'=>['title_ku'],
 'fields'=>[...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),['file_url','لینکی فایل','text'],
 ['kind','جۆر','text'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['title_ku','ناونیشان'],['kind','جۆر'],['file_url','لینک']]]);
