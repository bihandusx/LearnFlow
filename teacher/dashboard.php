<?php
/**
 * Teacher dashboard.
 *
 * Shows today's classes (weekly timetable slots for today's weekday plus any
 * class sessions dated today), a summary of the batches I teach, submissions
 * waiting for marks, open parent meeting requests and recent announcements.
 * Everything is limited to my batches (TeacherRepository).
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$today = date('Y-m-d');

$batches = TeacherRepository::batches($conn, $me, false);
$activeBatches = array_filter($batches, static fn ($b) => in_array($b['status'], ['active', 'planned'], true));
$studentCount = (int) Db::value(
    $conn,
    "SELECT COUNT(DISTINCT e.student_id)
       FROM enrollments e JOIN batch_teachers bt ON bt.batch_id = e.batch_id AND bt.teacher_id = ?
      WHERE e.enrollment_status = 'Active'",
    [$me]
);
$toGrade = TeacherRepository::ungradedCount($conn, $me);
$meetingCounts = MeetingRepository::counts($conn, $me);
$openMeetings = (int) ($meetingCounts['pending'] ?? 0) + (int) ($meetingCounts['rescheduled'] ?? 0);

// Today's classes: dated sessions first, then weekly slots that have no session yet.
$sessionsToday = Db::all(
    $conn,
    "SELECT cs.*, b.batch_name, c.course_code, c.course_name, cr.room_name,
            (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id) AS marked
       FROM class_sessions cs
       JOIN batch_teachers bt ON bt.batch_id = cs.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = cs.batch_id
       JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN classrooms cr ON cr.classroom_id = cs.classroom_id
      WHERE cs.class_date = ? AND cs.status <> 'cancelled'
      ORDER BY cs.start_time",
    [$me, $today]
);
$sessionKeys = array_map(static fn ($s) => $s['batch_id'] . '|' . $s['start_time'], $sessionsToday);
$slotsToday = array_values(array_filter(
    TeacherRepository::timetable($conn, $me, (int) date('N')),
    static fn ($slot) => !in_array($slot['batch_id'] . '|' . $slot['start_time'], $sessionKeys, true)
));

$upcoming = Db::all(
    $conn,
    "SELECT cs.session_id, cs.batch_id, cs.class_date, cs.start_time, cs.end_time, cs.topic, b.batch_name, c.course_code
       FROM class_sessions cs
       JOIN batch_teachers bt ON bt.batch_id = cs.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = cs.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE cs.class_date > ? AND cs.class_date <= DATE_ADD(?, INTERVAL 7 DAY) AND cs.status = 'scheduled'
      ORDER BY cs.class_date, cs.start_time
      LIMIT 5",
    [$me, $today, $today]
);

$waiting = Db::all(
    $conn,
    "SELECT sub.submission_id, sub.submission_date, sub.submission_status, a.assessment_id, a.title, u.fullname, b.batch_name
       FROM assignment_submissions sub
       JOIN assessments a ON a.assessment_id = sub.assignment_id
       JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = a.batch_id
       JOIN user_accounts u ON u.user_id = sub.student_id
      WHERE sub.submission_status IN ('Submitted','Late')
      ORDER BY sub.submission_date
      LIMIT 5",
    [$me]
);

$announcements = Db::all(
    $conn,
    "SELECT an.announcement_id, an.title, an.content, an.posted_at, u.fullname AS author_name, b.batch_name
       FROM announcements an
       JOIN user_accounts u ON u.user_id = an.author_user_id
       LEFT JOIN batches b ON b.batch_id = an.batch_id
      WHERE an.status = 'published'
        AND (an.expiry_date IS NULL OR an.expiry_date >= NOW())
        AND (an.batch_id IS NULL OR EXISTS (SELECT 1 FROM batch_teachers bt WHERE bt.batch_id = an.batch_id AND bt.teacher_id = ?))
      ORDER BY an.posted_at DESC
      LIMIT 4",
    [$me]
);

$pageTitle = 'Dashboard';
$pageSubtitle = 'Your teaching day at a glance — ' . date('l, d F Y');
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-people-group"></i></span>
        <div class="stat-body"><div class="stat-label">Active batches</div><div class="stat-value"><?= count($activeBatches) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Active students</div><div class="stat-value"><?= $studentCount ?></div></div>
    </div>
    <a class="stat-card" href="<?= e(url('teacher/grading.php')) ?>">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-marker"></i></span>
        <div class="stat-body"><div class="stat-label">Waiting for marks</div><div class="stat-value"><?= $toGrade ?></div></div>
    </a>
    <a class="stat-card" href="<?= e(url('teacher/meetings.php')) ?>">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-handshake"></i></span>
        <div class="stat-body"><div class="stat-label">Open meeting requests</div><div class="stat-value"><?= $openMeetings ?></div></div>
    </a>
</div>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-calendar-day"></i> Today's classes</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/timetable.php')) ?>">Timetable</a>
        </div>
        <?php if (!$sessionsToday && !$slotsToday): ?>
            <div class="empty-state"><i class="fa-solid fa-mug-hot"></i><h3>No classes today</h3><p>Your weekly timetable has no classes on <?= e(date('l')) ?>.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($sessionsToday as $s): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="stat-icon tone-info"><i class="fa-solid fa-chalkboard"></i></span>
                            <div>
                                <h4><?= e($s['course_code'] . ' · ' . $s['batch_name']) ?></h4>
                                <p><?= e(substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5)) ?> · <?= e($s['room_name'] ?? $s['venue'] ?? 'Room not set') ?><?= $s['topic'] ? ' · ' . e($s['topic']) : '' ?></p>
                            </div>
                        </div>
                        <a class="btn btn-secondary btn-sm" href="<?= e(url('teacher/attendance.php', ['batch_id' => $s['batch_id'], 'session_id' => $s['session_id']])) ?>">
                            <i class="fa-solid fa-calendar-check"></i> <?= (int) $s['marked'] > 0 ? 'Attendance taken' : 'Take attendance' ?>
                        </a>
                    </div>
                <?php endforeach; ?>
                <?php foreach ($slotsToday as $slot): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="stat-icon tone-neutral"><i class="fa-solid fa-clock"></i></span>
                            <div>
                                <h4><?= e($slot['course_code'] . ' · ' . $slot['batch_name']) ?></h4>
                                <p><?= e(substr($slot['start_time'], 0, 5) . '–' . substr($slot['end_time'], 0, 5)) ?> · <?= e($slot['room_name'] ?? 'Room not set') ?> · <?= (int) $slot['teacher_id'] === $me ? 'You teach' : 'Lead: ' . e($slot['teacher_name']) ?></p>
                            </div>
                        </div>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/attendance.php', ['batch_id' => $slot['batch_id']])) ?>"><i class="fa-solid fa-plus"></i> Start session</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($upcoming): ?>
            <div class="card-body">
                <h3 class="dash-subhead">Next 7 days</h3>
                <ul class="timeline">
                    <?php foreach ($upcoming as $u): ?>
                        <li>
                            <div class="tl-title"><?= e($u['course_code'] . ' · ' . $u['batch_name']) ?><?= $u['topic'] ? ' — ' . e($u['topic']) : '' ?></div>
                            <div class="tl-meta"><?= e(format_date($u['class_date'], 'D, d M')) ?> · <?= e(substr($u['start_time'], 0, 5) . '–' . substr($u['end_time'], 0, 5)) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-marker"></i> Waiting for marks</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/grading.php')) ?>">Grading</a>
        </div>
        <?php if (!$waiting): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>All caught up</h3><p>New assignment submissions from your batches will appear here.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($waiting as $w): ?>
                    <a class="list-item list-link" href="<?= e(url('teacher/grading.php', ['assignment_id' => $w['assessment_id']])) ?>">
                        <div class="list-item-main">
                            <span class="avatar avatar-sm"><?= e(initials($w['fullname'])) ?></span>
                            <div>
                                <h4><?= e($w['fullname']) ?></h4>
                                <p><?= e($w['title']) ?> · <?= e($w['batch_name']) ?></p>
                            </div>
                        </div>
                        <div class="text-right">
                            <?= status_badge($w['submission_status'] === 'Late' ? 'late' : 'pending', $w['submission_status']) ?>
                            <div class="text-xs text-muted"><?= e(time_ago($w['submission_date'])) ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-people-group"></i> My batches</h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/courses.php')) ?>">View all</a>
    </div>
    <?php if (!$batches): ?>
        <div class="empty-state"><i class="fa-solid fa-chalkboard-user"></i><h3>No batches assigned yet</h3><p>An academic coordinator assigns teachers to batches. Your batches will appear here.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Batch</th><th>Term</th><th>My role</th><th>Students</th><th>Next session</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($batches as $b): ?>
                    <tr>
                        <td><div class="cell-main"><?= e($b['batch_name']) ?></div><span class="cell-sub"><?= e($b['course_code'] . ' — ' . $b['course_name']) ?></span></td>
                        <td><?= e($b['term_name']) ?></td>
                        <td><?= status_badge($b['teaching_role'] === 'lead' ? 'info' : 'neutral', ucfirst($b['teaching_role'])) ?></td>
                        <td><?= (int) $b['enrolled'] ?><?= (int) $b['pending'] ? ' <span class="cell-sub">+' . (int) $b['pending'] . ' pending</span>' : '' ?></td>
                        <td><?= $b['next_session'] ? e(format_datetime($b['next_session'])) : '<span class="text-muted">Not scheduled</span>' ?></td>
                        <td><?= status_badge($b['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-bullhorn"></i> Recent announcements</h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/announcements.php')) ?>">Manage</a>
    </div>
    <?php if (!$announcements): ?>
        <div class="empty-state"><i class="fa-solid fa-bullhorn"></i><p>No current announcements for your batches.</p></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($announcements as $a): ?>
                <div class="list-item">
                    <div class="flex-1">
                        <h4><?= e($a['title']) ?></h4>
                        <p><?= e(mb_strimwidth($a['content'], 0, 160, '…')) ?></p>
                        <p class="text-xs"><?= e($a['author_name']) ?> · <?= e($a['batch_name'] ?? 'All users') ?></p>
                    </div>
                    <small class="text-muted nowrap"><?= e(time_ago($a['posted_at'])) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
