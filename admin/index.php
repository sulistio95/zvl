<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/helpers.php';
$user = require_role(['admin', 'editor']);
if (!$pdo instanceof PDO) { http_response_code(503); exit('Database belum dikonfigurasi.'); }
$counts = [
 'videos' => (int) $pdo->query('SELECT COUNT(*) FROM videos')->fetchColumn(),
 'pending' => (int) $pdo->query("SELECT COUNT(*) FROM videos WHERE publication_status = 'pending'")->fetchColumn(),
 'categories' => (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
 'tv' => (int) $pdo->query('SELECT COUNT(*) FROM tv_channels')->fetchColumn(),
];
$pageTitle='Dashboard'; $activeMenu='dashboard';
require __DIR__ . '/_header.php';
?>
<h1>Dashboard ZVL</h1><p class="admin-lead">Kelola siaran langsung, konten video, dan tampilan halaman utama dari satu tempat.</p>
<section class="admin-stats">
<div class="admin-stat"><strong><?= $counts['tv'] ?></strong><span>Kanal TV terdaftar</span></div>
<div class="admin-stat"><strong><?= $counts['videos'] ?></strong><span>Total video YouTube</span></div>
<div class="admin-stat"><strong><?= $counts['pending'] ?></strong><span>Menunggu peninjauan</span></div>
<div class="admin-stat"><strong><?= $counts['categories'] ?></strong><span>Kategori konten</span></div>
</section>
<section class="admin-card"><h2>Pengaturan cepat</h2><p>Atur identitas, judul, slogan, dan teks di halaman depan.</p><a class="admin-button" href="homepage.php">Edit halaman utama</a></section>
<section class="admin-card"><h2>Streaming TV</h2><p>Tambahkan kanal, masukkan URL pemutar embed resmi, lalu atur urutan dan status tayang.</p><a class="admin-button" href="tv-channels.php">Kelola kanal TV</a></section>
<?php require __DIR__ . '/_footer.php'; ?>