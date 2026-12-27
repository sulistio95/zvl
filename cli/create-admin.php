<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Akses hanya melalui CLI.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

if (!$pdo instanceof PDO) {
    fwrite(STDERR, "Database belum dikonfigurasi.\n");
    exit(1);
}

$email = strtolower(trim((string) ($argv[1] ?? '')));
$name = trim((string) ($argv[2] ?? ''));
$password = (string) ($argv[3] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($password) < 12) {
    fwrite(STDERR, "Penggunaan: php cli/create-admin.php email nama kata_sandi_minimal_12_karakter\n");
    exit(1);
}

$stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$stmt->execute(['email' => $email]);
if ($stmt->fetch()) {
    fwrite(STDERR, "Email sudah terdaftar.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$insert = $pdo->prepare(
    "INSERT INTO users (name, email, password_hash, role, is_active) VALUES (:name, :email, :hash, 'admin', 1)"
);
$insert->execute(['name' => $name, 'email' => $email, 'hash' => $hash]);

fwrite(STDOUT, "Administrator berhasil dibuat. Hapus riwayat shell yang mungkin menyimpan kata sandi.\n");
