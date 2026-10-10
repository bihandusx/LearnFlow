<?php
/**
 * Course modules (teacher).
 *
 * Modules belong to a course (modules.course_id). A teacher may manage the
 * modules of every course in which they teach at least one batch.
 *
 * Deleting is a POST action on this page. A module that still has learning
 * resources cannot be deleted, because the database would cascade-delete the
 * resources (and the students' progress on them); remove the resources first.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$courseId = input_int('course_id');

if (is_post()) {
    if (input('action') === 'delete') {
        $module = TeacherRepository::module($conn, $me, input_int('module_id'));
        if (!$module) {
            Flash::error('Module not found.');
        } elseif ((int) Db::value($conn, 'SELECT COUNT(*) FROM learning_resources WHERE module_id = ?', [(int) $module['module_id']]) > 0) {
            Flash::error('"' . $module['module_name'] . '" still has learning resources. Delete or move them before deleting the module.');
        } else {
            try {
                Db::exec($conn, 'DELETE FROM modules WHERE module_id = ?', [(int) $module['module_id']]);
                AuditLog::record($conn, 'module_deleted', 'module', (int) $module['module_id'], 'Deleted module "' . $module['module_name'] . '" of ' . $module['course_name']);
                Flash::success('Module deleted.');
            } catch (Throwable $e) {
                Flash::error(Db::friendlyError($e));
            }
        }
    }
    redirect('teacher/modules.php' . ($courseId ? '?course_id=' . $courseId : ''));
}

$courses = TeacherRepository::courses($conn, $me);
if ($courseId && !TeacherRepository::teachesCourse($conn, $me, $courseId)) {
    $courseId = 0;
}
$modules = TeacherRepository::modules($conn, $me, $courseId);

$byCourse = [];
foreach ($modules as $m) {
    $byCourse[(int) $m['course_id']]['course'] = ($m['course_code'] ? $m['course_code'] . ' — ' : '') . $m['course_name'];
    $byCourse[(int) $m['course_id']]['modules'][] = $m;
}

$pageTitle = 'Modules';
$pageSubtitle = 'Organise the courses you teach into ordered modules';
require '../includes/layout_top.php';
?>
<div class="toolbar">
    <form method="get" class="filter-form" data-auto-submit>
        <select name="course_id" class="form-control" aria-label="Course">
            <option value="0">All my courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int) $c['course_id'] ?>" <?= $courseId === (int) $c['course_id'] ? 'selected' : '' ?>><?= e(($c['course_code'] ? $c['course_code'] . ' — ' : '') . $c['course_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-ghost btn-sm">Filter</button></noscript>
    </form>
    <?php if ($courses): ?>
        <a class="btn btn-primary" href="<?= e(url('teacher/add_module.php', $courseId ? ['course_id' => $courseId] : [])) ?>"><i class="fa-solid fa-plus"></i> Add module</a>
    <?php endif; ?>
</div>

<?php if (!$courses): ?>
    <section class="card">
        <div class="empty-state"><i class="fa-solid fa-layer-group"></i><h3>No courses yet</h3><p>You can manage modules once you are assigned to a batch.</p></div>
    </section>
<?php elseif (!$byCourse): ?>
    <section class="card">
        <div class="empty-state">
            <i class="fa-solid fa-layer-group"></i>
            <h3>No modules yet</h3>
            <p>Split the course into modules so resources and recordings can be organised.</p>
            <a class="btn btn-primary" href="<?= e(url('teacher/add_module.php', $courseId ? ['course_id' => $courseId] : [])) ?>"><i class="fa-solid fa-plus"></i> Add the first module</a>
        </div>
    </section>
<?php endif; ?>

<?php foreach ($byCourse as $cid => $group): ?>
    <section class="card mb-3">
        <div class="card-header">
            <h2><i class="fa-solid fa-book-open"></i> <?= e($group['course']) ?></h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/add_module.php', ['course_id' => $cid])) ?>"><i class="fa-solid fa-plus"></i> Add</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>#</th><th>Module</th><th>Resources</th><th class="actions">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($group['modules'] as $m): ?>
                    <tr>
                        <td class="cell-main"><?= (int) $m['module_order'] ?></td>
                        <td>
                            <div class="cell-main"><?= e($m['module_name']) ?></div>
                            <?php if ($m['description']): ?><span class="cell-sub"><?= e(mb_strimwidth($m['description'], 0, 140, '…')) ?></span><?php endif; ?>
                        </td>
                        <td><?= (int) $m['resource_count'] ?> <span class="cell-sub"><?= (int) $m['approved_count'] ?> approved</span></td>
                        <td class="actions">
                            <div class="action-group">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/edit_module.php', ['id' => (int) $m['module_id']])) ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="module_id" value="<?= (int) $m['module_id'] ?>">
                                    <input type="hidden" name="course_id" value="<?= (int) $courseId ?>">
                                    <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the module <?= e($m['module_name']) ?>?"><i class="fa-solid fa-trash"></i> Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>
<?php require '../includes/layout_bottom.php'; ?>
