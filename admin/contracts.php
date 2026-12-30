<?php
require_once __DIR__ . '/includes/crud.php';
run_crud(['table'=>'contract_templates','title'=>'تێمپلەیتی گرێبەستەکان','required'=>['name'],
 'fields'=>[['name','ناو','text'],...tri('body','دەقی گرێبەست','textarea'),['is_active','چالاک','checkbox']],
 'list'=>[['name','ناو'],['is_active','چالاک']]]);
