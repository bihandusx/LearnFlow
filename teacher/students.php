<?php
/**
 * Students (teacher).
 *
 * Students enrolled (Active, Pending or Completed) in the batches I teach,
 * one row per student and batch, with a batch filter and a search on name,
 * registration number or email. Shows the attendance rate and the average
 * assignment mark in that batch; the details page has the full profile.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$batches = TeacherRepository::batches($conn, $me);
$batchId = input_int('batch_id');
if ($batchId && !TeacherRepository::ownsBatch($conn, $me, $batchId)) {
    abort(404, 'This batch does not exist or you are not assigned to it.');
}
$search = mb_substr(input('q'), 0, 100);
$rows = TeacherRepository::students($conn, $me, $batchId, $search);

// Average graded assignment percentage per student + batch.
$averages = [];
foreach (Db::all(
    $conn,
    "SELECT sub.student_id, a.batch_id, AVG(sub.marks / a.total_marks * 100) AS pct
       FROM assignment_submissions sub
       JOIN assessments a ON a.assessment_id = sub.assignment_id
       JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
      WHERE sub.marks IS NOT NULL AND a.total_marks > 0
      GROUP BY sub.student_id, a.batch_id",
    [$me]
) as $avg) {
    $averages[$avg['student_id'] . '|' . $avg['batch_id']] = (float) $avg['pct'];
}

$distinct = count(array_unique(array_column($rows, 'student_id')));

$pageTitle = 'Students';
$pageSubtitle = 'Students enrolled in the batches you teach';
require '../includes/layout_top.php';
?>
<div class="toolbar">
    <form method="get" class="filter-form">
        <select name="batch_id" class="form-control" aria-label="Batch">
            <option value="0">All my batches</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['batch_id'] ?>" <?= $batchId === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="search-input">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, registration no. or email" aria-label="Search students">
        </div>
        <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($batchId || $search !== ''): ?><a class="btn btn-ghost" href="<?= e(url('teacher/students.php')) ?>">Clear</a><?php endif; ?>
    </form>
    <span class="text-muted text-sm"><?= $distinct ?> student<?= $distinct === 1 ? '' : 's' ?></span>
</div>

<section class="card">
    <?php if (!$rows): ?>
        <div class="empty-state">
            <i class="fa-solid fa-user-graduate"></i>
            <h3><?= $search !== '' || $batchId ? 'No students match your filter' : 'No students yet' ?></h3>
            <p>Students appear here when they enrol in one of your batches.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Student</th><th>Batch</th><th>Enrolment</th><th>Attendance</th><th>Avg. assignment</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $rate = $r['sessions_marked'] ? (int) round(100 * $r['sessions_attended'] / $r['sessions_marked']) : null;
                    $avg = $averages[$r['student_id'] . '|' . $r['batch_id']] ?? null;
                    ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar avatar-sm"><?= e(initials($r['fullname'])) ?></span>
                                <div>
                                    <div class="cell-main"><?= e($r['fullname']) ?></div>
                                    <span class="cell-sub"><?= e($r['registration_no']) ?> · <?= e($r['email']) ?></span>
                                </div>
                            </div>
                        </td>
                        <td><div><?= e($r['batch_name']) ?></div><span class="cell-sub"><?= e($r['course_name']) ?></span></td>
                        <td><?= status_badge(strtolower($r['enrollment_status']), $r['enrollment_status']) ?><span class="cell-sub">since <?= e(format_date($r['enrollment_date'])) ?></span></td>
                        <td>
                            <?php if ($rate === null): ?>
                                <span class="text-muted">—</span>
                            <?php else: ?>
                                <span class="<?= $rate >= 80 ? 'text-success' : ($rate >= 60 ? 'text-warning' : 'text-danger') ?> fw-600"><?= $rate ?>%</span>
                                <span class="cell-sub"><?= (int) $r['sessions_attended'] ?> of <?= (int) $r['sessions_marked'] ?> sessions</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $avg === null ? '<span class="text-muted">—</span>' : e(number_format($avg, 1)) . '%' ?></td>
                        <td class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/student_details.php', ['id' => (int) $r['student_id']])) ?>"><i class="fa-solid fa-id-card"></i> Details</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
