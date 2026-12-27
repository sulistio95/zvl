<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
$user = require_role(['admin', 'editor']);
if (!$pdo instanceof PDO) { http_response_code(503); exit('Database belum dikonfigurasi.'); }
function esc(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function youtube_id(string $url): ?string {
    $parts = parse_url($url);
    if (!is_array($parts)) return null;
    $host = strtolower((string)($parts['host'] ?? ''));
    $path = (string)($parts['path'] ?? '');
    $id = null;
    if ($host === 'youtu.be' || $host === 'www.youtu.be') $id = trim($path, '/');
    if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        if ($path === '/watch') parse_str((string)($parts['query'] ?? ''), $query); 
        if ($path === '/watch') $id = $query['v'] ?? null;
        if (preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $m)) $id = $m[1];
    }
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) { http_response_code(400); exit('Token keamanan tidak valid.'); }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $title = trim((string)($_POST['title'] ?? ''));
        $url = trim((string)($_POST['youtube_url'] ?? ''));
        $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
        $channelId = (int)($_POST['channel_id'] ?? 0);
        $videoId = youtube_id($url);
        if ($title === '' || $videoId === null || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $error = 'Judul, URL YouTube yang valid, dan slug diperlukan.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO videos (channel_id, title, slug, youtube_video_id, youtube_url, publication_status, rights_status) VALUES (:channel_id, :title, :slug, :video_id, :url, 'draft', 'unreviewed')");
            try {
                $stmt->execute(['channel_id' => $channelId > 0 ? $channelId : null, 'title' => $title, 'slug' => $slug, 'video_id' => $videoId, 'url' => $url]);
                header('Location: videos.php'); exit;
            } catch (PDOException $e) { $error = 'Video gagal disimpan. Periksa slug, ID video, dan kanal.'; }
        }
    } elseif ($action === 'review' && ($user['role'] ?? '') === 'admin') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['rights_status'] ?? '');
        $notes = trim((string)($_POST['rights_notes'] ?? ''));
        $evidence = trim((string)($_POST['rights_evidence_url'] ?? ''));
        if ($id > 0 && in_array($status, ['pending', 'approved', 'rejected'], true) && ($status !== 'approved' || ($notes !== '' && filter_var($evidence, FILTER_VALIDATE_URL))) ) {
            $stmt = $pdo->prepare('UPDATE videos SET rights_status = :status, rights_notes = :notes, rights_evidence_url = :evidence, reviewed_by = :reviewer, reviewed_at = NOW() WHERE id = :id');
            $stmt->execute(['status' => $status, 'notes' => $notes ?: null, 'evidence' => $evidence ?: null, 'reviewer' => $user['id'], 'id' => $id]);
            header('Location: videos.php'); exit;
        }
        $error = 'Persetujuan hak publikasi membutuhkan catatan dan URL bukti yang valid.';
    } elseif ($action === 'publish' && ($user['role'] ?? '') === 'admin') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE videos SET publication_status = 'published', published_at = NOW() WHERE id = :id AND rights_status = 'approved'");
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) $error = 'Video tidak dapat diterbitkan. Pastikan pemeriksaan hak berstatus disetujui.';
        else { header('Location: videos.php'); exit; }
    }
}
$channels = $pdo->query('SELECT id, channel_name FROM channels ORDER BY channel_name')->fetchAll();
$videos = $pdo->query('SELECT v.id, v.title, v.slug, v.youtube_video_id, v.publication_status, v.rights_status, v.rights_notes, v.rights_evidence_url, c.channel_name FROM videos v LEFT JOIN channels c ON c.id = v.channel_id ORDER BY v.id DESC')->fetchAll();
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Video - ZVL</title></head><body><main>
<h1>Kelola Video</h1><p><a href="index.php">Dashboard</a> · <a href="categories.php">Kategori</a> · <a href="channels.php">Kanal</a></p>
<p>Video baru selalu disimpan sebagai draft dan belum dapat dilihat publik.</p><?php if ($error): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
<h2>Tambah video</h2><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="create">
<label>Judul <input name="title" maxlength="255" required></label><label>Slug <input name="slug" maxlength="280" pattern="[a-z0-9]+(-[a-z0-9]+)*" required></label><label>URL YouTube <input type="url" name="youtube_url" maxlength="500" required placeholder="https://www.youtube.com/watch?v=..."></label><label>Kanal <select name="channel_id"><option value="0">Belum dipilih</option><?php foreach ($channels as $channel): ?><option value="<?= (int)$channel['id'] ?>"><?= esc($channel['channel_name']) ?></option><?php endforeach; ?></select></label><button type="submit">Simpan sebagai draft</button></form>
<h2>Daftar video</h2><?php foreach ($videos as $video): ?><section><h3><?= esc($video['title']) ?></h3><p>Kanal: <?= esc($video['channel_name'] ?? 'Tidak ditentukan') ?> · Publikasi: <?= esc($video['publication_status']) ?> · Hak: <?= esc($video['rights_status']) ?></p><p><a href="https://www.youtube.com/watch?v=<?= esc($video['youtube_video_id']) ?>" target="_blank" rel="noopener noreferrer">Buka di YouTube</a></p>
<?php if (($user['role'] ?? '') === 'admin'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="id" value="<?= (int)$video['id'] ?>"><label>Status hak <select name="rights_status"><option value="pending">Menunggu</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option></select></label><label>Catatan pemeriksaan <textarea name="rights_notes" required></textarea></label><label>URL bukti izin/hak <input type="url" name="rights_evidence_url" required></label><button type="submit">Simpan pemeriksaan hak</button></form>
<?php if ($video['rights_status'] === 'approved' && $video['publication_status'] !== 'published'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?= (int)$video['id'] ?>"><button type="submit">Terbitkan video</button></form><?php endif; ?><?php endif; ?></section><hr><?php endforeach; ?>
</main></body></html>
