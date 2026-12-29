<?php
/**
 * Authentication and role-based access control.
 *
 * Login flow (auth/login.php):
 *   1. RateLimiter blocks the email/IP after too many failures.
 *   2. The account is looked up by email only - the ROLE COMES FROM THE
 *      DATABASE, users never choose it.
 *   3. password_verify() checks the bcrypt hash; the hash is upgraded
 *      automatically if PHP's default cost changes.
 *   4. Account status (pending / suspended / inactive) is enforced.
 *   5. The session ID is regenerated and the user is sent to homeFor($role).
 *
 * On every later request Auth::boot() re-checks that the account still exists
 * and is active, so suspending a user logs them out immediately.
 */
final class Auth
{
    public const ROLES = ['Student', 'Teacher', 'Parent', 'Admin', 'AcademicCoordinator'];

    /** Dashboard of each role (project-relative path). */
    private const HOMES = [
        'Student'             => 'student/dashboard.php',
        'Teacher'             => 'teacher/dashboard.php',
        'Parent'              => 'parent/dashboard.php',
        'Admin'               => 'admin/dashboard.php',
        'AcademicCoordinator' => 'coordinator/dashboard.php',
    ];

    public static function homeFor(string $role): string
    {
        return self::HOMES[$role] ?? 'auth/login.php';
    }

    /**
     * Try to log in. Returns ['ok' => true, 'user' => [...]] or
     * ['ok' => false, 'error' => 'message'].
     */
    public static function attempt(mysqli $conn, string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $ip = client_ip();

        if (RateLimiter::tooManyAttempts($conn, $email, $ip)) {
            $wait = RateLimiter::minutesUntilUnlock($conn, $email, $ip);
            return ['ok' => false, 'error' => "Too many failed attempts. Please try again in $wait minute(s)."];
        }

        $user = Db::one(
            $conn,
            'SELECT user_id, fullname, email, password, must_change_password, status, role FROM user_accounts WHERE email = ? LIMIT 1',
            [$email]
        );

        // Same message for "no such email" and "wrong password" so attackers
        // cannot discover which emails are registered.
        if (!$user || !password_verify($password, $user['password'])) {
            RateLimiter::hit($conn, $email, $ip, false);
            AuditLog::record($conn, 'login_failed', 'user', $user ? (int) $user['user_id'] : null, 'Failed login for ' . $email, null);
            return ['ok' => false, 'error' => 'Incorrect email or password.'];
        }

        if ($user['status'] !== 'active') {
            $messages = [
                'pending'   => 'Your account is awaiting approval by the institute. You will be notified once it is approved.',
                'suspended' => 'Your account has been suspended. Please contact the institute office.',
                'inactive'  => 'Your account is inactive. Please contact the institute office.',
            ];
            return ['ok' => false, 'error' => $messages[$user['status']] ?? 'Your account is not active.'];
        }

        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            Db::exec($conn, 'UPDATE user_accounts SET password = ? WHERE user_id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['user_id']]);
        }

        RateLimiter::hit($conn, $email, $ip, true);
        Db::exec($conn, 'UPDATE user_accounts SET last_login_at = NOW() WHERE user_id = ?', [(int) $user['user_id']]);
        self::login($conn, $user);
        AuditLog::record($conn, 'login', 'user', (int) $user['user_id'], 'Signed in as ' . $user['role']);

        return ['ok' => true, 'user' => $user];
    }

    /** Store the authenticated user in a fresh session. */
    public static function login(mysqli $conn, array $user): void
    {
        Session::regenerate();
        $now = time();

        $_SESSION['user_id']   = (int) $user['user_id'];
        $_SESSION['name']      = $user['fullname'];
        $_SESSION['email']     = $user['email'];
        $_SESSION['role']      = $user['role'];
        $_SESSION['_login_at'] = $now;
        $_SESSION['_last_activity'] = $now;
        $_SESSION['_fingerprint'] = self::fingerprint();
        $_SESSION['must_change_password'] = !empty($user['must_change_password']);

        if ($user['role'] === 'Admin') {
            $_SESSION['admin_level'] = (string) (Db::value(
                $conn,
                'SELECT admin_level FROM system_administrators WHERE admin_id = ?',
                [(int) $user['user_id']]
            ) ?: 'super_admin');
        }
    }

    public static function logout(?mysqli $conn = null): void
    {
        if ($conn && self::check()) {
            AuditLog::record($conn, 'logout', 'user', self::id());
        }
        Session::destroy();
    }

    /**
     * Runs on every request (from bootstrap). Ends the session if the browser
     * fingerprint changed (stolen cookie) or the account is no longer active.
     */
    public static function boot(mysqli $conn): void
    {
        if (!self::check()) {
            return;
        }

        if (($_SESSION['_fingerprint'] ?? '') !== self::fingerprint()) {
            self::forceLogout('Your session was ended for security reasons. Please sign in again.');
            return;
        }

        $row = Db::one($conn, 'SELECT fullname, status, role FROM user_accounts WHERE user_id = ?', [self::id()]);
        if (!$row || $row['status'] !== 'active' || $row['role'] !== self::role()) {
            self::forceLogout('Your account is no longer active. Please contact the institute office.');
            return;
        }
        $_SESSION['name'] = $row['fullname'];
    }

    private static function forceLogout(string $message): void
    {
        Session::destroy();
        Session::start();
        Flash::warning($message);
    }

    private static function fingerprint(): string
    {
        return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    public static function check(): bool
    {
        return isset($_SESSION['user_id'], $_SESSION['role']);
    }

    public static function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function role(): ?string
    {
        return $_SESSION['role'] ?? null;
    }

    public static function name(): string
    {
        return (string) ($_SESSION['name'] ?? '');
    }

    public static function adminLevel(): ?string
    {
        return self::role() === 'Admin' ? ($_SESSION['admin_level'] ?? 'super_admin') : null;
    }

    /** Is the current Admin one of the given levels? (super_admin always passes) */
    public static function hasAdminLevel(array $levels): bool
    {
        $level = self::adminLevel();
        return $level !== null && ($level === 'super_admin' || in_array($level, $levels, true));
    }

    /**
     * Gatekeeper used by every role bootstrap. Visitors who are not signed in
     * go to the login page; signed-in users of another role are sent to their
     * own dashboard with a message (never shown someone else's portal).
     */
    public static function requireRole($roles): void
    {
        $roles = (array) $roles;

        if (!self::check()) {
            $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? null;
            Flash::info('Please sign in to continue.');
            redirect('auth/login.php');
        }

        if (!in_array(self::role(), $roles, true)) {
            Flash::error('You do not have access to that area.');
            redirect(self::homeFor(self::role()));
        }

        // Accounts created by staff with a temporary password must set their
        // own password before using any other page.
        if (!empty($_SESSION['must_change_password']) && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'change_password.php') {
            Flash::warning('Please choose a new password before continuing.');
            redirect(self::changePasswordPathFor(self::role()));
        }
    }

    public static function changePasswordPathFor(string $role): string
    {
        return dirname(self::homeFor($role)) . '/change_password.php';
    }

    /**
     * Only allow redirects back into this application (prevents open
     * redirects through a crafted "_intended" URL).
     */
    public static function intendedUrl(string $role): string
    {
        $intended = (string) ($_SESSION['_intended'] ?? '');
        unset($_SESSION['_intended']);

        $base = base_url() . '/';
        $folder = dirname(self::homeFor($role)) . '/';
        if ($intended !== '' && str_starts_with($intended, $base . $folder) && !str_contains($intended, '//')) {
            return $intended;
        }
        return url(self::homeFor($role));
    }

    public static function requireAdminLevel(array $levels): void
    {
        self::requireRole('Admin');
        if (!self::hasAdminLevel($levels)) {
            abort(403, 'This section is restricted to ' . implode(' / ', array_map(fn ($l) => ucwords(str_replace('_', ' ', $l)), $levels)) . ' staff.');
        }
    }
}
