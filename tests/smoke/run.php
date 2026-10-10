<?php
/**
 * LearnFlow smoke test.
 *
 * Signs in as each demo account, opens every page listed in that role's
 * sidebar (config/navigation.php) and checks that it:
 *   - answers HTTP 200 (not a redirect to the login page or an error page);
 *   - prints no PHP warnings, notices, deprecations or fatal errors.
 * It then checks access control: guests are sent to the login page, users
 * cannot open another role's portal, and admin levels are enforced.
 *
 * Usage (inside the web container):
 *   docker exec learnflow-web php /var/www/html/tests/smoke/run.php
 *   docker exec learnflow-web php /var/www/html/tests/smoke/run.php http://localhost
 *
 * Exit code 0 = all checks passed, 1 = at least one failure.
 */

declare(strict_types=1);

$baseUrl  = rtrim($argv[1] ?? getenv('SMOKE_BASE_URL') ?: 'http://localhost', '/');
$password = 'Password@123';
$nav      = require __DIR__ . '/../../config/navigation.php';

/** Demo accounts from database/seed_data.sql. */
$accounts = [
    ['email' => 'admin@learnflow.demo',             'role' => 'Admin',       'level' => 'super_admin'],
    ['email' => 'registrar@learnflow.demo',         'role' => 'Admin',       'level' => 'registrar'],
    ['email' => 'finance@learnflow.demo',           'role' => 'Admin',       'level' => 'finance_officer'],
    ['email' => 'coordinator@learnflow.demo',       'role' => 'Coordinator', 'level' => null],
    ['email' => 'saman.perera@learnflow.demo',      'role' => 'Teacher',     'level' => null],
    ['email' => 'alice.perera@learnflow.demo',      'role' => 'Student',     'level' => null],
    ['email' => 'kamal.perera@learnflow.demo',      'role' => 'Parent',      'level' => null],
];

/** Pages reached from the top bar rather than the sidebar. */
$extraPages = [
    'Admin'       => ['admin/change_password.php', 'admin/notifications.php', 'admin/profile.php'],
    'Coordinator' => ['coordinator/change_password.php', 'coordinator/notifications.php'],
    'Teacher'     => ['teacher/change_password.php', 'teacher/notifications.php'],
    'Student'     => ['student/change_password.php', 'student/notifications.php'],
    'Parent'      => ['parent/change_password.php', 'parent/notifications.php'],
];

/** Detail and form pages (IDs come from the seed data), keyed by account email. */
$detailPages = [
    'admin@learnflow.demo' => [
        'admin/add_student.php', 'admin/edit_student.php?id=1', 'admin/add_teacher.php', 'admin/edit_teacher.php?id=4',
        'admin/add_course.php', 'admin/edit_course.php?id=1', 'payments/receipt.php?payment_id=1',
    ],
    'coordinator@learnflow.demo' => ['coordinator/course_details.php?id=1'],
    'saman.perera@learnflow.demo' => ['teacher/student_details.php?id=1', 'teacher/add_module.php', 'teacher/edit_module.php?id=1'],
    'alice.perera@learnflow.demo' => [
        'student/course_details.php?id=1&batch_id=1', 'student/assignment_details.php?id=1',
        'student/discussion_details.php?id=1', 'payments/receipt.php?payment_id=1',
    ],
    'kamal.perera@learnflow.demo' => ['payments/receipt.php?payment_id=1'],
];

/** Pages that must be refused (403 or redirect) because the record belongs to someone else. */
$foreignPages = [
    'kavindi.jay@learnflow.demo' => ['payments/receipt.php?payment_id=1'],
    'ayesha.g@learnflow.demo'    => ['payments/receipt.php?payment_id=1'],
];

$homes = [
    'Admin'       => 'admin/dashboard.php',
    'Coordinator' => 'coordinator/dashboard.php',
    'Teacher'     => 'teacher/dashboard.php',
    'Student'     => 'student/dashboard.php',
    'Parent'      => 'parent/dashboard.php',
];

$phpErrorPattern = '/(<b>)?(Warning|Notice|Deprecated|Fatal error|Parse error)(<\/b>)?:\s|Uncaught\s+\w+/';

$passed = 0;
$failed = [];

/**
 * Small cURL client that keeps a cookie jar per user.
 *
 * @return array{status:int, body:string, location:string}
 */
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

function csrfToken(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function check(bool $ok, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  $label\n";
    } else {
        $failed[] = "$label $detail";
        echo "  FAIL  $label $detail\n";
    }
}

/** Sidebar pages the given account should be able to open. */
function pagesFor(array $nav, array $account): array
{
    $pages = [];
    foreach ($nav[$account['role']]['groups'] as $group) {
        foreach ($group['items'] as $item) {
            if (isset($item['levels']) && $account['level'] !== 'super_admin' && !in_array($account['level'], $item['levels'], true)) {
                continue;
            }
            $pages[] = $item['href'];
        }
    }
    return $pages;
}

function login(string $baseUrl, string $email, string $password, string $jar): bool
{
    $page = http('GET', "$baseUrl/auth/login.php", $jar);
    $res = http('POST', "$baseUrl/auth/login.php", $jar, [
        'csrf_token' => csrfToken($page['body']),
        'email'      => $email,
        'password'   => $password,
    ]);
    return $res['status'] === 302 && strpos($res['location'], 'auth/login.php') === false;
}

echo "LearnFlow smoke test against $baseUrl\n";

// ---------------------------------------------------------------------
// 1. Guests are redirected to the login page
// ---------------------------------------------------------------------
echo "\n[Guest access]\n";
$guestJar = tempnam(sys_get_temp_dir(), 'lf');
foreach ($homes as $role => $home) {
    $res = http('GET', "$baseUrl/$home", $guestJar);
    check($res['status'] === 302 && strpos($res['location'], 'auth/login.php') !== false, "guest -> $home redirects to login");
}
foreach (['auth/login.php', 'auth/registration.php', 'auth/forgot_password.php'] as $public) {
    $res = http('GET', "$baseUrl/$public", $guestJar);
    check($res['status'] === 200 && !preg_match($phpErrorPattern, $res['body']), "guest can open $public");
}
$bad = http('POST', "$baseUrl/auth/login.php", $guestJar, ['email' => 'admin@learnflow.demo', 'password' => $password]);
check($bad['status'] === 403, 'login POST without CSRF token is rejected (403)', "(got {$bad['status']})");

// ---------------------------------------------------------------------
// 2. Every sidebar page for every role
// ---------------------------------------------------------------------
foreach ($accounts as $account) {
    $label = $account['email'] . ($account['level'] ? " ({$account['level']})" : '');
    echo "\n[$label]\n";
    $jar = tempnam(sys_get_temp_dir(), 'lf');

    if (!login($baseUrl, $account['email'], $password, $jar)) {
        check(false, "login as {$account['email']}");
        continue;
    }
    check(true, "login as {$account['email']}");

    $pages = array_unique(array_merge(pagesFor($nav, $account), $extraPages[$account['role']], $detailPages[$account['email']] ?? []));
    foreach ($pages as $page) {
        $res = http('GET', "$baseUrl/$page", $jar);
        $phpError = preg_match($phpErrorPattern, $res['body'], $m) ? " PHP error: {$m[0]}" : '';
        check($res['status'] === 200 && $phpError === '', $page, "(HTTP {$res['status']}{$phpError}" . ($res['location'] ? " -> {$res['location']}" : '') . ')');
    }

    // Cannot open another portal
    foreach ($homes as $role => $home) {
        if ($role === $account['role']) {
            continue;
        }
        $res = http('GET', "$baseUrl/$home", $jar);
        check($res['status'] === 302 && strpos($res['location'], $homes[$account['role']]) !== false, "cannot open $home");
    }

    @unlink($jar);
}

// ---------------------------------------------------------------------
// 3. Admin levels: a finance officer cannot manage people
// ---------------------------------------------------------------------
echo "\n[Admin levels]\n";
$jar = tempnam(sys_get_temp_dir(), 'lf');
if (login($baseUrl, 'finance@learnflow.demo', $password, $jar)) {
    foreach (['admin/students.php', 'admin/approvals.php', 'admin/staff.php'] as $page) {
        $res = http('GET', "$baseUrl/$page", $jar);
        check($res['status'] === 403, "finance officer gets 403 on $page", "(got {$res['status']})");
    }
}
@unlink($jar);

// ---------------------------------------------------------------------
// 4. Ownership: records of another student are refused
// ---------------------------------------------------------------------
echo "\n[Ownership]\n";
foreach ($foreignPages as $email => $pages) {
    $jar = tempnam(sys_get_temp_dir(), 'lf');
    if (!login($baseUrl, $email, $password, $jar)) {
        check(false, "login as $email");
        continue;
    }
    foreach ($pages as $page) {
        $res = http('GET', "$baseUrl/$page", $jar);
        check(in_array($res['status'], [302, 403, 404], true), "$email cannot open $page", "(got {$res['status']})");
    }
    @unlink($jar);
}

// ---------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------
$total = $passed + count($failed);
echo "\n$passed / $total checks passed\n";
if ($failed) {
    echo "\nFailures:\n - " . implode("\n - ", $failed) . "\n";
    exit(1);
}
exit(0);
