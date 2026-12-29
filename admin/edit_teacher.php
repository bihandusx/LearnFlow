<?php
/**
 * Edit teacher (Registrar / Super Admin).
 *   GET admin/edit_teacher.php?id={user_id}
 *
 * POST actions: save (account + teaching profile), password (new temporary
 * password, shown once), status (suspend / re-activate).
 * Batch assignments are read-only here; coordinators manage them.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$id = input_int('id');
$teacher = Db::one(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.address, u.status, u.must_change_password, u.created_at, u.last_login_at,
            t.qualification, t.specialization, t.department_id, t.experience_years, t.employment_type
       FROM user_accounts u JOIN teachers t ON t.teacher_id = u.user_id
      WHERE u.user_id = ? AND u.role = 'Teacher'",
    [$id]
);
if (!$teacher) {
    abort(404, 'Teacher not found.');
}
if ($teacher['status'] === 'pending') {
    Flash::info('This teacher application is still awaiting approval.');
    redirect('admin/approvals.php');
}

$self = 'admin/edit_teacher.php?id=' . $id;
$errors = [];
$values = $teacher;

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'save') {
            $values = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST);
            $v = AdminRepository::validateTeacher($conn, $_POST, $id);
            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                Db::transaction($conn, function () use ($conn, $id) {
                    Db::exec(
                        $conn,
                        'UPDATE user_accounts SET fullname = ?, email = ?, phone = ?, address = ? WHERE user_id = ?',
                        [input('fullname'), strtolower(input('email')), input('phone') ?: null, input('address') ?: null, $id]
                    );
                    Db::exec(
                        $conn,
                        'UPDATE teachers SET qualification = ?, specialization = ?, department_id = ?, experience_years = ?, employment_type = ? WHERE teacher_id = ?',
                        [
                            input('qualification'),
                            input('specialization') ?: null,
                            input_int('department_id') ?: null,
                            input('experience_years') !== '' ? input_int('experience_years') : null,
                            input('employment_type'),
                            $id,
                        ]
                    );
                });
                AuditLog::record($conn, 'teacher_updated', 'teacher', $id, 'Teacher profile updated for ' . strtolower(input('email')));
                Flash::success('Teacher details saved.');
                redirect($self);
            }
        } elseif ($action === 'password') {
            $password = AdminRepository::resetPassword($conn, $id, 'Teacher');
            Flash::warning('New temporary password for ' . $teacher['email'] . ': ' . $password . ' — share it securely now; it will not be shown again.');
            redirect($self);
        } elseif ($action === 'status') {
            AdminRepository::setStatus($conn, $id, 'Teacher', input('status'));
            Flash::success(input('status') === 'suspended' ? 'Teacher suspended.' : 'Teacher re-activated.');
            redirect($self);
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect($self);
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect($self);
    }
}

$batches = Db::all(
    $conn,
    "SELECT b.batch_name, b.status, b.start_date, b.end_date, c.course_code, c.course_name, bt.teaching_role,
            (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = b.batch_id AND e.enrollment_status = 'Active') AS students
       FROM batch_teachers bt
       JOIN batches b ON b.batch_id = bt.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE bt.teacher_id = ?
      ORDER BY FIELD(b.status, 'active', 'planned', 'completed', 'cancelled'), b.start_date DESC",
    [$id]
);
$departments = AdminRepository::departments($conn, false);

$pageTitle = $teacher['fullname'];
$pageSubtitle = 'Teacher profile';
require '../includes/layout_top.php';
?>
<div class="page-actions mb-2">
    <a href="<?= e(url('admin/teachers.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to teachers</a>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-id-card"></i> Account</h2><?= status_badge($teacher['status']) ?></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Email</dt><dd><?= e($teacher['email']) ?></dd>
                <dt>Joined</dt><dd><?= e(format_date($teacher['created_at'])) ?></dd>
                <dt>Last sign-in</dt><dd><?= $teacher['last_login_at'] ? e(format_datetime($teacher['last_login_at'])) : 'Never' ?></dd>
                <dt>Password</dt><dd><?= $teacher['must_change_password'] ? status_badge('warning', 'Temporary — must change') : status_badge('success', 'Set by teacher') ?></dd>
            </dl>
            <div class="form-actions">
                <form method="post">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="password">
                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Issue a new temporary password for <?= e($teacher['fullname']) ?>?"><i class="fa-solid fa-key"></i> Reset password</button>
                </form>
                <form method="post">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="status">
                    <?php if ($teacher['status'] === 'active'): ?>
                        <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend this teacher? They will be signed out immediately."><i class="fa-solid fa-user-lock"></i> Suspend</button>
                    <?php else: ?>
                        <button type="submit" name="status" value="active" class="btn btn-success btn-sm"><i class="fa-solid fa-user-check"></i> Activate</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-people-group"></i> Batches taught</h2></div>
        <?php if (!$batches): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><p>Not assigned to any batch yet. Coordinators assign teachers to batches.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($batches as $b): ?>
                    <div class="list-item">
                        <div>
                            <h4><?= e($b['course_code'] . ' — ' . $b['batch_name']) ?></h4>
                            <p><?= e(ucfirst($b['teaching_role'])) ?> teacher · <?= (int) $b['students'] ?> active students · <?= e(format_date($b['start_date'])) ?> – <?= e(format_date($b['end_date'])) ?></p>
                        </div>
                        <?= status_badge($b['status']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-user-pen"></i> Edit details</h2></div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <?php require __DIR__ . '/includes/teacher_form.php'; ?>
            <div class="form-actions span-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
