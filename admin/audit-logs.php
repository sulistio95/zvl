<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/auth.php';
$user = require_role(['admin']);
if (!$pdo instanceof PDO) {
    http_response_code(503);
    exit('Database belum dikonfigurasi.');
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = is_int($page) && $page > 0 ? $page : 1;
$perPage = 50;
$total = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
$maxPage = max(1, (int) ceil($total / $perPage));
$page = min($page, $maxPage);
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    'SELECT a.id, a.action, a.entity_type, a.entity_id, a.details, a.ip_address,
            a.created_at, u.name AS user_name, u.email AS user_email
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.id DESC
     LIMIT :limit OFFSET :offset'
);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();
$hasNext = $total > $offset + $perPage;
?><?php $pageTitle = 'Log aktivitas'; $activeMenu = 'logs'; require __DIR__ . '/_header.php'; ?>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log Aktivitas - ZVL</title>
</head>
<body>
<section class="legacy-admin-content">
    <h1>Log Aktivitas Admin</h1>
    <p><a href="index.php">Dashboard</a> · <a href="videos.php">Video</a></p>
    <p>Menampilkan maksimal 50 aktivitas terbaru per halaman. Total catatan: <?= $total ?>.</p>
    <?php if ($rows === []): ?>
        <p>Belum ada aktivitas yang tercatat.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Aksi</th>
                    <th>Objek</th>
                    <th>Detail</th>
                    <th>Alamat IP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= esc((string) $row['created_at']) ?></td>
                        <td><?= esc((string) ($row['user_name'] ?? 'Pengguna dihapus')) ?><?= !empty($row['user_email']) ? ' (' . esc((string) $row['user_email']) . ')' : '' ?></td>
                        <td><?= esc((string) $row['action']) ?></td>
                        <td><?= esc((string) $row['entity_type']) ?> #<?= (int) ($row['entity_id'] ?? 0) ?></td>
                        <td><pre><?= esc((string) ($row['details'] ?? '')) ?></pre></td>
                        <td><?= esc((string) ($row['ip_address'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <nav aria-label="Navigasi halaman">
        <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">Lebih baru</a><?php endif; ?>
        <?php if ($page > 1 && $hasNext): ?> · <?php endif; ?>
        <?php if ($hasNext): ?><a href="?page=<?= $page + 1 ?>">Lebih lama</a><?php endif; ?>
    </nav>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
