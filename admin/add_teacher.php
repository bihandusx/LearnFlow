<?php
/**
 * Add teacher (Registrar / Super Admin).
 *
 * Staff-created teachers skip the application/approval step: the account is
 * created active (AdminRepository::createTeacher sets the trusted-session flag
 * the database trigger checks) with a temporary password that must be changed
 * at first sign-in. Coordinators then assign the teacher to batches.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$departments = AdminRepository::departments($conn);
$errors = [];
$values = ['employment_type' => 'full_time'];

if (is_post()) {
    $values = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST);
    $v = AdminRepository::validateTeacher($conn, $_POST);

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            $result = AdminRepository::createTeacher($conn, [
                'fullname'         => input('fullname'),
                'email'            => input('email'),
                'phone'            => input('phone'),
                'address'          => input('address'),
                'qualification'    => input('qualification'),
                'specialization'   => input('specialization'),
                'department_id'    => input_int('department_id') ?: null,
                'experience_years' => input('experience_years'),
                'employment_type'  => input('employment_type'),
            ]);
            Notifier::send($conn, $result['user_id'], 'Welcome to LearnFlow', 'Your teacher account was created by the institute office. A coordinator will assign you to batches.');
            Flash::success('Teacher account created for ' . input('fullname') . '.');
            Flash::warning('Temporary password for ' . strtolower(input('email')) . ': ' . $result['password'] . ' — share it securely now; it will not be shown again.');
            redirect('admin/edit_teacher.php?id=' . $result['user_id']);
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'The teacher could not be created.');
        }
    }
}

$pageTitle = 'Add Teacher';
$pageSubtitle = 'Create an active teacher account';
require '../includes/layout_top.php';
?>
<div class="page-actions mb-2">
    <a href="<?= e(url('admin/teachers.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to teachers</a>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger mb-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-chalkboard-user"></i> Teacher details</h2></div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <?php require __DIR__ . '/includes/teacher_form.php'; ?>
            <p class="field-hint span-2"><i class="fa-solid fa-circle-info"></i> A temporary password is generated and shown once after saving. The teacher must change it at first sign-in.</p>
            <div class="form-actions span-2">
                <a href="<?= e(url('admin/teachers.php')) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Create teacher</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
