<?php
/**
 * Academic progress of the active child (read-only).
 *
 * Per course: module-by-module progress (student_module_progress) and the
 * trend of the last three graded exams. The trend compares the first and
 * last of those scores: higher = improving, lower = needs attention.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/academic.php';

$pageTitle = 'Progress';
$pageSubtitle = $activeChild ? 'Module progress and exam trends for ' . $activeChild['fullname'] : 'Your child\'s progress';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$courses = [];
foreach (Db::all(
    $conn,
    "SELECT DISTINCT c.course_id, c.course_code, c.course_name
       FROM enrollments e
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE e.student_id = ? AND e.enrollment_status IN ('Active', 'Pending', 'Completed')
      ORDER BY c.course_name",
    [$activeChildId]
) as $row) {
    $courses[(int) $row['course_id']] = $row + ['modules' => [], 'exams' => []];
}

if ($courses) {
    $ids = array_keys($courses);
    $in = implode(',', array_fill(0, count($ids), '?'));

    $modules = Db::all(
        $conn,
        "SELECT m.course_id, m.module_name, m.module_order,
                COALESCE(smp.progress_status, 'not_started') AS progress_status,
                COALESCE(smp.progress_percentage, 0) AS progress_percentage,
                smp.completed_at, smp.last_accessed_at
           FROM modules m
           LEFT JOIN student_module_progress smp ON smp.module_id = m.module_id AND smp.student_id = ?
          WHERE m.course_id IN ($in)
          ORDER BY m.course_id, m.module_order, m.module_id",
        array_merge([$activeChildId], $ids)
    );
    foreach ($modules as $m) {
        $courses[(int) $m['course_id']]['modules'][] = $m;
    }

    $exams = Db::all(
        $conn,
        "SELECT b.course_id, ax.title, ax.total_marks, att.score, ex.exam_date
           FROM assessment_attempts att
           JOIN assessments ax ON ax.assessment_id = att.assessment_id
           JOIN exams ex ON ex.exam_id = ax.assessment_id
           JOIN batches b ON b.batch_id = ax.batch_id
          WHERE att.student_id = ? AND att.score IS NOT NULL AND b.course_id IN ($in)
          ORDER BY ex.exam_date, att.attempt_id",
        array_merge([$activeChildId], $ids)
    );
    foreach ($exams as $x) {
        $courses[(int) $x['course_id']]['exams'][] = $x + ['pct' => parent_score_pct($x['score'], $x['total_marks'])];
    }
}

$modulesTotal = $modulesDone = $improving = $attention = 0;
foreach ($courses as &$c) {
    $done = count(array_filter($c['modules'], static fn ($m) => $m['progress_status'] === 'completed'));
    $c['pct'] = $c['modules'] ? (int) round($done / count($c['modules']) * 100) : null;
    $c['done'] = $done;
    $modulesTotal += count($c['modules']);
    $modulesDone += $done;

    $c['recent'] = array_slice($c['exams'], -3);
    $c['trend'] = null;
    if (count($c['recent']) >= 2) {
        $first = $c['recent'][0]['pct'];
        $last = $c['recent'][count($c['recent']) - 1]['pct'];
        $c['trend'] = $last > $first ? 'up' : ($last < $first ? 'down' : 'stable');
        $improving += $c['trend'] === 'up' ? 1 : 0;
        $attention += $c['trend'] === 'down' ? 1 : 0;
    }
}
unset($c);

$trendBadges = [
    'up'     => ['success', 'Improving', 'fa-arrow-trend-up'],
    'down'   => ['danger', 'Needs attention', 'fa-arrow-trend-down'],
    'stable' => ['info', 'Stable', 'fa-minus'],
];

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-bars-progress"></i></span>
        <div class="stat-body">
            <div class="stat-label">Overall progress</div>
            <div class="stat-value"><?= $modulesTotal > 0 ? (int) round($modulesDone / $modulesTotal * 100) . '%' : '-' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-layer-group"></i></span>
        <div class="stat-body"><div class="stat-label">Modules completed</div><div class="stat-value"><?= $modulesDone ?> / <?= $modulesTotal ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-arrow-trend-up"></i></span>
        <div class="stat-body"><div class="stat-label">Improving courses</div><div class="stat-value"><?= $improving ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <div class="stat-body"><div class="stat-label">Needs attention</div><div class="stat-value"><?= $attention ?></div></div>
    </div>
</div>

<?php if (!$courses): ?>
    <section class="card mt-4">
        <div class="empty-state">
            <i class="fa-solid fa-chart-line"></i>
            <h3>No progress to show yet</h3>
            <p>Progress appears once <?= e($activeChild['fullname']) ?> is enrolled in a course.</p>
        </div>
    </section>
<?php endif; ?>

<?php foreach ($courses as $c): ?>
    <section class="card mt-4">
        <div class="card-header">
            <div>
                <h2><i class="fa-solid fa-book-open"></i> <?= e($c['course_name']) ?></h2>
                <p><?= e($c['course_code']) ?> · <?= (int) $c['done'] ?> of <?= count($c['modules']) ?> modules completed</p>
            </div>
            <?php if ($c['trend']): ?>
                <?php [$tone, $label, $icon] = $trendBadges[$c['trend']]; ?>
                <span class="badge badge-plain badge-<?= e($tone) ?>"><i class="fa-solid <?= e($icon) ?>"></i> <?= e($label) ?></span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="progress-row">
                <div class="progress <?= e(parent_pct_tone($c['pct'])) ?>"><span style="width: <?= (int) $c['pct'] ?>%"></span></div>
                <small><?= $c['pct'] !== null ? $c['pct'] . '%' : '-' ?></small>
            </div>

            <?php if ($c['recent']): ?>
                <h3 class="section-label mt-4">Latest exams</h3>
                <div class="score-chips">
                    <?php foreach ($c['recent'] as $x): ?>
                        <div class="score-chip">
                            <strong><?= (int) $x['pct'] ?>%</strong>
                            <span><?= e($x['title']) ?></span>
                            <small><?= e(format_date($x['exam_date'])) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($c['modules']): ?>
                <details class="disclosure mt-4">
                    <summary><i class="fa-solid fa-layer-group"></i> Modules (<?= count($c['modules']) ?>)</summary>
                    <div class="disclosure-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead><tr><th>#</th><th>Module</th><th>Status</th><th class="text-right">Progress</th><th>Last activity</th></tr></thead>
                                <tbody>
                                <?php foreach ($c['modules'] as $i => $m): ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td class="cell-main"><?= e($m['module_name']) ?></td>
                                        <td><?= status_badge($m['progress_status']) ?></td>
                                        <td class="text-right"><?= (int) round((float) $m['progress_percentage']) ?>%</td>
                                        <td class="nowrap"><?= e(format_date($m['completed_at'] ?: $m['last_accessed_at'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </details>
            <?php else: ?>
                <p class="text-muted text-sm mt-3">No modules have been published for this course yet.</p>
            <?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
<?php require '../includes/layout_bottom.php'; ?>
