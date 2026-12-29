<?php
/**
 * Writes security- and business-relevant events to the audit_logs table:
 * logins, approvals, payments, deletions, emergency-contact changes...
 * Admins review them on admin/audit_log.php.
 *
 * Logging must never break the user's action, so failures are only written
 * to storage/logs/app.log.
 */
final class AuditLog
{
    public static function record(
        mysqli $conn,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $description = null,
        ?int $userId = null
    ): void {
        $userId = $userId ?? (isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
        $description = $description !== null ? mb_substr($description, 0, 2000) : null;
        $description = trim(($description ?? '') . ' [ip ' . client_ip() . ']');

        try {
            $stmt = $conn->prepare(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, description) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('issis', $userId, $action, $entityType, $entityId, $description);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            app_log('error', 'Audit log write failed: ' . $e->getMessage());
        }
    }
}
