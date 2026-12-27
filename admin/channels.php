<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/audit.php';
$user = require_role(['admin', 'editor']);
if (!$pdo instanceof PDO) { http_response_code(503); exit('Database belum dikonfigurasi.'); }
function esc(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) { http_response_code(400); exit('Token keamanan tidak valid.'); }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create') {
        $name = trim((string) ($_POST['channel_name'] ?? ''));
        $url = trim((string) ($_POST['channel_url'] ?? ''));
        $channelId = trim((string) ($_POST['youtube_channel_id'] ?? ''));
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($name === '' || $scheme !== 'https' || !in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true) || !str_starts_with((string)($parts['path'] ?? ''), '/')) {
            $error = 'Masukkan nama dan URL kanal YouTube yang valid.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO channels (channel_name, channel_url, youtube_channel_id) VALUES (:name, :url, :channel_id)');
                $stmt->execute(['name' => $name, 'url' => $url, 'channel_id' => $channelId ?: null]);
                $newId = (int) $pdo->lastInsertId();
                write_audit_log($pdo, (int) $user['id'], 'channel.created', 'channel', $newId, [
                    'channel_name' => $name,
                    'channel_url' => $url,
                ]);
                $pdo->commit();
                header('Location: channels.php'); exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $error = 'Kanal gagal disimpan.';
            }
        }
    } elseif ($action === 'review' && ($user['role'] ?? '') === 'admin') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['rights_status'] ?? '');
        $notes = trim((string) ($_POST['rights_notes'] ?? ''));
        $evidence = trim((string) ($_POST['rights_evidence_url'] ?? ''));
        $validEvidence = filter_var($evidence, FILTER_VALIDATE_URL)
            && strtolower((string) parse_url($evidence, PHP_URL_SCHEME)) === 'https';
        if ($id > 0 && in_array($status, ['pending', 'approved', 'rejected'], true) && ($status !== 'approved' || ($notes !== '' && $validEvidence))) {
            try {
                $pdo->beginTransaction();
                $exists = $pdo->prepare('SELECT id FROM channels WHERE id = :id FOR UPDATE');
                $exists->execute(['id' => $id]);
                if (!$exists->fetchColumn()) { throw new RuntimeException('Kanal tidak ditemukan.'); }
                $stmt = $pdo->prepare('UPDATE channels SET rights_status = :status, rights_notes = :notes, rights_evidence_url = :evidence, reviewed_by = :reviewer, reviewed_at = NOW() WHERE id = :id');
                $stmt->execute(['status' => $status, 'notes' => $notes ?: null, 'evidence' => $evidence ?: null, 'reviewer' => $user['id'], 'id' => $id]);
                write_audit_log($pdo, (int) $user['id'], 'channel.rights_reviewed', 'channel', $id, [
                    'rights_status' => $status,
                    'evidence_url' => $evidence ?: null,
                ]);
                $pdo->commit();
                header('Location: channels.php'); exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $error = 'Pemeriksaan hak kanal gagal disimpan.';
            }
        }
        $error = 'Persetujuan memerlukan catatan pemeriksaan dan URL bukti HTTPS yang valid.';
    }
}
$rows = $pdo->query('SELECT id, channel_name, channel_url, rights_status, rights_notes, rights_evidence_url FROM channels ORDER BY id DESC')->fetchAll();
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Kanal - ZVL</title></head><body><main>
<h1>Kelola Kanal YouTube</h1><p><a href="index.php">Dashboard</a> · <a href="categories.php">Kategori</a> · <a href="videos.php">Video</a></p>
<?php if ($error): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
<h2>Tambah kanal</h2><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="create">
<label>Nama kanal <input name="channel_name" maxlength="190" required></label><label>URL kanal <input type="url" name="channel_url" maxlength="500" required placeholder="https://www.youtube.com/@channel"></label><label>YouTube Channel ID (opsional) <input name="youtube_channel_id" maxlength="80"></label><button type="submit">Simpan kanal</button></form>
<h2>Daftar kanal</h2>
<?php foreach ($rows as $row): ?><section><h3><?= esc($row['channel_name']) ?></h3><p><a href="<?= esc($row['channel_url']) ?>" rel="noopener noreferrer" target="_blank"><?= esc($row['channel_url']) ?></a></p><p>Status hak: <?= esc($row['rights_status']) ?></p>
<?php if (($user['role'] ?? '') === 'admin'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><label>Status <select name="rights_status"><option value="pending">Menunggu</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option></select></label><label>Catatan pemeriksaan <textarea name="rights_notes" required></textarea></label><label>URL bukti izin/hak <input type="url" name="rights_evidence_url" required></label><button type="submit">Simpan pemeriksaan</button></form><?php endif; ?></section><hr><?php endforeach; ?>
</main></body></html>
