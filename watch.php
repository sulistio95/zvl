<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/helpers.php';

$name = app_name($appConfig);
$slug = trim((string) ($_GET['slug'] ?? ''));
$video = null;

if ($pdo instanceof PDO && $slug !== '') {
    $stmt = $pdo->prepare(
        "SELECT v.title, v.slug, v.description, v.youtube_video_id, v.published_at,
                c.channel_name
         FROM videos v
         LEFT JOIN channels c ON c.id = v.channel_id
         WHERE v.slug = :slug
           AND v.publication_status = 'published'
           AND v.rights_status = 'approved'
         LIMIT 1"
    );
    $stmt->execute(['slug' => $slug]);
    $video = $stmt->fetch() ?: null;
}

if ($video === null || youtube_embed_url((string) $video['youtube_video_id']) === null) {
    http_response_code(404);
}
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h($video['description'] ?? 'Video tidak ditemukan.') ?>">
    <title><?= h($video['title'] ?? 'Video tidak ditemukan') ?> - <?= h($name) ?></title>
    <link rel="stylesheet" href="assets/site.css">
</head>
<body>
<header class="site-header"><a class="brand" href="index.php"><?= h($name) ?></a><a class="back-link" href="index.php">← Kembali ke katalog</a></header>
<main class="container watch-container">
    <?php if ($video === null || youtube_embed_url((string) $video['youtube_video_id']) === null): ?>
        <section class="empty-state"><h1>Video tidak ditemukan</h1><p>Video mungkin tidak tersedia atau belum disetujui untuk ditampilkan.</p><a href="index.php">Kembali ke katalog</a></section>
    <?php else: ?>
        <div class="player-frame">
            <iframe
                src="<?= h(youtube_embed_url((string) $video['youtube_video_id'])) ?>"
                title="<?= h($video['title']) ?>"
                loading="lazy"
                referrerpolicy="strict-origin-when-cross-origin"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                allowfullscreen></iframe>
        </div>
        <article class="watch-details">
            <p class="eyebrow">Pemutar resmi YouTube</p>
            <h1><?= h($video['title']) ?></h1>
            <p class="muted"><?= h($video['channel_name'] ?? 'Kanal tidak dicantumkan') ?></p>
            <?php if (!empty($video['description'])): ?><div class="watch-description"><?= nl2br(h($video['description'])) ?></div><?php endif; ?>
            <p class="youtube-link"><a href="https://www.youtube.com/watch?v=<?= rawurlencode($video['youtube_video_id']) ?>" target="_blank" rel="noopener noreferrer">Buka video di YouTube ↗</a></p>
        </article>
    <?php endif; ?>
</main>
<footer class="site-footer"><p><?= h($name) ?> · Pemutaran disediakan oleh YouTube.</p></footer>
</body>
</html>
