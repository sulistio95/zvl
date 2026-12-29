<?php
require_once dirname(__DIR__) . '/app/helpers.php';
$pageTitle = $pageTitle ?? 'Panel Admin';
$activeMenu = $activeMenu ?? 'dashboard';
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle) ?> - ZVL Admin</title><link rel="stylesheet" href="../assets/admin.css"></head>
<body class="admin-body"><div class="admin-shell">
<aside class="admin-sidebar">
<a class="admin-brand" href="index.php">ZVL <span style="color:#70a5ff">STUDIO</span></a>
<nav class="admin-nav" aria-label="Menu admin">
<a class="<?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="index.php">▦ Dashboard</a>
<a class="<?= $activeMenu === 'homepage' ? 'active' : '' ?>" href="homepage.php">▤ Halaman utama</a>
<a class="<?= $activeMenu === 'tv' ? 'active' : '' ?>" href="tv-channels.php">▣ Streaming TV</a>
<a class="<?= $activeMenu === 'videos' ? 'active' : '' ?>" href="videos.php">▷ Video YouTube</a>
<a class="<?= $activeMenu === 'categories' ? 'active' : '' ?>" href="categories.php">▧ Kategori</a>
<a class="<?= $activeMenu === 'channels' ? 'active' : '' ?>" href="channels.php">◎ Kanal YouTube</a>
<?php if (($user['role'] ?? '') === 'admin'): ?>
<a class="<?= $activeMenu === 'users' ? 'active' : '' ?>" href="users.php">♙ Kelola akun</a>
<a class="<?= $activeMenu === 'logs' ? 'active' : '' ?>" href="audit-logs.php">≡ Log aktivitas</a>
<?php endif; ?>
</nav>
<div class="admin-sidebar-foot">Masuk sebagai<br><strong><?= h($user['name'] ?? '') ?></strong><br><?= h($user['role'] ?? '') ?></div>
</aside><main class="admin-main"><div class="admin-topbar"><p>Ruang kerja / <strong><?= h($pageTitle) ?></strong></p>
<form method="post" action="logout.php"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><button class="admin-logout" type="submit">Keluar ↗</button></form></div><div class="admin-content">
