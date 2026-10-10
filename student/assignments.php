<?php
/**
 * Assignments (student).
 * Published/closed assignments of the student's batches with the student's
 * submission state (Pending, Upcoming, Submitted, Late, Graded, Closed).
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

/** Status shown to the student for one assignment row. */
$displayStatus = static function (array $row): string {
    if (!empty($row['submission_id'])) {
        return in_array($row['submission_status'], ['Graded', 'Late'], true) ? $row['submission_status'] : 'Submitted';
    }
    $now = new DateTime();
    if (!empty($row['open_date']) && $now < new DateTime($row['open_date'])) {
        return 'Upcoming';
    }
    if ($row['assessment_status'] === 'closed'
        || (!empty($row['close_date']) && $now > new DateTime($row['close_date']))
        || (!empty($row['due_date']) && $now > new DateTime($row['due_date']) && !(bool) $row['allow_late_submission'])) {
        return 'Closed';
    }
    return 'Pending';
};

$courseFilter = input_int('course_id');
$statusFilter = input('status');
$search = input('search');

$courses = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

$rows = Db::all($conn, "
    SELECT a.assessment_id, a.batch_id, a.title, a.open_date, a.close_date, a.total_marks,
           a.status AS assessment_status, ass.due_date, ass.submission_type, ass.allow_late_submission,
           b.batch_name, c.course_id, c.course_name, teacher.fullname AS teacher_name,
           sub.submission_id, sub.submission_date, sub.submission_status, sub.marks
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN assessments a ON a.batch_id = b.batch_id
      JOIN assignments ass ON ass.assignment_id = a.assessment_id
      JOIN user_accounts teacher ON teacher.user_id = a.teacher_id
      LEFT JOIN assignment_submissions sub ON sub.assignment_id = a.assessment_id AND sub.student_id = e.student_id
     WHERE e.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
       AND a.assessment_type = 'assignment'
       AND a.status IN ('published','closed')
     ORDER BY CASE WHEN sub.submission_id IS NULL THEN 0 ELSE 1 END, ass.due_date ASC, a.assessment_id DESC", [$studentId]);

$statusCounts = ['Pending' => 0, 'Upcoming' => 0, 'Submitted' => 0, 'Late' => 0, 'Graded' => 0, 'Closed' => 0];
$assignments = [];
foreach ($rows as $row) {
    $row['display_status'] = $displayStatus($row);
    $statusCounts[$row['display_status']]++;

    if ($courseFilter > 0 && (int) $row['course_id'] !== $courseFilter) {
        continue;
    }
    if ($statusFilter !== '' && strcasecmp($row['display_status'], $statusFilter) !== 0) {
        continue;
    }
    if ($search !== '' && stripos($row['title'] . ' ' . $row['course_name'] . ' ' . $row['batch_name'] . ' ' . $row['teacher_name'], $search) === false) {
        continue;
    }
    $assignments[] = $row;
}

$badgeTone = ['Pending' => 'warning', 'Upcoming' => 'info', 'Submitted' => 'success', 'Late' => 'warning', 'Graded' => 'success', 'Closed' => 'neutral'];

$pageTitle = 'Assignments';
$pageSubtitle = 'Coursework for your enrolled batches';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body"><div class="stat-label">Total</div><div class="stat-value"><?= count($rows) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">To do</div><div class="stat-value"><?= $statusCounts['Pending'] + $statusCounts['Upcoming'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-paper-plane"></i></span>
        <div class="stat-body"><div class="stat-label">Submitted</div><div class="stat-value"><?= $statusCounts['Submitted'] + $statusCounts['Late'] + $statusCounts['Graded'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-marker"></i></span>
        <div class="stat-body"><div class="stat-label">Graded</div><div class="stat-value"><?= $statusCounts['Graded'] ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-list-check"></i> Assignments</h2>
        <span class="text-muted text-sm"><?= count($assignments) ?> shown</span>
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
                    <option value="">All statuses</option>
                    <?php foreach (array_keys($statusCounts) as $s): ?>
                        <option value="<?= e($s) ?>" <?= strcasecmp($statusFilter, $s) === 0 ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="search">Search</label>
                <input type="search" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Title, course or teacher">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a class="btn btn-ghost" href="<?= e(url('student/assignments.php')) ?>">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$assignments): ?>
        <div class="empty-state">
            <i class="fa-solid fa-file-circle-check"></i>
            <h3>No assignments found</h3>
            <p>There are no assignments matching your filters.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Assignment</th><th>Due</th><th>Marks</th><th>Status</th><th class="actions">Action</th></tr></thead>
                <tbody>
                <?php foreach ($assignments as $a): ?>
                    <?php $overdue = $a['display_status'] === 'Pending' && $a['due_date'] && strtotime($a['due_date']) < time(); ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($a['title']) ?></span>
                            <span class="cell-sub"><?= e($a['course_name']) ?> · <?= e($a['batch_name']) ?> · <?= e($a['teacher_name']) ?></span>
                        </td>
                        <td class="nowrap">
                            <?= e(format_datetime($a['due_date'])) ?>
                            <?php if ($overdue): ?><span class="cell-sub text-warning">Late submission allowed</span><?php endif; ?>
                        </td>
                        <td class="nowrap"><?= $a['marks'] !== null ? e(amount($a['marks'])) . ' / ' : '' ?><?= e(amount($a['total_marks'])) ?></td>
                        <td><?= status_badge($badgeTone[$a['display_status']], $a['display_status']) ?></td>
                        <td class="actions">
                            <a class="btn btn-<?= $a['display_status'] === 'Pending' ? 'primary' : 'ghost' ?> btn-sm" href="<?= e(url('student/assignment_details.php', ['id' => (int) $a['assessment_id']])) ?>">
                                <?= $a['display_status'] === 'Pending' ? '<i class="fa-solid fa-upload"></i> Submit' : '<i class="fa-solid fa-eye"></i> View' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
