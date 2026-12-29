<?php
/**
 * Edit course (Registrar / Super Admin).
 *   GET admin/edit_course.php?id={course_id}
 *
 * Changing the fee only affects what is still outstanding: the outstanding
 * amount is always course_fee minus payments already made (vw_outstanding_course_fees).
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$id = input_int('id');
$course = Db::one($conn, 'SELECT * FROM courses WHERE course_id = ?', [$id]);
if (!$course) {
    abort(404, 'Course not found.');
}

$departments = AdminRepository::departments($conn, false);
$subjects = Db::all($conn, 'SELECT subject_id, subject_name FROM subjects ORDER BY subject_name');
$errors = [];
$values = $course;

if (is_post()) {
    $values = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST);
    $v = AdminRepository::validateCourse($conn, $_POST, $id);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            Db::exec(
                $conn,
                'UPDATE courses SET course_code = ?, course_name = ?, description = ?, department_id = ?, subject_id = ?,
                        course_fee = ?, duration_weeks = ?, status = ?
                  WHERE course_id = ?',
                array_merge(AdminRepository::courseParams(), [$id])
            );
            $feeNote = (float) input('course_fee') !== (float) $course['course_fee'] ? ' (fee ' . money($course['course_fee']) . ' -> ' . money(input('course_fee')) . ')' : '';
            AuditLog::record($conn, 'course_updated', 'course', $id, 'Course ' . strtoupper(input('course_code')) . ' updated' . $feeNote);
            Flash::success('Course saved.');
            redirect('admin/courses.php');
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'The course could not be saved.');
        }
    }
}

$batches = Db::all(
    $conn,
    "SELECT b.batch_name, b.status, b.start_date, b.end_date, b.max_students, t.term_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = b.batch_id AND e.enrollment_status IN ('Pending', 'Active')) AS students
       FROM batches b
       LEFT JOIN academic_terms t ON t.term_id = b.term_id
      WHERE b.course_id = ?
      ORDER BY b.start_date DESC",
    [$id]
);
$coordinators = Db::all(
    $conn,
    'SELECT u.fullname, u.email, a.is_lead FROM course_coordinator_assignments a JOIN user_accounts u ON u.user_id = a.coordinator_id
      WHERE a.course_id = ? ORDER BY a.is_lead DESC, u.fullname',
    [$id]
);

$pageTitle = 'Edit ' . $course['course_code'];
$pageSubtitle = $course['course_name'];
require '../includes/layout_top.php';
?>
<div class="page-actions mb-2">
    <a href="<?= e(url('admin/courses.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to courses</a>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger mb-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-pen"></i> Course details</h2><?= status_badge($course['status']) ?></div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <?php require __DIR__ . '/includes/course_form.php'; ?>
            <div class="form-actions span-2">
                <a href="<?= e(url('admin/courses.php')) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
            </div>
        </form>
    </div>
</section>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-people-group"></i> Batches</h2></div>
        <?php if (!$batches): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-plus"></i><p>No batches yet. Coordinators create batches for each academic term.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($batches as $b): ?>
                    <div class="list-item">
                        <div>
                            <h4><?= e($b['batch_name']) ?></h4>
                            <p><?= e($b['term_name'] ?? '') ?> · <?= e(format_date($b['start_date'])) ?> – <?= e(format_date($b['end_date'])) ?> · <?= (int) $b['students'] ?>/<?= e($b['max_students'] ?? '∞') ?> students</p>
                        </div>
                        <?= status_badge($b['status']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-user-tie"></i> Coordinators</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/coordinators.php')) ?>">Manage</a>
        </div>
        <?php if (!$coordinators): ?>
            <div class="empty-state"><i class="fa-solid fa-user-slash"></i><p>No coordinator assigned yet.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($coordinators as $c): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="avatar"><?= e(initials($c['fullname'])) ?></span>
                            <div><h4><?= e($c['fullname']) ?></h4><p><?= e($c['email']) ?></p></div>
                        </div>
                        <?= $c['is_lead'] ? status_badge('success', 'Lead') : status_badge('neutral', 'Co-coordinator') ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
