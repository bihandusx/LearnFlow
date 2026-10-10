<?php
/**
 * Shared "Change password" page for every role.
 *
 * Each portal has a two-line wrapper (e.g. teacher/change_password.php) that
 * loads its role bootstrap and then includes this file, so the logic lives
 * in one place.
 *
 * Rules: the current password must be correct, the new one must satisfy the
 * password policy and differ from the current one. On success the session ID
 * is regenerated and must_change_password is cleared.
 */

$forced = !empty($_SESSION['must_change_password']);
$errors = [];

if (is_post()) {
    $current = (string) ($_POST['current_password'] ?? '');
    $new     = (string) ($_POST['new_password'] ?? '');

    $hash = (string) Db::value($conn, 'SELECT password FROM user_accounts WHERE user_id = ?', [Auth::id()]);

    $v = (new Validator($_POST))
        ->required('current_password', 'Current password')
        ->check($current === '' || password_verify($current, $hash), 'current_password', 'Current password is incorrect.')
        ->password('new_password', 'New password')
        ->check($new === '' || !password_verify($new, $hash), 'new_password', 'New password must be different from the current password.')
        ->matches('new_password_confirmation', 'new_password', 'The two new passwords do not match.');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        Db::exec($conn, 'UPDATE user_accounts SET password = ?, must_change_password = 0 WHERE user_id = ?', [
            password_hash($new, PASSWORD_DEFAULT),
            Auth::id(),
        ]);
        unset($_SESSION['must_change_password']);
        Session::regenerate();
        AuditLog::record($conn, 'password_changed', 'user', Auth::id(), 'Password changed by user');
        Notifier::send($conn, Auth::id(), 'Password changed', 'Your account password was changed. If this was not you, contact the institute office immediately.');
        Flash::success('Your password has been changed.');
        redirect($forced ? Auth::homeFor(Auth::role()) : Auth::changePasswordPathFor(Auth::role()));
    }
}

$pageTitle = 'Change Password';
$pageSubtitle = 'Keep your account secure with a strong password';
require BASE_PATH . '/includes/partials/layout_top.php';
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-key"></i> Change password</h2>
        </div>
        <div class="card-body">
            <?php if ($forced): ?>
                <div class="alert alert-warning">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>Your account was created with a temporary password. Please choose your own password to continue.</span>
                </div>
            <?php endif; ?>

            <form method="post" class="form-grid cols-1" novalidate>
                <?= Csrf::field() ?>

                <div class="form-field<?= isset($errors['current_password']) ? ' has-error' : '' ?>">
                    <label for="current_password">Current password</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" autocomplete="current-password" required>
                    <?php if (isset($errors['current_password'])): ?><div class="field-error"><?= e($errors['current_password']) ?></div><?php endif; ?>
                </div>

                <div class="form-field<?= isset($errors['new_password']) ? ' has-error' : '' ?>">
                    <label for="new_password">New password</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" autocomplete="new-password" required>
                    <?php if (isset($errors['new_password'])): ?><div class="field-error"><?= e($errors['new_password']) ?></div><?php endif; ?>
                </div>

                <div class="form-field<?= isset($errors['new_password_confirmation']) ? ' has-error' : '' ?>">
                    <label for="new_password_confirmation">Confirm new password</label>
                    <input type="password" id="new_password_confirmation" name="new_password_confirmation" class="form-control" autocomplete="new-password" required>
                    <?php if (isset($errors['new_password_confirmation'])): ?><div class="field-error"><?= e($errors['new_password_confirmation']) ?></div><?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Update password</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-shield-halved"></i> Password policy</h2>
        </div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Minimum length</dt><dd><?= (int) config('password.min_length', 8) ?> characters</dd>
                <dt>Upper-case letter</dt><dd>Required</dd>
                <dt>Lower-case letter</dt><dd>Required</dd>
                <dt>Number</dt><dd>Required</dd>
            </dl>
            <p class="text-muted mt-3">
                Passwords are stored as bcrypt hashes and are never visible to staff.
                After <?= (int) config('login.max_attempts', 5) ?> failed sign-in attempts the account is locked for
                <?= (int) config('login.decay_minutes', 15) ?> minutes.
            </p>
        </div>
    </section>
</div>
<?php require BASE_PATH . '/includes/partials/layout_bottom.php'; ?>
