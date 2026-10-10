<?php
/**
 * My Profile (teacher).
 *
 * The teacher can update their name, phone, address, qualification and
 * specialisation. Email, department, employment type and batch assignments
 * are managed by the registrar / coordinators and only shown here.
 */
require __DIR__ . '/includes/bootstrap.php';

$teacherId = (int) Auth::id();
$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
        ->phone('phone')->max('phone', 30, 'Phone number')
        ->max('address', 255, 'Address')
        ->max('qualification', 255, 'Qualification')
        ->max('specialization', 255, 'Specialisation');
    $v->check((bool) preg_match("/^[\p{L} .'\-]*$/u", input('fullname')), 'fullname', 'Full name may contain letters, spaces, dots, apostrophes and dashes only.');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            Db::transaction($conn, function (mysqli $conn) use ($teacherId): void {
                Db::exec(
                    $conn,
                    'UPDATE user_accounts SET fullname = ?, phone = ?, address = ? WHERE user_id = ?',
                    [input('fullname'), input('phone') ?: null, input('address') ?: null, $teacherId]
                );
                Db::exec(
                    $conn,
                    'UPDATE teachers SET qualification = ?, specialization = ? WHERE teacher_id = ?',
                    [input('qualification') ?: null, input('specialization') ?: null, $teacherId]
                );
            });
            $_SESSION['name'] = input('fullname');
            AuditLog::record($conn, 'profile_updated', 'user', $teacherId, 'Teacher updated own profile');
            Flash::success('Your profile has been updated.');
            redirect('teacher/profile.php');
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e);
        }
    }
}

$me = Db::one(
    $conn,
    'SELECT u.fullname, u.email, u.phone, u.address, u.status, u.last_login_at, u.created_at,
            t.qualification, t.specialization, t.experience_years, t.employment_type, d.department_name
       FROM user_accounts u
       LEFT JOIN teachers t ON t.teacher_id = u.user_id
       LEFT JOIN departments d ON d.department_id = t.department_id
      WHERE u.user_id = ?',
    [$teacherId]
);
$batches = TeacherRepository::batches($conn, $teacherId);

$form = is_post() ? $_POST : $me;
$f = static fn (string $k) => e((string) ($form[$k] ?? ''));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

$pageTitle = 'My Profile';
$pageSubtitle = 'Your account details and teaching assignments';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="grid-2 teacher-split">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-pen"></i> Personal details</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <div class="form-field span-2<?= isset($errors['fullname']) ? ' has-error' : '' ?>">
                    <label for="fullname">Full name <span class="req">*</span></label>
                    <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= $f('fullname') ?>" required>
                    <?= $fieldError('fullname') ?>
                </div>
                <div class="form-field">
                    <label for="email">Email</label>
                    <input type="email" id="email" class="form-control" value="<?= e($me['email']) ?>" readonly>
                    <p class="field-hint">Contact the institute office to change your email.</p>
                </div>
                <div class="form-field<?= isset($errors['phone']) ? ' has-error' : '' ?>">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $f('phone') ?>">
                    <?= $fieldError('phone') ?>
                </div>
                <div class="form-field span-2<?= isset($errors['address']) ? ' has-error' : '' ?>">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address" class="form-control" maxlength="255" value="<?= $f('address') ?>">
                    <?= $fieldError('address') ?>
                </div>
                <div class="form-field<?= isset($errors['qualification']) ? ' has-error' : '' ?>">
                    <label for="qualification">Highest qualification</label>
                    <input type="text" id="qualification" name="qualification" class="form-control" maxlength="255" value="<?= $f('qualification') ?>" placeholder="e.g. MSc in Computer Science">
                    <?= $fieldError('qualification') ?>
                </div>
                <div class="form-field<?= isset($errors['specialization']) ? ' has-error' : '' ?>">
                    <label for="specialization">Specialisation</label>
                    <input type="text" id="specialization" name="specialization" class="form-control" maxlength="255" value="<?= $f('specialization') ?>" placeholder="e.g. Web development">
                    <?= $fieldError('specialization') ?>
                </div>
                <div class="form-actions span-2">
                    <a class="btn btn-ghost" href="<?= e(url('teacher/change_password.php')) ?>"><i class="fa-solid fa-key"></i> Change password</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                </div>
            </form>
        </div>
    </section>

    <div>
        <section class="card">
            <div class="card-body">
                <div class="person-cell mb-2">
                    <span class="avatar avatar-lg"><?= e(initials($me['fullname'])) ?></span>
                    <div>
                        <h3><?= e($me['fullname']) ?></h3>
                        <p class="text-muted"><?= e($me['specialization'] ?? 'Teacher') ?></p>
                    </div>
                </div>
                <dl class="kv-list">
                    <dt>Department</dt><dd><?= e($me['department_name'] ?? 'Not assigned') ?></dd>
                    <dt>Employment</dt><dd><?= e(ucwords(str_replace('_', ' ', (string) $me['employment_type']))) ?></dd>
                    <dt>Experience</dt><dd><?= $me['experience_years'] !== null ? (int) $me['experience_years'] . ' years' : '—' ?></dd>
                    <dt>Account</dt><dd><?= status_badge($me['status']) ?></dd>
                    <dt>Member since</dt><dd><?= e(format_date($me['created_at'])) ?></dd>
                    <dt>Last sign-in</dt><dd><?= e(format_datetime($me['last_login_at'])) ?></dd>
                </dl>
            </div>
        </section>

        <section class="card mt-4">
            <div class="card-header"><h2><i class="fa-solid fa-people-group"></i> My batches</h2></div>
            <?php if (!$batches): ?>
                <div class="empty-state"><i class="fa-solid fa-chalkboard-user"></i><p>You are not assigned to any batch yet.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($batches as $b): ?>
                        <div class="list-item">
                            <div>
                                <h4><?= e($b['batch_name']) ?></h4>
                                <p><?= e($b['course_name']) ?> · <?= e($b['term_name']) ?></p>
                            </div>
                            <?= status_badge($b['teaching_role'] === 'lead' ? 'info' : 'neutral', ucfirst($b['teaching_role'])) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require '../includes/layout_bottom.php'; ?>
