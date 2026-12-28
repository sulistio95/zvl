<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/auth.php';
$user = require_role(['admin', 'editor']);

$counts = ['videos' => 0, 'pending' => 0, 'categories' => 0, 'channels' => 0];
if ($pdo instanceof PDO) {
    $counts['videos'] = (int) $pdo->query('SELECT COUNT(*) FROM videos')->fetchColumn();
    $counts['pending'] = (int) $pdo->query("SELECT COUNT(*) FROM videos WHERE publication_status = 'pending'")->fetchColumn();
    $counts['categories'] = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $counts['channels'] = (int) $pdo->query('SELECT COUNT(*) FROM channels')->fetchColumn();
}
function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Admin - ZVL</title>
</head>
<body>
<main>
<h1>Dashboard ZVL</h1>\n<nav><a href="categories.php">Kategori</a> · <a href="channels.php">Kanal YouTube</a> · <a href="videos.php">Video</a></nav>
<?php if (($user['role'] ?? '') === 'admin'): ?><p><a href="audit-logs.php">Log aktivitas</a> · <a href="users.php">Kelola akun</a></p><?php endif; ?>
<p>Masuk sebagai <?= h((string) $user['name']) ?> (<?= h((string) $user['role']) ?>).</p>
<ul>
<li>Total video: <?= $counts['videos'] ?></li>
<li>Menunggu peninjauan: <?= $counts['pending'] ?></li>
<li>Kategori: <?= $counts['categories'] ?></li>
<li>Kanal: <?= $counts['channels'] ?></li>
</ul>
<p>Modul pengelolaan konten akan ditambahkan pada tahap berikutnya.</p>
<form method="post" action="logout.php">
<input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
<button type="submit">Keluar</button>
</form>
</main>
</body>
</html>
