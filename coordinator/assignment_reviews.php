<?php
/**
 * Assignment review (coordinator) - read-only quality monitoring.
 *
 * The schema has no review/approval columns for assignments, so this page
 * monitors instead of approving: for every assignment in the coordinator's
 * courses it shows the submission rate, how many submissions are graded,
 * late submissions and the average mark, and flags problems:
 *  - "Grading overdue": the due date passed more than 7 days ago and
 *    submissions are still ungraded;
 *  - "Low submission rate": due date passed and fewer than half of the
 *    active students submitted.
 * The detail disclosure lists every submission of the assignment.
 */
require __DIR__ . '/includes/bootstrap.php';

const GRADING_GRACE_DAYS = 7;

$courseFilter = input_int('course_id');
$batchFilter = input_int('batch_id');
$state = in_array(input('state'), ['open', 'due', 'attention'], true) ? input('state') : '';

$where = 'b.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')';
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND b.course_id = ?';
    $params[] = $courseFilter;
}
if ($batchFilter) {
    $where .= ' AND b.batch_id = ?';
    $params[] = $batchFilter;
}

$assignments = Db::all(
    $conn,
    "SELECT a.assessment_id, a.title, a.description, a.total_marks, a.status, a.open_date,
            asg.due_date, asg.instructions, asg.submission_type, asg.allow_late_submission,
            b.batch_id, b.batch_name, c.course_code, c.course_name, u.fullname AS teacher_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = b.batch_id AND e.enrollment_status IN ('Active', 'Completed')) AS students,
            COUNT(s.submission_id) AS submissions,
            SUM(s.submission_status = 'Graded') AS graded,
            SUM(s.submission_status = 'Late') AS late,
            AVG(CASE WHEN s.marks IS NOT NULL THEN s.marks END) AS avg_marks
       FROM assignments asg
       JOIN assessments a ON a.assessment_id = asg.assignment_id
       JOIN batches b ON b.batch_id = a.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN user_accounts u ON u.user_id = a.teacher_id
       LEFT JOIN assignment_submissions s ON s.assignment_id = asg.assignment_id
      WHERE $where
      GROUP BY a.assessment_id
      ORDER BY asg.due_date DESC",
    $params
);

// Derive flags in PHP so the rules stay readable.
$now = time();
foreach ($assignments as &$a) {
    $due = strtotime($a['due_date']);
    $a['is_past_due'] = $due < $now;
    $a['ungraded'] = (int) $a['submissions'] - (int) $a['graded'];
    $a['flags'] = [];
    if ($a['ungraded'] > 0 && $due < $now - GRADING_GRACE_DAYS * 86400) {
        $a['flags'][] = 'Grading overdue';
    }
    if ($a['is_past_due'] && (int) $a['students'] > 0 && (int) $a['submissions'] / (int) $a['students'] < 0.5) {
        $a['flags'][] = 'Low submission rate';
    }
}
unset($a);

$assignments = array_values(array_filter($assignments, static function ($a) use ($state) {
    return match ($state) {
        'open' => !$a['is_past_due'],
        'due' => $a['is_past_due'],
        'attention' => (bool) $a['flags'],
        default => true,
    };
}));

$totals = [
    'count' => count($assignments),
    'submissions' => array_sum(array_column($assignments, 'submissions')),
    'ungraded' => array_sum(array_column($assignments, 'ungraded')),
    'flagged' => count(array_filter($assignments, static fn ($a) => $a['flags'])),
];

/** Submissions of one assignment (loaded only for the listed assignments). */
$ids = array_map('intval', array_column($assignments, 'assessment_id'));
$submissions = [];
foreach (Db::all(
    $conn,
    'SELECT s.assignment_id, s.submission_date, s.submission_status, s.marks, s.feedback, s.graded_at,
            u.fullname AS student_name, st.registration_no
       FROM assignment_submissions s
       JOIN students st ON st.student_id = s.student_id
       JOIN user_accounts u ON u.user_id = s.student_id
      WHERE s.assignment_id IN (' . CoordinatorRepository::in($ids) . ')
      ORDER BY u.fullname',
    $ids
) as $s) {
    $submissions[(int) $s['assignment_id']][] = $s;
}

$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$batches = CoordinatorRepository::batches($conn, $coordinatorId, $courseFilter);

$pageTitle = 'Assignment Review';
$pageSubtitle = 'Monitor submission and grading quality of assignments in your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body"><div class="stat-label">Assignments</div><div class="stat-value"><?= $totals['count'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-inbox"></i></span>
        <div class="stat-body"><div class="stat-label">Submissions</div><div class="stat-value"><?= (int) $totals['submissions'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-marker"></i></span>
        <div class="stat-body"><div class="stat-label">Not graded yet</div><div class="stat-value"><?= (int) $totals['ungraded'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-flag"></i></span>
        <div class="stat-body"><div class="stat-label">Need attention</div><div class="stat-value"><?= $totals['flagged'] ?></div></div>
    </div>
</div>

<form method="get" class="toolbar mt-4" data-auto-submit>
    <div class="filter-form">
        <select name="course_id" aria-label="Course">
            <option value="">All my courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="batch_id" aria-label="Batch">
            <option value="">All batches</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['batch_id'] ?>" <?= $batchFilter === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['batch_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="state" aria-label="State">
            <option value="">Any state</option>
            <option value="open" <?= $state === 'open' ? 'selected' : '' ?>>Open (not due yet)</option>
            <option value="due" <?= $state === 'due' ? 'selected' : '' ?>>Past due date</option>
            <option value="attention" <?= $state === 'attention' ? 'selected' : '' ?>>Needs attention</option>
        </select>
    </div>
</form>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-clipboard-check"></i> Assignments</h2></div>
    <?php if (!$assignments): ?>
        <div class="empty-state"><i class="fa-solid fa-file-circle-question"></i><h3>No assignments</h3><p>Assignments created by teachers of your batches will appear here.</p></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($assignments as $a): ?>
                <?php
                $id = (int) $a['assessment_id'];
                $rate = (int) $a['students'] ? min(100, round((int) $a['submissions'] / (int) $a['students'] * 100)) : 0;
                $gradedRate = (int) $a['submissions'] ? round((int) $a['graded'] / (int) $a['submissions'] * 100) : 0;
                $avgPct = $a['avg_marks'] !== null && (float) $a['total_marks'] > 0 ? (float) $a['avg_marks'] / (float) $a['total_marks'] * 100 : null;
                ?>
                <div class="list-item">
                    <div class="flex-1">
                        <div class="meeting-head">
                            <h4><?= e($a['title']) ?></h4>
                            <?= status_badge($a['status']) ?>
                            <?php foreach ($a['flags'] as $flag): ?><?= status_badge('danger', $flag) ?><?php endforeach; ?>
                        </div>
                        <p><?= e($a['course_code']) ?> · <?= e($a['batch_name']) ?> · <?= e($a['teacher_name']) ?> · due <strong><?= e(format_datetime($a['due_date'])) ?></strong><?= $a['allow_late_submission'] ? ' · late allowed' : '' ?></p>

                        <div class="metric-row mt-1">
                            <div class="metric">
                                <span class="metric-label">Submitted <?= (int) $a['submissions'] ?>/<?= (int) $a['students'] ?></span>
                                <div class="progress"><span style="width: <?= $rate ?>%"></span></div>
                            </div>
                            <div class="metric">
                                <span class="metric-label">Graded <?= (int) $a['graded'] ?>/<?= (int) $a['submissions'] ?></span>
                                <div class="progress tone-success"><span style="width: <?= $gradedRate ?>%"></span></div>
                            </div>
                            <div class="metric">
                                <span class="metric-label">Average mark</span>
                                <strong><?= $avgPct === null ? '—' : e(number_format((float) $a['avg_marks'], 1)) . ' / ' . e((float) $a['total_marks']) . ' (' . e(number_format($avgPct, 0)) . '%)' ?></strong>
                            </div>
                            <div class="metric">
                                <span class="metric-label">Late</span>
                                <strong><?= (int) $a['late'] ?></strong>
                            </div>
                        </div>

                        <details class="disclosure mt-2">
                            <summary><i class="fa-solid fa-magnifying-glass"></i> Details and submissions</summary>
                            <div class="disclosure-body">
                                <dl class="kv-list mb-2">
                                    <dt>Opened</dt><dd><?= e(format_datetime($a['open_date'])) ?></dd>
                                    <dt>Submission type</dt><dd><?= e(ucfirst($a['submission_type'])) ?></dd>
                                    <dt>Instructions</dt><dd><?= e($a['instructions'] ?: ($a['description'] ?: '—')) ?></dd>
                                </dl>
                                <?php if (empty($submissions[$id])): ?>
                                    <p class="text-sm text-muted">No submissions yet.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table">
                                            <thead><tr><th>Student</th><th>Submitted</th><th>Status</th><th>Marks</th><th>Feedback</th></tr></thead>
                                            <tbody>
                                            <?php foreach ($submissions[$id] as $s): ?>
                                                <tr>
                                                    <td><div class="cell-main"><?= e($s['student_name']) ?></div><span class="cell-sub"><?= e($s['registration_no']) ?></span></td>
                                                    <td><?= e(format_datetime($s['submission_date'])) ?></td>
                                                    <td><?= status_badge($s['submission_status']) ?></td>
                                                    <td><?= $s['marks'] !== null ? e((float) $s['marks']) . ' / ' . e((float) $a['total_marks']) : '—' ?></td>
                                                    <td class="text-sm"><?= e($s['feedback'] ?? '—') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </details>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
