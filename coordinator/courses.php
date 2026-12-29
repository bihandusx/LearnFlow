<?php
/**
 * My Courses (coordinator).
 *
 * Lists the courses the coordinator is responsible for - directly assigned
 * courses and every course of a department they head - with key numbers:
 * batches, active students, modules, teachers, learning outcomes and the
 * completion rate (vw_course_completion_rates). Read-only; courses themselves
 * are created by the registrar.
 */
require __DIR__ . '/includes/bootstrap.php';

$in = CoordinatorRepository::in($myCourseIds);
$search = input('q');
$params = $myCourseIds;
$extra = '';
if ($search !== '') {
    $extra = ' AND (c.course_name LIKE ? OR c.course_code LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$courses = Db::all(
    $conn,
    "SELECT c.course_id, c.course_code, c.course_name, c.status, c.duration_weeks, c.course_fee, d.department_name,
            (d.head_coordinator_id = ?) AS i_head,
            (SELECT COUNT(*) FROM batches b WHERE b.course_id = c.course_id AND b.status IN ('planned', 'active')) AS batch_count,
            (SELECT COUNT(DISTINCT e.student_id) FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
              WHERE b.course_id = c.course_id AND e.enrollment_status = 'Active') AS student_count,
            (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS module_count,
            (SELECT COUNT(DISTINCT bt.teacher_id) FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id
              WHERE b.course_id = c.course_id) AS teacher_count,
            (SELECT COUNT(*) FROM learning_outcomes lo WHERE lo.course_id = c.course_id) AS outcome_count,
            COALESCE(r.completion_rate, 0) AS completion_rate
       FROM courses c
       LEFT JOIN departments d ON d.department_id = c.department_id
       LEFT JOIN vw_course_completion_rates r ON r.course_id = c.course_id
      WHERE c.course_id IN ($in) $extra
      ORDER BY d.department_name, c.course_name",
    [$coordinatorId, ...$params]
);

$totals = [
    'batches'  => array_sum(array_column($courses, 'batch_count')),
    'students' => array_sum(array_column($courses, 'student_count')),
    'modules'  => array_sum(array_column($courses, 'module_count')),
];

$pageTitle = 'My Courses';
$pageSubtitle = 'Courses you coordinate or that belong to the department you head';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Courses</div><div class="stat-value"><?= count($courses) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-people-group"></i></span>
        <div class="stat-body"><div class="stat-label">Open batches</div><div class="stat-value"><?= (int) $totals['batches'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Active students</div><div class="stat-value"><?= (int) $totals['students'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-layer-group"></i></span>
        <div class="stat-body"><div class="stat-label">Modules</div><div class="stat-value"><?= (int) $totals['modules'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-book-open"></i> Courses</h2>
        <form method="get" class="filter-form">
            <div class="search-input">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Search name or code">
            </div>
        </form>
    </div>
    <?php if (!$courses): ?>
        <div class="empty-state"><i class="fa-solid fa-book"></i><h3>No courses found</h3><p><?= $search !== '' ? 'Try another search.' : 'You are not responsible for any course yet.' ?></p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Course</th><th>Department</th><th>Batches</th><th>Students</th><th>Modules</th><th>Teachers</th><th>Completion</th><th>Status</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($courses as $c): ?>
                    <?php $rate = (float) $c['completion_rate']; ?>
                    <tr>
                        <td>
                            <div class="cell-main"><?= e($c['course_name']) ?></div>
                            <span class="cell-sub"><?= e($c['course_code'] ?? '') ?><?= $c['duration_weeks'] ? ' · ' . (int) $c['duration_weeks'] . ' weeks' : '' ?></span>
                        </td>
                        <td>
                            <?= e($c['department_name'] ?? '—') ?>
                            <span class="cell-sub"><?= $c['i_head'] ? 'You are head' : 'Assigned' ?></span>
                        </td>
                        <td><?= (int) $c['batch_count'] ?></td>
                        <td><?= (int) $c['student_count'] ?></td>
                        <td><?= (int) $c['module_count'] ?></td>
                        <td><?= (int) $c['teacher_count'] ?></td>
                        <td class="cell-progress">
                            <div class="progress tone-success"><span style="width: <?= min(100, $rate) ?>%"></span></div>
                            <span class="cell-sub"><?= e(number_format($rate, 1)) ?>%</span>
                        </td>
                        <td><?= status_badge($c['status']) ?></td>
                        <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('coordinator/course_details.php', ['id' => $c['course_id']])) ?>">Details</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
