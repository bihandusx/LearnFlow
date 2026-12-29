<?php
/**
 * Attendance (student).
 * Attendance rate and marked class sessions of the student's active /
 * completed enrolments, filterable by course, status and date.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

$courseOptions = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

$attendanceRecords = Db::all($conn, "
    SELECT att.attendance_id, att.attendance_status, att.marked_at,
           cs.session_id, cs.class_date, cs.start_time, cs.end_time, cs.venue, cs.topic,
           b.batch_id, b.batch_name, c.course_id, c.course_name,
           ua.fullname AS teacher_name
      FROM attendance att
      JOIN class_sessions cs ON cs.session_id = att.session_id
      JOIN batches b ON b.batch_id = cs.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN user_accounts ua ON ua.user_id = cs.teacher_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = att.student_id
     WHERE att.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
     ORDER BY cs.class_date DESC, cs.start_time DESC", [$studentId]);

$counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
foreach ($attendanceRecords as $r) {
    $counts[$r['attendance_status']]++;
}
// Excused sessions do not reduce the rate.
$rateDenominator = $counts['present'] + $counts['absent'] + $counts['late'];
$attendanceRate = $rateDenominator > 0 ? round(($counts['present'] + $counts['late']) / $rateDenominator * 100, 1) : 0;

$allowedStatuses = array_keys($counts);
$filterCourse = input_int('course');
$filterStatus = in_array(strtolower(input('status')), $allowedStatuses, true) ? strtolower(input('status')) : '';
$filterDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', input('date')) ? input('date') : '';

$filteredRecords = array_values(array_filter($attendanceRecords, static function ($r) use ($filterCourse, $filterStatus, $filterDate) {
    return ($filterCourse <= 0 || (int) $r['course_id'] === $filterCourse)
        && ($filterStatus === '' || $r['attendance_status'] === $filterStatus)
        && ($filterDate === '' || $r['class_date'] === $filterDate);
}));

$rateTone = $attendanceRate >= 80 ? 'success' : ($attendanceRate >= 60 ? 'warning' : 'danger');

$pageTitle = 'Attendance';
$pageSubtitle = 'Your attendance across enrolled courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-<?= $rateTone ?>"><i class="fa-solid fa-percent"></i></span>
        <div class="stat-body">
            <div class="stat-label">Attendance rate</div>
            <div class="stat-value"><?= e($attendanceRate) ?>%</div>
            <div class="stat-meta">Present + late; excused excluded</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-check"></i></span>
        <div class="stat-body"><div class="stat-label">Present</div><div class="stat-value"><?= $counts['present'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-xmark"></i></span>
        <div class="stat-body"><div class="stat-label">Absent</div><div class="stat-value"><?= $counts['absent'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-clock"></i></span>
        <div class="stat-body"><div class="stat-label">Late</div><div class="stat-value"><?= $counts['late'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-circle-info"></i></span>
        <div class="stat-body"><div class="stat-label">Excused</div><div class="stat-value"><?= $counts['excused'] ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-chart-simple"></i> Overall attendance</h2>
        <strong><?= e($attendanceRate) ?>%</strong>
    </div>
    <div class="card-body">
        <div class="progress tone-<?= $rateTone ?>"><span style="width:<?= e($attendanceRate) ?>%"></span></div>
        <p class="field-hint mt-1"><?= count($attendanceRecords) ?> marked class session(s).</p>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-list"></i> Attendance records</h2>
        <span class="text-muted text-sm"><?= count($filteredRecords) ?> shown</span>
    </div>
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="course">Course</label>
                <select id="course" name="course" class="form-control">
                    <option value="0">All courses</option>
                    <?php foreach ($courseOptions as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $filterCourse === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="">All statuses</option>
                    <?php foreach ($allowedStatuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= $filterStatus === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="date">Date</label>
                <input type="date" id="date" name="date" class="form-control" value="<?= e($filterDate) ?>">
            </div>
            <div class="filter-actions">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Apply</button>
                <a class="btn btn-ghost" href="<?= e(url('student/attendance.php')) ?>">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$filteredRecords): ?>
        <div class="empty-state">
            <i class="fa-solid fa-calendar-check"></i>
            <h3>No attendance records</h3>
            <p>Attendance appears after a teacher marks a class session.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Course</th><th>Topic</th><th>Time</th><th>Teacher</th><th>Venue</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($filteredRecords as $r): ?>
                    <tr>
                        <td class="nowrap"><?= e(format_date($r['class_date'])) ?></td>
                        <td><span class="cell-main"><?= e($r['course_name']) ?></span><span class="cell-sub"><?= e($r['batch_name']) ?></span></td>
                        <td><?= e($r['topic'] ?: 'Class session') ?></td>
                        <td class="nowrap"><?= e(date('H:i', strtotime($r['start_time']))) ?> – <?= e(date('H:i', strtotime($r['end_time']))) ?></td>
                        <td><?= e($r['teacher_name']) ?></td>
                        <td><?= e($r['venue'] ?: 'Not specified') ?></td>
                        <td><?= status_badge($r['attendance_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
