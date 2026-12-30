<?php
require_once __DIR__ . '/../../includes/functions.php';

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
}

function admin_header(string $title): void
{
    $unread = (int)db()->query('SELECT COUNT(*) FROM messages WHERE is_read=0')->fetchColumn();
    ?>
<!DOCTYPE html>
<html lang="ku" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — Mechavision Admin</title>
<link rel="icon" href="../assets/img/logo.webp">
<link rel="stylesheet" href="admin.css">
</head>
<body>
<aside class="side">
  <a class="brand" href="index.php"><img src="../assets/img/logo.webp" alt="">MECHA<b>VISION</b></a>
  <nav>
    <a href="index.php">داشبۆرد</a>
    <a href="projects.php">پڕۆژەکان</a>
    <a href="services.php">خزمەتگوزارییەکان</a>
    <a href="team.php">تیمەکە</a>
    <a href="messages.php">داواکارییەکان <?php if ($unread): ?><span class="pill"><?= $unread ?></span><?php endif; ?></a>
    <a href="settings.php">ڕێکخستنەکان</a>
    <a href="../index.php" target="_blank">وێبسایتەکە ببینە ↗</a>
    <a href="logout.php" class="danger">چوونەدەرەوە</a>
  </nav>
</aside>
<main class="main">
  <h1><?= e($title) ?></h1>
  <?php $f = take_flash(); if ($f): ?><div class="alert <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endif; ?>
    <?php
}

function admin_footer(): void
{
    echo '</main></body></html>';
}
