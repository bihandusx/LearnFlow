<?php
/**
 * Courses of the active child (read-only).
 *
 * One card per enrolment with the batch teachers, module progress
 * (completed modules / modules in the course), attendance in that batch
 * (present + late) and submitted / published assignments.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/academic.php';

$pageTitle = 'Courses';
$pageSubtitle = $activeChild ? 'Courses ' . $activeChild['fullname'] . ' is enrolled in' : 'Your child\'s courses';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$courses = Db::all(
    $conn,
    "SELECT e.enrollment_id, e.enrollment_status, e.enrollment_date,
            c.course_code, c.course_name, c.duration_weeks, sub.subject_name,
            b.batch_name, b.start_date, b.end_date,
            (SELECT GROUP_CONCAT(tu.fullname ORDER BY bt.teaching_role = 'lead' DESC, tu.fullname SEPARATOR ', ')
               FROM batch_teachers bt JOIN user_accounts tu ON tu.user_id = bt.teacher_id
              WHERE bt.batch_id = e.batch_id) AS teachers,
            (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS module_count,
            (SELECT COUNT(*) FROM student_module_progress smp
               JOIN modules m2 ON m2.module_id = smp.module_id
              WHERE m2.course_id = c.course_id AND smp.student_id = e.student_id
                AND smp.progress_status = 'completed') AS modules_done,
            (SELECT COUNT(*) FROM attendance a
               JOIN class_sessions cs ON cs.session_id = a.session_id
              WHERE a.student_id = e.student_id AND cs.batch_id = e.batch_id) AS att_total,
            (SELECT COUNT(*) FROM attendance a
               JOIN class_sessions cs ON cs.session_id = a.session_id
              WHERE a.student_id = e.student_id AND cs.batch_id = e.batch_id
                AND a.attendance_status IN ('present', 'late')) AS att_attended,
            (SELECT COUNT(*) FROM assignments asg
               JOIN assessments ax ON ax.assessment_id = asg.assignment_id
              WHERE ax.batch_id = e.batch_id AND ax.status <> 'draft') AS assign_total,
            (SELECT COUNT(*) FROM assignments asg
               JOIN assessments ax ON ax.assessment_id = asg.assignment_id
               JOIN assignment_submissions s ON s.assignment_id = asg.assignment_id AND s.student_id = e.student_id
              WHERE ax.batch_id = e.batch_id AND ax.status <> 'draft') AS assign_done
       FROM enrollments e
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN subjects sub ON sub.subject_id = c.subject_id
      WHERE e.student_id = ?
      ORDER BY e.enrollment_status IN ('Withdrawn', 'Cancelled'), c.course_name",
    [$activeChildId]
);

$progress = [];
$attTotal = $attDone = $assignTotal = $assignDone = 0;
foreach ($courses as &$c) {
    $c['progress_pct'] = (int) $c['module_count'] > 0 ? (int) round($c['modules_done'] / $c['module_count'] * 100) : null;
    $c['attendance_pct'] = (int) $c['att_total'] > 0 ? (int) round($c['att_attended'] / $c['att_total'] * 100) : null;
    if ($c['progress_pct'] !== null) {
        $progress[] = $c['progress_pct'];
    }
    $attTotal += (int) $c['att_total'];
    $attDone += (int) $c['att_attended'];
    $assignTotal += (int) $c['assign_total'];
    $assignDone += (int) $c['assign_done'];
}
unset($c);

$activeCount = count(array_filter($courses, static fn ($c) => in_array($c['enrollment_status'], ['Active', 'Pending'], true)));
$avgProgress = $progress ? (int) round(array_sum($progress) / count($progress)) : null;

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Current courses</div><div class="stat-value"><?= $activeCount ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-bars-progress"></i></span>
        <div class="stat-body"><div class="stat-label">Average progress</div><div class="stat-value"><?= $avgProgress !== null ? $avgProgress . '%' : '-' ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-calendar-check"></i></span>
        <div class="stat-body"><div class="stat-label">Attendance</div><div class="stat-value"><?= $attTotal > 0 ? (int) round($attDone / $attTotal * 100) . '%' : '-' ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body">
            <div class="stat-label">Assignments submitted</div>
            <div class="stat-value"><?= $assignDone ?> / <?= $assignTotal ?></div>
        </div>
    </div>
</div>

<?php if (!$courses): ?>
    <section class="card mt-4">
        <div class="empty-state">
            <i class="fa-solid fa-book"></i>
            <h3>No enrolments yet</h3>
            <p><?= e($activeChild['fullname']) ?> has not enrolled in any course.</p>
        </div>
    </section>
<?php else: ?>
    <div class="grid-2 mt-4">
        <?php foreach ($courses as $c): ?>
            <section class="card">
                <div class="card-header">
                    <div>
                        <h2><i class="fa-solid fa-book-open"></i> <?= e($c['course_name']) ?></h2>
                        <p><?= e($c['course_code']) ?><?= $c['subject_name'] ? ' · ' . e($c['subject_name']) : '' ?></p>
                    </div>
                    <?= status_badge(strtolower($c['enrollment_status']), $c['enrollment_status']) ?>
                </div>
                <div class="card-body">
                    <dl class="kv-list">
                        <dt>Batch</dt><dd><?= e($c['batch_name']) ?></dd>
                        <dt>Teachers</dt><dd><?= e($c['teachers'] ?: 'Not assigned yet') ?></dd>
                        <dt>Runs</dt><dd><?= e(format_date($c['start_date'])) ?> – <?= e(format_date($c['end_date'])) ?></dd>
                        <dt>Enrolled on</dt><dd><?= e(format_date($c['enrollment_date'])) ?></dd>
                        <dt>Attendance</dt><dd><?= $c['attendance_pct'] !== null ? $c['attendance_pct'] . '% (' . (int) $c['att_attended'] . ' of ' . (int) $c['att_total'] . ')' : 'No classes recorded' ?></dd>
                        <dt>Assignments</dt><dd><?= (int) $c['assign_done'] ?> of <?= (int) $c['assign_total'] ?> submitted</dd>
                    </dl>
                    <div class="mt-3">
                        <div class="progress-row">
                            <span class="text-sm fw-600">Module progress</span>
                            <small><?= $c['progress_pct'] !== null ? $c['progress_pct'] . '% · ' . (int) $c['modules_done'] . ' of ' . (int) $c['module_count'] . ' modules' : 'No modules yet' ?></small>
                        </div>
                        <div class="progress mt-1 <?= e(parent_pct_tone($c['progress_pct'])) ?>"><span style="width: <?= (int) $c['progress_pct'] ?>%"></span></div>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require '../includes/layout_bottom.php'; ?>
