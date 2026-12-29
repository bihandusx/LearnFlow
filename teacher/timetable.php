<?php
/**
 * My weekly timetable (teacher).
 *
 * Shows the active timetable slots of every batch I am assigned to (whether I
 * am the slot's teacher or assisting the lead), laid out Monday to Sunday,
 * plus the dated class sessions of the next two weeks. The timetable itself
 * is planned by academic coordinators (a trigger prevents room / teacher
 * clashes), so this page is read-only.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$slots = TeacherRepository::timetable($conn, $me);
$byDay = array_fill_keys(array_keys(TeacherRepository::DAYS), []);
$weeklyMinutes = 0;
foreach ($slots as $slot) {
    $byDay[(int) $slot['day_of_week']][] = $slot;
    if ((int) $slot['teacher_id'] === $me) {
        $weeklyMinutes += (int) ((strtotime($slot['end_time']) - strtotime($slot['start_time'])) / 60);
    }
}
$todayNumber = (int) date('N');

$sessions = Db::all(
    $conn,
    "SELECT cs.*, b.batch_name, c.course_code, cr.room_name, u.fullname AS teacher_name
       FROM class_sessions cs
       JOIN batch_teachers bt ON bt.batch_id = cs.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = cs.batch_id
       JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN classrooms cr ON cr.classroom_id = cs.classroom_id
       LEFT JOIN user_accounts u ON u.user_id = cs.teacher_id
      WHERE cs.class_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
      ORDER BY cs.class_date, cs.start_time",
    [$me]
);

$pageTitle = 'Timetable';
$pageSubtitle = 'Your weekly classes and upcoming sessions';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-calendar-week"></i></span>
        <div class="stat-body"><div class="stat-label">Weekly classes</div><div class="stat-value"><?= count($slots) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Hours you lead / week</div><div class="stat-value"><?= e(rtrim(rtrim(number_format($weeklyMinutes / 60, 1), '0'), '.')) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-calendar-days"></i></span>
        <div class="stat-body"><div class="stat-label">Sessions next 14 days</div><div class="stat-value"><?= count($sessions) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-calendar-week"></i> Weekly timetable</h2></div>
    <div class="card-body">
        <?php if (!$slots): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><h3>No timetable yet</h3><p>Coordinators publish the weekly timetable for your batches.</p></div>
        <?php else: ?>
            <div class="timetable">
                <?php foreach (TeacherRepository::DAYS as $num => $dayName): ?>
                    <div class="timetable-day<?= $num === $todayNumber ? ' is-today' : '' ?>">
                        <h4><?= e($dayName) ?><?= $num === $todayNumber ? ' · Today' : '' ?></h4>
                        <?php foreach ($byDay[$num] as $slot): ?>
                            <div class="timetable-slot<?= (int) $slot['teacher_id'] === $me ? '' : ' is-assisting' ?>">
                                <strong><?= e(substr($slot['start_time'], 0, 5) . '–' . substr($slot['end_time'], 0, 5)) ?></strong>
                                <span><?= e($slot['course_code'] . ' · ' . $slot['batch_name']) ?></span>
                                <span><i class="fa-solid fa-door-open"></i> <?= e($slot['room_name'] ?? 'Room not set') ?></span>
                                <span><?= (int) $slot['teacher_id'] === $me ? 'You teach' : 'Assisting ' . e($slot['teacher_name']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-calendar-days"></i> Sessions in the next 14 days</h2></div>
    <?php if (!$sessions): ?>
        <div class="empty-state"><i class="fa-solid fa-calendar"></i><p>No dated class sessions in the next two weeks. You can start a session from the Attendance page.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Time</th><th>Batch</th><th>Topic</th><th>Room</th><th>Teacher</th><th>Status</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($sessions as $s): ?>
                    <tr>
                        <td class="cell-main"><?= e(format_date($s['class_date'], 'D, d M')) ?></td>
                        <td><?= e(substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5)) ?></td>
                        <td><?= e($s['course_code'] . ' · ' . $s['batch_name']) ?></td>
                        <td><?= e($s['topic'] ?? '—') ?></td>
                        <td><?= e($s['room_name'] ?? $s['venue'] ?? '—') ?></td>
                        <td><?= e((int) $s['teacher_id'] === $me ? 'You' : $s['teacher_name']) ?></td>
                        <td><?= status_badge($s['status']) ?></td>
                        <td class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/attendance.php', ['batch_id' => (int) $s['batch_id'], 'session_id' => (int) $s['session_id']])) ?>"><i class="fa-solid fa-calendar-check"></i> Attendance</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
