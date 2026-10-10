<?php
/**
 * Grades (student).
 * Assignment marks and quiz/exam attempt scores with teacher feedback,
 * filterable by course, assessment type and title.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$pct = static function ($score, $total): string {
    if ($score === null || (float) $total <= 0) {
        return '-';
    }
    return number_format((float) $score / (float) $total * 100, 1) . '%';
};

$courseOptions = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

$assignmentRows = Db::all($conn, "
    SELECT a.assessment_id, a.title, 'Assignment' AS result_type,
           c.course_id, c.course_name, b.batch_name, a.total_marks,
           s.marks AS score, s.submission_status AS result_status,
           s.feedback, s.graded_at AS result_date, NULL AS attempt_number, NULL AS grade_text
      FROM assignment_submissions s
      JOIN assignments ass ON ass.assignment_id = s.assignment_id
      JOIN assessments a ON a.assessment_id = ass.assignment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = s.student_id
     WHERE s.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
       AND a.assessment_type = 'assignment'
       AND a.status <> 'archived'", [$studentId]);

$attemptRows = Db::all($conn, "
    SELECT a.assessment_id, a.title,
           CASE WHEN a.assessment_type = 'quiz' THEN 'Quiz' ELSE 'Exam' END AS result_type,
           c.course_id, c.course_name, b.batch_name, a.total_marks,
           aa.score, aa.attempt_status AS result_status,
           (SELECT GROUP_CONCAT(DISTINCT an.feedback SEPARATOR ' | ')
              FROM attempt_answers an
             WHERE an.attempt_id = aa.attempt_id AND an.feedback IS NOT NULL AND an.feedback <> '') AS feedback,
           COALESCE(aa.submitted_at, aa.started_at) AS result_date,
           aa.attempt_number, aa.grade AS grade_text
      FROM assessment_attempts aa
      JOIN assessments a ON a.assessment_id = aa.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = aa.student_id
     WHERE aa.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
       AND a.assessment_type IN ('quiz','exam')
       AND aa.attempt_status IN ('submitted','graded')
       AND a.status <> 'archived'", [$studentId]);

$allResults = array_merge($assignmentRows, $attemptRows);
usort($allResults, static fn ($a, $b) => strcmp((string) ($b['result_date'] ?? ''), (string) ($a['result_date'] ?? '')));

$typeCounts = ['Assignment' => 0, 'Quiz' => 0, 'Exam' => 0];
$percentages = [];
foreach ($allResults as $row) {
    if ($row['score'] === null) {
        continue;
    }
    $typeCounts[$row['result_type']]++;
    if ((float) $row['total_marks'] > 0) {
        $percentages[] = (float) $row['score'] / (float) $row['total_marks'] * 100;
    }
}
$totalGraded = array_sum($typeCounts);
$averagePercentage = $percentages ? round(array_sum($percentages) / count($percentages), 1) : 0;

$allowedTypes = array_keys($typeCounts);
$filterCourse = input_int('course');
$filterType = in_array(input('type'), $allowedTypes, true) ? input('type') : '';
$search = input('q');

$filteredResults = array_values(array_filter($allResults, static function ($row) use ($filterCourse, $filterType, $search) {
    if ($filterCourse > 0 && (int) $row['course_id'] !== $filterCourse) {
        return false;
    }
    if ($filterType !== '' && $row['result_type'] !== $filterType) {
        return false;
    }
    if ($search !== '') {
        $haystack = strtolower($row['title'] . ' ' . $row['course_name'] . ' ' . $row['batch_name']);
        return strpos($haystack, strtolower($search)) !== false;
    }
    return true;
}));

$pageTitle = 'Grades';
$pageSubtitle = 'Your results and teacher feedback';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-chart-column"></i></span>
        <div class="stat-body"><div class="stat-label">Average score</div><div class="stat-value"><?= e($averagePercentage) ?>%</div><div class="stat-meta"><?= $totalGraded ?> graded result(s)</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body"><div class="stat-label">Assignments</div><div class="stat-value"><?= $typeCounts['Assignment'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-square-check"></i></span>
        <div class="stat-body"><div class="stat-label">Quizzes</div><div class="stat-value"><?= $typeCounts['Quiz'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-file-signature"></i></span>
        <div class="stat-body"><div class="stat-label">Exams</div><div class="stat-value"><?= $typeCounts['Exam'] ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-ranking-star"></i> Results &amp; feedback</h2>
        <span class="text-muted text-sm"><?= count($filteredResults) ?> shown</span>
    </div>
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="course">Course</label>
                <select id="course" name="course" class="form-control">
                    <option value="0">All courses</option>
                    <?php foreach ($courseOptions as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $filterCourse === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="type">Assessment type</label>
                <select id="type" name="type" class="form-control">
                    <option value="">All types</option>
                    <?php foreach ($allowedTypes as $t): ?>
                        <option value="<?= e($t) ?>" <?= $filterType === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="q">Search</label>
                <input type="search" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Title, course or batch">
            </div>
            <div class="filter-actions">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Apply</button>
                <a class="btn btn-ghost" href="<?= e(url('student/grades.php')) ?>">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$filteredResults): ?>
        <div class="empty-state">
            <i class="fa-solid fa-chart-column"></i>
            <h3>No results yet</h3>
            <p>Graded assignments, quizzes and exams will appear here.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Assessment</th><th>Type</th><th>Attempt</th><th>Score</th><th>%</th><th>Status / grade</th><th>Feedback</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($filteredResults as $r): ?>
                    <tr>
                        <td><span class="cell-main"><?= e($r['title']) ?></span><span class="cell-sub"><?= e($r['course_name']) ?> · <?= e($r['batch_name']) ?></span></td>
                        <td><?= e($r['result_type']) ?></td>
                        <td><?= $r['attempt_number'] !== null ? '#' . (int) $r['attempt_number'] : '-' ?></td>
                        <td class="nowrap"><?= $r['score'] !== null ? e(amount($r['score'])) . ' / ' . e(amount($r['total_marks'])) : '<span class="text-muted">Pending</span>' ?></td>
                        <td><?= e($pct($r['score'], $r['total_marks'])) ?></td>
                        <td><?= $r['grade_text'] ? '<strong>' . e($r['grade_text']) . '</strong>' : status_badge($r['result_status']) ?></td>
                        <td class="text-sm"><?= e($r['feedback'] ?: 'No feedback yet') ?></td>
                        <td class="nowrap"><?= e(format_datetime($r['result_date'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
