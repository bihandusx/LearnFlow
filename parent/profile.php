<?php
/**
 * My Profile (parent).
 *
 * The parent can update their own name, phone and address. The email is the
 * sign-in identity and is shown read-only. Children are linked through
 * My Children (admin-approved link requests), not from this page.
 */
require __DIR__ . '/includes/bootstrap.php';

$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
        ->max('phone', 30, 'Phone number')->phone('phone')
        ->max('address', 255, 'Address');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        Db::exec(
            $conn,
            "UPDATE user_accounts SET fullname = ?, phone = ?, address = ? WHERE user_id = ? AND role = 'Parent'",
            [input('fullname'), input('phone') !== '' ? input('phone') : null, input('address') !== '' ? input('address') : null, $parentId]
        );
        AuditLog::record($conn, 'profile_updated', 'user', $parentId, 'Parent updated own profile');
        Flash::success('Your profile has been updated.');
        redirect('parent/profile.php');
    }
}

$me = Db::one($conn, 'SELECT fullname, email, phone, address, status, created_at, last_login_at FROM user_accounts WHERE user_id = ?', [$parentId]);

/** Submitted value after a failed POST, otherwise the saved one. */
$val = static fn (string $k): string => e(is_post() ? input($k) : ($me[$k] ?? ''));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'My Profile';
$pageSubtitle = 'Your contact details and linked children';
require '../includes/layout_top.php';
?>
<div class="split-layout">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-pen"></i> Personal details</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <div class="form-field span-2<?= $hasError('fullname') ?>">
                    <label for="fullname">Full name <span class="req">*</span></label>
                    <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= $val('fullname') ?>" autocomplete="name" required>
                    <?= $fieldError('fullname') ?>
                </div>
                <div class="form-field">
                    <label for="email">Email</label>
                    <input type="email" id="email" class="form-control" value="<?= e($me['email']) ?>" readonly>
                    <span class="field-hint">Contact the institute office to change your sign-in email.</span>
                </div>
                <div class="form-field<?= $hasError('phone') ?>">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $val('phone') ?>" placeholder="077 123 4567" autocomplete="tel">
                    <?= $fieldError('phone') ?>
                </div>
                <div class="form-field span-2<?= $hasError('address') ?>">
                    <label for="address">Address</label>
                    <textarea id="address" name="address" class="form-control" rows="3" maxlength="255" autocomplete="street-address"><?= $val('address') ?></textarea>
                    <?= $fieldError('address') ?>
                </div>
                <div class="form-actions span-2">
                    <a href="<?= e(url('parent/change_password.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-key"></i> Change password</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                </div>
            </form>
        </div>
    </section>

    <div class="stack">
        <section class="card">
            <div class="card-body profile-summary">
                <span class="avatar avatar-xl"><?= e(initials($me['fullname'])) ?></span>
                <h2><?= e($me['fullname']) ?></h2>
                <p class="text-muted"><?= e($me['email']) ?></p>
                <div class="flex gap-2 mt-2"><span class="badge badge-primary">Parent</span><?= status_badge($me['status']) ?></div>
                <dl class="kv-list mt-3">
                    <dt>Member since</dt><dd><?= e(format_date($me['created_at'])) ?></dd>
                    <dt>Last sign-in</dt><dd><?= e(format_datetime($me['last_login_at'])) ?></dd>
                </dl>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-children"></i> Linked children</h2>
                <a href="<?= e(url('parent/children.php')) ?>" class="btn btn-ghost btn-sm">Manage</a>
            </div>
            <?php if (!$children): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-user-plus"></i>
                    <p>No children linked yet.</p>
                    <a href="<?= e(url('parent/children.php')) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-link"></i> Link your child</a>
                </div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($children as $child): ?>
                        <a class="list-item list-link" href="<?= e(url('parent/children.php')) ?>">
                            <div class="list-item-main">
                                <span class="avatar"><?= e(initials($child['fullname'])) ?></span>
                                <div>
                                    <h4><?= e($child['fullname']) ?></h4>
                                    <p><?= e($child['registration_no']) ?> · <?= e($child['relationship_type']) ?></p>
                                </div>
                            </div>
                            <?php if ((int) $child['student_id'] === $activeChildId): ?><?= status_badge('success', 'Viewing') ?><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require '../includes/layout_bottom.php'; ?>
