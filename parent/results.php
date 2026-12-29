<?php
/**
 * Exam results of the active child (read-only).
 *
 * Shows every graded exam attempt with the percentage, grade (stored grade
 * or the institute scale), class average and pass status. An exam is passed
 * when the score reaches the exam's passing marks (40 % when none are set);
 * 80 % or more is a distinction.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/academic.php';

$pageTitle = 'Results';
$pageSubtitle = $activeChild ? 'Examination results for ' . $activeChild['fullname'] : 'Your child\'s results';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$rows = Db::all(
    $conn,
    "SELECT ax.assessment_id, ax.title, ax.total_marks, ex.exam_date, ex.passing_marks,
            att.score, att.grade, c.course_id, c.course_name, c.course_code,
            (SELECT AVG(a2.score) FROM assessment_attempts a2
              WHERE a2.assessment_id = ax.assessment_id AND a2.score IS NOT NULL) AS class_avg
       FROM assessment_attempts att
       JOIN assessments ax ON ax.assessment_id = att.assessment_id
       JOIN exams ex ON ex.exam_id = ax.assessment_id
       JOIN batches b ON b.batch_id = ax.batch_id
       JOIN courses c ON c.course_id = b.course_id
      WHERE att.student_id = ? AND att.score IS NOT NULL
      ORDER BY ex.exam_date DESC, att.attempt_id DESC",
    [$activeChildId]
);

$byCourse = [];
foreach ($rows as &$r) {
    $r['pct'] = parent_score_pct($r['score'], $r['total_marks']);
    $r['class_pct'] = $r['class_avg'] !== null ? parent_score_pct($r['class_avg'], $r['total_marks']) : null;
    $r['letter'] = $r['grade'] ?: parent_grade_letter($r['pct']);
    $passed = $r['passing_marks'] !== null ? (float) $r['score'] >= (float) $r['passing_marks'] : $r['pct'] >= 40;
    $r['status'] = !$passed ? ['danger', 'Fail'] : ($r['pct'] >= 80 ? ['success', 'Distinction'] : ['info', 'Pass']);

    $byCourse[(int) $r['course_id']]['name'] = $r['course_name'];
    $byCourse[(int) $r['course_id']]['pcts'][] = $r['pct'];
}
unset($r);
uasort($byCourse, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));

$overall = $rows ? (int) round(array_sum(array_column($rows, 'pct')) / count($rows)) : null;
$best = null;
foreach ($byCourse as $id => $course) {
    $byCourse[$id]['avg'] = (int) round(array_sum($course['pcts']) / count($course['pcts']));
    if ($best === null || $byCourse[$id]['avg'] > $byCourse[$best]['avg']) {
        $best = $id;
    }
}

$courseFilter = input_int('course');
if ($courseFilter && !isset($byCourse[$courseFilter])) {
    $courseFilter = 0;
}
$visible = $courseFilter ? array_filter($rows, static fn ($r) => (int) $r['course_id'] === $courseFilter) : $rows;

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-chart-simple"></i></span>
        <div class="stat-body">
            <div class="stat-label">Overall average</div>
            <div class="stat-value"><?= $overall !== null ? $overall . '%' : '-' ?></div>
            <?php if ($overall !== null): ?><div class="stat-meta">Grade <?= e(parent_grade_letter($overall)) ?></div><?php endif; ?>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-trophy"></i></span>
        <div class="stat-body">
            <div class="stat-label">Best course</div>
            <div class="stat-value stat-value-sm"><?= $best !== null ? e($byCourse[$best]['name']) : '-' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-file-signature"></i></span>
        <div class="stat-body"><div class="stat-label">Exams graded</div><div class="stat-value"><?= count($rows) ?></div></div>
    </div>
</div>

<?php if (!$rows): ?>
    <section class="card mt-4">
        <div class="empty-state">
            <i class="fa-solid fa-file-signature"></i>
            <h3>No exam results yet</h3>
            <p>Results appear here as soon as teachers grade <?= e($activeChild['fullname']) ?>'s exams.</p>
        </div>
    </section>
<?php else: ?>
    <section class="card mt-4">
        <div class="card-header"><h2><i class="fa-solid fa-layer-group"></i> Course averages</h2></div>
        <div class="list">
            <?php foreach ($byCourse as $course): ?>
                <div class="list-item">
                    <div class="flex-1">
                        <h4><?= e($course['name']) ?></h4>
                        <div class="progress-row mt-1">
                            <div class="progress <?= e(parent_pct_tone($course['avg'])) ?>"><span style="width: <?= (int) $course['avg'] ?>%"></span></div>
                            <small><?= (int) $course['avg'] ?>%</small>
                        </div>
                    </div>
                    <span class="badge badge-plain badge-primary">Grade <?= e(parent_grade_letter($course['avg'])) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card mt-4">
        <div class="card-header">
            <div class="tabs mb-0">
                <a class="tab<?= !$courseFilter ? ' active' : '' ?>" href="?">All <span class="count"><?= count($rows) ?></span></a>
                <?php foreach ($byCourse as $id => $course): ?>
                    <a class="tab<?= $courseFilter === $id ? ' active' : '' ?>" href="?course=<?= (int) $id ?>"><?= e($course['name']) ?> <span class="count"><?= count($course['pcts']) ?></span></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Exam</th><th>Date</th><th class="text-right">Score</th><th class="text-right">Class avg.</th><th>Grade</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($visible as $r): ?>
                    <tr>
                        <td><span class="cell-main"><?= e($r['title']) ?></span><span class="cell-sub"><?= e($r['course_code']) ?> · <?= e($r['course_name']) ?></span></td>
                        <td class="nowrap"><?= e(format_date($r['exam_date'])) ?></td>
                        <td class="text-right nowrap"><strong><?= (int) $r['pct'] ?>%</strong><span class="cell-sub"><?= e(parent_marks($r['score'])) ?> / <?= e(parent_marks($r['total_marks'])) ?></span></td>
                        <td class="text-right"><?= $r['class_pct'] !== null ? (int) $r['class_pct'] . '%' : '-' ?></td>
                        <td><span class="badge badge-plain badge-primary"><?= e($r['letter']) ?></span></td>
                        <td><?= status_badge($r['status'][0], $r['status'][1]) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php require '../includes/layout_bottom.php'; ?>
