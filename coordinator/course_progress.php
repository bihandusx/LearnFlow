<?php
/**
 * Course progress (coordinator) - monitoring only.
 *
 * Sources (database views, limited to the coordinator's courses):
 *  - vw_course_completion_rates  : enrolled / completed students per course;
 *  - vw_student_course_progress  : each student's module progress per course.
 * Students below 40 % progress are shown as "at risk" so the coordinator can
 * follow up with the teacher.
 */
require __DIR__ . '/includes/bootstrap.php';

const AT_RISK_BELOW = 40;

$courseFilter = input_int('course_id');
$band = in_array(input('band'), ['risk', 'middle', 'good'], true) ? input('band') : '';
$search = input('q');

$in = CoordinatorRepository::in($myCourseIds);

$courseRows = Db::all(
    $conn,
    "SELECT c.course_id, c.course_code, c.course_name,
            COALESCE(r.enrolled_students, 0) AS enrolled, COALESCE(r.completed_students, 0) AS completed,
            COALESCE(r.completion_rate, 0) AS completion_rate,
            (SELECT AVG(p.progress_percentage) FROM vw_student_course_progress p WHERE p.course_id = c.course_id) AS avg_progress,
            (SELECT COUNT(*) FROM vw_student_course_progress p WHERE p.course_id = c.course_id AND p.progress_percentage < ?) AS at_risk,
            (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS modules
       FROM courses c
       LEFT JOIN vw_course_completion_rates r ON r.course_id = c.course_id
      WHERE c.course_id IN ($in)
      ORDER BY c.course_name",
    [AT_RISK_BELOW, ...$myCourseIds]
);

$where = "p.course_id IN ($in)";
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND p.course_id = ?';
    $params[] = $courseFilter;
}
if ($band === 'risk') {
    $where .= ' AND p.progress_percentage < ' . AT_RISK_BELOW;
} elseif ($band === 'middle') {
    $where .= ' AND p.progress_percentage >= ' . AT_RISK_BELOW . ' AND p.progress_percentage < 75';
} elseif ($band === 'good') {
    $where .= ' AND p.progress_percentage >= 75';
}
if ($search !== '') {
    $where .= ' AND (u.fullname LIKE ? OR s.registration_no LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$students = Db::all(
    $conn,
    "SELECT p.student_id, p.course_id, p.course_name, p.total_modules, p.completed_modules, p.progress_percentage,
            u.fullname, s.registration_no, c.course_code
       FROM vw_student_course_progress p
       JOIN user_accounts u ON u.user_id = p.student_id
       JOIN students s ON s.student_id = p.student_id
       JOIN courses c ON c.course_id = p.course_id
      WHERE $where
      ORDER BY p.progress_percentage ASC, u.fullname
      LIMIT 300",
    $params
);

$overall = [
    'enrolled' => array_sum(array_column($courseRows, 'enrolled')),
    'completed' => array_sum(array_column($courseRows, 'completed')),
    'at_risk' => array_sum(array_column($courseRows, 'at_risk')),
];
$progressValues = array_filter(array_column($courseRows, 'avg_progress'), static fn ($v) => $v !== null);
$overall['avg'] = $progressValues ? array_sum($progressValues) / count($progressValues) : 0;

/** Tone of a progress bar for a percentage. */
$tone = static fn (float $pct): string => $pct < AT_RISK_BELOW ? 'tone-danger' : ($pct < 75 ? 'tone-warning' : 'tone-success');

$pageTitle = 'Course Progress';
$pageSubtitle = 'Module progress and completion of students in your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Enrolments</div><div class="stat-value"><?= (int) $overall['enrolled'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-flag-checkered"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= (int) $overall['completed'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-bars-progress"></i></span>
        <div class="stat-body"><div class="stat-label">Average progress</div><div class="stat-value"><?= e(number_format($overall['avg'], 1)) ?>%</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <div class="stat-body"><div class="stat-label">At risk (&lt; <?= AT_RISK_BELOW ?>%)</div><div class="stat-value"><?= (int) $overall['at_risk'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-book-open"></i> By course</h2></div>
    <?php if (!$courseRows): ?>
        <div class="empty-state"><i class="fa-solid fa-book"></i><p>You are not responsible for any course yet.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Course</th><th>Modules</th><th>Enrolled</th><th>Average progress</th><th>Completion rate</th><th>At risk</th></tr></thead>
                <tbody>
                <?php foreach ($courseRows as $c): ?>
                    <?php $avg = (float) $c['avg_progress']; $rate = (float) $c['completion_rate']; ?>
                    <tr>
                        <td><a class="cell-main" href="?course_id=<?= (int) $c['course_id'] ?>"><?= e($c['course_name']) ?></a><span class="cell-sub"><?= e($c['course_code']) ?></span></td>
                        <td><?= (int) $c['modules'] ?></td>
                        <td><?= (int) $c['enrolled'] ?></td>
                        <td class="cell-progress">
                            <div class="progress <?= $tone($avg) ?>"><span style="width: <?= min(100, $avg) ?>%"></span></div>
                            <span class="cell-sub"><?= e(number_format($avg, 1)) ?>%</span>
                        </td>
                        <td class="cell-progress">
                            <div class="progress tone-success"><span style="width: <?= min(100, $rate) ?>%"></span></div>
                            <span class="cell-sub"><?= (int) $c['completed'] ?> of <?= (int) $c['enrolled'] ?> (<?= e(number_format($rate, 1)) ?>%)</span>
                        </td>
                        <td><?= (int) $c['at_risk'] ? status_badge('danger', $c['at_risk'] . ' student(s)') : status_badge('success', 'None') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-users"></i> Students</h2>
        <form method="get" class="filter-form" data-auto-submit>
            <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                <option value="">All my courses</option>
                <?php foreach ($courseRows as $c): ?>
                    <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="band" class="form-control form-control-sm" aria-label="Progress band">
                <option value="">Any progress</option>
                <option value="risk" <?= $band === 'risk' ? 'selected' : '' ?>>At risk (&lt; <?= AT_RISK_BELOW ?>%)</option>
                <option value="middle" <?= $band === 'middle' ? 'selected' : '' ?>><?= AT_RISK_BELOW ?>–75%</option>
                <option value="good" <?= $band === 'good' ? 'selected' : '' ?>>75% and above</option>
            </select>
            <input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Name or reg. no">
        </form>
    </div>
    <?php if (!$students): ?>
        <div class="empty-state"><i class="fa-solid fa-user-graduate"></i><p>No students match the filter.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Student</th><th>Course</th><th>Modules completed</th><th>Progress</th></tr></thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                    <?php $pct = (float) $s['progress_percentage']; ?>
                    <tr>
                        <td><div class="cell-main"><?= e($s['fullname']) ?></div><span class="cell-sub"><?= e($s['registration_no']) ?></span></td>
                        <td><?= e($s['course_code']) ?></td>
                        <td><?= (int) $s['completed_modules'] ?> / <?= (int) $s['total_modules'] ?></td>
                        <td class="cell-progress">
                            <div class="progress <?= $tone($pct) ?>"><span style="width: <?= min(100, $pct) ?>%"></span></div>
                            <span class="cell-sub"><?= e(number_format($pct, 1)) ?>%</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
