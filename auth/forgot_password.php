<?php
/**
 * Forgot password: issue a one-time reset link.
 *
 * A random 32-byte token is generated; only its SHA-256 hash is stored in
 * password_reset_tokens, so a database leak does not expose usable links.
 * Links expire after 30 minutes and can be used once.
 *
 * This university build has no mail server, so in non-production mode the
 * link is shown on screen (clearly marked as a demo). The response is the
 * same whether or not the email exists, so accounts cannot be enumerated.
 */
require_once __DIR__ . '/../includes/core/bootstrap.php';

if (Auth::check()) {
    redirect(Auth::homeFor(Auth::role()));
}

$email = '';
$error = '';
$sent = false;
$demoLink = null;

if (is_post()) {
    $email = strtolower(input('email'));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (RateLimiter::tooManyAttempts($conn, RateLimiter::RESET_PREFIX . $email, client_ip())) {
        $error = 'Too many reset requests. Please try again later.';
    } else {
        // Counts as an "attempt" so the form cannot be used to flood the table.
        RateLimiter::hit($conn, RateLimiter::RESET_PREFIX . $email, client_ip(), false);

        $user = Db::one($conn, "SELECT user_id, status FROM user_accounts WHERE email = ? LIMIT 1", [$email]);
        if ($user && in_array($user['status'], ['active', 'pending'], true)) {
            $token = bin2hex(random_bytes(32));
            Db::exec($conn, 'UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [(int) $user['user_id']]);
            Db::insert(
                $conn,
                'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))',
                [(int) $user['user_id'], hash('sha256', $token)]
            );
            AuditLog::record($conn, 'password_reset_requested', 'user', (int) $user['user_id'], 'Password reset link issued', (int) $user['user_id']);

            if (config('env') !== 'production') {
                $demoLink = url('auth/reset_password.php', ['token' => $token]);
            }
        }
        $sent = true;
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/../includes/partials/auth_layout_top.php';
?>
<div class="auth-header">
    <h1>Reset your password</h1>
    <p>Enter the email address of your LearnFlow account and we will send you a reset link.</p>
</div>

<?php if ($sent): ?>
    <div class="alert alert-success" role="status">
        <i class="fa-solid fa-circle-check"></i>
        <div>If an account exists for <strong><?= e($email) ?></strong>, a reset link has been sent. The link is valid for 30 minutes.</div>
    </div>
    <?php if ($demoLink): ?>
        <div class="alert alert-info">
            <i class="fa-solid fa-flask"></i>
            <div>
                <strong>Demo mode:</strong> no email server is configured, so here is the link that would be emailed:<br>
                <a href="<?= e($demoLink) ?>">Open password reset page</a>
            </div>
        </div>
    <?php endif; ?>
<?php else: ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger" role="alert"><i class="fa-solid fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
    <?php endif; ?>

    <form method="post" class="auth-form" novalidate>
        <?= Csrf::field() ?>
        <div class="form-field">
            <label for="email">Email address</label>
            <div class="input-icon">
                <i class="fa-solid fa-envelope"></i>
                <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" required autofocus>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><i class="fa-solid fa-paper-plane"></i> Send reset link</button>
    </form>
<?php endif; ?>

<p class="auth-footer"><a href="<?= e(url('auth/login.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to sign in</a></p>
<?php require __DIR__ . '/../includes/partials/auth_layout_bottom.php'; ?>
