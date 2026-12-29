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
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Boogaloo&display=swap" rel="stylesheet">
<style>
:root {
    color-scheme: light;
    font-family: 'Boogaloo', cursive;
    background: #f1f4f8;
    color: #182235;
}
* { box-sizing: border-box; }
body {
    min-height: 100vh;
    margin: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    font-family: 'Boogaloo', cursive;
    font-size: 20px;
    background: linear-gradient(135deg, #eef3fb 0%, #dce7f5 100%);
}
.login-card {
    width: 100%;
    max-width: 390px;
    padding: 34px 30px 30px;
    background: #fff;
    border: 1px solid #e1e8f0;
    border-radius: 18px;
    box-shadow: 0 18px 50px rgba(29, 48, 76, .12);
}
h1 {
    margin: 0 0 26px;
    text-align: center;
    font-size: 36px;
    font-weight: 400;
    letter-spacing: .4px;
}
form { display: flex; flex-direction: column; gap: 17px; }
.field { display: flex; flex-direction: column; gap: 7px; }
label { font-size: 23px; }
input {
    width: 100%;
    min-width: 0;
    height: 47px;
    padding: 9px 13px;
    border: 1px solid #cbd5e1;
    border-radius: 9px;
    background: #fff;
    color: #182235;
    font: 18px Arial, sans-serif;
    outline: none;
}
input:focus {
    border-color: #3568a8;
    box-shadow: 0 0 0 3px rgba(53, 104, 168, .14);
}
.password-wrap { display: flex; gap: 8px; }
.password-wrap input { flex: 1; }
.password-toggle {
    min-width: 91px;
    padding: 0 12px;
    border: 1px solid #cbd5e1;
    border-radius: 9px;
    background: #f5f7fa;
    color: #26364b;
    font: 19px 'Boogaloo', cursive;
    cursor: pointer;
}
.password-toggle:hover { background: #e9eef5; }
.submit-button {
    width: 100%;
    min-height: 48px;
    margin-top: 5px;
    border: 0;
    border-radius: 9px;
    background: #245b9b;
    color: #fff;
    font: 24px 'Boogaloo', cursive;
    cursor: pointer;
}
.submit-button:hover { background: #194879; }
.error-message {
    margin: 0 0 18px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #fff0f0;
    color: #a32626;
    text-align: center;
    font-size: 19px;
}
@media (max-width: 420px) {
    .login-card { padding: 28px 21px 24px; }
}
</style>
</head>
<body>
<main class="login-card">
<h1>Masuk Admin ZVL</h1>
<?php if ($error !== ''): ?><p class="error-message" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<form method="post" action="login.php">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
<div class="field">
<label for="admin-email">Email</label>
<input id="admin-email" type="email" name="email" autocomplete="username" required maxlength="190">
</div>
<div class="field">
<label for="admin-password">Sandi</label>
<div class="password-wrap">
<input id="admin-password" type="password" name="password" autocomplete="current-password" required>
<button class="password-toggle" id="toggle-password" type="button" aria-controls="admin-password" aria-pressed="false" aria-label="Lihat sandi">Lihat sandi</button>
</div>
</div>
<button class="submit-button" type="submit">Masuk</button>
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
        toggleButton.textContent = showPassword ? 'Sembunyikan' : 'Lihat sandi';
        toggleButton.setAttribute('aria-pressed', String(showPassword));
        toggleButton.setAttribute(
            'aria-label',
            showPassword ? 'Sembunyikan sandi' : 'Lihat sandi'
        );
    });
})();
</script>
</body>
</html>
