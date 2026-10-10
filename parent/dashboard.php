<?php
/**
 * Parent dashboard.
 *
 * Overview of the ACTIVE child only (chosen with the top-bar switcher):
 * enrolled courses with module progress, attendance rate, recent exam
 * results, upcoming assignments and exams, outstanding fees (paid through the
 * shared demo checkout) and open meeting requests. A side card lists every
 * linked child so the parent can switch quickly.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/academic.php';

$pageTitle = 'Dashboard';
$pageSubtitle = $activeChild ? 'Overview for ' . $activeChild['fullname'] : 'Welcome to the parent portal';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

/* Courses (module progress = completed modules / modules in the course). */
$courses = Db::all(
    $conn,
    "SELECT e.enrollment_id, e.enrollment_status, c.course_code, c.course_name, b.batch_name,
            (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS module_count,
            (SELECT COUNT(*) FROM student_module_progress smp
               JOIN modules m2 ON m2.module_id = smp.module_id
              WHERE m2.course_id = c.course_id AND smp.student_id = e.student_id
                AND smp.progress_status = 'completed') AS modules_done
       FROM enrollments e
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE e.student_id = ? AND e.enrollment_status IN ('Active', 'Pending', 'Completed')
      ORDER BY c.course_name",
    [$activeChildId]
);

/* Attendance: present and late count as attended. */
$att = Db::one(
    $conn,
    "SELECT COUNT(*) AS total, COALESCE(SUM(attendance_status IN ('present', 'late')), 0) AS attended
       FROM attendance WHERE student_id = ?",
    [$activeChildId]
);
$attendancePct = (int) $att['total'] > 0 ? (int) round($att['attended'] / $att['total'] * 100) : null;

/* Exam results. */
$recentResults = Db::all(
    $conn,
    "SELECT ax.title, ax.total_marks, att.score, att.grade, c.course_name, ex.exam_date
       FROM assessment_attempts att
       JOIN assessments ax ON ax.assessment_id = att.assessment_id
       JOIN exams ex ON ex.exam_id = ax.assessment_id
       JOIN batches b ON b.batch_id = ax.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE att.student_id = ? AND att.score IS NOT NULL
      ORDER BY ex.exam_date DESC, att.attempt_id DESC
      LIMIT 4",
    [$activeChildId]
);
$averagePct = Db::value(
    $conn,
    "SELECT AVG(att.score / NULLIF(ax.total_marks, 0) * 100)
       FROM assessment_attempts att
       JOIN assessments ax ON ax.assessment_id = att.assessment_id AND ax.assessment_type = 'exam'
      WHERE att.student_id = ? AND att.score IS NOT NULL",
    [$activeChildId]
);
$averagePct = $averagePct !== null ? (int) round((float) $averagePct) : null;

/* Upcoming work: unsubmitted assignments not yet due + exams from today on. */
$upcoming = [];
$dueAssignments = Db::all(
    $conn,
    "SELECT ax.title, asg.due_date, c.course_name
       FROM assignments asg
       JOIN assessments ax ON ax.assessment_id = asg.assignment_id
       JOIN enrollments e ON e.batch_id = ax.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Active', 'Pending')
       JOIN batches b ON b.batch_id = ax.batch_id
       JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN assignment_submissions s ON s.assignment_id = asg.assignment_id AND s.student_id = e.student_id
      WHERE ax.status = 'published' AND s.submission_id IS NULL AND asg.due_date >= NOW()
      ORDER BY asg.due_date
      LIMIT 6",
    [$activeChildId]
);
foreach ($dueAssignments as $a) {
    $upcoming[] = ['type' => 'Assignment', 'icon' => 'fa-file-pen', 'tone' => 'tone-warning', 'title' => $a['title'], 'course' => $a['course_name'], 'when' => $a['due_date'], 'label' => 'Due ' . format_datetime($a['due_date'])];
}
$upcomingExams = Db::all(
    $conn,
    "SELECT ax.title, ex.exam_date, ex.start_time, ex.venue, c.course_name
       FROM exams ex
       JOIN assessments ax ON ax.assessment_id = ex.exam_id
       JOIN enrollments e ON e.batch_id = ax.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Active', 'Pending')
       JOIN batches b ON b.batch_id = ax.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE ax.status <> 'draft' AND ex.exam_date >= CURDATE()
      ORDER BY ex.exam_date, ex.start_time
      LIMIT 6",
    [$activeChildId]
);
foreach ($upcomingExams as $x) {
    $when = $x['exam_date'] . ' ' . ($x['start_time'] ?? '00:00:00');
    $upcoming[] = ['type' => 'Exam', 'icon' => 'fa-file-signature', 'tone' => 'tone-info', 'title' => $x['title'], 'course' => $x['course_name'], 'when' => $when, 'label' => ($x['start_time'] ? format_datetime($when) : format_date($x['exam_date'])) . ($x['venue'] ? ' · ' . $x['venue'] : '')];
}
usort($upcoming, static fn ($a, $b) => strcmp($a['when'], $b['when']));
$upcoming = array_slice($upcoming, 0, 6);

/* Fees and meetings. */
$fees = PaymentRepository::outstandingForStudent($conn, $activeChildId);
$feesTotal = array_sum(array_map(static fn ($f) => (float) $f['outstanding_amount'], $fees));

$meetings = array_slice(array_values(array_filter(
    MeetingRepository::forParent($conn, $parentId, $activeChildId),
    static fn ($m) => in_array($m['meeting_status'], MeetingRepository::OPEN_STATUSES, true)
)), 0, 3);

require '../includes/layout_top.php';
?>
<section class="card child-hero">
    <div class="card-body">
        <span class="avatar avatar-lg"><?= e(initials($activeChild['fullname'])) ?></span>
        <div class="flex-1">
            <h2><?= e($activeChild['fullname']) ?></h2>
            <p class="text-muted"><?= e($activeChild['registration_no']) ?> · <?= e($activeChild['relationship_type']) ?></p>
        </div>
        <div class="page-actions">
            <a href="<?= e(url('parent/contact.php', ['box' => 'compose'])) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-envelope"></i> Message a teacher</a>
            <a href="<?= e(url('parent/meetings.php')) ?>" class="btn btn-secondary btn-sm"><i class="fa-solid fa-handshake"></i> Request a meeting</a>
        </div>
    </div>
</section>

<div class="stat-grid mt-4">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Courses</div><div class="stat-value"><?= count($courses) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-calendar-check"></i></span>
        <div class="stat-body">
            <div class="stat-label">Attendance</div>
            <div class="stat-value"><?= $attendancePct !== null ? $attendancePct . '%' : '-' ?></div>
            <div class="stat-meta"><?= (int) $att['attended'] ?> of <?= (int) $att['total'] ?> classes</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-chart-simple"></i></span>
        <div class="stat-body">
            <div class="stat-label">Exam average</div>
            <div class="stat-value"><?= $averagePct !== null ? $averagePct . '%' : '-' ?></div>
            <?php if ($averagePct !== null): ?><div class="stat-meta">Grade <?= e(parent_grade_letter($averagePct)) ?></div><?php endif; ?>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon <?= $feesTotal > 0 ? 'tone-danger' : 'tone-success' ?>"><i class="fa-solid fa-file-invoice-dollar"></i></span>
        <div class="stat-body">
            <div class="stat-label">Outstanding fees</div>
            <div class="stat-value"><?= money_html($feesTotal) ?></div>
        </div>
    </div>
</div>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-book-open"></i> Courses</h2>
            <a href="<?= e(url('parent/courses.php')) ?>" class="btn btn-ghost btn-sm">View all</a>
        </div>
        <?php if (!$courses): ?>
            <div class="empty-state"><i class="fa-solid fa-book"></i><p>Not enrolled in any course yet.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($courses as $c): ?>
                    <?php $pct = (int) $c['module_count'] > 0 ? (int) round($c['modules_done'] / $c['module_count'] * 100) : null; ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= e($c['course_name']) ?></h4>
                            <p><?= e($c['course_code']) ?> · <?= e($c['batch_name']) ?></p>
                            <?php if ($pct !== null): ?>
                                <div class="progress-row mt-1">
                                    <div class="progress <?= e(parent_pct_tone($pct)) ?>"><span style="width: <?= $pct ?>%"></span></div>
                                    <small><?= $pct ?>%</small>
                                </div>
                            <?php else: ?>
                                <p class="text-xs">No modules published yet.</p>
                            <?php endif; ?>
                        </div>
                        <?= status_badge(strtolower($c['enrollment_status']), $c['enrollment_status']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-calendar-day"></i> Upcoming assignments &amp; exams</h2>
            <a href="<?= e(url('parent/assignments.php')) ?>" class="btn btn-ghost btn-sm">Assignments</a>
        </div>
        <?php if (!$upcoming): ?>
            <div class="empty-state"><i class="fa-solid fa-mug-hot"></i><p>Nothing due in the coming days.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($upcoming as $u): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="stat-icon <?= e($u['tone']) ?>"><i class="fa-solid <?= e($u['icon']) ?>"></i></span>
                            <div>
                                <h4><?= e($u['title']) ?></h4>
                                <p><?= e($u['course']) ?> · <?= e($u['label']) ?></p>
                            </div>
                        </div>
                        <span class="badge badge-plain badge-neutral"><?= e($u['type']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-file-signature"></i> Recent exam results</h2>
            <a href="<?= e(url('parent/results.php')) ?>" class="btn btn-ghost btn-sm">All results</a>
        </div>
        <?php if (!$recentResults): ?>
            <div class="empty-state"><i class="fa-solid fa-chart-simple"></i><p>No graded exams yet.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Exam</th><th>Date</th><th class="text-right">Score</th><th>Grade</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentResults as $r): ?>
                        <?php $pct = parent_score_pct($r['score'], $r['total_marks']); ?>
                        <tr>
                            <td><span class="cell-main"><?= e($r['title']) ?></span><span class="cell-sub"><?= e($r['course_name']) ?></span></td>
                            <td class="nowrap"><?= e(format_date($r['exam_date'])) ?></td>
                            <td class="text-right"><?= $pct ?>%</td>
                            <td><span class="badge badge-plain badge-primary"><?= e($r['grade'] ?: parent_grade_letter($pct)) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-file-invoice-dollar"></i> Outstanding fees</h2>
            <a href="<?= e(url('parent/payments.php')) ?>" class="btn btn-ghost btn-sm">Payments</a>
        </div>
        <?php if (!$fees): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><p>All course fees are paid.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($fees as $f): ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= e($f['course_name']) ?></h4>
                            <p><?= e($f['batch_name']) ?> · <strong><?= e(money($f['outstanding_amount'])) ?></strong> due</p>
                        </div>
                        <a href="<?= e(url('payments/checkout.php', ['type' => 'course', 'id' => (int) $f['enrollment_id']])) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-credit-card"></i> Pay</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-handshake"></i> Upcoming meetings</h2>
            <a href="<?= e(url('parent/meetings.php')) ?>" class="btn btn-ghost btn-sm">All requests</a>
        </div>
        <?php if (!$meetings): ?>
            <div class="empty-state"><i class="fa-solid fa-handshake"></i><p>No open meeting requests.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($meetings as $m): ?>
                    <?php $when = $m['confirmed_datetime'] ?: ($m['preferred_date'] . ' ' . $m['preferred_time']); ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= e($m['subject']) ?></h4>
                            <p>With <?= e($m['recipient_name']) ?> · <?= e(format_datetime($when)) ?></p>
                        </div>
                        <?= ($m['meeting_status'] === 'rescheduled' ? status_badge('proposed', 'New time proposed') : status_badge($m['meeting_status'])) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-children"></i> My children</h2>
            <a href="<?= e(url('parent/children.php')) ?>" class="btn btn-ghost btn-sm">Manage</a>
        </div>
        <div class="list">
            <?php foreach ($children as $child): ?>
                <div class="list-item">
                    <div class="list-item-main">
                        <span class="avatar"><?= e(initials($child['fullname'])) ?></span>
                        <div>
                            <h4><?= e($child['fullname']) ?></h4>
                            <p><?= e($child['registration_no']) ?></p>
                        </div>
                    </div>
                    <?php if ((int) $child['student_id'] === $activeChildId): ?>
                        <?= status_badge('success', 'Viewing') ?>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('parent/switch_child.php')) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="student_id" value="<?= (int) $child['student_id'] ?>">
                            <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-repeat"></i> Switch</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
