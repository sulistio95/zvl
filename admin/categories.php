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
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $description = trim((string) ($_POST['description'] ?? ''));
        if ($name === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $error = 'Nama wajib diisi dan slug hanya boleh berisi huruf kecil, angka, dan tanda hubung.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (:name, :slug, :description)');
                $stmt->execute(['name' => $name, 'slug' => $slug, 'description' => $description ?: null]);
                $categoryId = (int) $pdo->lastInsertId();
                write_audit_log($pdo, (int) $user['id'], 'category.created', 'category', $categoryId, [
                    'name' => $name,
                    'slug' => $slug,
                ]);
                $pdo->commit();
                header('Location: categories.php'); exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $error = 'Kategori gagal disimpan. Pastikan slug belum digunakan.';
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT is_active FROM categories WHERE id = :id FOR UPDATE');
                $stmt->execute(['id' => $id]);
                $current = $stmt->fetchColumn();
                if ($current !== false) {
                    $newStatus = (int) $current === 1 ? 0 : 1;
                    $update = $pdo->prepare('UPDATE categories SET is_active = :active WHERE id = :id');
                    $update->execute(['active' => $newStatus, 'id' => $id]);
                    write_audit_log($pdo, (int) $user['id'], 'category.status_changed', 'category', $id, [
                        'is_active' => $newStatus,
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $error = 'Status kategori gagal diperbarui.';
            }
        }
        if ($error === '') { header('Location: categories.php'); exit; }
    }
}
$rows = $pdo->query('SELECT id, name, slug, description, is_active FROM categories ORDER BY name')->fetchAll();
?><?php $pageTitle = 'Kategori'; $activeMenu = 'categories'; require __DIR__ . '/_header.php'; ?><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Kategori - ZVL</title></head><body><section class="legacy-admin-content">
<h1>Kelola Kategori</h1><p><a href="index.php">Dashboard</a> · <a href="channels.php">Kanal</a> · <a href="videos.php">Video</a></p>
<?php if ($error): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
<h2>Tambah kategori</h2><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="create">
<label>Nama <input name="name" maxlength="120" required></label><label>Slug <input name="slug" maxlength="140" pattern="[a-z0-9]+(-[a-z0-9]+)*" required></label><label>Deskripsi <textarea name="description"></textarea></label><button type="submit">Simpan</button></form>
<h2>Daftar kategori</h2><table><thead><tr><th>Nama</th><th>Slug</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= esc($row['name']) ?></td><td><?= esc($row['slug']) ?></td><td><?= (int)$row['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button type="submit"><?= (int)$row['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></section><?php require __DIR__ . '/_footer.php'; ?>
