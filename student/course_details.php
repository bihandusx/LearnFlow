<?php
/**
 * Course details (student).
 *   GET ?id={course_id}&batch_id={batch_id}
 * Enrolled students see modules, progress, fee status and shortcuts.
 * A batch that is open for enrolment can be previewed and enrolled in
 * (the enrol form posts to courses.php, which sends the student to checkout).
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$courseId = input_int('id');
$batchId = input_int('batch_id');

$course = Db::one($conn, "
    SELECT b.batch_id, b.batch_name, b.start_date AS batch_start_date, b.end_date AS batch_end_date, b.status AS batch_status,
           c.course_id, c.course_code, c.course_name, c.description, c.course_fee, c.duration_weeks, c.status AS course_status,
           s.subject_name, at.term_name, at.status AS term_status,
           e.enrollment_id, e.enrollment_date, e.enrollment_status,
           (SELECT GROUP_CONCAT(DISTINCT ua.fullname ORDER BY ua.fullname SEPARATOR ', ')
              FROM teacher_courses tc JOIN user_accounts ua ON ua.user_id = tc.teacher_id AND ua.role = 'Teacher'
             WHERE tc.course_id = c.course_id) AS teacher_names
      FROM batches b
      JOIN courses c ON c.course_id = b.course_id
      JOIN academic_terms at ON at.term_id = b.term_id
      LEFT JOIN subjects s ON s.subject_id = c.subject_id
      LEFT JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Pending','Active','Completed')
     WHERE c.course_id = ? AND b.batch_id = ?
     LIMIT 1", [$studentId, $courseId, $batchId]);

$isEnrolled = $course && $course['enrollment_id'] !== null;
$isOpen = $course && $course['course_status'] === 'active'
    && in_array($course['batch_status'], ['planned', 'active'], true)
    && in_array($course['term_status'], ['planned', 'active'], true);

if (!$course || (!$isEnrolled && !$isOpen)) {
    Flash::error('That course is not available.');
    redirect('student/courses.php');
}

// Only one current batch per course: hide the enrol button if already in another batch of it.
$inOtherBatch = !$isEnrolled && (bool) Db::value($conn, "
    SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
     WHERE e.student_id = ? AND b.course_id = ? AND e.enrollment_status IN ('Pending','Active','Completed') LIMIT 1",
    [$studentId, $courseId]);

$modules = Db::all($conn, "
    SELECT m.module_id, m.module_name, m.module_order, m.description,
           COALESCE(smp.progress_percentage, 0) AS progress_percentage,
           COALESCE(smp.progress_status, 'not_started') AS progress_status,
           smp.last_accessed_at,
           COUNT(DISTINCT CASE WHEN lr.approval_status = 'approved' THEN lr.resource_id END) AS resource_count
      FROM modules m
      LEFT JOIN student_module_progress smp ON smp.module_id = m.module_id AND smp.student_id = ?
      LEFT JOIN learning_resources lr ON lr.module_id = m.module_id
     WHERE m.course_id = ?
     GROUP BY m.module_id, m.module_name, m.module_order, m.description, smp.progress_percentage, smp.progress_status, smp.last_accessed_at
     ORDER BY m.module_order, m.module_id", [$studentId, $courseId]);

$resourceCount = 0;
$completedModules = 0;
$progressTotal = 0.0;
foreach ($modules as $module) {
    $resourceCount += (int) $module['resource_count'];
    $progressTotal += (float) $module['progress_percentage'];
    $completedModules += $module['progress_status'] === 'completed' ? 1 : 0;
}
$courseProgress = $modules ? round($progressTotal / count($modules), 1) : 0;

$assessmentCounts = Db::one($conn, "
    SELECT SUM(assessment_type = 'assignment') AS assignments, SUM(assessment_type = 'quiz') AS quizzes, SUM(assessment_type = 'exam') AS exams
      FROM assessments WHERE batch_id = ? AND status IN ('published','closed')", [$batchId]);

$due = $isEnrolled ? PaymentRepository::courseDue($conn, $studentId, (int) $course['enrollment_id']) : null;
$outstanding = $due && in_array($course['enrollment_status'], ['Pending', 'Active'], true) ? (float) $due['outstanding_amount'] : 0.0;
$progressTone = $courseProgress >= 75 ? 'success' : ($courseProgress >= 40 ? 'warning' : 'danger');

$pageTitle = $course['course_name'];
$pageSubtitle = trim(($course['course_code'] ?: '') . ' · ' . $course['batch_name'], ' ·');
require '../includes/layout_top.php';
?>
<div class="page-actions">
    <a href="<?= e(url('student/courses.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> My courses</a>
</div>

<?php if ($isEnrolled && $course['enrollment_status'] === 'Pending' && $outstanding > 0): ?>
    <div class="alert alert-warning">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span>This enrolment is waiting for the course fee. Pay at least the first instalment to activate it.</span>
        <a class="btn btn-primary btn-sm" href="<?= e(url('payments/checkout.php', ['type' => 'course', 'id' => (int) $course['enrollment_id']])) ?>"><i class="fa-solid fa-credit-card"></i> Pay <?= e(money($outstanding)) ?></a>
    </div>
<?php endif; ?>

<?php if ($isEnrolled): ?>
    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-icon"><i class="fa-solid fa-layer-group"></i></span>
            <div class="stat-body"><div class="stat-label">Modules</div><div class="stat-value"><?= count($modules) ?></div><div class="stat-meta"><?= $completedModules ?> completed</div></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon tone-<?= $progressTone ?>"><i class="fa-solid fa-chart-line"></i></span>
            <div class="stat-body"><div class="stat-label">Progress</div><div class="stat-value"><?= e((string) $courseProgress) ?>%</div></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon tone-info"><i class="fa-solid fa-folder-open"></i></span>
            <div class="stat-body"><div class="stat-label">Resources</div><div class="stat-value"><?= $resourceCount ?></div></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon tone-<?= $outstanding > 0 ? 'danger' : 'success' ?>"><i class="fa-solid fa-wallet"></i></span>
            <div class="stat-body"><div class="stat-label">Fee due</div><div class="stat-value"><?= money_html($outstanding) ?></div></div>
        </div>
    </div>
<?php endif; ?>

<div class="grid-2 align-start">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-book-open"></i> About this course</h2></div>
        <div class="card-body">
            <p><?= nl2br(e($course['description'] ?: 'No course description has been added yet.')) ?></p>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-circle-info"></i> Details</h2>
            <?= $isEnrolled ? status_badge($course['enrollment_status']) : status_badge('info', 'Not enrolled') ?>
        </div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Subject</dt><dd><?= e($course['subject_name'] ?: 'General') ?></dd>
                <dt>Batch</dt><dd><?= e($course['batch_name']) ?></dd>
                <dt>Term</dt><dd><?= e($course['term_name']) ?></dd>
                <dt>Dates</dt><dd><?= e(format_date($course['batch_start_date'])) ?> – <?= $course['batch_end_date'] ? e(format_date($course['batch_end_date'])) : 'open' ?></dd>
                <?php if ($course['duration_weeks']): ?><dt>Duration</dt><dd><?= (int) $course['duration_weeks'] ?> weeks</dd><?php endif; ?>
                <dt>Teachers</dt><dd><?= e($course['teacher_names'] ?: 'Not assigned') ?></dd>
                <dt>Course fee</dt><dd><?= (float) $course['course_fee'] > 0 ? e(money($course['course_fee'])) : 'Free' ?></dd>
                <?php if ($isEnrolled): ?>
                    <dt>Enrolled on</dt><dd><?= e(format_date($course['enrollment_date'])) ?></dd>
                    <?php if ($due): ?><dt>Paid so far</dt><dd><?= e(money($due['amount_paid'])) ?></dd><?php endif; ?>
                <?php endif; ?>
            </dl>
            <?php if (!$isEnrolled): ?>
                <div class="divider"></div>
                <?php if ($inOtherBatch): ?>
                    <p class="text-sm text-muted">You are already enrolled in another batch of this course.</p>
                <?php else: ?>
                    <form method="post" action="<?= e(url('student/courses.php')) ?>" data-confirm="Enrol in <?= e($course['course_name']) ?> (<?= e($course['batch_name']) ?>)?<?= (float) $course['course_fee'] > 0 ? ' You will be taken to the payment page for the ' . e(money($course['course_fee'])) . ' course fee.' : '' ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="batch_id" value="<?= (int) $course['batch_id'] ?>">
                        <button type="submit" name="enroll_batch" value="1" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Enrol in this batch</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php if ($isEnrolled): ?>
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-bolt"></i> Shortcuts</h2></div>
        <div class="card-body">
            <div class="shortcut-grid">
                <a class="shortcut" href="<?= e(url('student/materials.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-folder-open"></i><span>Materials</span><small><?= $resourceCount ?> resources</small></a>
                <a class="shortcut" href="<?= e(url('student/assignments.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-file-lines"></i><span>Assignments</span><small><?= (int) ($assessmentCounts['assignments'] ?? 0) ?> published</small></a>
                <a class="shortcut" href="<?= e(url('student/quizzes.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-square-check"></i><span>Quizzes</span><small><?= (int) ($assessmentCounts['quizzes'] ?? 0) ?> published</small></a>
                <a class="shortcut" href="<?= e(url('student/exams.php', ['course_id' => $courseId])) ?>"><i class="fa-solid fa-file-pen"></i><span>Exams</span><small><?= (int) ($assessmentCounts['exams'] ?? 0) ?> published</small></a>
                <a class="shortcut" href="<?= e(url('student/discussions.php', ['course_id' => $courseId, 'batch_id' => $batchId])) ?>"><i class="fa-solid fa-comments"></i><span>Discussions</span><small>Ask and answer</small></a>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-layer-group"></i> Modules</h2>
        <span class="text-muted text-sm"><?= count($modules) ?> module(s)</span>
    </div>
    <?php if (!$modules): ?>
        <div class="empty-state">
            <i class="fa-solid fa-layer-group"></i>
            <h3>No modules yet</h3>
            <p>The teacher has not added modules to this course yet.</p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($modules as $module): ?>
                <?php $pct = max(0, min(100, (float) $module['progress_percentage'])); ?>
                <div class="list-item progress-item">
                    <div class="progress-item-head">
                        <div>
                            <span class="section-label">Module <?= (int) $module['module_order'] ?></span>
                            <h4><?= e($module['module_name']) ?></h4>
                            <?php if ($module['description']): ?><p><?= e($module['description']) ?></p><?php endif; ?>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-folder-open"></i> <?= (int) $module['resource_count'] ?> resource(s)</span>
                                <?php if ($isEnrolled && $module['last_accessed_at']): ?><span><i class="fa-solid fa-clock"></i> Last opened <?= e(time_ago($module['last_accessed_at'])) ?></span><?php endif; ?>
                            </div>
                        </div>
                        <?php if ($isEnrolled): ?>
                            <div class="table-actions">
                                <?= status_badge($module['progress_status']) ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('student/materials.php', ['course_id' => $courseId, 'module_id' => (int) $module['module_id']])) ?>"><i class="fa-solid fa-folder-open"></i> Open</a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($isEnrolled): ?>
                        <div class="progress-row">
                            <span class="text-sm text-muted">Progress</span>
                            <div class="progress"><span style="width: <?= e((string) $pct) ?>%"></span></div>
                            <span class="text-sm"><?= e((string) round($pct)) ?>%</span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
