<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/audit.php';
$user = require_role(['admin', 'editor']);
if (!$pdo instanceof PDO) {
    http_response_code(503);
    exit('Database belum dikonfigurasi.');
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function youtube_id(string $url): ?string
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    $id = null;

    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $id = trim($path, '/');
    }

    if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        if ($path === '/watch') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $id = $query['v'] ?? null;
        }

        if (preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $match)) {
            $id = $match[1];
        }
    }

    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}

/**
 * Return unique active category IDs, or null if any submitted ID is invalid.
 */
function submitted_category_ids(PDO $pdo, mixed $input): ?array
{
    if (!is_array($input)) {
        return [];
    }

    $ids = [];
    foreach ($input as $value) {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1) {
            return null;
        }
        $ids[] = (int) $value;
    }

    $ids = array_values(array_unique($ids));
    if ($ids === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE is_active = 1 AND id IN ({$placeholders})");
    $stmt->execute($ids);
    $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    return count($valid) === count($ids) ? $ids : null;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Token keamanan tidak valid.');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $url = trim((string) ($_POST['youtube_url'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $channelId = (int) ($_POST['channel_id'] ?? 0);
        $videoId = youtube_id($url);
        $categoryIds = submitted_category_ids($pdo, $_POST['category_ids'] ?? []);

        if ($title === '' || $videoId === null || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $error = 'Judul, URL YouTube yang valid, dan slug diperlukan.';
        } elseif ($categoryIds === null) {
            $error = 'Pilihan kategori tidak valid atau sudah tidak aktif. Muat ulang halaman dan coba lagi.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    "INSERT INTO videos (channel_id, title, slug, youtube_video_id, youtube_url, publication_status, rights_status)
                     VALUES (:channel_id, :title, :slug, :video_id, :url, 'draft', 'unreviewed')"
                );
                $stmt->execute([
                    'channel_id' => $channelId > 0 ? $channelId : null,
                    'title' => $title,
                    'slug' => $slug,
                    'video_id' => $videoId,
                    'url' => $url,
                ]);
                $videoIdInserted = (int) $pdo->lastInsertId();

                if ($categoryIds !== []) {
                    $link = $pdo->prepare('INSERT INTO video_categories (video_id, category_id) VALUES (:video_id, :category_id)');
                    foreach ($categoryIds as $categoryId) {
                        $link->execute(['video_id' => $videoIdInserted, 'category_id' => $categoryId]);
                    }
                }

                write_audit_log($pdo, (int) $user['id'], 'video.created', 'video', $videoIdInserted, [
                    'title' => $title,
                    'youtube_video_id' => $videoId,
                    'category_ids' => $categoryIds,
                ]);
                write_audit_log($pdo, (int) $user['id'], 'video.categories_updated', 'video', $id, [
                    'category_ids' => $categoryIds,
                ]);
                $pdo->commit();
                header('Location: videos.php');
                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Video gagal disimpan. Periksa slug, ID video, kanal, dan kategori.';
            }
        }
    } elseif ($action === 'set_categories') {
        $id = (int) ($_POST['id'] ?? 0);
        $categoryIds = submitted_category_ids($pdo, $_POST['category_ids'] ?? []);

        if ($id < 1 || $categoryIds === null) {
            $error = 'Video atau pilihan kategori tidak valid. Muat ulang halaman dan coba lagi.';
        } else {
            try {
                $pdo->beginTransaction();
                $exists = $pdo->prepare('SELECT id FROM videos WHERE id = :id');
                $exists->execute(['id' => $id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('Video tidak ditemukan.');
                }

                $delete = $pdo->prepare('DELETE FROM video_categories WHERE video_id = :video_id');
                $delete->execute(['video_id' => $id]);

                if ($categoryIds !== []) {
                    $insert = $pdo->prepare('INSERT INTO video_categories (video_id, category_id) VALUES (:video_id, :category_id)');
                    foreach ($categoryIds as $categoryId) {
                        $insert->execute(['video_id' => $id, 'category_id' => $categoryId]);
                    }
                }

                $pdo->commit();
                header('Location: videos.php');
                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Kategori video gagal diperbarui.';
            }
        }
    } elseif ($action === 'review' && ($user['role'] ?? '') === 'admin') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['rights_status'] ?? '');
        $notes = trim((string) ($_POST['rights_notes'] ?? ''));
        $evidence = trim((string) ($_POST['rights_evidence_url'] ?? ''));

        $validEvidence = filter_var($evidence, FILTER_VALIDATE_URL)
            && strtolower((string) parse_url($evidence, PHP_URL_SCHEME)) === 'https';

        if (
            $id > 0
            && in_array($status, ['pending', 'approved', 'rejected'], true)
            && ($status !== 'approved' || ($notes !== '' && $validEvidence))
        ) {
            try {
                $pdo->beginTransaction();
                $exists = $pdo->prepare('SELECT id FROM videos WHERE id = :id FOR UPDATE');
                $exists->execute(['id' => $id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('Video tidak ditemukan.');
                }
                $stmt = $pdo->prepare(
                    'UPDATE videos
                     SET rights_status = :status, rights_notes = :notes, rights_evidence_url = :evidence,
                         reviewed_by = :reviewer, reviewed_at = NOW()
                     WHERE id = :id'
                );
                $stmt->execute([
                    'status' => $status,
                    'notes' => $notes ?: null,
                    'evidence' => $evidence ?: null,
                    'reviewer' => $user['id'],
                    'id' => $id,
                ]);
                write_audit_log($pdo, (int) $user['id'], 'video.rights_reviewed', 'video', $id, [
                    'rights_status' => $status,
                    'evidence_url' => $evidence ?: null,
                ]);
                $pdo->commit();
                header('Location: videos.php');
                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Pemeriksaan hak gagal disimpan.';
            }
        }

        $error = 'Persetujuan hak publikasi membutuhkan catatan dan URL bukti HTTPS yang valid.';
    } elseif ($action === 'publish' && ($user['role'] ?? '') === 'admin') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "UPDATE videos
                 SET publication_status = 'published', published_at = NOW()
                 WHERE id = :id AND rights_status = 'approved'"
            );
            $stmt->execute(['id' => $id]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Video belum disetujui atau tidak ditemukan.');
            }
            write_audit_log($pdo, (int) $user['id'], 'video.published', 'video', $id);
            $pdo->commit();
            header('Location: videos.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Video tidak dapat diterbitkan. Pastikan pemeriksaan hak berstatus disetujui.';
        }
    }
}

$channels = $pdo->query('SELECT id, channel_name FROM channels ORDER BY channel_name')->fetchAll();
$categories = $pdo->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$videos = $pdo->query(
    'SELECT v.id, v.title, v.slug, v.youtube_video_id, v.publication_status, v.rights_status,
            v.rights_notes, v.rights_evidence_url, c.channel_name
     FROM videos v
     LEFT JOIN channels c ON c.id = v.channel_id
     ORDER BY v.id DESC'
)->fetchAll();

$categoryMap = [];
$links = $pdo->query(
    'SELECT vc.video_id, c.id, c.name
     FROM video_categories vc
     INNER JOIN categories c ON c.id = vc.category_id
     ORDER BY c.name'
)->fetchAll();

foreach ($links as $link) {
    $categoryMap[(int) $link['video_id']][] = $link;
}
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Video - ZVL</title>
</head>
<body>
<main>
    <h1>Kelola Video</h1>
    <p><a href="index.php">Dashboard</a> · <a href="categories.php">Kategori</a> · <a href="channels.php">Kanal</a></p>
    <p>Video baru selalu disimpan sebagai draft dan belum dapat dilihat publik.</p>
    <?php if ($error !== ''): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p role="status"><?= esc($success) ?></p><?php endif; ?>

    <h2>Tambah video</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <label>Judul <input name="title" maxlength="255" required></label>
        <label>Slug <input name="slug" maxlength="280" pattern="[a-z0-9]+(-[a-z0-9]+)*" required></label>
        <label>URL YouTube <input type="url" name="youtube_url" maxlength="500" required placeholder="https://www.youtube.com/watch?v=..."></label>
        <label>Kanal
            <select name="channel_id">
                <option value="0">Belum dipilih</option>
                <?php foreach ($channels as $channel): ?>
                    <option value="<?= (int) $channel['id'] ?>"><?= esc($channel['channel_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($categories !== []): ?>
            <fieldset>
                <legend>Kategori (boleh lebih dari satu)</legend>
                <?php foreach ($categories as $category): ?>
                    <label><input type="checkbox" name="category_ids[]" value="<?= (int) $category['id'] ?>"> <?= esc($category['name']) ?></label>
                <?php endforeach; ?>
            </fieldset>
        <?php else: ?>
            <p>Belum ada kategori aktif. Video dapat diberi kategori setelah kategori dibuat dan diaktifkan.</p>
        <?php endif; ?>
        <button type="submit">Simpan sebagai draft</button>
    </form>

    <h2>Daftar video</h2>
    <?php foreach ($videos as $video): ?>
        <?php $videoCategoryIds = array_map(static fn (array $item): int => (int) $item['id'], $categoryMap[(int) $video['id']] ?? []); ?>
        <section>
            <h3><?= esc($video['title']) ?></h3>
            <p><a href="video-edit.php?id=<?= (int) $video['id'] ?>">Edit metadata video</a></p>
            <p>Kanal: <?= esc($video['channel_name'] ?? 'Tidak ditentukan') ?> · Publikasi: <?= esc($video['publication_status']) ?> · Hak: <?= esc($video['rights_status']) ?></p>
            <p><a href="https://www.youtube.com/watch?v=<?= esc($video['youtube_video_id']) ?>" target="_blank" rel="noopener noreferrer">Buka di YouTube</a></p>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
                <input type="hidden" name="action" value="set_categories">
                <input type="hidden" name="id" value="<?= (int) $video['id'] ?>">
                <fieldset>
                    <legend>Atur kategori video</legend>
                    <?php if ($categories === []): ?>
                        <p>Tidak ada kategori aktif.</p>
                    <?php else: ?>
                        <?php foreach ($categories as $category): ?>
                            <label>
                                <input type="checkbox" name="category_ids[]" value="<?= (int) $category['id'] ?>" <?= in_array((int) $category['id'], $videoCategoryIds, true) ? 'checked' : '' ?>>
                                <?= esc($category['name']) ?>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </fieldset>
                <button type="submit">Simpan kategori</button>
            </form>

            <?php if (($user['role'] ?? '') === 'admin'): ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
                    <input type="hidden" name="action" value="review">
                    <input type="hidden" name="id" value="<?= (int) $video['id'] ?>">
                    <label>Status hak
                        <select name="rights_status">
                            <option value="pending">Menunggu</option>
                            <option value="approved">Disetujui</option>
                            <option value="rejected">Ditolak</option>
                        </select>
                    </label>
                    <label>Catatan pemeriksaan <textarea name="rights_notes" required></textarea></label>
                    <label>URL bukti izin/hak (HTTPS) <input type="url" name="rights_evidence_url" required></label>
                    <button type="submit">Simpan pemeriksaan hak</button>
                </form>
                <?php if ($video['rights_status'] === 'approved' && $video['publication_status'] !== 'published'): ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
                        <input type="hidden" name="action" value="publish">
                        <input type="hidden" name="id" value="<?= (int) $video['id'] ?>">
                        <button type="submit">Terbitkan video</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <hr>
    <?php endforeach; ?>
</main>
</body>
</html>
