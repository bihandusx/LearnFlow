<?php
/**
 * LearnFlow core bootstrap - the first file every page loads (directly or
 * through its role's includes/bootstrap.php).
 *
 * Order matters:
 *   1. constants, config, class autoloading, error handling
 *   2. security headers
 *   3. hardened session (timeouts, cookie flags)
 *   4. database connection ($conn)
 *   5. per-request account check (Auth::boot)
 *   6. automatic CSRF verification for every POST request
 *
 * After this file, a page has: $conn, Auth, Csrf, Flash, Validator, Db,
 * Crypto, AuditLog, Notifier and every repository class in includes/repositories.
 */

if (defined('LEARNFLOW_BOOTSTRAPPED')) {
    return;
}
define('LEARNFLOW_BOOTSTRAPPED', true);
define('BASE_PATH', str_replace('\\', '/', dirname(__DIR__, 2)));

require_once __DIR__ . '/helpers.php';

date_default_timezone_set((string) config('timezone', 'Asia/Colombo'));

// Classes are loaded on first use from includes/core and includes/repositories.
spl_autoload_register(static function (string $class): void {
    foreach (['/includes/core/', '/includes/repositories/'] as $dir) {
        $file = BASE_PATH . $dir . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// Errors are logged, never printed to visitors (unless APP_DEBUG=true).
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Warnings and notices also go to storage/logs/app.log; returning false keeps
// PHP's normal handling (the server error log, and display when debugging).
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (error_reporting() & $level) {
        app_log('warning', "PHP [$level] $message @ $file:$line");
    }
    return false;
});

set_exception_handler(static function (Throwable $e): void {
    app_log('error', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (config('debug')) {
        abort(500, get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    }
    abort(500);
});

if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com; "
        . "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
        . "img-src 'self' data: https:; "
        . "frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://drive.google.com; "
        . "media-src 'self' https:; "
        . "connect-src 'self'; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

Session::start();

require_once BASE_PATH . '/config/db.php';

Auth::boot($conn);

Csrf::verifyRequest();
