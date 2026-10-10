<?php
/**
 * Attendance of the active child (read-only).
 *
 * Attendance rate = (present + late) / all marked sessions. Excused absences
 * are listed but still count as a missed class in the rate, the same rule
 * the courses page and dashboard use.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/academic.php';

$pageTitle = 'Attendance';
$pageSubtitle = $activeChild ? 'Class attendance for ' . $activeChild['fullname'] : 'Your child\'s attendance';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$records = Db::all(
    $conn,
    "SELECT a.attendance_status, a.marked_at, cs.class_date, cs.start_time, cs.end_time, cs.topic,
            c.course_id, c.course_code, c.course_name, b.batch_name
       FROM attendance a
       JOIN class_sessions cs ON cs.session_id = a.session_id
       JOIN batches b ON b.batch_id = cs.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE a.student_id = ?
      ORDER BY cs.class_date DESC, cs.start_time DESC",
    [$activeChildId]
);

$totals = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
$byCourse = [];
foreach ($records as $r) {
    $totals[$r['attendance_status']]++;
    $id = (int) $r['course_id'];
    $byCourse[$id] = $byCourse[$id] ?? ['name' => $r['course_name'], 'code' => $r['course_code'], 'total' => 0, 'attended' => 0, 'absent' => 0];
    $byCourse[$id]['total']++;
    $byCourse[$id]['attended'] += in_array($r['attendance_status'], ['present', 'late'], true) ? 1 : 0;
    $byCourse[$id]['absent'] += $r['attendance_status'] === 'absent' ? 1 : 0;
}
uasort($byCourse, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
$rate = $records ? (int) round(($totals['present'] + $totals['late']) / count($records) * 100) : null;

$courseFilter = input_int('course');
if ($courseFilter && !isset($byCourse[$courseFilter])) {
    $courseFilter = 0;
}
$visible = $courseFilter ? array_filter($records, static fn ($r) => (int) $r['course_id'] === $courseFilter) : $records;

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-percent"></i></span>
        <div class="stat-body">
            <div class="stat-label">Attendance rate</div>
            <div class="stat-value"><?= $rate !== null ? $rate . '%' : '-' ?></div>
            <div class="stat-meta"><?= count($records) ?> sessions recorded</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-user-check"></i></span>
        <div class="stat-body"><div class="stat-label">Present</div><div class="stat-value"><?= $totals['present'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-user-clock"></i></span>
        <div class="stat-body"><div class="stat-label">Late</div><div class="stat-value"><?= $totals['late'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-xmark"></i></span>
        <div class="stat-body">
            <div class="stat-label">Absent</div>
            <div class="stat-value"><?= $totals['absent'] ?></div>
            <?php if ($totals['excused']): ?><div class="stat-meta"><?= $totals['excused'] ?> excused</div><?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$records): ?>
    <section class="card mt-4">
        <div class="empty-state">
            <i class="fa-solid fa-calendar-check"></i>
            <h3>No attendance recorded yet</h3>
            <p>Teachers mark attendance after each class; records for <?= e($activeChild['fullname']) ?> will appear here.</p>
        </div>
    </section>
<?php else: ?>
    <section class="card mt-4">
        <div class="card-header"><h2><i class="fa-solid fa-layer-group"></i> By course</h2></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Course</th><th class="text-right">Sessions</th><th class="text-right">Attended</th><th class="text-right">Absent</th><th>Rate</th></tr></thead>
                <tbody>
                <?php foreach ($byCourse as $c): ?>
                    <?php $pct = (int) round($c['attended'] / $c['total'] * 100); ?>
                    <tr>
                        <td><span class="cell-main"><?= e($c['name']) ?></span><span class="cell-sub"><?= e($c['code']) ?></span></td>
                        <td class="text-right"><?= $c['total'] ?></td>
                        <td class="text-right"><?= $c['attended'] ?></td>
                        <td class="text-right"><?= $c['absent'] ?></td>
                        <td class="cell-progress">
                            <div class="progress-row">
                                <div class="progress <?= e(parent_pct_tone($pct)) ?>"><span style="width: <?= $pct ?>%"></span></div>
                                <small><?= $pct ?>%</small>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card mt-4">
        <div class="card-header">
            <h2><i class="fa-solid fa-list"></i> Session history</h2>
            <form method="get" class="toolbar mb-0" data-auto-submit>
                <label for="course" class="sr-only">Course</label>
                <select id="course" name="course" class="form-control form-control-sm">
                    <option value="0">All courses</option>
                    <?php foreach ($byCourse as $id => $c): ?>
                        <option value="<?= (int) $id ?>" <?= $courseFilter === $id ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-ghost btn-sm">Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Course</th><th>Time</th><th>Topic</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($visible as $r): ?>
                    <tr>
                        <td class="nowrap"><?= e(format_date($r['class_date'], 'D, d M Y')) ?></td>
                        <td><span class="cell-main"><?= e($r['course_name']) ?></span><span class="cell-sub"><?= e($r['batch_name']) ?></span></td>
                        <td class="nowrap"><?= $r['start_time'] ? e(date('h:i A', strtotime($r['start_time']))) . ' – ' . e(date('h:i A', strtotime($r['end_time']))) : '-' ?></td>
                        <td><?= e($r['topic'] ?: '-') ?></td>
                        <td><?= status_badge($r['attendance_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php require '../includes/layout_bottom.php'; ?>
