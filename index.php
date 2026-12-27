<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

$appName = htmlspecialchars((string) ($appConfig['name'] ?? 'ZVL'), ENT_QUOTES, 'UTF-8');
$databaseReady = $pdo instanceof PDO;
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $appName ?></title>
</head>
<body>
    <main>
        <h1><?= $appName ?></h1>
        <p>Direktori untuk menemukan konten video yang dapat dipublikasikan secara legal melalui pemutar embed resmi YouTube.</p>
        <p>Status fondasi: aplikasi awal tersedia; modul katalog dan administrasi belum dibuat.</p>
        <p>Status konfigurasi basis data: <?= $databaseReady ? 'terhubung' : 'belum dikonfigurasi' ?>.</p>
    </main>
</body>
</html>
