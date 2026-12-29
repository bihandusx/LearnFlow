<?php
/**
 * Exams (student).
 * Exams of the student's batches with attempt summary and a status
 * (upcoming, available, in progress, completed, closed). The exam date and
 * start/end time define the window; assessment open/close dates narrow it.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$courseFilter = input_int('course_id');
$statusFilter = input('status', 'all');
$search = input('search');

$statusLabels = ['upcoming' => 'Upcoming', 'available' => 'Available', 'in_progress' => 'In progress', 'completed' => 'Completed', 'closed' => 'Closed'];
$statusTones = ['upcoming' => 'info', 'available' => 'success', 'in_progress' => 'warning', 'completed' => 'success', 'closed' => 'neutral'];
if ($statusFilter !== 'all' && !isset($statusLabels[$statusFilter])) {
    $statusFilter = 'all';
}

$courses = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

$like = '%' . $search . '%';
$examRows = Db::all($conn, "
    SELECT a.assessment_id AS exam_id, a.batch_id, a.title, a.open_date, a.close_date, a.total_marks,
           a.status AS assessment_status, ex.exam_date, ex.start_time, ex.end_time, ex.venue,
           ex.duration_minutes, ex.attempt_limit, ex.passing_marks,
           b.batch_name, c.course_id, c.course_name, ua.fullname AS teacher_name, e.enrollment_status,
           (SELECT COUNT(*) FROM exam_questions eq WHERE eq.exam_id = a.assessment_id) AS question_count,
           COALESCE(ast.attempts_used, 0) AS attempts_used,
           COALESCE(ast.completed_attempts, 0) AS completed_attempts,
           ast.latest_score, ast.latest_grade, ast.in_progress_attempt_id
      FROM assessments a
      JOIN exams ex ON ex.exam_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = a.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
      LEFT JOIN user_accounts ua ON ua.user_id = a.teacher_id
      LEFT JOIN (
            SELECT aa.assessment_id,
                   COUNT(*) AS attempts_used,
                   SUM(aa.attempt_status IN ('submitted','graded')) AS completed_attempts,
                   SUBSTRING_INDEX(GROUP_CONCAT(IFNULL(aa.score, '') ORDER BY aa.attempt_number DESC SEPARATOR ','), ',', 1) AS latest_score,
                   SUBSTRING_INDEX(GROUP_CONCAT(IFNULL(aa.grade, '') ORDER BY aa.attempt_number DESC SEPARATOR ','), ',', 1) AS latest_grade,
                   MAX(CASE WHEN aa.attempt_status = 'in_progress' THEN aa.attempt_id END) AS in_progress_attempt_id
              FROM assessment_attempts aa
             WHERE aa.student_id = ?
             GROUP BY aa.assessment_id
      ) ast ON ast.assessment_id = a.assessment_id
     WHERE a.assessment_type = 'exam'
       AND a.status IN ('published','closed')
       AND (? = 0 OR c.course_id = ?)
       AND (? = '' OR a.title LIKE ? OR c.course_name LIKE ? OR b.batch_name LIKE ? OR ex.venue LIKE ?)
     ORDER BY ex.exam_date, ex.start_time, a.assessment_id",
    [$studentId, $studentId, $courseFilter, $courseFilter, $search, $like, $like, $like, $like]);

$now = time();
$counts = array_fill_keys(array_keys($statusLabels), 0);
$exams = [];
foreach ($examRows as $exam) {
    $start = strtotime($exam['exam_date'] . ' ' . $exam['start_time']);
    $end = strtotime($exam['exam_date'] . ' ' . $exam['end_time']);
    if ($exam['open_date'] && ($open = strtotime($exam['open_date'])) > $start) {
        $start = $open;
    }
    if ($exam['close_date'] && ($close = strtotime($exam['close_date'])) < $end) {
        $end = $close;
    }
    $live = $exam['assessment_status'] === 'published' && $exam['enrollment_status'] === 'Active';
    $attemptsUsed = (int) $exam['attempts_used'];
    $attemptLimit = (int) $exam['attempt_limit'];
    $completed = (int) $exam['completed_attempts'];
    $inWindow = $now >= $start && $now <= $end;

    // A stale in-progress attempt is not shown as active once the window has ended.
    if (!empty($exam['in_progress_attempt_id']) && $live && $inWindow) {
        $status = 'in_progress';
    } elseif ($completed > 0 && $attemptsUsed >= $attemptLimit) {
        $status = 'completed';
    } elseif ($live && $now < $start) {
        $status = 'upcoming';
    } elseif ($live && $inWindow && $attemptsUsed < $attemptLimit) {
        $status = 'available';
    } else {
        $status = $completed > 0 ? 'completed' : 'closed';
    }

    $exam['display_status'] = $status;
    $counts[$status]++;
    if ($statusFilter === 'all' || $statusFilter === $status) {
        $exams[] = $exam;
    }
}

$pageTitle = 'Exams';
$pageSubtitle = 'Examinations for your enrolled batches';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-calendar"></i></span>
        <div class="stat-body"><div class="stat-label">Upcoming</div><div class="stat-value"><?= $counts['upcoming'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-play"></i></span>
        <div class="stat-body"><div class="stat-label">Available now</div><div class="stat-value"><?= $counts['available'] + $counts['in_progress'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-circle-check"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= $counts['completed'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-lock"></i></span>
        <div class="stat-body"><div class="stat-label">Closed</div><div class="stat-value"><?= $counts['closed'] ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-pen"></i> Exams</h2>
        <span class="text-muted text-sm"><?= count($exams) ?> shown</span>
    </div>
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="course_id">Course</label>
                <select id="course_id" name="course_id" class="form-control">
                    <option value="0">All courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['course_id'] ?>" <?= $courseFilter === (int) $course['course_id'] ? 'selected' : '' ?>><?= e($course['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="all">All statuses</option>
                    <?php foreach ($statusLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="search">Search</label>
                <input type="search" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Exam, course, batch or venue">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a href="<?= e(url('student/exams.php')) ?>" class="btn btn-ghost">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$exams): ?>
        <div class="empty-state">
            <i class="fa-solid fa-file-pen"></i>
            <h3>No exams found</h3>
            <p>Published examinations for your enrolled batches will appear here.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Exam</th><th>Date &amp; time</th><th>Venue</th><th>Questions</th><th>Latest result</th><th>Status</th><th class="actions">Action</th></tr></thead>
                <tbody>
                <?php foreach ($exams as $exam): ?>
                    <?php $status = $exam['display_status']; $href = url('student/exam_attempt.php', ['id' => (int) $exam['exam_id']]); ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($exam['title']) ?></span>
                            <span class="cell-sub"><?= e($exam['course_name']) ?> · <?= e($exam['batch_name']) ?> · <?= e($exam['teacher_name'] ?: 'Teacher not assigned') ?></span>
                        </td>
                        <td class="text-sm nowrap">
                            <?= e(format_date($exam['exam_date'])) ?>
                            <span class="cell-sub"><?= e(date('h:i A', strtotime($exam['start_time']))) ?> – <?= e(date('h:i A', strtotime($exam['end_time']))) ?></span>
                        </td>
                        <td><?= e($exam['venue'] ?: 'Online') ?></td>
                        <td>
                            <?= (int) $exam['question_count'] ?>
                            <span class="cell-sub">Pass <?= e(amount($exam['passing_marks'])) ?> / <?= e(amount($exam['total_marks'])) ?></span>
                        </td>
                        <td class="nowrap">
                            <?php if ($exam['latest_score'] !== null && $exam['latest_score'] !== ''): ?>
                                <?= e(amount($exam['latest_score'])) ?> / <?= e(amount($exam['total_marks'])) ?>
                                <?php if ($exam['latest_grade']): ?><span class="cell-sub"><?= e($exam['latest_grade']) ?></span><?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?= status_badge($statusTones[$status], $statusLabels[$status]) ?></td>
                        <td class="actions">
                            <?php if ($status === 'in_progress'): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($href) ?>"><i class="fa-solid fa-play"></i> Continue</a>
                            <?php elseif ($status === 'available'): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($href) ?>"><i class="fa-solid fa-play"></i> Open</a>
                            <?php elseif ($status === 'completed'): ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e($href) ?>"><i class="fa-solid fa-square-poll-vertical"></i> Result</a>
                            <?php else: ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e($href) ?>"><i class="fa-solid fa-eye"></i> Details</a>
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
