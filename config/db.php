<?php
/**
 * Database connection (mysqli).
 *
 * Provides the global $conn used by every page. Credentials come from
 * environment variables, falling back to local XAMPP/MAMP-style defaults:
 *
 *   DB_HOST=localhost  DB_PORT=3306  DB_USER=root  DB_PASS=root  DB_NAME=learnflow_db
 *
 * On XAMPP the root password is usually empty: set DB_PASS="" in your Apache
 * environment, or edit the default below.
 *
 * Connection errors are written to storage/logs/app.log; the visitor only
 * sees a friendly message (raw MySQL errors can leak server details).
 */

$dbConfig = [
    'host'     => getenv('DB_HOST') !== false ? getenv('DB_HOST') : 'localhost',
    'port'     => (int) (getenv('DB_PORT') ?: 3306),
    'user'     => getenv('DB_USER') !== false ? getenv('DB_USER') : 'root',
    'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'root',
    'database' => getenv('DB_NAME') ?: 'learnflow_db',
    'socket'   => getenv('DB_SOCKET') ?: null,
];

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(
        $dbConfig['host'],
        $dbConfig['user'],
        $dbConfig['password'],
        $dbConfig['database'],
        $dbConfig['port'],
        $dbConfig['socket']
    );
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+05:30'");
} catch (mysqli_sql_exception $e) {
    error_log('[LearnFlow] Database connection failed: ' . $e->getMessage());

    if (function_exists('app_log')) {
        app_log('error', 'Database connection failed: ' . $e->getMessage());
    }

    http_response_code(503);
    exit('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>LearnFlow | Unavailable</title></head>'
        . '<body style="font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f1f5f9;color:#0f172a">'
        . '<div style="max-width:440px;text-align:center;padding:32px;background:#fff;border-radius:16px;box-shadow:0 10px 30px rgba(15,23,42,.08)">'
        . '<h1 style="font-size:1.3rem">Service temporarily unavailable</h1>'
        . '<p style="color:#475569">LearnFlow cannot reach its database right now. Please try again in a moment or contact the administrator.</p>'
        . '</div></body></html>');
}

unset($dbConfig);
