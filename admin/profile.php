<?php
/**
 * My profile (every admin level).
 *
 * Admins can update their own name, phone and address. The email address and
 * admin level are managed by a super admin (Admin Staff page), so they are
 * shown read-only. Passwords are changed on the Change Password page.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$profile = Db::one(
    $conn,
    'SELECT u.fullname, u.email, u.phone, u.address, u.created_at, u.last_login_at, sa.admin_level, sa.designation
       FROM user_accounts u JOIN system_administrators sa ON sa.admin_id = u.user_id
      WHERE u.user_id = ?',
    [$me]
);
if (!$profile) {
    abort(404, 'Administrator profile not found.');
}
$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
        ->phone('phone')
        ->max('address', 255, 'Address');
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            Db::exec(
                $conn,
                'UPDATE user_accounts SET fullname = ?, phone = ?, address = ? WHERE user_id = ?',
                [input('fullname'), input('phone') ?: null, input('address') ?: null, $me]
            );
            AuditLog::record($conn, 'profile_updated', 'user', $me, 'Admin updated own profile');
            Flash::success('Profile updated.');
            redirect('admin/profile.php');
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'Your profile could not be saved.');
        }
    }
}

$val = static fn (string $k) => e($errors ? ($_POST[$k] ?? '') : ($profile[$k] ?? ''));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'My Profile';
$pageSubtitle = 'Your administrator account';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger mb-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-id-card"></i> Account</h2></div>
        <div class="card-body">
            <div class="list-item-main mb-2">
                <span class="avatar avatar-lg"><?= e(initials($profile['fullname'])) ?></span>
                <div>
                    <h3><?= e($profile['fullname']) ?></h3>
                    <p class="text-muted"><?= e(AdminRepository::ADMIN_LEVELS[$profile['admin_level']] ?? $profile['admin_level']) ?><?= $profile['designation'] ? ' · ' . e($profile['designation']) : '' ?></p>
                </div>
            </div>
            <dl class="kv-list">
                <dt>Email</dt><dd><?= e($profile['email']) ?></dd>
                <dt>Access level</dt><dd><?= status_badge('info', AdminRepository::ADMIN_LEVELS[$profile['admin_level']] ?? $profile['admin_level']) ?></dd>
                <dt>Member since</dt><dd><?= e(format_date($profile['created_at'])) ?></dd>
                <dt>Last sign-in</dt><dd><?= $profile['last_login_at'] ? e(format_datetime($profile['last_login_at'])) : '—' ?></dd>
            </dl>
            <div class="form-actions">
                <a class="btn btn-secondary" href="<?= e(url('admin/change_password.php')) ?>"><i class="fa-solid fa-key"></i> Change password</a>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-pen"></i> Edit profile</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid cols-1" novalidate>
                <?= Csrf::field() ?>
                <div class="form-field<?= $hasError('fullname') ?>">
                    <label for="fullname">Full name <span class="req">*</span></label>
                    <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= $val('fullname') ?>" required>
                    <?= $fieldError('fullname') ?>
                </div>
                <div class="form-field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" class="form-control" value="<?= e($profile['email']) ?>" readonly>
                    <span class="field-hint">Ask a super admin to change your email address.</span>
                </div>
                <div class="form-field<?= $hasError('phone') ?>">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $val('phone') ?>">
                    <?= $fieldError('phone') ?>
                </div>
                <div class="form-field<?= $hasError('address') ?>">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address" class="form-control" maxlength="255" value="<?= $val('address') ?>">
                    <?= $fieldError('address') ?>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save profile</button>
                </div>
            </form>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
