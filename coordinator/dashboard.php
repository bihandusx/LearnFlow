<?php
/**
 * Coordinator dashboard.
 *
 * Everything is limited to the coordinator's own courses (assigned courses +
 * courses of the department they head, see CoordinatorRepository):
 *  - KPIs: courses, active batches, teachers, enrolled students,
 *    resources waiting for approval, open parent meeting requests;
 *  - upcoming exams;
 *  - batches that still have no lead teacher (they cannot run properly);
 *  - newest resources waiting for review and quick links.
 */
require __DIR__ . '/includes/bootstrap.php';

$in = CoordinatorRepository::in($myCourseIds);

$stats = [
    'courses' => count($myCourseIds),
    'batches' => (int) Db::value($conn, "SELECT COUNT(*) FROM batches WHERE status = 'active' AND course_id IN ($in)", $myCourseIds),
    'teachers' => (int) Db::value(
        $conn,
        "SELECT COUNT(DISTINCT bt.teacher_id) FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id
          WHERE b.status IN ('planned', 'active') AND b.course_id IN ($in)",
        $myCourseIds
    ),
    'students' => (int) Db::value(
        $conn,
        "SELECT COUNT(DISTINCT e.student_id) FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
          WHERE e.enrollment_status = 'Active' AND b.course_id IN ($in)",
        $myCourseIds
    ),
    'pending' => (int) Db::value(
        $conn,
        "SELECT COUNT(*) FROM learning_resources lr JOIN modules m ON m.module_id = lr.module_id
          WHERE lr.approval_status = 'pending' AND m.course_id IN ($in)",
        $myCourseIds
    ),
    'meetings' => (int) Db::value(
        $conn,
        "SELECT COUNT(*) FROM meeting_requests WHERE recipient_user_id = ? AND meeting_status IN ('pending', 'rescheduled')",
        [$coordinatorId]
    ),
];

$upcomingExams = Db::all(
    $conn,
    "SELECT a.assessment_id, a.title, a.status, x.exam_date, x.start_time, x.end_time, x.venue,
            b.batch_name, c.course_code, c.course_name
       FROM exams x
       JOIN assessments a ON a.assessment_id = x.exam_id
       JOIN batches b ON b.batch_id = a.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE x.exam_date >= CURDATE() AND b.course_id IN ($in)
      ORDER BY x.exam_date, x.start_time
      LIMIT 6",
    $myCourseIds
);

// A batch without a lead teacher has nobody accountable for teaching and grading.
$batchesWithoutLead = Db::all(
    $conn,
    "SELECT b.batch_id, b.batch_name, b.start_date, b.status, c.course_name,
            (SELECT COUNT(*) FROM batch_teachers bt WHERE bt.batch_id = b.batch_id) AS teacher_count
       FROM batches b
       JOIN courses c ON c.course_id = b.course_id
      WHERE b.status IN ('planned', 'active') AND b.course_id IN ($in)
        AND NOT EXISTS (SELECT 1 FROM batch_teachers bt WHERE bt.batch_id = b.batch_id AND bt.teaching_role = 'lead')
      ORDER BY b.start_date",
    $myCourseIds
);

$pendingResources = Db::all(
    $conn,
    "SELECT lr.resource_id, lr.title, lr.resource_type, lr.upload_date, u.fullname AS uploader, c.course_name
       FROM learning_resources lr
       JOIN modules m ON m.module_id = lr.module_id
       JOIN courses c ON c.course_id = m.course_id
       JOIN user_accounts u ON u.user_id = lr.uploaded_by_user_id
      WHERE lr.approval_status = 'pending' AND m.course_id IN ($in)
      ORDER BY lr.upload_date
      LIMIT 5",
    $myCourseIds
);

$quickLinks = [
    ['coordinator/batches.php', 'people-group', 'bg-blue', 'Batches & Teachers', 'Create batches and assign lead or assistant teachers.'],
    ['coordinator/timetable.php', 'calendar-week', 'bg-teal', 'Timetable', 'Plan weekly class slots without room or teacher clashes.'],
    ['coordinator/exam_schedules.php', 'file-signature', 'bg-orange', 'Exam Schedules', 'Schedule exams, venues and pass marks.'],
    ['coordinator/learning_resources.php', 'folder-open', 'bg-green', 'Resource Approvals', 'Review materials uploaded by teachers.'],
    ['coordinator/course_progress.php', 'bars-progress', 'bg-purple', 'Course Progress', 'Monitor student progress and completion.'],
    ['coordinator/academic_reports.php', 'chart-column', 'bg-red', 'Academic Reports', 'Generate term reports for students.'],
];

$pageTitle = 'Dashboard';
$pageSubtitle = 'Overview of the courses you coordinate';
require '../includes/layout_top.php';
?>
<?php if (!$myCourseIds): ?>
    <div class="alert alert-info mb-2"><i class="fa-solid fa-circle-info"></i><span>You are not responsible for any course yet. The registrar assigns coordinators to courses or departments.</span></div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">My courses</div><div class="stat-value"><?= $stats['courses'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-people-group"></i></span>
        <div class="stat-body"><div class="stat-label">Active batches</div><div class="stat-value"><?= $stats['batches'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Teachers</div><div class="stat-value"><?= $stats['teachers'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Enrolled students</div><div class="stat-value"><?= $stats['students'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-folder-open"></i></span>
        <div class="stat-body">
            <div class="stat-label">Pending approvals</div><div class="stat-value"><?= $stats['pending'] ?></div>
            <div class="stat-meta"><a href="<?= e(url('coordinator/learning_resources.php')) ?>">Review queue</a></div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-handshake"></i></span>
        <div class="stat-body">
            <div class="stat-label">Meeting requests</div><div class="stat-value"><?= $stats['meetings'] ?></div>
            <div class="stat-meta"><a href="<?= e(url('coordinator/meetings.php')) ?>">Open inbox</a></div>
        </div>
    </div>
</div>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-file-signature"></i> Upcoming exams</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('coordinator/exam_schedules.php')) ?>">All exams</a>
        </div>
        <?php if (!$upcomingExams): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><h3>No upcoming exams</h3><p>Schedule exams for your batches in Exam Schedules.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($upcomingExams as $x): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="stat-icon tone-warning"><i class="fa-solid fa-pen-to-square"></i></span>
                            <div>
                                <h4><?= e($x['title']) ?></h4>
                                <p><?= e($x['course_code']) ?> · <?= e($x['batch_name']) ?> · <?= e($x['venue'] ?: 'Venue to be announced') ?></p>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="fw-600 nowrap"><?= e(format_date($x['exam_date'])) ?></div>
                            <div class="text-xs text-muted nowrap"><?= e(substr($x['start_time'], 0, 5)) ?>–<?= e(substr($x['end_time'], 0, 5)) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-user-slash"></i> Batches without a lead teacher</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('coordinator/batches.php')) ?>">Manage batches</a>
        </div>
        <?php if (!$batchesWithoutLead): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>All batches are staffed</h3><p>Every planned or active batch has a lead teacher.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($batchesWithoutLead as $b): ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <h4><?= e($b['batch_name']) ?></h4>
                            <p><?= e($b['course_name']) ?> · starts <?= e(format_date($b['start_date'])) ?> · <?= (int) $b['teacher_count'] ?> assistant(s)</p>
                        </div>
                        <a class="btn btn-secondary btn-sm" href="<?= e(url('coordinator/batches.php', ['batch_id' => $b['batch_id']])) ?>"><i class="fa-solid fa-user-plus"></i> Assign</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-hourglass-half"></i> Waiting for your review</h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('coordinator/learning_resources.php')) ?>">Open queue</a>
    </div>
    <?php if (!$pendingResources): ?>
        <div class="empty-state"><i class="fa-solid fa-inbox"></i><p>No resources are waiting for approval.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Resource</th><th>Course</th><th>Uploaded by</th><th>Uploaded</th></tr></thead>
                <tbody>
                <?php foreach ($pendingResources as $r): ?>
                    <tr>
                        <td><div class="cell-main"><?= e($r['title']) ?></div><span class="cell-sub"><?= e(ucwords(str_replace('_', ' ', $r['resource_type']))) ?></span></td>
                        <td><?= e($r['course_name']) ?></td>
                        <td><?= e($r['uploader']) ?></td>
                        <td><?= e(time_ago($r['upload_date'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="mt-4">
    <h2 class="section-title"><i class="fa-solid fa-bolt"></i> Quick links</h2>
    <div class="grid-3">
        <?php foreach ($quickLinks as [$href, $icon, $tone, $title, $text]): ?>
            <a class="dashboard-card" href="<?= e(url($href)) ?>">
                <span class="card-icon <?= e($tone) ?>"><i class="fa-solid fa-<?= e($icon) ?>"></i></span>
                <h3><?= e($title) ?></h3>
                <p><?= e($text) ?></p>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
