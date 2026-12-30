<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
header('Content-Type: application/json');
$c=fn($sql)=>table_exists(explode(' ',trim(preg_replace('/^SELECT COUNT\(\*\) FROM /','',$sql)))[0])?(int)db()->query($sql)->fetchColumn():0;
echo json_encode([
 'unread'=>$c('SELECT COUNT(*) FROM messages WHERE is_read=0 AND deleted_at IS NULL'),
 'bookings'=>$c("SELECT COUNT(*) FROM bookings WHERE status='new'"),
 'applications'=>$c('SELECT COUNT(*) FROM applications WHERE is_read=0'),
 'referrals'=>$c('SELECT COUNT(*) FROM referrals WHERE is_read=0'),
 'subscribers'=>$c('SELECT COUNT(*) FROM subscribers'),
]);