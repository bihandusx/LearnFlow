<?php
/**
 * Course details (coordinator) - read-only overview of one course in scope:
 * general information, modules, batches with their teachers, learning
 * outcomes and the coordinators responsible for it.
 * Courses outside the coordinator's scope return 404 (no information leak).
 */
require __DIR__ . '/includes/bootstrap.php';

$courseId = input_int('id');
if (!CoordinatorRepository::ownsCourse($conn, $coordinatorId, $courseId)) {
    abort(404, 'This course does not exist or is not one of your courses.');
}

$course = Db::one(
    $conn,
    'SELECT c.*, d.department_name, d.head_coordinator_id, s.subject_name, hu.fullname AS head_name
       FROM courses c
       LEFT JOIN departments d ON d.department_id = c.department_id
       LEFT JOIN subjects s ON s.subject_id = c.subject_id
       LEFT JOIN user_accounts hu ON hu.user_id = d.head_coordinator_id
      WHERE c.course_id = ?',
    [$courseId]
);

$modules = Db::all(
    $conn,
    "SELECT m.module_id, m.module_order, m.module_name, m.description,
            (SELECT COUNT(*) FROM learning_resources lr WHERE lr.module_id = m.module_id AND lr.approval_status = 'approved') AS resources,
            (SELECT COUNT(*) FROM learning_resources lr WHERE lr.module_id = m.module_id AND lr.approval_status = 'pending') AS pending
       FROM modules m WHERE m.course_id = ? ORDER BY m.module_order",
    [$courseId]
);

$batches = CoordinatorRepository::batches($conn, $coordinatorId, $courseId);
$enrolled = array_column(Db::all(
    $conn,
    "SELECT e.batch_id, COUNT(*) AS n FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
      WHERE b.course_id = ? AND e.enrollment_status = 'Active' GROUP BY e.batch_id",
    [$courseId]
), 'n', 'batch_id');

$outcomes = Db::all($conn, 'SELECT outcome_code, description, bloom_level FROM learning_outcomes WHERE course_id = ? ORDER BY outcome_code', [$courseId]);

$coordinators = Db::all(
    $conn,
    'SELECT u.user_id, u.fullname, u.email, cc.designation, cca.is_lead
       FROM course_coordinator_assignments cca
       JOIN user_accounts u ON u.user_id = cca.coordinator_id
       LEFT JOIN course_coordinators cc ON cc.coordinator_id = cca.coordinator_id
      WHERE cca.course_id = ?
      ORDER BY cca.is_lead DESC, u.fullname',
    [$courseId]
);

$completion = Db::one($conn, 'SELECT enrolled_students, completed_students, completion_rate FROM vw_course_completion_rates WHERE course_id = ?', [$courseId]);

$pageTitle = $course['course_name'];
$pageSubtitle = trim(($course['course_code'] ?? '') . ' · ' . ($course['department_name'] ?? 'No department'), ' ·');
require '../includes/layout_top.php';
?>
<div class="toolbar">
    <a class="btn btn-ghost btn-sm" href="<?= e(url('coordinator/courses.php')) ?>"><i class="fa-solid fa-arrow-left"></i> My courses</a>
    <div class="page-actions">
        <a class="btn btn-secondary btn-sm" href="<?= e(url('coordinator/batches.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-people-group"></i> Manage batches</a>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('coordinator/learning_outcomes.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-bullseye"></i> Learning outcomes</a>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('coordinator/course_progress.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-bars-progress"></i> Progress</a>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-circle-info"></i> Course information</h2><?= status_badge($course['status']) ?></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Code</dt><dd><?= e($course['course_code'] ?? '—') ?></dd>
                <dt>Department</dt><dd><?= e($course['department_name'] ?? '—') ?></dd>
                <dt>Subject</dt><dd><?= e($course['subject_name'] ?? '—') ?></dd>
                <dt>Duration</dt><dd><?= $course['duration_weeks'] ? (int) $course['duration_weeks'] . ' weeks' : '—' ?></dd>
                <dt>Course fee</dt><dd><?= e(money($course['course_fee'])) ?></dd>
                <dt>Completion</dt>
                <dd><?= (int) ($completion['completed_students'] ?? 0) ?> of <?= (int) ($completion['enrolled_students'] ?? 0) ?> students (<?= e(number_format((float) ($completion['completion_rate'] ?? 0), 1)) ?>%)</dd>
            </dl>
            <?php if ($course['description']): ?>
                <p class="text-sm mt-2"><?= nl2br(e($course['description'])) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-tie"></i> Coordinators</h2></div>
        <div class="list">
            <?php if ($course['head_name']): ?>
                <div class="list-item">
                    <div class="list-item-main">
                        <span class="avatar"><?= e(initials($course['head_name'])) ?></span>
                        <div><h4><?= e($course['head_name']) ?><?= (int) $course['head_coordinator_id'] === $coordinatorId ? ' (you)' : '' ?></h4><p>Head of <?= e($course['department_name']) ?></p></div>
                    </div>
                    <?= status_badge('info', 'Department head') ?>
                </div>
            <?php endif; ?>
            <?php foreach ($coordinators as $co): ?>
                <div class="list-item">
                    <div class="list-item-main">
                        <span class="avatar"><?= e(initials($co['fullname'])) ?></span>
                        <div><h4><?= e($co['fullname']) ?><?= (int) $co['user_id'] === $coordinatorId ? ' (you)' : '' ?></h4><p><?= e($co['designation'] ?? 'Coordinator') ?> · <?= e($co['email']) ?></p></div>
                    </div>
                    <?= $co['is_lead'] ? status_badge('success', 'Lead') : status_badge('neutral', 'Co-coordinator') ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$coordinators && !$course['head_name']): ?>
                <div class="empty-state"><i class="fa-solid fa-user-slash"></i><p>No coordinators assigned.</p></div>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-people-group"></i> Batches and teachers</h2></div>
    <?php if (!$batches): ?>
        <div class="empty-state"><i class="fa-solid fa-people-group"></i><p>No batches yet. <a href="<?= e(url('coordinator/batches.php', ['course_id' => $courseId])) ?>">Create one</a>.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Batch</th><th>Term</th><th>Dates</th><th>Students</th><th>Teachers</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($batches as $b): ?>
                    <tr>
                        <td class="cell-main"><?= e($b['batch_name']) ?></td>
                        <td><?= e($b['term_name']) ?></td>
                        <td class="nowrap"><?= e(format_date($b['start_date'])) ?> – <?= e(format_date($b['end_date'])) ?></td>
                        <td><?= (int) ($enrolled[$b['batch_id']] ?? 0) ?><?= $b['max_students'] ? ' / ' . (int) $b['max_students'] : '' ?></td>
                        <td>
                            <div class="chip-row">
                                <?php foreach (CoordinatorRepository::batchTeachers($conn, (int) $b['batch_id']) as $t): ?>
                                    <span class="chip"><i class="fa-solid <?= $t['teaching_role'] === 'lead' ? 'fa-star' : 'fa-user' ?>"></i> <?= e($t['fullname']) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td><?= status_badge($b['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-layer-group"></i> Modules</h2></div>
        <?php if (!$modules): ?>
            <div class="empty-state"><i class="fa-solid fa-layer-group"></i><p>Teachers have not added modules yet.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($modules as $m): ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= (int) $m['module_order'] ?>. <?= e($m['module_name']) ?></h4>
                            <?php if ($m['description']): ?><p><?= e($m['description']) ?></p><?php endif; ?>
                        </div>
                        <div class="text-right text-xs text-muted nowrap">
                            <?= (int) $m['resources'] ?> resources
                            <?php if ((int) $m['pending']): ?><br><?= status_badge('pending', $m['pending'] . ' pending') ?><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-bullseye"></i> Learning outcomes</h2></div>
        <?php if (!$outcomes): ?>
            <div class="empty-state"><i class="fa-solid fa-bullseye"></i><p>No learning outcomes defined yet.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($outcomes as $o): ?>
                    <div class="list-item">
                        <div class="flex-1"><h4><?= e($o['outcome_code']) ?></h4><p><?= e($o['description']) ?></p></div>
                        <span class="badge badge-primary badge-plain"><?= e(ucfirst($o['bloom_level'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
