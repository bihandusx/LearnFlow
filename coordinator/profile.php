<?php
/**
 * My Profile (coordinator).
 *
 * The coordinator can update their name, phone and address. Email, role,
 * designation and department are managed by the registrar and only shown.
 * The page also lists the coordinator's authority scope: departments they
 * head and courses they are directly assigned to.
 */
require __DIR__ . '/includes/bootstrap.php';

$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
        ->phone('phone')->max('phone', 30, 'Phone number')
        ->max('address', 255, 'Address');
    $v->check((bool) preg_match("/^[\p{L} .'\-]*$/u", input('fullname')), 'fullname', 'Full name may contain letters, spaces, dots, apostrophes and dashes only.');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            Db::exec(
                $conn,
                'UPDATE user_accounts SET fullname = ?, phone = ?, address = ? WHERE user_id = ?',
                [input('fullname'), input('phone') ?: null, input('address') ?: null, $coordinatorId]
            );
            $_SESSION['name'] = input('fullname');
            AuditLog::record($conn, 'profile_updated', 'user', $coordinatorId, 'Coordinator updated own profile');
            Flash::success('Your profile has been updated.');
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e));
        }
        redirect('coordinator/profile.php');
    }
}

$me = Db::one(
    $conn,
    'SELECT u.fullname, u.email, u.phone, u.address, u.status, u.last_login_at, u.created_at,
            cc.designation, d.department_name
       FROM user_accounts u
       LEFT JOIN course_coordinators cc ON cc.coordinator_id = u.user_id
       LEFT JOIN departments d ON d.department_id = cc.department_id
      WHERE u.user_id = ?',
    [$coordinatorId]
);
$headed = CoordinatorRepository::headedDepartments($conn, $coordinatorId);
$assigned = CoordinatorRepository::assignedCourses($conn, $coordinatorId);

$pageTitle = 'My Profile';
$pageSubtitle = 'Your account details and responsibilities';
require '../includes/layout_top.php';
?>
<div class="grid-2 layout-main-side">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-pen"></i> Personal details</h2></div>
        <div class="card-body">
            <div class="profile-head mb-2">
                <span class="avatar avatar-lg"><?= e(initials($me['fullname'])) ?></span>
                <div>
                    <h3><?= e($me['fullname']) ?></h3>
                    <p class="text-sm text-muted"><?= e($me['designation'] ?: role_label('AcademicCoordinator')) ?><?= $me['department_name'] ? ' · ' . e($me['department_name']) : '' ?></p>
                </div>
            </div>
            <form method="post" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <div class="form-field span-2<?= isset($errors['fullname']) ? ' has-error' : '' ?>">
                    <label for="fullname">Full name <span class="req">*</span></label>
                    <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" required value="<?= $errors ? old('fullname') : e($me['fullname']) ?>">
                    <?php if (isset($errors['fullname'])): ?><div class="field-error"><?= e($errors['fullname']) ?></div><?php endif; ?>
                </div>
                <div class="form-field">
                    <label for="email">Email</label>
                    <input type="email" id="email" class="form-control" value="<?= e($me['email']) ?>" readonly>
                    <span class="field-hint">Contact the registrar to change your email.</span>
                </div>
                <div class="form-field<?= isset($errors['phone']) ? ' has-error' : '' ?>">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $errors ? old('phone') : e($me['phone'] ?? '') ?>" placeholder="07X XXX XXXX">
                    <?php if (isset($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?>
                </div>
                <div class="form-field span-2<?= isset($errors['address']) ? ' has-error' : '' ?>">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address" class="form-control" maxlength="255" value="<?= $errors ? old('address') : e($me['address'] ?? '') ?>">
                    <?php if (isset($errors['address'])): ?><div class="field-error"><?= e($errors['address']) ?></div><?php endif; ?>
                </div>
                <div class="form-actions span-2">
                    <a class="btn btn-ghost" href="<?= e(url('coordinator/change_password.php')) ?>"><i class="fa-solid fa-key"></i> Change password</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                </div>
            </form>
        </div>
    </section>

    <div>
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-id-card"></i> Account</h2></div>
            <div class="card-body">
                <dl class="kv-list">
                    <dt>Role</dt><dd><?= e(role_label('AcademicCoordinator')) ?></dd>
                    <dt>Status</dt><dd><?= status_badge($me['status']) ?></dd>
                    <dt>Member since</dt><dd><?= e(format_date($me['created_at'])) ?></dd>
                    <dt>Last sign-in</dt><dd><?= e(format_datetime($me['last_login_at'])) ?></dd>
                </dl>
            </div>
        </section>

        <section class="card mt-2">
            <div class="card-header"><h2><i class="fa-solid fa-sitemap"></i> Departments you head</h2></div>
            <?php if (!$headed): ?>
                <div class="card-body"><p class="text-sm text-muted">You are not the head of a department.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($headed as $d): ?>
                        <div class="list-item">
                            <div><h4><?= e($d['department_name']) ?></h4><p><?= e($d['department_code']) ?> · all its courses are in your scope</p></div>
                            <?= status_badge($d['status']) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card mt-2">
            <div class="card-header"><h2><i class="fa-solid fa-book-open"></i> Courses assigned to you</h2></div>
            <?php if (!$assigned): ?>
                <div class="card-body"><p class="text-sm text-muted">No direct course assignments.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($assigned as $c): ?>
                        <a class="list-item list-link" href="<?= e(url('coordinator/course_details.php', ['id' => $c['course_id']])) ?>">
                            <div class="flex-1"><h4><?= e($c['course_name']) ?></h4><p><?= e($c['course_code']) ?> · since <?= e(format_date($c['assigned_at'])) ?></p></div>
                            <?= $c['is_lead'] ? status_badge('success', 'Lead') : status_badge('neutral', 'Co-coordinator') ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require '../includes/layout_bottom.php'; ?>
