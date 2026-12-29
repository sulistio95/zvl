<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/auth.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

if (!$pdo instanceof PDO) {
    http_response_code(503);
    exit('Database belum dikonfigurasi. Salin file konfigurasi contoh dan isi kredensial database.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Permintaan tidak valid. Muat ulang halaman.');
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    $limit = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND attempted_at > (NOW() - INTERVAL 15 MINUTE)'
    );
    $limit->execute(['ip' => $ip]);
    $blocked = (int) $limit->fetchColumn() >= 10;

    $user = null;
    if (!$blocked && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role, is_active FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
    }

    if ($user && (int) $user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
        $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = :ip')->execute(['ip' => $ip]);
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
        $_SESSION['auth_password_hash'] = (string) $user['password_hash'];
        unset($_SESSION['csrf_token']);
        header('Location: index.php');
        exit;
    }

    $record = $pdo->prepare('INSERT INTO login_attempts (ip_address) VALUES (:ip)');
    $record->execute(['ip' => $ip]);
    $error = $blocked ? 'Terlalu banyak percobaan. Coba lagi setelah 15 menit.' : 'Email atau kata sandi tidak benar.';
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk Admin - ZVL</title>
<style>
.password-field { display: grid; gap: 6px; }
.password-input-wrap { display: flex; align-items: center; gap: 8px; }
.password-input-wrap input { flex: 1; min-width: 0; }
.password-toggle { cursor: pointer; }
</style>
</head>
<body>
<main>
<h1>Masuk Administrator ZVL</h1>
<?php if ($error !== ''): ?><p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<form method="post" action="login.php">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
<label>Email <input type="email" name="email" autocomplete="username" required maxlength="190"></label>
<div class="password-field">
<label for="admin-password">Kata sandi</label>
<div class="password-input-wrap">
<input id="admin-password" type="password" name="password" autocomplete="current-password" required>
<button class="password-toggle" id="toggle-password" type="button" aria-controls="admin-password" aria-pressed="false" aria-label="Lihat kata sandi">Lihat</button>
</div>
</div>
<button type="submit">Masuk</button>
</form>
</main>
<script>
(() => {
    const passwordInput = document.getElementById('admin-password');
    const toggleButton = document.getElementById('toggle-password');

    if (!passwordInput || !toggleButton) {
        return;
    }

    toggleButton.addEventListener('click', () => {
        const showPassword = passwordInput.type === 'password';
        passwordInput.type = showPassword ? 'text' : 'password';
        toggleButton.textContent = showPassword ? 'Sembunyikan' : 'Lihat';
        toggleButton.setAttribute('aria-pressed', String(showPassword));
        toggleButton.setAttribute(
            'aria-label',
            showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'
        );
    });
})();
</script>
</body>
</html>
