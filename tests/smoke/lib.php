<?php
/**
 * Shared helpers for the HTTP smoke and workflow tests: a tiny cURL client
 * with a cookie jar per user, CSRF token extraction, login and PASS/FAIL
 * bookkeeping.
 */

declare(strict_types=1);

const SMOKE_PASSWORD = 'Password@123';

$GLOBALS['smokePassed'] = 0;
$GLOBALS['smokeFailed'] = [];

function smoke_base_url(array $argv): string
{
    return rtrim($argv[1] ?? (getenv('SMOKE_BASE_URL') ?: 'http://localhost'), '/');
}

/** @return array{status:int, body:string, location:string} */
function http(string $method, string $url, string $cookieJar, array $form = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_TIMEOUT        => 30,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headers = substr($raw, 0, $headerSize);
    $location = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : '';

    return ['status' => $status, 'body' => substr($raw, $headerSize), 'location' => $location];
}

function csrf_token_from(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

/** GET a page, then POST to it with that page's CSRF token. */
function submit(string $baseUrl, string $page, string $jar, array $form, ?string $formPage = null): array
{
    $get = http('GET', "$baseUrl/" . ($formPage ?? $page), $jar);
    return http('POST', "$baseUrl/$page", $jar, ['csrf_token' => csrf_token_from($get['body'])] + $form);
}

function new_jar(): string
{
    return (string) tempnam(sys_get_temp_dir(), 'lf');
}

function login(string $baseUrl, string $email, string $password, string $jar): bool
{
    $res = submit($baseUrl, 'auth/login.php', $jar, ['email' => $email, 'password' => $password]);
    return $res['status'] === 302 && strpos($res['location'], 'auth/login.php') === false;
}

function check(bool $ok, string $label, string $detail = ''): void
{
    if ($ok) {
        $GLOBALS['smokePassed']++;
        echo "  PASS  $label\n";
    } else {
        $GLOBALS['smokeFailed'][] = trim("$label $detail");
        echo "  FAIL  $label $detail\n";
    }
}

function smoke_summary(): void
{
    $passed = $GLOBALS['smokePassed'];
    $failed = $GLOBALS['smokeFailed'];
    echo "\n$passed / " . ($passed + count($failed)) . " checks passed\n";
    if ($failed) {
        echo "\nFailures:\n - " . implode("\n - ", $failed) . "\n";
        exit(1);
    }
    exit(0);
}

/** Direct database access for setting up and verifying workflow results. */
function smoke_db(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli(
        getenv('DB_HOST') ?: 'localhost',
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'root',
        getenv('DB_NAME') ?: 'learnflow_db',
        (int) (getenv('DB_PORT') ?: 3306)
    );
    $conn->set_charset('utf8mb4');
    return $conn;
}

/** First column of the first row, or null. */
function db_value(mysqli $conn, string $sql, array $params = [])
{
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...array_map('strval', $params));
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return $row[0] ?? null;
}
