<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'coupons','title'=>'کوپۆنەکان','required'=>['code'],
 'fields'=>[['code','کۆد','text'],['percent','ڕێژەی داشکاندن %','number'],['is_active','چالاک','checkbox']],
 'list'=>[['code','کۆد'],['percent','%'],['is_active','چالاک']]]);
