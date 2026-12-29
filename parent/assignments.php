<?php
/**
 * Assignments of the active child (read-only).
 *
 * Status rules: a submission with marks is "graded", a late submission is
 * "late", any other submission is "submitted"; without a submission the
 * assignment is "overdue" once the due date has passed, otherwise "pending".
 * Draft assignments are never shown.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/academic.php';

$pageTitle = 'Assignments';
$pageSubtitle = $activeChild ? 'Coursework for ' . $activeChild['fullname'] : 'Your child\'s assignments';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$rows = Db::all(
    $conn,
    "SELECT ax.assessment_id, ax.title, ax.total_marks, asg.due_date, asg.allow_late_submission,
            c.course_code, c.course_name,
            s.submission_date, s.submission_status, s.marks, s.feedback
       FROM assignments asg
       JOIN assessments ax ON ax.assessment_id = asg.assignment_id
       JOIN enrollments e ON e.batch_id = ax.batch_id AND e.student_id = ?
                         AND e.enrollment_status IN ('Active', 'Pending', 'Completed')
       JOIN batches b ON b.batch_id = ax.batch_id
       JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN assignment_submissions s ON s.assignment_id = asg.assignment_id AND s.student_id = e.student_id
      WHERE ax.status <> 'draft'
      ORDER BY asg.due_date DESC, ax.title",
    [$activeChildId]
);

$counts = ['all' => count($rows), 'pending' => 0, 'overdue' => 0, 'submitted' => 0, 'graded' => 0];
foreach ($rows as &$r) {
    if ($r['submission_date'] !== null) {
        if ($r['marks'] !== null) {
            $r['state'] = 'graded';
        } elseif ($r['submission_status'] === 'Late' || ($r['due_date'] && $r['submission_date'] > $r['due_date'])) {
            $r['state'] = 'late';
        } else {
            $r['state'] = 'submitted';
        }
    } else {
        $r['state'] = $r['due_date'] && strtotime($r['due_date']) < time() ? 'overdue' : 'pending';
    }
    $group = $r['state'] === 'late' ? 'submitted' : $r['state'];
    $counts[$group]++;
}
unset($r);

$filter = array_key_exists(input('status'), $counts) ? input('status') : 'all';
$visible = $filter === 'all' ? $rows : array_filter($rows, static fn ($r) => ($r['state'] === 'late' ? 'submitted' : $r['state']) === $filter);

$tabs = ['all' => 'All', 'pending' => 'Pending', 'overdue' => 'Overdue', 'submitted' => 'Submitted', 'graded' => 'Graded'];

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body"><div class="stat-label">Total</div><div class="stat-value"><?= $counts['all'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Pending</div><div class="stat-value"><?= $counts['pending'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-circle-exclamation"></i></span>
        <div class="stat-body"><div class="stat-label">Overdue</div><div class="stat-value"><?= $counts['overdue'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-circle-check"></i></span>
        <div class="stat-body"><div class="stat-label">Graded</div><div class="stat-value"><?= $counts['graded'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <div class="tabs mb-0">
            <?php foreach ($tabs as $key => $label): ?>
                <a class="tab<?= $filter === $key ? ' active' : '' ?>" href="?status=<?= e($key) ?>"><?= e($label) ?> <span class="count"><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$visible): ?>
        <div class="empty-state">
            <i class="fa-solid fa-file-circle-check"></i>
            <h3>No assignments here</h3>
            <p><?= $rows ? 'Nothing matches this filter.' : e($activeChild['fullname']) . ' has no assignments yet.' ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Assignment</th><th>Due</th><th>Submitted</th><th>Status</th><th class="text-right">Marks</th></tr></thead>
                <tbody>
                <?php foreach ($visible as $r): ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($r['title']) ?></span>
                            <span class="cell-sub"><?= e($r['course_code']) ?> · <?= e($r['course_name']) ?></span>
                            <?php if ($r['feedback']): ?><span class="cell-sub"><i class="fa-solid fa-comment"></i> <?= e(mb_strimwidth($r['feedback'], 0, 120, '…')) ?></span><?php endif; ?>
                        </td>
                        <td class="nowrap"><?= e(format_datetime($r['due_date'])) ?></td>
                        <td class="nowrap"><?= e(format_datetime($r['submission_date'])) ?></td>
                        <td><?= status_badge($r['state']) ?></td>
                        <td class="text-right nowrap">
                            <?php if ($r['marks'] !== null): ?>
                                <strong><?= e(parent_marks($r['marks'])) ?></strong> / <?= e(parent_marks($r['total_marks'])) ?>
                                <span class="cell-sub"><?= parent_score_pct($r['marks'], $r['total_marks']) ?>%</span>
                            <?php else: ?>
                                -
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
