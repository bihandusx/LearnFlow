<?php
/**
 * Reset password using a one-time token from forgot_password.php.
 * The token is hashed and compared with password_reset_tokens; it must be
 * unused and not expired. After a successful reset the token is consumed.
 */
require_once __DIR__ . '/../includes/core/bootstrap.php';

$token = input('token');
$reset = null;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $reset = Db::one(
        $conn,
        'SELECT r.reset_id, r.user_id, u.email
           FROM password_reset_tokens r
           JOIN user_accounts u ON u.user_id = r.user_id
          WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW()
          LIMIT 1',
        [hash('sha256', $token)]
    );
}

$errors = [];

if ($reset && is_post()) {
    $v = (new Validator($_POST))
        ->password('password')
        ->matches('password_confirmation', 'password', 'The two passwords do not match.');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        Db::transaction($conn, function () use ($conn, $reset) {
            Db::exec($conn, 'UPDATE user_accounts SET password = ?, must_change_password = 0 WHERE user_id = ?', [
                password_hash($_POST['password'], PASSWORD_DEFAULT),
                (int) $reset['user_id'],
            ]);
            Db::exec($conn, 'UPDATE password_reset_tokens SET used_at = NOW() WHERE reset_id = ?', [(int) $reset['reset_id']]);
        });
        AuditLog::record($conn, 'password_reset', 'user', (int) $reset['user_id'], 'Password reset via email link', (int) $reset['user_id']);
        Flash::success('Your password has been reset. You can now sign in.');
        redirect('auth/login.php');
    }
}

$pageTitle = 'Choose a new password';
require __DIR__ . '/../includes/partials/auth_layout_top.php';
?>
<div class="auth-header">
    <h1>Choose a new password</h1>
    <?php if ($reset): ?>
        <p>For <strong><?= e($reset['email']) ?></strong>. Use at least 8 characters with upper and lower case letters and a number.</p>
    <?php endif; ?>
</div>

<?php if (!$reset): ?>
    <div class="alert alert-danger" role="alert">
        <i class="fa-solid fa-link-slash"></i>
        <div>This reset link is invalid or has expired. Please request a new one.</div>
    </div>
    <a class="btn btn-primary btn-block" href="<?= e(url('auth/forgot_password.php')) ?>">Request a new link</a>
<?php else: ?>
    <form method="post" class="auth-form" novalidate>
        <?= Csrf::field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <div class="form-field<?= isset($errors['password']) ? ' has-error' : '' ?>">
            <label for="password">New password</label>
            <div class="password-field">
                <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-password-toggle aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
            </div>
            <div class="strength-meter" data-strength-for="password"><span></span><span></span><span></span><span></span></div>
            <?php if (isset($errors['password'])): ?><div class="field-error"><?= e($errors['password']) ?></div><?php endif; ?>
        </div>

        <div class="form-field<?= isset($errors['password_confirmation']) ? ' has-error' : '' ?>">
            <label for="password_confirmation">Confirm new password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password" required>
            <?php if (isset($errors['password_confirmation'])): ?><div class="field-error"><?= e($errors['password_confirmation']) ?></div><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block"><i class="fa-solid fa-key"></i> Reset password</button>
    </form>
<?php endif; ?>

<p class="auth-footer"><a href="<?= e(url('auth/login.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to sign in</a></p>
<?php require __DIR__ . '/../includes/partials/auth_layout_bottom.php'; ?>
