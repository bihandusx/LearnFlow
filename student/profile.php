<?php
/**
 * My profile (student).
 *   GET                  personal, academic and guardian details
 *   POST update_profile  update phone, address and guardian details
 * Identity fields (name, email, NIC, date of birth) are maintained by the
 * institute. The emergency contact is shown read-only; parents maintain it.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$errors = [];

if (is_post() && isset($_POST['update_profile'])) {
    $v = (new Validator($_POST))
        ->phone('phone')->max('phone', 30, 'Phone number')
        ->max('address', 255, 'Address')
        ->max('guardian_name', 150, 'Guardian name')
        ->phone('guardian_phone', 'Guardian phone')->max('guardian_phone', 30, 'Guardian phone');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $nullable = static fn (string $key) => input($key) !== '' ? input($key) : null;
        try {
            Db::transaction($conn, function () use ($conn, $studentId, $nullable) {
                Db::exec($conn, "UPDATE user_accounts SET phone = ?, address = ? WHERE user_id = ? AND role = 'Student'",
                    [$nullable('phone'), $nullable('address'), $studentId]);
                Db::exec($conn, 'UPDATE students SET guardian_name = ?, guardian_phone = ? WHERE student_id = ?',
                    [$nullable('guardian_name'), $nullable('guardian_phone'), $studentId]);
            });
            AuditLog::record($conn, 'profile_updated', 'student', $studentId, 'Student updated contact and guardian details');
            Flash::success('Your profile has been updated.');
            redirect('student/profile.php');
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'Your profile could not be updated. Please try again.');
        }
    }
}

$profile = Db::one($conn, "
    SELECT u.fullname, u.email, u.phone, u.address, u.status, u.created_at, u.last_login_at,
           s.registration_no, s.nic, s.date_of_birth, s.gender, s.guardian_name, s.guardian_phone,
           pc.course_name AS preferred_course,
           (SELECT MIN(e.enrollment_date) FROM enrollments e WHERE e.student_id = s.student_id) AS first_enrolled
      FROM user_accounts u
      JOIN students s ON s.student_id = u.user_id
      LEFT JOIN courses pc ON pc.course_id = s.preferred_course_id
     WHERE u.user_id = ? AND u.role = 'Student'", [$studentId]);
if (!$profile) {
    abort(404, 'Student record not found.');
}

$nic = Crypto::decrypt($profile['nic']);
$maskedNic = $nic ? str_repeat('*', max(0, strlen($nic) - 4)) . substr($nic, -4) : null;

$enrolment = Db::one($conn, "
    SELECT SUM(enrollment_status = 'Active') AS active, SUM(enrollment_status = 'Completed') AS completed, SUM(enrollment_status = 'Pending') AS pending
      FROM enrollments WHERE student_id = ?", [$studentId]);

$contact = EmergencyContactRepository::find($conn, $studentId);
$genders = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say'];
$value = static fn (string $key) => is_post() ? old($key) : e($profile[$key] ?? '');
$fieldError = static fn (string $key) => isset($errors[$key]) ? '<div class="field-error">' . e($errors[$key]) . '</div>' : '';
$show = static fn ($v) => $v !== null && $v !== '' ? e($v) : '<span class="text-muted">Not provided</span>';

$pageTitle = 'My Profile';
$pageSubtitle = 'Your personal, academic and contact details';
require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-body profile-summary">
        <span class="avatar avatar-lg"><?= e(initials($profile['fullname'])) ?></span>
        <div class="flex-1">
            <h2><?= e($profile['fullname']) ?></h2>
            <div class="meta-row">
                <span><i class="fa-solid fa-id-card"></i> <?= e($profile['registration_no']) ?></span>
                <span><i class="fa-solid fa-envelope"></i> <?= e($profile['email']) ?></span>
                <span><i class="fa-solid fa-calendar"></i> Joined <?= e(format_date($profile['created_at'])) ?></span>
            </div>
        </div>
        <?= status_badge($profile['status']) ?>
    </div>
</section>

<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Active courses</div><div class="stat-value"><?= (int) ($enrolment['active'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-graduation-cap"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= (int) ($enrolment['completed'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Pending</div><div class="stat-value"><?= (int) ($enrolment['pending'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-calendar-check"></i></span>
        <div class="stat-body"><div class="stat-label">First enrolled</div><div class="stat-value stat-value-sm"><?= $profile['first_enrolled'] ? e(format_date($profile['first_enrolled'])) : '-' ?></div></div>
    </div>
</div>

<div class="grid-2 align-start">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user"></i> Personal details</h2></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Full name</dt><dd><?= e($profile['fullname']) ?></dd>
                <dt>Registration no</dt><dd><?= e($profile['registration_no']) ?></dd>
                <dt>Email</dt><dd><?= e($profile['email']) ?></dd>
                <dt>NIC</dt><dd><?= $show($maskedNic) ?></dd>
                <dt>Date of birth</dt><dd><?= $profile['date_of_birth'] ? e(format_date($profile['date_of_birth'])) : $show(null) ?></dd>
                <dt>Gender</dt><dd><?= $show($genders[$profile['gender']] ?? null) ?></dd>
                <dt>Preferred course</dt><dd><?= $show($profile['preferred_course']) ?></dd>
                <dt>Last login</dt><dd><?= $profile['last_login_at'] ? e(format_datetime($profile['last_login_at'])) : $show(null) ?></dd>
            </dl>
            <p class="text-xs text-muted mt-2"><i class="fa-solid fa-lock"></i> Contact the institute office to correct your name, email, NIC or date of birth.</p>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i> Contact &amp; guardian</h2></div>
        <div class="card-body">
            <?php if (isset($errors['form'])): ?>
                <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
            <?php endif; ?>
            <form method="post" action="<?= e(url('student/profile.php')) ?>" novalidate>
                <?= Csrf::field() ?>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="phone">Phone</label>
                        <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $value('phone') ?>" placeholder="07X XXX XXXX">
                        <?= $fieldError('phone') ?>
                    </div>
                    <div class="form-field">
                        <label for="guardian_phone">Guardian phone</label>
                        <input type="tel" id="guardian_phone" name="guardian_phone" class="form-control" maxlength="30" value="<?= $value('guardian_phone') ?>">
                        <?= $fieldError('guardian_phone') ?>
                    </div>
                    <div class="form-field full">
                        <label for="guardian_name">Guardian name</label>
                        <input type="text" id="guardian_name" name="guardian_name" class="form-control" maxlength="150" value="<?= $value('guardian_name') ?>">
                        <?= $fieldError('guardian_name') ?>
                    </div>
                    <div class="form-field full">
                        <label for="address">Address</label>
                        <textarea id="address" name="address" class="form-control" rows="3" maxlength="255"><?= $value('address') ?></textarea>
                        <?= $fieldError('address') ?>
                    </div>
                </div>
                <div class="form-actions">
                    <a href="<?= e(url('student/change_password.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-key"></i> Change password</a>
                    <button type="submit" name="update_profile" value="1" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                </div>
            </form>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-truck-medical"></i> Emergency contact</h2>
        <span class="text-muted text-sm">Maintained by your parent</span>
    </div>
    <?php if (!$contact): ?>
        <div class="empty-state">
            <i class="fa-solid fa-truck-medical"></i>
            <h3>No emergency contact on file</h3>
            <p>Ask your parent to add emergency contact details from the parent portal.</p>
        </div>
    <?php else: ?>
        <div class="card-body">
            <div class="grid-2">
                <dl class="kv-list">
                    <dt>Primary contact</dt><dd><?= $show($contact['primary_name']) ?></dd>
                    <dt>Relationship</dt><dd><?= $show($contact['primary_relationship']) ?></dd>
                    <dt>Phone</dt><dd><?= $show($contact['primary_phone']) ?></dd>
                    <dt>Alternate phone</dt><dd><?= $show($contact['primary_alt_phone']) ?></dd>
                    <dt>Secondary contact</dt><dd><?= $show($contact['secondary_name']) ?></dd>
                    <dt>Relationship</dt><dd><?= $show($contact['secondary_relationship']) ?></dd>
                    <dt>Phone</dt><dd><?= $show($contact['secondary_phone']) ?></dd>
                </dl>
                <dl class="kv-list">
                    <dt>Blood group</dt><dd><?= $show($contact['blood_group']) ?></dd>
                    <dt>Family doctor</dt><dd><?= $show($contact['family_doctor_contact']) ?></dd>
                    <dt>Allergies</dt><dd><?= $show($contact['allergies']) ?></dd>
                    <dt>Medical conditions</dt><dd><?= $show($contact['medical_conditions']) ?></dd>
                </dl>
            </div>
            <p class="text-xs text-muted mt-2">
                <i class="fa-solid fa-circle-info"></i>
                Your parent keeps these details up to date. Last updated <?= $contact['updated_at'] ? e(format_datetime($contact['updated_at'])) : 'unknown' ?><?= $contact['updated_by_name'] ? ' by ' . e($contact['updated_by_name']) : '' ?>.
            </p>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
