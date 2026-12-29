<?php
/**
 * Secure session management.
 *
 * - Cookie is HttpOnly (no JavaScript access), SameSite=Lax (blocks most
 *   cross-site requests) and Secure when served over HTTPS.
 * - Strict mode rejects session IDs the server did not create (prevents
 *   session fixation), and the ID is regenerated on login and periodically.
 * - Idle timeout (no activity) and absolute timeout (max login length) are
 *   enforced on every request; see config/app.php "session".
 */
final class Session
{
    /** Set when the previous session ended because of a timeout. */
    private static ?string $expiredReason = null;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) config('session.absolute_timeout', 28800));

        session_name(config('session.name', 'LEARNFLOW_SESSID'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => base_url() !== '' ? base_url() . '/' : '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
        self::enforceTimeouts();
    }

    private static function enforceTimeouts(): void
    {
        $now = time();

        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = $now;
            $_SESSION['_last_activity'] = $now;
            $_SESSION['_regenerated'] = $now;
            return;
        }

        if (isset($_SESSION['user_id'])) {
            $idle = $now - (int) ($_SESSION['_last_activity'] ?? $now);
            $age  = $now - (int) ($_SESSION['_login_at'] ?? $_SESSION['_created']);

            if ($idle > (int) config('session.idle_timeout', 1800)) {
                self::expire('idle');
                return;
            }
            if ($age > (int) config('session.absolute_timeout', 28800)) {
                self::expire('absolute');
                return;
            }
        }

        if ($now - (int) ($_SESSION['_regenerated'] ?? 0) > (int) config('session.regenerate_every', 900)) {
            self::regenerate();
        }

        $_SESSION['_last_activity'] = $now;
    }

    /** Ends the session after a timeout and starts a clean one for the flash message. */
    private static function expire(string $reason): void
    {
        self::$expiredReason = $reason;
        self::destroy();
        session_start();
        $_SESSION['_created'] = time();
        $_SESSION['_last_activity'] = time();
        $_SESSION['_regenerated'] = time();
        $_SESSION['_flash'][] = [
            'type'    => 'warning',
            'message' => 'Your session expired due to inactivity. Please sign in again.',
        ];
    }

    public static function expiredReason(): ?string
    {
        return self::$expiredReason;
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_regenerated'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }
}
