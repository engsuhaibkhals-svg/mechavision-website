<?php
require_once __DIR__ . '/../../includes/functions.php';

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
}
function is_owner(): bool { return ($_SESSION['admin_role'] ?? 'owner') === 'owner'; }
function require_owner(): void
{
    require_admin();
    if (!is_owner()) { http_response_code(403); die('403 — ئەم بەشە تەنها بۆ خاوەنەکەیە (Owner).'); }
}
function admin_header(string $title): void
{
    $unread = table_exists('messages') ? (int)db()->query('SELECT COUNT(*) FROM messages WHERE is_read=0 AND deleted_at IS NULL')->fetchColumn() : 0;
    $nav = [
        ['index.php','داشبۆرد'],['modules.php','◉ مۆدیولەکان'],['site-editor.php','🎨 دەستکاری سایت'],['projects.php','پڕۆژەکان'],['services.php','خزمەتگوزاری'],
        ['team.php','تیمەکە'],['posts.php','بلۆگ'],['testimonials.php','هەڵسەنگاندن'],['partners.php','هاوبەشەکان'],
        ['gallery.php','گەلەری'],['pricing.php','پلانی نرخ'],['coupons.php','کوپۆنەکان'],
        ['messages.php','داواکارییەکان'],['bookings.php','حیجزەکان'],['invoices.php','پسوڵە و نرخنامە'],
        ['events.php','ڕووداوەکان'],['courses.php','کۆرسەکان'],['jobs.php','کارەکان'],['resources.php','سەرچاوەکان'],
        ['awards.php','خەڵاتەکان'],['kb.php','بنکەی زانین'],['contracts.php','گرێبەستەکان'],
        ['subscribers.php','بەشداربووان'],['referrals.php','ناساندنەکان'],['survey.php','ڕاپرسی'],
        ['clients.php','کڕیارەکان'],['analytics.php','ئانالیتیکس'],['search.php','گەڕانی گشتی'],
        ['templates.php','تێمپلەیتی ئیمەیڵ'],['trash.php','سەبەتەی سڕاوەکان'],['activity.php','چالاکییەکان'],
        ['health.php','تەندروستی سیستەم'],['users.php','ئەدمینەکان'],['settings.php','ڕێکخستنەکان'],
    ];
    $cur = basename($_SERVER['SCRIPT_NAME'] ?? '');
    ?>
<!DOCTYPE html><html lang="ku" dir="rtl"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — Mechavision Admin</title>
<link rel="icon" href="../assets/img/logo.webp"><link rel="stylesheet" href="admin.css">
</head><body>
<aside class="side">
<a class="brand" href="index.php"><img src="../assets/img/logo.webp" alt="">MECHA<b>VISION</b></a>
<p class="who">◉ <?= e($_SESSION['admin_name'] ?? '') ?> · <?= e($_SESSION['admin_role'] ?? 'owner') ?>
<span id="liveBadge" class="pill" <?= $unread?'':'hidden' ?>><?= $unread ?></span></p>
<nav>
<?php foreach ($nav as [$url,$label]): ?>
<a href="<?= e($url) ?>" class="<?= $cur===$url?'on':'' ?>"><?= e($label) ?><?php if($url==='messages.php'&&$unread): ?> <span class="pill" id="msgBadge"><?= $unread ?></span><?php endif; ?></a>
<?php endforeach; ?>
<a href="../index.php" target="_blank">وێبسایتەکە ببینە ↗</a>
<a href="logout.php" class="danger">چوونەدەرەوە</a>
</nav></aside>
<main class="main"><h1><?= e($title) ?></h1>
<?php $f=take_flash(); if($f): ?><div class="alert <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endif; ?>
<script>
(function(){var last=<?= $unread ?>;
function poll(){fetch('notifications.php').then(function(r){return r.json()}).then(function(d){
 var b=document.getElementById('liveBadge'),m=document.getElementById('msgBadge');
 if(b){b.textContent=d.unread;b.hidden=!d.unread} if(m)m.textContent=d.unread;
 if(d.unread>last){try{var a=new AudioContext(),o=a.createOscillator();o.frequency.value=880;o.connect(a.destination);o.start();o.stop(a.currentTime+.18)}catch(e){}
  document.title='('+d.unread+') '+document.title.replace(/^\(\d+\) /,'');}
 last=d.unread;}).catch(function(){})}
setInterval(poll,20000);})();
</script>
<?php
}
function admin_footer(): void { echo '</main></body></html>'; }
