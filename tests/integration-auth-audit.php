<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/audit.php';

if (!$pdo instanceof PDO) {
    throw new RuntimeException('Test database is not configured.');
}

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
    echo "PASS: {$message}\n";
}

$email = 'ci-' . bin2hex(random_bytes(6)) . '@example.test';
$password = 'Initial-Password-123!';
$hash = password_hash($password, PASSWORD_DEFAULT);

$insert = $pdo->prepare(
    "INSERT INTO users (name, email, password_hash, role, is_active)
     VALUES ('CI Test', :email, :hash, 'admin', 1)"
);
$insert->execute(['email' => $email, 'hash' => $hash]);
$userId = (int) $pdo->lastInsertId();

try {
    $_SESSION = [
        'user' => ['id' => $userId, 'name' => 'CI Test', 'email' => $email, 'role' => 'admin'],
        'auth_password_hash' => $hash,
    ];
    check(current_user() !== null, 'active user session is accepted');

    $pdo->prepare("UPDATE users SET role = 'editor' WHERE id = :id")->execute(['id' => $userId]);
    check((current_user()['role'] ?? null) === 'editor', 'role changes are refreshed from the database');

    $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute(['id' => $userId]);
    check(current_user() === null, 'deactivated account session is rejected');
    check(!isset($_SESSION['user'], $_SESSION['auth_password_hash']), 'deactivation clears authentication session');

    $newHash = password_hash('Replacement-Password-456!', PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE users SET is_active = 1, password_hash = :hash WHERE id = :id')
        ->execute(['hash' => $newHash, 'id' => $userId]);
    $_SESSION = [
        'user' => ['id' => $userId, 'name' => 'CI Test', 'email' => $email, 'role' => 'editor'],
        'auth_password_hash' => $hash,
    ];
    check(current_user() === null, 'password reset invalidates sessions with the old password hash');

    $_SESSION = [];
    $token = csrf_token();
    check(verify_csrf($token), 'generated CSRF token validates');
    check(!verify_csrf('invalid-token'), 'invalid CSRF token is rejected');

    $before = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    $pdo->beginTransaction();
    write_audit_log($pdo, $userId, 'ci.rollback_probe', 'user', $userId, ['probe' => true]);
    $pdo->rollBack();
    $after = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    check($before === $after, 'audit entries participate in caller transactions');

    $pdo->beginTransaction();
    write_audit_log($pdo, $userId, 'ci.committed_probe', 'user', $userId, ['probe' => true]);
    $pdo->commit();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE user_id = :id AND action = 'ci.committed_probe'");
    $stmt->execute(['id' => $userId]);
    check((int) $stmt->fetchColumn() === 1, 'audit entry persists when transaction commits');

    echo "Completed {$checks} integration checks.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->prepare('DELETE FROM audit_logs WHERE user_id = :id')->execute(['id' => $userId]);
    $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
    $_SESSION = [];
}
