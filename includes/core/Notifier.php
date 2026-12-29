<?php
/**
 * Creates in-app notifications (bell icon in the top bar).
 */
final class Notifier
{
    public static function send(mysqli $conn, int $userId, string $title, string $message, ?string $link = null): void
    {
        try {
            $stmt = $conn->prepare('INSERT INTO notifications (user_id, title, message, link_url) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('isss', $userId, $title, $message, $link);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            app_log('error', 'Notification failed: ' . $e->getMessage());
        }
    }

    /** Notify every active user with the given role (e.g. all Admins). */
    public static function sendToRole(mysqli $conn, string $role, string $title, string $message, ?string $link = null): void
    {
        $stmt = $conn->prepare("SELECT user_id FROM user_accounts WHERE role = ? AND status = 'active'");
        $stmt->bind_param('s', $role);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            self::send($conn, (int) $row['user_id'], $title, $message, $link);
        }
        $stmt->close();
    }
}
