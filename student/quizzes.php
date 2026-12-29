<?php
/**
 * Quizzes (student).
 * Quizzes of the student's batches with attempt summary and a status
 * (upcoming, available, in progress, completed, closed).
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
$quizRows = Db::all($conn, "
    SELECT a.assessment_id AS quiz_id, a.title, a.description, a.open_date, a.close_date, a.total_marks,
           a.status AS assessment_status, q.duration_minutes, q.attempt_limit, q.passing_marks,
           b.batch_name, c.course_id, c.course_name, ua.fullname AS teacher_name, e.enrollment_status,
           (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = a.assessment_id) AS question_count,
           COALESCE(ast.attempts_used, 0) AS attempts_used,
           COALESCE(ast.completed_attempts, 0) AS completed_attempts,
           ast.best_score, ast.in_progress_attempt_id
      FROM assessments a
      JOIN quizzes q ON q.quiz_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = a.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
      LEFT JOIN user_accounts ua ON ua.user_id = a.teacher_id
      LEFT JOIN (
            SELECT aa.assessment_id,
                   COUNT(*) AS attempts_used,
                   SUM(aa.attempt_status IN ('submitted','graded')) AS completed_attempts,
                   MAX(CASE WHEN aa.attempt_status = 'graded' THEN aa.score END) AS best_score,
                   MAX(CASE WHEN aa.attempt_status = 'in_progress' THEN aa.attempt_id END) AS in_progress_attempt_id
              FROM assessment_attempts aa
             WHERE aa.student_id = ?
             GROUP BY aa.assessment_id
      ) ast ON ast.assessment_id = a.assessment_id
     WHERE a.assessment_type = 'quiz'
       AND a.status IN ('published','closed')
       AND (? = 0 OR c.course_id = ?)
       AND (? = '' OR a.title LIKE ? OR c.course_name LIKE ? OR b.batch_name LIKE ?)
     ORDER BY CASE WHEN a.status = 'published' THEN 0 ELSE 1 END, a.open_date DESC, a.assessment_id DESC",
    [$studentId, $studentId, $courseFilter, $courseFilter, $search, $like, $like, $like]);

$now = time();
$counts = array_fill_keys(array_keys($statusLabels), 0);
$quizzes = [];
foreach ($quizRows as $quiz) {
    $beforeOpen = $quiz['open_date'] && $now < strtotime($quiz['open_date']);
    $afterClose = $quiz['close_date'] && $now > strtotime($quiz['close_date']);
    $live = $quiz['assessment_status'] === 'published' && $quiz['enrollment_status'] === 'Active';
    $attemptsUsed = (int) $quiz['attempts_used'];
    $attemptLimit = (int) $quiz['attempt_limit'];
    $completed = (int) $quiz['completed_attempts'];

    // Only an actively enrolled student sees a quiz as upcoming / available / in progress.
    if (!empty($quiz['in_progress_attempt_id']) && $live && !$beforeOpen && !$afterClose) {
        $status = 'in_progress';
    } elseif ($completed > 0 && $attemptsUsed >= $attemptLimit) {
        $status = 'completed';
    } elseif ($live && $beforeOpen) {
        $status = 'upcoming';
    } elseif ($live && !$afterClose && $attemptsUsed < $attemptLimit) {
        $status = 'available';
    } else {
        $status = $completed > 0 ? 'completed' : 'closed';
    }

    $quiz['display_status'] = $status;
    $counts[$status]++;
    if ($statusFilter === 'all' || $statusFilter === $status) {
        $quizzes[] = $quiz;
    }
}

$pageTitle = 'Quizzes';
$pageSubtitle = 'Online quizzes from your enrolled batches';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-play"></i></span>
        <div class="stat-body"><div class="stat-label">Available</div><div class="stat-value"><?= $counts['available'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">In progress</div><div class="stat-value"><?= $counts['in_progress'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-calendar"></i></span>
        <div class="stat-body"><div class="stat-label">Upcoming</div><div class="stat-value"><?= $counts['upcoming'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-circle-check"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= $counts['completed'] ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-square-check"></i> Quizzes</h2>
        <span class="text-muted text-sm"><?= count($quizzes) ?> shown</span>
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
                <input type="search" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Quiz, course or batch">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a href="<?= e(url('student/quizzes.php')) ?>" class="btn btn-ghost">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$quizzes): ?>
        <div class="empty-state">
            <i class="fa-solid fa-square-check"></i>
            <h3>No quizzes found</h3>
            <p>No quizzes match the current filters.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Quiz</th><th>Window</th><th>Questions</th><th>Attempts</th><th>Best score</th><th>Status</th><th class="actions">Action</th></tr></thead>
                <tbody>
                <?php foreach ($quizzes as $quiz): ?>
                    <?php $status = $quiz['display_status']; $href = url('student/quiz_attempt.php', ['id' => (int) $quiz['quiz_id']]); ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($quiz['title']) ?></span>
                            <span class="cell-sub"><?= e($quiz['course_name']) ?> · <?= e($quiz['batch_name']) ?> · <?= (int) $quiz['duration_minutes'] ?> min</span>
                        </td>
                        <td class="text-sm">
                            <?= $quiz['open_date'] ? e(format_datetime($quiz['open_date'])) : 'Open now' ?>
                            <span class="cell-sub">until <?= $quiz['close_date'] ? e(format_datetime($quiz['close_date'])) : 'no close date' ?></span>
                        </td>
                        <td><?= (int) $quiz['question_count'] ?></td>
                        <td><?= (int) $quiz['attempts_used'] ?> / <?= (int) $quiz['attempt_limit'] ?></td>
                        <td class="nowrap"><?= $quiz['best_score'] !== null ? e(amount($quiz['best_score'])) . ' / ' . e(amount($quiz['total_marks'])) : '-' ?></td>
                        <td><?= status_badge($statusTones[$status], $statusLabels[$status]) ?></td>
                        <td class="actions">
                            <?php if ($status === 'in_progress'): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($href) ?>"><i class="fa-solid fa-play"></i> Resume</a>
                            <?php elseif ($status === 'available'): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($href) ?>"><i class="fa-solid fa-play"></i> <?= (int) $quiz['completed_attempts'] > 0 ? 'Try again' : 'Open' ?></a>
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
