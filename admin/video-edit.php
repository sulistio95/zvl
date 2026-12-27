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

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if ($scheme !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    $id = null;

    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $id = trim($path, '/');
    } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        if ($path === '/watch') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $id = $query['v'] ?? null;
        } elseif (preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $match)) {
            $id = $match[1];
        }
    }

    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('ID video tidak valid.');
}

$stmt = $pdo->prepare(
    'SELECT id, channel_id, title, slug, description, youtube_url, youtube_video_id,
            publication_status, rights_status
     FROM videos WHERE id = :id'
);
$stmt->execute(['id' => $id]);
$video = $stmt->fetch();
if (!$video) {
    http_response_code(404);
    exit('Video tidak ditemukan.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Token keamanan tidak valid.');
    }

    $title = trim((string) ($_POST['title'] ?? ''));
    $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
    $description = trim((string) ($_POST['description'] ?? ''));
    $url = trim((string) ($_POST['youtube_url'] ?? ''));
    $channelId = (int) ($_POST['channel_id'] ?? 0);
    $newVideoId = youtube_id($url);

    if (
        $title === ''
        || preg_match('/^.{1,255}$/us', $title) !== 1
        || $slug === ''
        || strlen($slug) > 280
        || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
        || $newVideoId === null
        || strlen($url) > 500
        || strlen($description) > 65535
    ) {
        $error = 'Periksa kembali judul, slug, deskripsi, dan URL YouTube.';
    } else {
        try {
            if ($channelId > 0) {
                $channelCheck = $pdo->prepare('SELECT id FROM channels WHERE id = :id');
                $channelCheck->execute(['id' => $channelId]);
                if (!$channelCheck->fetchColumn()) {
                    throw new InvalidArgumentException('Kanal tidak valid.');
                }
            }

            $sourceChanged = !hash_equals((string) $video['youtube_video_id'], $newVideoId);
            if ($sourceChanged) {
                $update = $pdo->prepare(
                    "UPDATE videos
                     SET channel_id = :channel_id, title = :title, slug = :slug,
                         description = :description, youtube_url = :url, youtube_video_id = :video_id,
                         rights_status = 'unreviewed', rights_notes = NULL, rights_evidence_url = NULL,
                         reviewed_by = NULL, reviewed_at = NULL,
                         publication_status = 'draft', published_at = NULL,
                         embed_available = NULL, embed_checked_at = NULL
                     WHERE id = :id"
                );
            } else {
                $update = $pdo->prepare(
                    'UPDATE videos
                     SET channel_id = :channel_id, title = :title, slug = :slug,
                         description = :description, youtube_url = :url
                     WHERE id = :id'
                );
            }

            $params = [
                'channel_id' => $channelId > 0 ? $channelId : null,
                'title' => $title,
                'slug' => $slug,
                'description' => $description !== '' ? $description : null,
                'url' => $url,
                'id' => $id,
            ];
            if ($sourceChanged) {
                $params['video_id'] = $newVideoId;
            }
            $pdo->beginTransaction();
            $update->execute($params);
            write_audit_log($pdo, (int) $user['id'], 'video.metadata_updated', 'video', $id, [
                'changed_fields' => ['title', 'slug', 'description', 'channel_id', 'youtube_url'],
                'source_changed' => $sourceChanged,
                'previous_youtube_video_id' => $sourceChanged ? (string) $video['youtube_video_id'] : null,
                'youtube_video_id' => $newVideoId,
            ]);
            $pdo->commit();

            header('Location: videos.php');
            exit;
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Video gagal diperbarui. Pastikan slug dan URL video belum digunakan oleh video lain.';
        }
    }

    $video['channel_id'] = $channelId ?: null;
    $video['title'] = $title;
    $video['slug'] = $slug;
    $video['description'] = $description;
    $video['youtube_url'] = $url;
}

$channels = $pdo->query('SELECT id, channel_name FROM channels ORDER BY channel_name')->fetchAll();
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Video - ZVL</title>
</head>
<body>
<main>
    <h1>Edit video</h1>
    <p><a href="videos.php">Kembali ke daftar video</a></p>
    <?php if ($error !== ''): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
    <p>Status saat ini: publikasi <strong><?= esc((string) $video['publication_status']) ?></strong> · hak <strong><?= esc((string) $video['rights_status']) ?></strong></p>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
        <label>Judul
            <input name="title" maxlength="255" required value="<?= esc((string) $video['title']) ?>">
        </label>
        <label>Slug
            <input name="slug" maxlength="280" pattern="[a-z0-9]+(-[a-z0-9]+)*" required value="<?= esc((string) $video['slug']) ?>">
        </label>
        <label>Deskripsi
            <textarea name="description" rows="6" maxlength="65535"><?= esc((string) ($video['description'] ?? '')) ?></textarea>
        </label>
        <label>URL YouTube
            <input type="url" name="youtube_url" maxlength="500" required value="<?= esc((string) $video['youtube_url']) ?>">
        </label>
        <label>Kanal
            <select name="channel_id">
                <option value="0">Belum dipilih</option>
                <?php foreach ($channels as $channel): ?>
                    <option value="<?= (int) $channel['id'] ?>" <?= (int) ($video['channel_id'] ?? 0) === (int) $channel['id'] ? 'selected' : '' ?>>
                        <?= esc($channel['channel_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <p>Perubahan judul, slug, deskripsi, atau kanal tidak mengubah persetujuan hak. Mengganti ID video YouTube akan mengembalikan status hak ke belum diperiksa dan publikasi ke draft.</p>
        <button type="submit">Simpan perubahan</button>
    </form>
</main>
</body>
</html>
