<?php
/**
 * Student dashboard.
 * Fees to pay, headline numbers (courses, open tasks, attendance, progress),
 * next classes, pending assignments, upcoming exams and recent announcements.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

$enrolledCourseCount = (int) Db::value($conn, "
    SELECT COUNT(DISTINCT b.course_id) FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')", [$studentId]);

// Open assignment: published, window open, active batch, still accepting, not yet submitted.
$openAssignmentSql = "
      FROM assessments a
      JOIN assignments ass ON ass.assignment_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE a.assessment_type = 'assignment' AND a.status = 'published'
       AND (a.open_date IS NULL OR a.open_date <= NOW())
       AND (a.close_date IS NULL OR a.close_date >= NOW())
       AND EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id = ? AND e.batch_id = a.batch_id AND e.enrollment_status = 'Active')
       AND (ass.due_date >= NOW() OR ass.allow_late_submission = 1)
       AND NOT EXISTS (SELECT 1 FROM assignment_submissions sub WHERE sub.assignment_id = a.assessment_id AND sub.student_id = ?)";
$pendingAssignmentCount = (int) Db::value($conn, 'SELECT COUNT(*) ' . $openAssignmentSql, [$studentId, $studentId]);
$pendingAssignments = Db::all($conn, 'SELECT a.assessment_id, a.title, ass.due_date, c.course_name, b.batch_name ' . $openAssignmentSql . ' ORDER BY ass.due_date LIMIT 4', [$studentId, $studentId]);

$availableQuizCount = (int) Db::value($conn, "
    SELECT COUNT(*)
      FROM assessments a
      JOIN quizzes q ON q.quiz_id = a.assessment_id
     WHERE a.assessment_type = 'quiz' AND a.status = 'published'
       AND (a.open_date IS NULL OR a.open_date <= NOW())
       AND (a.close_date IS NULL OR a.close_date >= NOW())
       AND EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id = ? AND e.batch_id = a.batch_id AND e.enrollment_status = 'Active')
       AND (SELECT COUNT(*) FROM assessment_attempts aa WHERE aa.assessment_id = a.assessment_id AND aa.student_id = ?) < q.attempt_limit",
    [$studentId, $studentId]);

$upcomingExams = Db::all($conn, "
    SELECT a.assessment_id, a.title, ex.exam_date, ex.start_time, ex.end_time, ex.venue, c.course_name, b.batch_name
      FROM assessments a
      JOIN exams ex ON ex.exam_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE a.assessment_type = 'exam' AND a.status = 'published'
       AND TIMESTAMP(ex.exam_date, ex.end_time) >= NOW()
       AND EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id = ? AND e.batch_id = a.batch_id AND e.enrollment_status = 'Active')
     ORDER BY ex.exam_date, ex.start_time", [$studentId]);

$overallProgress = round((float) Db::value($conn, "
    SELECT COALESCE(AVG(COALESCE(smp.progress_percentage, 0)), 0)
      FROM modules m
      LEFT JOIN student_module_progress smp ON smp.module_id = m.module_id AND smp.student_id = ?
     WHERE EXISTS (SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                    WHERE e.student_id = ? AND b.course_id = m.course_id AND e.enrollment_status IN ('Active','Completed'))",
    [$studentId, $studentId]), 1);

// Present and late count as attended; excused sessions are left out.
$attendance = Db::one($conn, "
    SELECT SUM(attendance_status IN ('present','late')) AS attended, SUM(attendance_status IN ('present','late','absent')) AS counted
      FROM attendance WHERE student_id = ?", [$studentId]);
$attendanceRate = (int) ($attendance['counted'] ?? 0) > 0 ? round((int) $attendance['attended'] / (int) $attendance['counted'] * 100, 1) : 0;

$nextClasses = Db::all($conn, "
    SELECT cs.class_date, cs.start_time, cs.end_time, cs.venue, cs.topic, b.batch_name, c.course_name, u.fullname AS teacher_name
      FROM class_sessions cs
      JOIN batches b ON b.batch_id = cs.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN user_accounts u ON u.user_id = cs.teacher_id
     WHERE cs.status = 'scheduled' AND TIMESTAMP(cs.class_date, cs.end_time) >= NOW()
       AND EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id = ? AND e.batch_id = cs.batch_id AND e.enrollment_status = 'Active')
     ORDER BY cs.class_date, cs.start_time
     LIMIT 4", [$studentId]);

$recentAnnouncements = Db::all($conn, "
    SELECT an.announcement_id, an.title, an.content, an.posted_at, c.course_name, u.fullname AS author_name
      FROM announcements an
      LEFT JOIN batches b ON b.batch_id = an.batch_id
      LEFT JOIN courses c ON c.course_id = b.course_id
      JOIN user_accounts u ON u.user_id = an.author_user_id
     WHERE an.status = 'published' AND (an.expiry_date IS NULL OR an.expiry_date >= NOW())
       AND (an.batch_id IS NULL OR EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id = ? AND e.batch_id = an.batch_id AND e.enrollment_status IN ('Active','Completed')))
     ORDER BY an.posted_at DESC
     LIMIT 4", [$studentId]);

$outstandingFees = PaymentRepository::outstandingForStudent($conn, $studentId);
$pendingTuteCount = (int) Db::value($conn, "SELECT COUNT(*) FROM tute_purchases WHERE student_id = ? AND purchase_status = 'pending'", [$studentId]);
$amountDue = array_sum(array_column($outstandingFees, 'outstanding_amount'));
$pendingEnrolments = array_filter($outstandingFees, static fn ($fee) => $fee['enrollment_status'] === 'Pending');

$pendingTaskCount = $pendingAssignmentCount + $availableQuizCount + count($upcomingExams);
$progressTone = $overallProgress >= 75 ? 'success' : ($overallProgress >= 40 ? 'warning' : 'danger');
$attendanceTone = $attendanceRate >= 80 ? 'success' : ($attendanceRate >= 60 ? 'warning' : 'danger');

$pageTitle = 'Dashboard';
$pageSubtitle = 'Welcome back, ' . Auth::name();
require '../includes/layout_top.php';
?>
<?php if ($pendingEnrolments): ?>
    <div class="alert alert-warning">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span><?= count($pendingEnrolments) ?> enrolment(s) are waiting for the first course fee payment. Pay to activate your access to classes and materials.</span>
        <a class="btn btn-primary btn-sm" href="<?= e(url('student/payments.php')) ?>"><i class="fa-solid fa-credit-card"></i> Pay now</a>
    </div>
<?php elseif ($amountDue > 0 || $pendingTuteCount > 0): ?>
    <div class="alert alert-info">
        <i class="fa-solid fa-wallet"></i>
        <span>You have <?= $amountDue > 0 ? e(money($amountDue)) . ' in outstanding course fees' : '' ?><?= $amountDue > 0 && $pendingTuteCount ? ' and ' : '' ?><?= $pendingTuteCount ? $pendingTuteCount . ' unpaid tute purchase(s)' : '' ?>.</span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/payments.php')) ?>">View payments</a>
    </div>
<?php endif; ?>

<div class="stat-grid">
    <a class="stat-card" href="<?= e(url('student/courses.php')) ?>">
        <span class="stat-icon"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">My courses</div><div class="stat-value"><?= $enrolledCourseCount ?></div></div>
    </a>
    <a class="stat-card" href="<?= e(url('student/assignments.php')) ?>">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-list-check"></i></span>
        <div class="stat-body">
            <div class="stat-label">Open tasks</div>
            <div class="stat-value"><?= $pendingTaskCount ?></div>
            <div class="stat-meta"><?= $pendingAssignmentCount ?> assignments · <?= $availableQuizCount ?> quizzes · <?= count($upcomingExams) ?> exams</div>
        </div>
    </a>
    <a class="stat-card" href="<?= e(url('student/attendance.php')) ?>">
        <span class="stat-icon tone-<?= $attendanceTone ?>"><i class="fa-solid fa-user-check"></i></span>
        <div class="stat-body"><div class="stat-label">Attendance</div><div class="stat-value"><?= e((string) $attendanceRate) ?>%</div></div>
    </a>
    <a class="stat-card" href="<?= e(url('student/progress.php')) ?>">
        <span class="stat-icon tone-<?= $progressTone ?>"><i class="fa-solid fa-chart-line"></i></span>
        <div class="stat-body">
            <div class="stat-label">Learning progress</div>
            <div class="stat-value"><?= e((string) $overallProgress) ?>%</div>
            <div class="progress tone-<?= $progressTone ?> mt-1"><span style="width: <?= e((string) min(100, $overallProgress)) ?>%"></span></div>
        </div>
    </a>
</div>

<div class="grid-2 align-start">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-calendar-day"></i> Next classes</h2>
            <a href="<?= e(url('student/schedule.php')) ?>" class="btn btn-ghost btn-sm">Schedule</a>
        </div>
        <?php if (!$nextClasses): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar"></i><p>No upcoming classes are scheduled.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($nextClasses as $class): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="date-tile"><strong><?= e(date('d', strtotime($class['class_date']))) ?></strong><small><?= e(date('M', strtotime($class['class_date']))) ?></small></span>
                            <div class="flex-1">
                                <h4><?= e($class['topic'] ?: $class['course_name']) ?></h4>
                                <div class="meta-row">
                                    <span><i class="fa-solid fa-clock"></i> <?= e(date('h:i A', strtotime($class['start_time']))) ?> – <?= e(date('h:i A', strtotime($class['end_time']))) ?></span>
                                    <span><i class="fa-solid fa-book-open"></i> <?= e($class['course_name']) ?></span>
                                    <?php if ($class['venue']): ?><span><i class="fa-solid fa-location-dot"></i> <?= e($class['venue']) ?></span><?php endif; ?>
                                    <span><i class="fa-solid fa-chalkboard-user"></i> <?= e($class['teacher_name']) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-file-lines"></i> Assignments due</h2>
            <a href="<?= e(url('student/assignments.php')) ?>" class="btn btn-ghost btn-sm">All assignments</a>
        </div>
        <?php if (!$pendingAssignments): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><p>You are all caught up.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($pendingAssignments as $assignment): ?>
                    <?php
                    $secondsLeft = strtotime($assignment['due_date']) - time();
                    $overdue = $secondsLeft < 0;
                    $daysLeft = (int) floor(max(0, $secondsLeft) / 86400);
                    ?>
                    <a class="list-item list-link" href="<?= e(url('student/assignment_details.php', ['id' => (int) $assignment['assessment_id']])) ?>">
                        <div class="flex-1">
                            <h4><?= e($assignment['title']) ?></h4>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-book-open"></i> <?= e($assignment['course_name']) ?></span>
                                <span><i class="fa-solid fa-clock"></i> Due <?= e(format_datetime($assignment['due_date'])) ?></span>
                            </div>
                        </div>
                        <?= $overdue ? status_badge('danger', 'Late') : status_badge($daysLeft <= 2 ? 'warning' : 'info', $daysLeft === 0 ? 'Due today' : $daysLeft . ' day(s) left') ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-file-pen"></i> Upcoming exams</h2>
            <a href="<?= e(url('student/exams.php')) ?>" class="btn btn-ghost btn-sm">All exams</a>
        </div>
        <?php if (!$upcomingExams): ?>
            <div class="empty-state"><i class="fa-solid fa-file-pen"></i><p>No upcoming exams.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach (array_slice($upcomingExams, 0, 3) as $exam): ?>
                    <a class="list-item list-link" href="<?= e(url('student/exam_attempt.php', ['id' => (int) $exam['assessment_id']])) ?>">
                        <div class="list-item-main">
                            <span class="date-tile"><strong><?= e(date('d', strtotime($exam['exam_date']))) ?></strong><small><?= e(date('M', strtotime($exam['exam_date']))) ?></small></span>
                            <div class="flex-1">
                                <h4><?= e($exam['title']) ?></h4>
                                <div class="meta-row">
                                    <span><i class="fa-solid fa-clock"></i> <?= e(date('h:i A', strtotime($exam['start_time']))) ?> – <?= e(date('h:i A', strtotime($exam['end_time']))) ?></span>
                                    <span><i class="fa-solid fa-book-open"></i> <?= e($exam['course_name']) ?></span>
                                    <span><i class="fa-solid fa-location-dot"></i> <?= e($exam['venue'] ?: 'Online') ?></span>
                                </div>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-bullhorn"></i> Announcements</h2>
            <a href="<?= e(url('student/announcements.php')) ?>" class="btn btn-ghost btn-sm">View all</a>
        </div>
        <?php if (!$recentAnnouncements): ?>
            <div class="empty-state"><i class="fa-solid fa-bullhorn"></i><p>No announcements right now.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($recentAnnouncements as $announcement): ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= e($announcement['title']) ?></h4>
                            <p><?= e(mb_strimwidth(strip_tags((string) $announcement['content']), 0, 140, '...')) ?></p>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-<?= $announcement['course_name'] ? 'book-open' : 'building-columns' ?>"></i> <?= e($announcement['course_name'] ?: 'Institute') ?></span>
                                <span><i class="fa-solid fa-user"></i> <?= e($announcement['author_name']) ?></span>
                                <span><i class="fa-solid fa-clock"></i> <?= e(time_ago($announcement['posted_at'])) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
