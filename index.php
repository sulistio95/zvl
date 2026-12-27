<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/helpers.php';

$name = app_name($appConfig);
$videos = [];
$categories = [];
$error = null;
$query = trim((string) ($_GET['q'] ?? ''));
$categorySlug = trim((string) ($_GET['category'] ?? ''));
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page !== false && $page > 0 ? min($page, 100000) : 1;
$perPage = 12;

if ($pdo instanceof PDO) {
    $categories = $pdo->query('SELECT name, slug FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();

    $where = ["v.publication_status = 'published'", "v.rights_status = 'approved'"];
    $params = [];
    if ($query !== '') {
        $where[] = '(v.title LIKE :search_title OR v.description LIKE :search_description)';
        $params['search_title'] = '%' . $query . '%';
        $params['search_description'] = '%' . $query . '%';
    }
    if ($categorySlug !== '') {
        $where[] = 'EXISTS (
            SELECT 1 FROM video_categories vc
            INNER JOIN categories c ON c.id = vc.category_id
            WHERE vc.video_id = v.id AND c.slug = :category_slug AND c.is_active = 1
        )';
        $params['category_slug'] = $categorySlug;
    }

    $whereSql = implode(' AND ', $where);
    $count = $pdo->prepare("SELECT COUNT(*) FROM videos v WHERE {$whereSql}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT v.title, v.slug, v.description, v.youtube_video_id, v.published_at,
                c.channel_name
         FROM videos v
         LEFT JOIN channels c ON c.id = v.channel_id
         WHERE {$whereSql}
         ORDER BY v.published_at DESC, v.id DESC
         LIMIT {$perPage} OFFSET {$offset}"
    );
    $stmt->execute($params);
    $videos = $stmt->fetchAll();
} else {
    $total = 0;
    $pages = 1;
    $error = 'Katalog belum tersedia karena basis data belum dikonfigurasi.';
}

$selectedCategory = null;
foreach ($categories as $category) {
    if ($category['slug'] === $categorySlug) {
        $selectedCategory = $category;
        break;
    }
}
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Temukan video pilihan yang telah melalui pemeriksaan hak publikasi dan ditayangkan melalui embed resmi YouTube.">
    <title><?= h($selectedCategory['name'] ?? ($query !== '' ? 'Hasil pencarian' : 'Beranda')) ?> - <?= h($name) ?></title>
    <link rel="stylesheet" href="assets/site.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= h($name) ?></a>
    <form class="search-form" method="get" action="index.php">
        <?php if ($categorySlug !== ''): ?><input type="hidden" name="category" value="<?= h($categorySlug) ?>"><?php endif; ?>
        <label class="sr-only" for="search">Cari video</label>
        <input id="search" type="search" name="q" value="<?= h($query) ?>" placeholder="Cari video...">
        <button type="submit">Cari</button>
    </form>
</header>
<main class="container">
    <section class="intro">
        <p class="eyebrow">Katalog video</p>
        <h1><?= h($selectedCategory['name'] ?? ($query !== '' ? 'Hasil pencarian' : 'Jelajahi video')) ?></h1>
        <p>Video yang tampil di katalog ini telah melewati pemeriksaan internal hak publikasi. Pemutaran menggunakan pemutar embed resmi YouTube.</p>
    </section>

    <nav class="category-nav" aria-label="Kategori">
        <a class="<?= $categorySlug === '' ? 'active' : '' ?>" href="index.php">Semua</a>
        <?php foreach ($categories as $category): ?>
            <a class="<?= $categorySlug === $category['slug'] ? 'active' : '' ?>" href="category.php?slug=<?= rawurlencode($category['slug']) ?>"><?= h($category['name']) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($error !== null): ?>
        <p class="notice" role="status"><?= h($error) ?></p>
    <?php elseif ($videos === []): ?>
        <p class="empty-state">Belum ada video yang cocok dengan pencarian ini.</p>
    <?php else: ?>
        <p class="result-count"><?= number_format($total, 0, ',', '.') ?> video</p>
        <section class="video-grid" aria-label="Daftar video">
            <?php foreach ($videos as $video): ?>
                <article class="video-card">
                    <a class="video-thumb" href="watch.php?slug=<?= rawurlencode($video['slug']) ?>" aria-label="Tonton <?= h($video['title']) ?>">
                        <img src="https://i.ytimg.com/vi/<?= rawurlencode($video['youtube_video_id']) ?>/hqdefault.jpg" alt="" loading="lazy">
                        <span class="play-mark" aria-hidden="true">▶</span>
                    </a>
                    <div class="video-card-body">
                        <h2><a href="watch.php?slug=<?= rawurlencode($video['slug']) ?>"><?= h($video['title']) ?></a></h2>
                        <p class="muted"><?= h($video['channel_name'] ?? 'Kanal tidak dicantumkan') ?></p>
                        <?php if (!empty($video['description'])): ?><p class="description"><?= h(mb_strimwidth((string) $video['description'], 0, 150, '…', 'UTF-8')) ?></p><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="Halaman katalog">
                <?php if ($page > 1): ?><a href="?<?= http_build_query(['q' => $query, 'category' => $categorySlug, 'page' => $page - 1]) ?>">← Sebelumnya</a><?php endif; ?>
                <span>Halaman <?= $page ?> dari <?= $pages ?></span>
                <?php if ($page < $pages): ?><a href="?<?= http_build_query(['q' => $query, 'category' => $categorySlug, 'page' => $page + 1]) ?>">Berikutnya →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
<footer class="site-footer"><p><?= h($name) ?> · Video diputar melalui YouTube.</p></footer>
</body>
</html>
