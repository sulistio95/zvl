<?php
declare(strict_types=1);

if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) !== '/__test/session') {
    return false;
}

require dirname(__DIR__) . '/app/auth.php';

header('Content-Type: application/json; charset=utf-8');
$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
if (!$userId || $userId < 1 || !$pdo instanceof PDO) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid test user']);
    exit;
}

$stmt = $pdo->prepare('SELECT id, name, email, password_hash, role, is_active FROM users WHERE id = :id');
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();
if (!$user || (int) $user['is_active'] !== 1) {
    http_response_code(404);
    echo json_encode(['error' => 'test user unavailable']);
    exit;
}

$_SESSION['user'] = [
    'id' => (int) $user['id'],
    'name' => $user['name'],
    'email' => $user['email'],
    'role' => $user['role'],
];
$_SESSION['auth_password_hash'] = (string) $user['password_hash'];
unset($_SESSION['csrf_token']);
$token = csrf_token();
session_write_close();

echo json_encode(['csrf_token' => $token], JSON_THROW_ON_ERROR);
exit;
