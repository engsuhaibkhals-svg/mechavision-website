<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'events','title'=>'ڕووداوەکان','required'=>['title_ku'],
 'fields'=>[...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),['event_date','بەروار و کات','datetime'],
 ['location','شوێن','text'],['seats','ژمارەی شوێن','number'],['image','وێنە','image'],['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['title_ku','ناونیشان'],['event_date','بەروار'],['location','شوێن'],['seats','شوێن']]]);
