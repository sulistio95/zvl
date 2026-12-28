<?php
declare(strict_types=1);

/**
 * Record an administrative action. Call inside the same transaction as the
 * data change so a failed audit insert also rolls back the change.
 */
function write_audit_log(
    PDO $pdo,
    int $userId,
    string $action,
    string $entityType,
    int $entityId,
    array $details = []
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
         VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
    );

    $stmt->execute([
        'user_id' => $userId > 0 ? $userId : null,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId > 0 ? $entityId : null,
        'details' => $details !== [] ? json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
        'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
    ]);
}
