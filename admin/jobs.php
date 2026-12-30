<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'jobs','title'=>'کارەکان','required'=>['title_ku'],
 'fields'=>[...tri('title','ناونیشان'),...tri('desc','وەسف','textarea'),['location','شوێن','text'],
 ['job_type','جۆر','select',['Full-time'=>'Full-time','Part-time'=>'Part-time','Remote'=>'Remote','Internship'=>'Internship']],
 ['is_active','پیشان بدرێت','checkbox']],
 'list'=>[['title_ku','ناونیشان'],['location','شوێن'],['job_type','جۆر']]]);
