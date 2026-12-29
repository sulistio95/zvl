<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/audit.php';
$admin = require_role(['admin']);

if (!$pdo instanceof PDO) {
    http_response_code(503);
    exit('Database belum dikonfigurasi.');
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Token keamanan tidak valid.');
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'create') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');

            if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || strlen($email) > 190 || strlen($password) < 12 || strlen($password) > 4096) {
                throw new InvalidArgumentException('Nama, email, atau kata sandi tidak memenuhi ketentuan. Kata sandi minimal 12 karakter.');
            }

            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, role, is_active)
                 VALUES (:name, :email, :password_hash, 'editor', 1)"
            );
            $insert->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newUserId = (int) $pdo->lastInsertId();
            write_audit_log($pdo, (int) $admin['id'], 'user.editor_created', 'user', $newUserId, [
                'name' => $name,
                'email' => $email,
                'role' => 'editor',
            ]);
            $pdo->commit();
            $success = 'Akun editor berhasil dibuat.';
        } elseif ($action === 'toggle') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            if ($targetId < 1) {
                throw new InvalidArgumentException('Akun tidak valid.');
            }
            if ($targetId === (int) $admin['id']) {
                throw new InvalidArgumentException('Anda tidak dapat menonaktifkan akun sendiri.');
            }

            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id, role, is_active, name, email FROM users WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $targetId]);
            $target = $lock->fetch();
            if (!$target) {
                throw new InvalidArgumentException('Akun tidak ditemukan.');
            }

            $newActive = (int) $target['is_active'] === 1 ? 0 : 1;
            if ($newActive === 0 && $target['role'] === 'admin') {
                $activeAdmins = $pdo->query(
                    "SELECT id FROM users WHERE role = 'admin' AND is_active = 1 FOR UPDATE"
                )->fetchAll();
                if (count($activeAdmins) <= 1) {
                    throw new InvalidArgumentException('Admin aktif terakhir tidak boleh dinonaktifkan.');
                }
            }

            $update = $pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
            $update->execute(['active' => $newActive, 'id' => $targetId]);
            write_audit_log($pdo, (int) $admin['id'], $newActive === 1 ? 'user.activated' : 'user.deactivated', 'user', $targetId, [
                'email' => $target['email'],
                'role' => $target['role'],
            ]);
            $pdo->commit();
            $success = $newActive === 1 ? 'Akun berhasil diaktifkan.' : 'Akun berhasil dinonaktifkan.';
        } elseif ($action === 'reset_password') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $password = (string) ($_POST['password'] ?? '');
            if ($targetId < 1 || strlen($password) < 12 || strlen($password) > 4096) {
                throw new InvalidArgumentException('Kata sandi baru minimal 12 karakter.');
            }

            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id, email, role FROM users WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $targetId]);
            $target = $lock->fetch();
            if (!$target) {
                throw new InvalidArgumentException('Akun tidak ditemukan.');
            }

            $update = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $update->execute([
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $targetId,
            ]);
            write_audit_log($pdo, (int) $admin['id'], 'user.password_reset', 'user', $targetId, [
                'email' => $target['email'],
                'role' => $target['role'],
            ]);
            $pdo->commit();
            $success = 'Kata sandi berhasil diatur ulang. Sampaikan kata sandi baru melalui saluran pribadi yang aman.';
        } else {
            throw new InvalidArgumentException('Tindakan tidak dikenal.');
        }
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Perubahan akun gagal. Periksa kemungkinan email sudah digunakan atau database bermasalah.';
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Perubahan akun gagal disimpan.';
    }
}

$users = $pdo->query(
    'SELECT id, name, email, role, is_active, created_at FROM users ORDER BY role, name'
)->fetchAll();
?><?php $user = $admin; $pageTitle = 'Kelola akun'; $activeMenu = 'users'; require __DIR__ . '/_header.php'; ?>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kelola Akun - ZVL</title>
</head>
<body>
<section class="legacy-admin-content">
    <h1>Kelola akun</h1>
    <p><a href="index.php">Dashboard</a> · <a href="audit-logs.php">Log aktivitas</a></p>
    <?php if ($error !== ''): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p role="status"><?= esc($success) ?></p><?php endif; ?>

    <section>
        <h2>Buat akun editor</h2>
        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
            <input type="hidden" name="action" value="create">
            <label>Nama <input name="name" maxlength="120" required></label>
            <label>Email <input type="email" name="email" maxlength="190" autocomplete="off" required></label>
            <label>Kata sandi sementara <input type="password" name="password" minlength="12" maxlength="4096" autocomplete="new-password" required></label>
            <p>Kata sandi minimal 12 karakter. Akun baru memiliki peran editor.</p>
            <button type="submit">Buat akun editor</button>
        </form>
    </section>

    <section>
        <h2>Daftar akun</h2>
        <table>
            <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($users as $account): ?>
                <tr>
                    <td><?= esc((string) $account['name']) ?></td>
                    <td><?= esc((string) $account['email']) ?></td>
                    <td><?= esc((string) $account['role']) ?></td>
                    <td><?= (int) $account['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
                    <td><?= esc((string) $account['created_at']) ?></td>
                    <td>
                        <?php if ((int) $account['id'] !== (int) $admin['id']): ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
                                <button type="submit"><?= (int) $account['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                            </form>
                        <?php else: ?>
                            <span>Akun saat ini</span>
                        <?php endif; ?>
                        <details>
                            <summary>Atur ulang kata sandi</summary>
                            <form method="post" autocomplete="off">
                                <input type="hidden" name="csrf_token" value="<?= esc(csrf_token()) ?>">
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
                                <label>Kata sandi baru
                                    <input type="password" name="password" minlength="12" maxlength="4096" autocomplete="new-password" required>
                                </label>
                                <button type="submit">Simpan kata sandi baru</button>
                            </form>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
