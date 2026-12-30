<?php
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/xml; charset=UTF-8');
$base=base_url();
$urls=['index.php','blog.php','pricing.php','events.php','courses.php','careers.php','resources.php','kb.php','press.php','search.php','portal.php'];
echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
foreach($urls as $u) foreach(['ku','ar','en'] as $l)
 echo '<url><loc>'.htmlspecialchars($base.'/'.$u.'?lang='.$l,ENT_XML1).'</loc></url>'."\n";
if(table_exists('posts')) foreach(db()->query('SELECT slug,published_at FROM posts WHERE is_published=1 AND deleted_at IS NULL') as $p)
 foreach(['ku','ar','en'] as $l) echo '<url><loc>'.htmlspecialchars($base.'/post.php?slug='.urlencode($p['slug']).'&lang='.$l,ENT_XML1).'</loc><lastmod>'.date('Y-m-d',strtotime($p['published_at'])).'</lastmod></url>'."\n";
if(table_exists('projects')) foreach(db()->query('SELECT id FROM projects WHERE is_active=1 AND deleted_at IS NULL') as $p)
 foreach(['ku','ar','en'] as $l) echo '<url><loc>'.htmlspecialchars($base.'/project.php?id='.(int)$p['id'].'&lang='.$l,ENT_XML1).'</loc></url>'."\n";
echo '</urlset>';