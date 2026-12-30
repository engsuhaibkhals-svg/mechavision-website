<?php
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json; charset=UTF-8');
$key=setting('api_key','');
$given=$_SERVER['HTTP_X_API_KEY']??($_GET['key']??'');
if($key===''||!hash_equals($key,(string)$given)){http_response_code(401);echo json_encode(['error'=>'Invalid or missing API key. Set api_key in Admin > Settings, send X-API-Key header.']);exit;}
$resource=$_GET['resource']??'projects'; $lang=in_array($_GET['lang']??'en',['ku','ar','en'],true)?$_GET['lang']:'en';
$map=['projects'=>'projects','services'=>'services','posts'=>'posts','team'=>'team','events'=>'events','courses'=>'courses','jobs'=>'jobs','pricing'=>'pricing_plans'];
if(!isset($map[$resource])){http_response_code(404);echo json_encode(['error'=>'Unknown resource','resources'=>array_keys($map)]);exit;}
$tbl=$map[$resource]; $where='1=1';
if(column_exists($tbl,'deleted_at')) $where.=' AND deleted_at IS NULL';
if(column_exists($tbl,'is_active')) $where.=' AND is_active=1';
if($tbl==='posts') $where.=' AND is_published=1';
$rows=db()->query("SELECT * FROM $tbl WHERE $where ORDER BY id DESC LIMIT 100")->fetchAll();
echo json_encode(['resource'=>$resource,'count'=>count($rows),'data'=>$rows],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);