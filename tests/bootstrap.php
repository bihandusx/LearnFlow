<?php
/**
 * PHPUnit bootstrap.
 *
 * Loads the helpers and the class autoloader exactly like
 * includes/core/bootstrap.php, but without starting a session, sending
 * headers or verifying CSRF - those need a web request.
 * Tests that need MySQL call learnflow_test_db(), which skips the test when
 * the database is not reachable.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

define('BASE_PATH', str_replace('\\', '/', dirname(__DIR__)));
define('LEARNFLOW_BOOTSTRAPPED', true);

// Pretend to be a page in the web root so base_url() resolves to "".
$_SERVER['SCRIPT_FILENAME'] = BASE_PATH . '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = [];

require_once BASE_PATH . '/includes/core/helpers.php';

date_default_timezone_set((string) config('timezone', 'Asia/Colombo'));

spl_autoload_register(static function (string $class): void {
    foreach (['/includes/core/', '/includes/repositories/'] as $dir) {
        $file = BASE_PATH . $dir . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

/** Shared mysqli connection for database tests, or null when MySQL is unavailable. */
function learnflow_test_db(): ?mysqli
{
    static $conn = false;
    if ($conn !== false) {
        return $conn;
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli(
            getenv('DB_HOST') ?: 'localhost',
            getenv('DB_USER') ?: 'root',
            getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'root',
            getenv('DB_NAME') ?: 'learnflow_db',
            (int) (getenv('DB_PORT') ?: 3306)
        );
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $e) {
        $conn = null;
    }
    return $conn;
}
