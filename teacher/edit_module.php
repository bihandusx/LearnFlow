<?php
/**
 * Edit a module of one of my courses. Modules of courses I do not teach
 * return 404. The course itself cannot be changed.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$module = TeacherRepository::module($conn, $me, input_int('id'));
if (!$module) {
    abort(404, 'This module does not exist or belongs to a course you do not teach.');
}

$moduleId = (int) $module['module_id'];
$courses = TeacherRepository::courses($conn, $me);
$errors = [];
$values = [
    'course_id'    => (int) $module['course_id'],
    'module_name'  => is_post() ? input('module_name') : $module['module_name'],
    'module_order' => is_post() ? input('module_order') : $module['module_order'],
    'description'  => is_post() ? input('description') : (string) $module['description'],
];

if (is_post()) {
    $errors = TeacherRepository::validateModule($conn, $_POST, (int) $module['course_id'], $moduleId);
    if (!$errors) {
        try {
            Db::exec(
                $conn,
                'UPDATE modules SET module_name = ?, module_order = ?, description = ? WHERE module_id = ?',
                [$values['module_name'], (int) $values['module_order'], $values['description'] !== '' ? $values['description'] : null, $moduleId]
            );
            AuditLog::record($conn, 'module_updated', 'module', $moduleId, 'Updated module "' . $values['module_name'] . '"');
            Flash::success('Module updated.');
            redirect('teacher/modules.php?course_id=' . (int) $module['course_id']);
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e);
        }
    }
}

$courseLocked = true;
$pageTitle = 'Edit Module';
$pageSubtitle = $module['course_name'] . ' — ' . $module['module_name'];
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card form-card">
    <div class="card-header"><h2><i class="fa-solid fa-pen"></i> Module details</h2></div>
    <div class="card-body">
        <?php require __DIR__ . '/includes/module_form.php'; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
