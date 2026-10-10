<?php
/**
 * Batches & Teachers (coordinator).
 *
 * A batch is one intake of a course in an academic term (e.g. "WAD-A").
 * Coordinators can, for the courses they are responsible for only:
 *  - create and edit batches (term, name, dates, capacity, status);
 *  - assign active teachers as lead or assistant (batch_teachers).
 *    A batch has at most one lead: a new lead demotes the previous one to
 *    assistant. The teacher is also linked to the course in teacher_courses
 *    because the session, assessment and resource triggers rely on it;
 *  - remove a teacher, unless the teacher still has active timetable slots
 *    in that batch (remove the slots first so no class is left without a teacher).
 * Teachers are notified about every assignment change.
 */
require __DIR__ . '/includes/bootstrap.php';

const BATCH_STATUSES = ['planned', 'active', 'completed', 'cancelled'];

$errors = [];
$editId = -1;            // -1 = no form with errors, 0 = create form, >0 = batch being edited
$courseFilter = input_int('course_id');
$batchFocus = input_int('batch_id');

if (is_post()) {
    $action = input('action');
    $batchId = input_int('batch_id');
    $back = 'coordinator/batches.php' . ($courseFilter ? '?course_id=' . $courseFilter : '');

    try {
        // Every action on an existing batch requires ownership of its course.
        if ($action !== 'create' && !CoordinatorRepository::ownsBatch($conn, $coordinatorId, $batchId)) {
            throw new RuntimeException('You can only manage batches of courses you coordinate.');
        }
        $batch = $batchId ? Db::one($conn, 'SELECT b.*, c.course_name FROM batches b JOIN courses c ON c.course_id = b.course_id WHERE b.batch_id = ?', [$batchId]) : null;

        if ($action === 'create' || $action === 'update') {
            $v = (new Validator($_POST))
                ->required('batch_name', 'Batch name')->max('batch_name', 120, 'Batch name')
                ->required('term_id', 'Academic term')
                ->required('start_date', 'Start date')->date('start_date', 'Start date')
                ->date('end_date', 'End date')
                ->numeric('max_students', 'Maximum students', 1, 1000)
                ->required('status', 'Status')->in('status', BATCH_STATUSES, 'Status');
            if ($action === 'create') {
                $v->required('course_id_new', 'Course')
                  ->check(CoordinatorRepository::ownsCourse($conn, $coordinatorId, input_int('course_id_new')), 'course_id_new', 'Choose one of your courses.');
            }
            $v->check((bool) Db::value($conn, "SELECT COUNT(*) FROM academic_terms WHERE term_id = ? AND status <> 'cancelled'", [input_int('term_id')]), 'term_id', 'Choose a valid academic term.');
            $v->check(input('end_date') === '' || input('end_date') >= input('start_date'), 'end_date', 'End date cannot be before the start date.');
            $targetCourse = $action === 'create' ? input_int('course_id_new') : (int) $batch['course_id'];
            $nameTaken = Db::value($conn, 'SELECT COUNT(*) FROM batches WHERE course_id = ? AND term_id = ? AND batch_name = ? AND batch_id <> ?', [$targetCourse, input_int('term_id'), input('batch_name'), $batchId]);
            $v->check(!$nameTaken, 'batch_name', 'This course already has a batch with this name in the selected term.');
            if ($action === 'update' && input('max_students') !== '') {
                $active = (int) Db::value($conn, "SELECT COUNT(*) FROM enrollments WHERE batch_id = ? AND enrollment_status IN ('Active', 'Pending')", [$batchId]);
                $v->check(input_int('max_students') >= $active, 'max_students', "The batch already has $active enrolled students.");
            }

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $action === 'create' ? 0 : $batchId;
            } else {
                $values = [input_int('term_id'), input('batch_name'), input('max_students') !== '' ? input_int('max_students') : null,
                           input('start_date'), input('end_date') ?: null, input('status')];
                if ($action === 'create') {
                    $newId = Db::insert($conn, 'INSERT INTO batches (term_id, batch_name, max_students, start_date, end_date, status, course_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, input_int('course_id_new')]);
                    AuditLog::record($conn, 'batch_created', 'batch', $newId, input('batch_name'));
                    Flash::success('Batch created. Now assign a lead teacher.');
                    redirect('coordinator/batches.php?batch_id=' . $newId . '#batch-' . $newId);
                }
                Db::exec($conn, 'UPDATE batches SET term_id = ?, batch_name = ?, max_students = ?, start_date = ?, end_date = ?, status = ? WHERE batch_id = ?', [...$values, $batchId]);
                AuditLog::record($conn, 'batch_updated', 'batch', $batchId, input('batch_name'));
                Flash::success('Batch updated.');
                redirect($back);
            }
        } elseif ($action === 'assign') {
            $teacherId = input_int('teacher_id');
            $role = input('teaching_role');
            if (in_array($batch['status'], ['completed', 'cancelled'], true)) {
                throw new RuntimeException('Teachers cannot be assigned to a ' . $batch['status'] . ' batch.');
            }
            CoordinatorRepository::assignTeacher($conn, $coordinatorId, $batchId, $teacherId, $role);
            AuditLog::record($conn, 'batch_teacher_assigned', 'batch', $batchId, "Teacher #$teacherId as $role");
            Notifier::send($conn, $teacherId, 'Batch assignment', 'You have been assigned to ' . $batch['batch_name'] . ' (' . $batch['course_name'] . ') as ' . $role . ' teacher.', 'teacher/courses.php');
            Flash::success('Teacher assigned as ' . $role . '.');
            redirect($back . '#batch-' . $batchId);
        } elseif ($action === 'remove_teacher') {
            $teacherId = input_int('teacher_id');
            $slots = (int) Db::value($conn, "SELECT COUNT(*) FROM timetable_slots WHERE batch_id = ? AND teacher_id = ? AND status = 'active'", [$batchId, $teacherId]);
            if ($slots) {
                throw new RuntimeException("This teacher still has $slots weekly timetable slot(s) in the batch. Remove them in Timetable first.");
            }
            Db::exec($conn, 'DELETE FROM batch_teachers WHERE batch_id = ? AND teacher_id = ?', [$batchId, $teacherId]);
            AuditLog::record($conn, 'batch_teacher_removed', 'batch', $batchId, "Teacher #$teacherId");
            Notifier::send($conn, $teacherId, 'Batch assignment removed', 'You are no longer assigned to ' . $batch['batch_name'] . ' (' . $batch['course_name'] . ').', 'teacher/courses.php');
            Flash::success('Teacher removed from the batch.');
            redirect($back . '#batch-' . $batchId);
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect($back);
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
        redirect($back);
    }
}

// ---- GET ----
$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$batches = CoordinatorRepository::batches($conn, $coordinatorId, $courseFilter);
$terms = CoordinatorRepository::terms($conn);
$teachers = CoordinatorRepository::activeTeachers($conn);

$in = CoordinatorRepository::in($myCourseIds);
$enrolled = array_column(Db::all(
    $conn,
    "SELECT e.batch_id, COUNT(*) AS n FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
      WHERE e.enrollment_status IN ('Active', 'Pending') AND b.course_id IN ($in) GROUP BY e.batch_id",
    $myCourseIds
), 'n', 'batch_id');
$slotCounts = array_column(Db::all(
    $conn,
    "SELECT s.batch_id, COUNT(*) AS n FROM timetable_slots s JOIN batches b ON b.batch_id = s.batch_id
      WHERE s.status = 'active' AND b.course_id IN ($in) GROUP BY s.batch_id",
    $myCourseIds
), 'n', 'batch_id');

$noLead = 0;
foreach ($batches as &$b) {
    $b['teachers'] = CoordinatorRepository::batchTeachers($conn, (int) $b['batch_id']);
    $b['has_lead'] = in_array('lead', array_column($b['teachers'], 'teaching_role'), true);
    if (!$b['has_lead'] && in_array($b['status'], ['planned', 'active'], true)) {
        $noLead++;
    }
}
unset($b);

$pageTitle = 'Batches & Teachers';
$pageSubtitle = 'Create batches for your courses and assign their teachers';
require '../includes/layout_top.php';

/** Batch fields shared by the create and edit forms. */
$batchFields = static function (?array $b, array $errors, bool $useOld) use ($terms) {
    $val = static fn (string $key, string $default = '') => $useOld ? old($key, $default) : e($b[$key] ?? $default);
    $sel = static fn (string $key, $default = '') => (string) ($useOld ? ($_POST[$key] ?? $default) : ($b[$key] ?? $default));
    $err = static fn (string $key) => isset($errors[$key]) ? '<div class="field-error">' . e($errors[$key]) . '</div>' : '';
    $cls = static fn (string $key) => isset($errors[$key]) ? ' has-error' : '';
    ?>
    <div class="form-field<?= $cls('batch_name') ?>">
        <label>Batch name <span class="req">*</span></label>
        <input type="text" name="batch_name" class="form-control" maxlength="120" required value="<?= $val('batch_name') ?>" placeholder="e.g. WAD-C (Evening)">
        <?= $err('batch_name') ?>
    </div>
    <div class="form-field<?= $cls('term_id') ?>">
        <label>Academic term <span class="req">*</span></label>
        <select name="term_id" class="form-control" required>
            <option value="">Choose a term</option>
            <?php foreach ($terms as $t): ?>
                <option value="<?= (int) $t['term_id'] ?>" <?= $sel('term_id') === (string) $t['term_id'] ? 'selected' : '' ?>><?= e($t['term_name'] . ' (' . $t['status'] . ')') ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('term_id') ?>
    </div>
    <div class="form-field<?= $cls('start_date') ?>">
        <label>Start date <span class="req">*</span></label>
        <input type="date" name="start_date" class="form-control" required value="<?= $val('start_date') ?>">
        <?= $err('start_date') ?>
    </div>
    <div class="form-field<?= $cls('end_date') ?>">
        <label>End date</label>
        <input type="date" name="end_date" class="form-control" value="<?= $val('end_date') ?>">
        <?= $err('end_date') ?>
    </div>
    <div class="form-field<?= $cls('max_students') ?>">
        <label>Maximum students</label>
        <input type="number" name="max_students" class="form-control" min="1" max="1000" value="<?= $val('max_students', '30') ?>">
        <?= $err('max_students') ?>
    </div>
    <div class="form-field<?= $cls('status') ?>">
        <label>Status</label>
        <select name="status" class="form-control">
            <?php foreach (BATCH_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $sel('status', 'planned') === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
};
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-people-group"></i></span>
        <div class="stat-body"><div class="stat-label">Batches</div><div class="stat-value"><?= count($batches) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-play"></i></span>
        <div class="stat-body"><div class="stat-label">Active</div><div class="stat-value"><?= count(array_filter($batches, static fn ($b) => $b['status'] === 'active')) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-slash"></i></span>
        <div class="stat-body"><div class="stat-label">Without lead teacher</div><div class="stat-value"><?= $noLead ?></div></div>
    </div>
</div>

<div class="grid-2 mt-4 layout-main-side">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-people-group"></i> Batches</h2>
            <form method="get" class="filter-form" data-auto-submit>
                <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                    <option value="">All my courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <?php if (!$batches): ?>
            <div class="empty-state"><i class="fa-solid fa-people-group"></i><h3>No batches</h3><p>Create the first batch with the form.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($batches as $b): ?>
                    <?php
                    $id = (int) $b['batch_id'];
                    $open = in_array($b['status'], ['planned', 'active'], true);
                    $assignedIds = array_map('intval', array_column($b['teachers'], 'teacher_id'));
                    ?>
                    <div class="list-item<?= $batchFocus === $id ? ' is-focused' : '' ?>" id="batch-<?= $id ?>">
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($b['batch_name']) ?></h4>
                                <?= status_badge($b['status']) ?>
                                <?php if (!$b['has_lead'] && $open): ?><?= status_badge('danger', 'No lead teacher') ?><?php endif; ?>
                            </div>
                            <p>
                                <?= e($b['course_code'] . ' · ' . $b['course_name']) ?> · <?= e($b['term_name']) ?>
                                · <?= e(format_date($b['start_date'])) ?> – <?= e(format_date($b['end_date'])) ?>
                            </p>
                            <p>
                                <i class="fa-solid fa-user-graduate"></i> <?= (int) ($enrolled[$id] ?? 0) ?><?= $b['max_students'] ? ' / ' . (int) $b['max_students'] : '' ?> students
                                · <i class="fa-solid fa-calendar-week"></i> <?= (int) ($slotCounts[$id] ?? 0) ?> weekly slots
                                · <a href="<?= e(url('coordinator/timetable.php', ['batch_id' => $id])) ?>">Timetable</a>
                            </p>

                            <div class="teacher-chips mt-1">
                                <?php if (!$b['teachers']): ?>
                                    <span class="text-xs text-muted">No teachers assigned yet.</span>
                                <?php endif; ?>
                                <?php foreach ($b['teachers'] as $t): ?>
                                    <span class="chip<?= $t['teaching_role'] === 'lead' ? ' chip-lead' : '' ?>">
                                        <i class="fa-solid <?= $t['teaching_role'] === 'lead' ? 'fa-star' : 'fa-user' ?>"></i>
                                        <?= e($t['fullname']) ?> · <?= e(ucfirst($t['teaching_role'])) ?>
                                        <form method="post" class="inline-form">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="remove_teacher">
                                            <input type="hidden" name="batch_id" value="<?= $id ?>">
                                            <input type="hidden" name="teacher_id" value="<?= (int) $t['teacher_id'] ?>">
                                            <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                            <button type="submit" class="chip-remove" aria-label="Remove <?= e($t['fullname']) ?>" data-confirm="Remove <?= e($t['fullname']) ?> from <?= e($b['batch_name']) ?>?"><i class="fa-solid fa-xmark"></i></button>
                                        </form>
                                    </span>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($open): ?>
                                <details class="disclosure mt-2"<?= $batchFocus === $id && !$b['has_lead'] ? ' open' : '' ?>>
                                    <summary><i class="fa-solid fa-user-plus"></i> Assign teacher</summary>
                                    <div class="disclosure-body">
                                        <form method="post" class="form-grid cols-3">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="assign">
                                            <input type="hidden" name="batch_id" value="<?= $id ?>">
                                            <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                            <div class="form-field">
                                                <label>Teacher</label>
                                                <select name="teacher_id" class="form-control" required>
                                                    <?php foreach ($teachers as $t): ?>
                                                        <option value="<?= (int) $t['user_id'] ?>"><?= e($t['fullname']) ?><?= in_array((int) $t['user_id'], $assignedIds, true) ? ' (assigned)' : '' ?><?= $t['department_name'] ? ' · ' . e($t['department_name']) : '' ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="form-field">
                                                <label>Role</label>
                                                <select name="teaching_role" class="form-control">
                                                    <option value="lead" <?= $b['has_lead'] ? '' : 'selected' ?>>Lead teacher</option>
                                                    <option value="assistant" <?= $b['has_lead'] ? 'selected' : '' ?>>Assistant</option>
                                                </select>
                                            </div>
                                            <div class="form-field form-field-end">
                                                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-user-plus"></i> Assign</button>
                                            </div>
                                        </form>
                                        <p class="field-hint mt-1">Only active teachers are listed. A new lead replaces the current lead, who becomes an assistant.</p>
                                    </div>
                                </details>
                            <?php endif; ?>

                            <details class="disclosure mt-2"<?= $editId === $id ? ' open' : '' ?>>
                                <summary><i class="fa-solid fa-pen"></i> Edit batch</summary>
                                <div class="disclosure-body">
                                    <form method="post" class="form-grid" novalidate>
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="batch_id" value="<?= $id ?>">
                                        <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                        <?php $batchFields($b, $editId === $id ? $errors : [], $editId === $id); ?>
                                        <div class="form-actions span-2">
                                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-plus"></i> New batch</h2></div>
        <div class="card-body">
            <?php if (!$courses): ?>
                <div class="empty-state"><i class="fa-solid fa-book"></i><p>You are not responsible for any course yet.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="form-field span-2<?= isset($errors['course_id_new']) && $editId === 0 ? ' has-error' : '' ?>">
                        <label>Course <span class="req">*</span></label>
                        <select name="course_id_new" class="form-control" required>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int) $c['course_id'] ?>" <?= (int) ($_POST['course_id_new'] ?? $courseFilter) === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['course_id_new']) && $editId === 0): ?><div class="field-error"><?= e($errors['course_id_new']) ?></div><?php endif; ?>
                    </div>
                    <?php $batchFields(null, $editId === 0 ? $errors : [], $editId === 0); ?>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create batch</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
