<?php
/**
 * Add course (Registrar / Super Admin).
 * New courses usually start as "draft" until batches and coordinators are set
 * up; coordinators are assigned on the Coordinators page.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$departments = AdminRepository::departments($conn);
$subjects = Db::all($conn, "SELECT subject_id, subject_name FROM subjects WHERE status = 'active' ORDER BY subject_name");
$errors = [];
$values = ['status' => 'draft', 'course_fee' => '0.00'];

if (is_post()) {
    $values = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST);
    $v = AdminRepository::validateCourse($conn, $_POST);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            $id = Db::insert(
                $conn,
                'INSERT INTO courses (course_code, course_name, description, department_id, subject_id, course_fee, duration_weeks, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                AdminRepository::courseParams()
            );
            AuditLog::record($conn, 'course_created', 'course', $id, 'Course ' . strtoupper(input('course_code')) . ' created');
            Flash::success('Course ' . strtoupper(input('course_code')) . ' created. Assign a coordinator on the Coordinators page.');
            redirect('admin/courses.php');
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'The course could not be saved.');
        }
    }
}

$pageTitle = 'Add Course';
$pageSubtitle = 'Add a course to the catalogue';
require '../includes/layout_top.php';
?>
<div class="page-actions mb-2">
    <a href="<?= e(url('admin/courses.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to courses</a>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger mb-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-book-medical"></i> Course details</h2></div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <?php require __DIR__ . '/includes/course_form.php'; ?>
            <div class="form-actions span-2">
                <a href="<?= e(url('admin/courses.php')) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Create course</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
