<?php
/**
 * Add a module to one of my courses (a course in which I teach a batch).
 * The position defaults to the next free number in the course.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$courses = TeacherRepository::courses($conn, $me);
$errors = [];

$courseId = input_int('course_id');
$values = [
    'course_id'    => $courseId,
    'module_name'  => input('module_name'),
    'module_order' => input('module_order'),
    'description'  => input('description'),
];

if (is_post()) {
    if (!TeacherRepository::teachesCourse($conn, $me, $courseId)) {
        $errors['course_id'] = 'Choose one of the courses you teach.';
    } else {
        $errors = TeacherRepository::validateModule($conn, $_POST, $courseId);
    }

    if (!$errors) {
        try {
            $id = Db::insert(
                $conn,
                'INSERT INTO modules (course_id, module_name, module_order, description) VALUES (?, ?, ?, ?)',
                [$courseId, $values['module_name'], (int) $values['module_order'], $values['description'] !== '' ? $values['description'] : null]
            );
            AuditLog::record($conn, 'module_created', 'module', $id, 'Created module "' . $values['module_name'] . '"');
            Flash::success('Module "' . $values['module_name'] . '" added.');
            redirect('teacher/modules.php?course_id=' . $courseId);
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e);
        }
    }
} elseif ($courseId && TeacherRepository::teachesCourse($conn, $me, $courseId)) {
    $values['module_order'] = (int) Db::value($conn, 'SELECT COALESCE(MAX(module_order), 0) + 1 FROM modules WHERE course_id = ?', [$courseId]);
} else {
    $values['course_id'] = count($courses) === 1 ? (int) $courses[0]['course_id'] : 0;
    $values['module_order'] = 1;
}

$courseLocked = false;
$pageTitle = 'Add Module';
$pageSubtitle = 'Create a new module for one of your courses';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card form-card">
    <div class="card-header"><h2><i class="fa-solid fa-layer-group"></i> Module details</h2></div>
    <div class="card-body">
        <?php if (!$courses): ?>
            <div class="empty-state"><i class="fa-solid fa-book"></i><h3>No courses</h3><p>You can add modules once you are assigned to a batch.</p></div>
        <?php else: ?>
            <?php require __DIR__ . '/includes/module_form.php'; ?>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
