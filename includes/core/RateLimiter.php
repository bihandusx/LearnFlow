<?php
/**
 * Brute-force protection for the login and password-reset forms.
 *
 * Every attempt is stored in login_attempts. Within config('login.decay_minutes'):
 *   - one account (email) is locked after config('login.max_attempts') failures;
 *   - one IP address is locked after config('login.max_ip_attempts') failures
 *     (higher, because a whole computer lab can share one IP).
 *
 * Password-reset requests are stored with a "reset:" prefix so they never
 * count towards the login lockout.
 */
final class RateLimiter
{
    public const RESET_PREFIX = 'reset:';

    public static function tooManyAttempts(mysqli $conn, string $email, string $ip): bool
    {
        [$byEmail, $byIp] = self::counts($conn, $email, $ip);
        return $byEmail >= (int) config('login.max_attempts', 5)
            || $byIp >= (int) config('login.max_ip_attempts', 20);
    }

    public static function failures(mysqli $conn, string $email, string $ip): int
    {
        return self::counts($conn, $email, $ip)[0];
    }

    /** @return array{0:int,1:int} failures for this email, failures from this IP (same scope). */
    private static function counts(mysqli $conn, string $email, string $ip): array
    {
        $minutes = (int) config('login.decay_minutes', 15);
        $isReset = str_starts_with($email, self::RESET_PREFIX) ? 1 : 0;
        $stmt = $conn->prepare(
            "SELECT
                COALESCE(SUM(email = ?), 0),
                COALESCE(SUM(ip_address = ? AND (email LIKE 'reset:%') = ?), 0)
             FROM login_attempts
             WHERE success = 0
               AND attempted_at > (NOW() - INTERVAL ? MINUTE)
               AND (email = ? OR ip_address = ?)"
        );
        $stmt->bind_param('ssiiss', $email, $ip, $isReset, $minutes, $email, $ip);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return [(int) $row[0], (int) $row[1]];
    }

    /** Minutes until the oldest counted failure falls outside the window. */
    public static function minutesUntilUnlock(mysqli $conn, string $email, string $ip): int
    {
        $minutes = (int) config('login.decay_minutes', 15);
        $stmt = $conn->prepare(
            "SELECT TIMESTAMPDIFF(SECOND, NOW(), MIN(attempted_at) + INTERVAL ? MINUTE)
             FROM login_attempts
             WHERE success = 0
               AND attempted_at > (NOW() - INTERVAL ? MINUTE)
               AND (email = ? OR ip_address = ?)"
        );
        $stmt->bind_param('iiss', $minutes, $minutes, $email, $ip);
        $stmt->execute();
        $seconds = (int) $stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return max(1, (int) ceil($seconds / 60));
    }

    public static function hit(mysqli $conn, string $email, string $ip, bool $success): void
    {
        $flag = $success ? 1 : 0;
        $stmt = $conn->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)');
        $stmt->bind_param('ssi', $email, $ip, $flag);
        $stmt->execute();
        $stmt->close();

        if ($success) {
            // A successful login clears earlier failures for that account.
            $stmt = $conn->prepare('DELETE FROM login_attempts WHERE email = ? AND success = 0');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->close();
        }
    }
}
