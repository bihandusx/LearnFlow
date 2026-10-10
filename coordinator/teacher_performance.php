<?php
/**
 * Teacher performance (coordinator) - monitoring only.
 *
 * Source: vw_teacher_performance (per teacher and course: class sessions
 * scheduled / completed, assessments created, submissions graded), limited to
 * the coordinator's courses, plus two extra indicators calculated here:
 *  - ungraded submissions of the teacher's assessments whose due date passed;
 *  - approved / pending learning resources uploaded for the course.
 * The delivery rate compares completed sessions with sessions that should
 * already have taken place (class date in the past).
 */
require __DIR__ . '/includes/bootstrap.php';

$courseFilter = input_int('course_id');
$in = CoordinatorRepository::in($myCourseIds);

$where = "v.course_id IN ($in)";
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND v.course_id = ?';
    $params[] = $courseFilter;
}

$rows = Db::all(
    $conn,
    "SELECT v.*, c.course_code, u.status AS account_status,
            (SELECT COUNT(*) FROM class_sessions cs JOIN batches b ON b.batch_id = cs.batch_id
              WHERE cs.teacher_id = v.teacher_id AND b.course_id = v.course_id AND cs.class_date < CURDATE() AND cs.status <> 'cancelled') AS sessions_due,
            (SELECT COUNT(*) FROM assignment_submissions s
               JOIN assignments asg ON asg.assignment_id = s.assignment_id
               JOIN assessments a ON a.assessment_id = asg.assignment_id
               JOIN batches b ON b.batch_id = a.batch_id
              WHERE a.teacher_id = v.teacher_id AND b.course_id = v.course_id
                AND s.submission_status <> 'Graded' AND asg.due_date < NOW()) AS ungraded,
            (SELECT COUNT(*) FROM learning_resources lr JOIN modules m ON m.module_id = lr.module_id
              WHERE lr.uploaded_by_user_id = v.teacher_id AND m.course_id = v.course_id AND lr.approval_status = 'approved') AS resources,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(b.batch_name, ' (', bt.teaching_role, ')') ORDER BY b.batch_name SEPARATOR ', ')
               FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id
              WHERE bt.teacher_id = v.teacher_id AND b.course_id = v.course_id) AS batches
       FROM vw_teacher_performance v
       JOIN courses c ON c.course_id = v.course_id
       JOIN user_accounts u ON u.user_id = v.teacher_id
      WHERE $where
      ORDER BY v.teacher_name, c.course_code",
    $params
);

$totals = [
    'teachers' => count(array_unique(array_column($rows, 'teacher_id'))),
    'completed' => array_sum(array_column($rows, 'classes_completed')),
    'due' => array_sum(array_column($rows, 'sessions_due')),
    'ungraded' => array_sum(array_column($rows, 'ungraded')),
];
$courses = CoordinatorRepository::courses($conn, $coordinatorId);

$pageTitle = 'Teacher Performance';
$pageSubtitle = 'Teaching delivery and grading in your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Teachers</div><div class="stat-value"><?= $totals['teachers'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-calendar-check"></i></span>
        <div class="stat-body"><div class="stat-label">Classes delivered</div><div class="stat-value"><?= (int) $totals['completed'] ?> / <?= (int) $totals['due'] ?></div><div class="stat-meta">completed / due so far</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-marker"></i></span>
        <div class="stat-body"><div class="stat-label">Overdue grading</div><div class="stat-value"><?= (int) $totals['ungraded'] ?></div><div class="stat-meta">submissions past due date</div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-user-check"></i> Teachers by course</h2>
        <form method="get" class="filter-form" data-auto-submit>
            <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                <option value="">All my courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$rows): ?>
        <div class="empty-state"><i class="fa-solid fa-chalkboard-user"></i><h3>No teachers yet</h3><p>Assign teachers to batches to see their performance here.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Teacher</th><th>Course / batches</th><th>Class delivery</th><th>Assessments</th><th>Graded</th><th>Overdue grading</th><th>Resources</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $due = (int) $r['sessions_due'];
                    $rate = $due ? min(100, (int) $r['classes_completed'] / $due * 100) : null;
                    $tone = $rate === null ? '' : ($rate < 70 ? 'tone-danger' : ($rate < 90 ? 'tone-warning' : 'tone-success'));
                    ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar"><?= e(initials($r['teacher_name'])) ?></span>
                                <div><div class="cell-main"><?= e($r['teacher_name']) ?></div><?php if ($r['account_status'] !== 'active'): ?><?= status_badge($r['account_status']) ?><?php endif; ?></div>
                            </div>
                        </td>
                        <td><?= e($r['course_code']) ?><span class="cell-sub"><?= e($r['batches'] ?: 'No batch assignment') ?></span></td>
                        <td class="cell-progress">
                            <?php if ($rate === null): ?>
                                <span class="text-sm text-muted">No classes due yet</span>
                                <span class="cell-sub"><?= (int) $r['classes_scheduled'] ?> scheduled</span>
                            <?php else: ?>
                                <div class="progress <?= $tone ?>"><span style="width: <?= $rate ?>%"></span></div>
                                <span class="cell-sub"><?= (int) $r['classes_completed'] ?> of <?= $due ?> held (<?= e(number_format($rate, 0)) ?>%)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $r['assessments_created'] ?></td>
                        <td><?= (int) $r['submissions_graded'] ?></td>
                        <td><?= (int) $r['ungraded'] ? status_badge('danger', $r['ungraded'] . ' waiting') : status_badge('success', 'Up to date') ?></td>
                        <td><?= (int) $r['resources'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
