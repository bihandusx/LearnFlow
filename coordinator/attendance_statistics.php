<?php
/**
 * Attendance statistics (coordinator) - monitoring only.
 *
 * Source: vw_student_attendance_summary (marked / attended sessions per
 * student and batch; "late" counts as attended), limited to the batches of
 * the coordinator's courses. The institute expects at least 80 % attendance;
 * students below that are highlighted. A batch summary and the most recent
 * class sessions with their marking status are shown as well.
 */
require __DIR__ . '/includes/bootstrap.php';

const MIN_ATTENDANCE = 80;

$courseFilter = input_int('course_id');
$batchFilter = input_int('batch_id');
$belowOnly = input('below') === '1';

$scope = 'b.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')';
$params = $myCourseIds;
if ($courseFilter) {
    $scope .= ' AND b.course_id = ?';
    $params[] = $courseFilter;
}
if ($batchFilter) {
    $scope .= ' AND b.batch_id = ?';
    $params[] = $batchFilter;
}

$batchRows = Db::all(
    $conn,
    "SELECT b.batch_id, b.batch_name, c.course_code,
            COUNT(v.student_id) AS students,
            SUM(v.marked_sessions) AS marked, SUM(v.attended_sessions) AS attended,
            SUM(v.attendance_percentage < ?) AS below,
            (SELECT COUNT(*) FROM class_sessions cs WHERE cs.batch_id = b.batch_id AND cs.status = 'completed') AS sessions_held
       FROM batches b
       JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN vw_student_attendance_summary v ON v.batch_id = b.batch_id
      WHERE $scope AND b.status IN ('active', 'completed')
      GROUP BY b.batch_id
      ORDER BY c.course_code, b.batch_name",
    [MIN_ATTENDANCE, ...$params]
);

$studentWhere = $scope . ($belowOnly ? ' AND v.attendance_percentage < ' . MIN_ATTENDANCE : '');
$students = Db::all(
    $conn,
    "SELECT v.*, u.fullname, s.registration_no, b.batch_name, c.course_code
       FROM vw_student_attendance_summary v
       JOIN batches b ON b.batch_id = v.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN user_accounts u ON u.user_id = v.student_id
       JOIN students s ON s.student_id = v.student_id
      WHERE $studentWhere
      ORDER BY v.attendance_percentage IS NULL, v.attendance_percentage, u.fullname
      LIMIT 300",
    $params
);

$recentSessions = Db::all(
    $conn,
    "SELECT cs.session_id, cs.class_date, cs.start_time, cs.status, cs.topic, b.batch_name, c.course_code, u.fullname AS teacher_name,
            COUNT(a.attendance_id) AS marked,
            SUM(a.attendance_status IN ('present', 'late')) AS attended
       FROM class_sessions cs
       JOIN batches b ON b.batch_id = cs.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN user_accounts u ON u.user_id = cs.teacher_id
       LEFT JOIN attendance a ON a.session_id = cs.session_id
      WHERE $scope AND cs.class_date <= CURDATE()
      GROUP BY cs.session_id
      ORDER BY cs.class_date DESC, cs.start_time DESC
      LIMIT 10",
    $params
);

$totalMarked = array_sum(array_column($batchRows, 'marked'));
$totalAttended = array_sum(array_column($batchRows, 'attended'));
$overall = $totalMarked ? $totalAttended / $totalMarked * 100 : null;
$belowCount = array_sum(array_column($batchRows, 'below'));
$unmarked = count(array_filter($recentSessions, static fn ($s) => !(int) $s['marked']));

$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$batches = CoordinatorRepository::batches($conn, $coordinatorId, $courseFilter);
$tone = static fn (?float $pct): string => $pct === null ? '' : ($pct < 60 ? 'tone-danger' : ($pct < MIN_ATTENDANCE ? 'tone-warning' : 'tone-success'));

$pageTitle = 'Attendance';
$pageSubtitle = 'Attendance statistics of the batches in your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-calendar-check"></i></span>
        <div class="stat-body"><div class="stat-label">Overall attendance</div><div class="stat-value"><?= $overall === null ? '—' : e(number_format($overall, 1)) . '%' ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-list-check"></i></span>
        <div class="stat-body"><div class="stat-label">Marks recorded</div><div class="stat-value"><?= (int) $totalMarked ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-clock"></i></span>
        <div class="stat-body"><div class="stat-label">Below <?= MIN_ATTENDANCE ?>%</div><div class="stat-value"><?= (int) $belowCount ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-clipboard-question"></i></span>
        <div class="stat-body"><div class="stat-label">Recent sessions unmarked</div><div class="stat-value"><?= $unmarked ?></div></div>
    </div>
</div>

<form method="get" class="toolbar mt-4" data-auto-submit>
    <div class="filter-form">
        <select name="course_id" aria-label="Course">
            <option value="">All my courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="batch_id" aria-label="Batch">
            <option value="">All batches</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['batch_id'] ?>" <?= $batchFilter === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['batch_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="below" aria-label="Students">
            <option value="">All students</option>
            <option value="1" <?= $belowOnly ? 'selected' : '' ?>>Below <?= MIN_ATTENDANCE ?>% only</option>
        </select>
    </div>
</form>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-people-group"></i> By batch</h2></div>
        <?php if (!$batchRows): ?>
            <div class="empty-state"><i class="fa-solid fa-people-group"></i><p>No active batches.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Batch</th><th>Sessions held</th><th>Attendance</th><th>Below <?= MIN_ATTENDANCE ?>%</th></tr></thead>
                    <tbody>
                    <?php foreach ($batchRows as $b): ?>
                        <?php $pct = (int) $b['marked'] ? (int) $b['attended'] / (int) $b['marked'] * 100 : null; ?>
                        <tr>
                            <td><div class="cell-main"><?= e($b['batch_name']) ?></div><span class="cell-sub"><?= e($b['course_code']) ?> · <?= (int) $b['students'] ?> students</span></td>
                            <td><?= (int) $b['sessions_held'] ?></td>
                            <td class="cell-progress">
                                <?php if ($pct === null): ?>
                                    <span class="text-muted text-sm">Not marked yet</span>
                                <?php else: ?>
                                    <div class="progress <?= $tone($pct) ?>"><span style="width: <?= min(100, $pct) ?>%"></span></div>
                                    <span class="cell-sub"><?= e(number_format($pct, 1)) ?>%</span>
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $b['below'] ? status_badge('danger', (string) (int) $b['below']) : status_badge('success', '0') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i> Recent class sessions</h2></div>
        <?php if (!$recentSessions): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><p>No class sessions held yet.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($recentSessions as $s): ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= e(format_date($s['class_date'], 'D, d M')) ?> · <?= e(substr($s['start_time'], 0, 5)) ?> · <?= e($s['batch_name']) ?></h4>
                            <p><?= e($s['course_code']) ?> · <?= e($s['teacher_name']) ?><?= $s['topic'] ? ' · ' . e($s['topic']) : '' ?></p>
                        </div>
                        <?php if ((int) $s['marked']): ?>
                            <span class="chip"><?= (int) $s['attended'] ?>/<?= (int) $s['marked'] ?> present</span>
                        <?php else: ?>
                            <?= status_badge('warning', 'Not marked') ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-user-graduate"></i> Students</h2></div>
    <?php if (!$students): ?>
        <div class="empty-state"><i class="fa-solid fa-user-check"></i><p>No students match the filter.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Student</th><th>Batch</th><th>Attended</th><th>Attendance</th></tr></thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                    <?php $pct = $s['attendance_percentage'] !== null ? (float) $s['attendance_percentage'] : null; ?>
                    <tr>
                        <td><div class="cell-main"><?= e($s['fullname']) ?></div><span class="cell-sub"><?= e($s['registration_no']) ?></span></td>
                        <td><?= e($s['batch_name']) ?><span class="cell-sub"><?= e($s['course_code']) ?></span></td>
                        <td><?= (int) $s['attended_sessions'] ?> / <?= (int) $s['marked_sessions'] ?></td>
                        <td class="cell-progress">
                            <?php if ($pct === null): ?>
                                <span class="text-muted text-sm">No sessions marked</span>
                            <?php else: ?>
                                <div class="progress <?= $tone($pct) ?>"><span style="width: <?= min(100, $pct) ?>%"></span></div>
                                <span class="cell-sub"><?= e(number_format($pct, 1)) ?>%</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
