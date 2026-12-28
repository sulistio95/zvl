<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/helpers.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$category = null;
if ($pdo instanceof PDO && $slug !== '') {
    $stmt = $pdo->prepare('SELECT name, slug FROM categories WHERE slug = :slug AND is_active = 1 LIMIT 1');
    $stmt->execute(['slug' => $slug]);
    $category = $stmt->fetch() ?: null;
}

if ($category === null) {
    http_response_code(404);
    require __DIR__ . '/index.php';
    exit;
}

$_GET['category'] = $category['slug'];
require __DIR__ . '/index.php';
