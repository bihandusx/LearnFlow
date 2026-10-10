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

require __DIR__ . '/lib.php';

$baseUrl  = smoke_base_url($argv);
$password = SMOKE_PASSWORD;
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
foreach (['.git/config', 'config/app.php', 'includes/core/Db.php', 'database/learnflow_db.sql', 'storage/logs/app.log',
          'uploads/', 'tests/smoke/run.php', 'vendor/autoload.php', 'docker-compose.yml', 'README.md'] as $private) {
    $res = http('GET', "$baseUrl/$private", $guestJar);
    check($res['status'] === 403 || $res['status'] === 404, "private path blocked: $private", "(got {$res['status']})");
}
$ch = curl_init("$baseUrl/auth/login.php");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => true]);
$headers = (string) curl_exec($ch);
curl_close($ch);
foreach (['Content-Security-Policy', 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff', 'Referrer-Policy'] as $header) {
    check(stripos($headers, $header) !== false, "security header sent: $header");
}
check((bool) preg_match('/Set-Cookie: LEARNFLOW_SESSID=[^\r\n]*HttpOnly[^\r\n]*SameSite=Lax/i', $headers), 'session cookie is HttpOnly + SameSite=Lax');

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
smoke_summary();
