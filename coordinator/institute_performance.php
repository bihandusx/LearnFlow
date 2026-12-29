<?php
/**
 * Institute performance (coordinator) - read-only overview.
 *
 * Shows institute-wide academic figures (vw_institute_dashboard) and a
 * comparison per department, so a coordinator can see how their courses do
 * against the institute average. Only aggregated numbers of other
 * departments are shown - no student or teacher details outside the
 * coordinator's scope. Financial figures are left to the finance office.
 */
require __DIR__ . '/includes/bootstrap.php';

$institute = Db::one($conn, 'SELECT total_students, total_teachers, active_courses, active_enrollments FROM vw_institute_dashboard') ?? [];

// Per-department aggregates; the averages are averages of the course/student level view values.
$departments = Db::all(
    $conn,
    "SELECT d.department_id, d.department_name, (d.head_coordinator_id = ?) AS i_head, hu.fullname AS head_name,
            (SELECT COUNT(*) FROM courses c WHERE c.department_id = d.department_id AND c.status = 'active') AS courses,
            (SELECT COUNT(*) FROM batches b JOIN courses c ON c.course_id = b.course_id WHERE c.department_id = d.department_id AND b.status = 'active') AS batches,
            (SELECT COUNT(*) FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id JOIN courses c ON c.course_id = b.course_id
              WHERE c.department_id = d.department_id AND e.enrollment_status = 'Active') AS enrolments,
            (SELECT AVG(r.completion_rate) FROM vw_course_completion_rates r JOIN courses c ON c.course_id = r.course_id WHERE c.department_id = d.department_id) AS completion,
            (SELECT AVG(p.progress_percentage) FROM vw_student_course_progress p JOIN courses c ON c.course_id = p.course_id WHERE c.department_id = d.department_id) AS progress,
            (SELECT AVG(a.attendance_percentage) FROM vw_student_attendance_summary a JOIN courses c ON c.course_id = a.course_id WHERE c.department_id = d.department_id) AS attendance
       FROM departments d
       LEFT JOIN user_accounts hu ON hu.user_id = d.head_coordinator_id
      WHERE d.status = 'active'
      ORDER BY d.department_name",
    [$coordinatorId]
);

$averages = Db::one(
    $conn,
    'SELECT (SELECT AVG(completion_rate) FROM vw_course_completion_rates) AS completion,
            (SELECT AVG(progress_percentage) FROM vw_student_course_progress) AS progress,
            (SELECT AVG(attendance_percentage) FROM vw_student_attendance_summary) AS attendance'
);

$in = CoordinatorRepository::in($myCourseIds);
$mine = Db::one(
    $conn,
    "SELECT (SELECT AVG(completion_rate) FROM vw_course_completion_rates WHERE course_id IN ($in)) AS completion,
            (SELECT AVG(progress_percentage) FROM vw_student_course_progress WHERE course_id IN ($in)) AS progress,
            (SELECT AVG(attendance_percentage) FROM vw_student_attendance_summary WHERE course_id IN ($in)) AS attendance",
    [...$myCourseIds, ...$myCourseIds, ...$myCourseIds]
);

$enrolmentTrend = Db::all(
    $conn,
    "SELECT DATE_FORMAT(enrollment_date, '%Y-%m') AS month, COUNT(*) AS n
       FROM enrollments WHERE enrollment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
      GROUP BY month ORDER BY month"
);
$maxTrend = max([1, ...array_map('intval', array_column($enrolmentTrend, 'n'))]);

$fmt = static fn ($v) => $v === null ? '—' : number_format((float) $v, 1) . '%';
$bar = static function ($v, string $tone = ''): string {
    $w = $v === null ? 0 : min(100, (float) $v);
    return '<div class="progress ' . $tone . '"><span style="width: ' . $w . '%"></span></div>';
};

$pageTitle = 'Institute Performance';
$pageSubtitle = 'Institute-wide academic figures and how your courses compare';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Students</div><div class="stat-value"><?= (int) ($institute['total_students'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Teachers</div><div class="stat-value"><?= (int) ($institute['total_teachers'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Active courses</div><div class="stat-value"><?= (int) ($institute['active_courses'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-id-card"></i></span>
        <div class="stat-body"><div class="stat-label">Active enrolments</div><div class="stat-value"><?= (int) ($institute['active_enrollments'] ?? 0) ?></div></div>
    </div>
</div>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-scale-balanced"></i> Your courses vs institute</h2></div>
        <div class="card-body">
            <?php foreach (['progress' => 'Average module progress', 'attendance' => 'Average attendance', 'completion' => 'Course completion rate'] as $key => $label): ?>
                <div class="compare-row">
                    <div class="compare-label"><?= e($label) ?></div>
                    <div class="compare-bars">
                        <div><span class="metric-label">Your courses · <?= e($fmt($mine[$key] ?? null)) ?></span><?= $bar($mine[$key] ?? null) ?></div>
                        <div><span class="metric-label">Institute · <?= e($fmt($averages[$key] ?? null)) ?></span><?= $bar($averages[$key] ?? null, 'tone-success') ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-chart-column"></i> New enrolments (last 6 months)</h2></div>
        <div class="card-body">
            <?php if (!$enrolmentTrend): ?>
                <div class="empty-state"><i class="fa-solid fa-chart-column"></i><p>No enrolments in the last six months.</p></div>
            <?php else: ?>
                <div class="bar-chart">
                    <?php foreach ($enrolmentTrend as $m): ?>
                        <div class="bar-row">
                            <span class="bar-label"><?= e(date('M Y', strtotime($m['month'] . '-01'))) ?></span>
                            <div class="progress"><span style="width: <?= round((int) $m['n'] / $maxTrend * 100) ?>%"></span></div>
                            <span class="bar-value"><?= (int) $m['n'] ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-sitemap"></i> Departments</h2></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Department</th><th>Courses</th><th>Active batches</th><th>Enrolments</th><th>Progress</th><th>Attendance</th><th>Completion</th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
                <tr<?= $d['i_head'] ? ' class="row-highlight"' : '' ?>>
                    <td>
                        <div class="cell-main"><?= e($d['department_name']) ?><?= $d['i_head'] ? ' ' . status_badge('info', 'Your department') : '' ?></div>
                        <span class="cell-sub">Head: <?= e($d['head_name'] ?? 'not assigned') ?></span>
                    </td>
                    <td><?= (int) $d['courses'] ?></td>
                    <td><?= (int) $d['batches'] ?></td>
                    <td><?= (int) $d['enrolments'] ?></td>
                    <td class="cell-progress"><?= $bar($d['progress']) ?><span class="cell-sub"><?= e($fmt($d['progress'])) ?></span></td>
                    <td class="cell-progress"><?= $bar($d['attendance'], 'tone-success') ?><span class="cell-sub"><?= e($fmt($d['attendance'])) ?></span></td>
                    <td class="cell-progress"><?= $bar($d['completion'], 'tone-warning') ?><span class="cell-sub"><?= e($fmt($d['completion'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
