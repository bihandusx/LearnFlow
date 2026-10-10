<?php
/**
 * Learning progress (student).
 * One row per active/completed enrolment: module progress (stored in
 * student_module_progress) and assessment completion, averaged per course.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$clamp = static fn ($value): float => max(0, min(100, round((float) $value, 1)));

$courseProgressData = Db::all($conn, "
    SELECT e.enrollment_id, e.enrollment_status,
           c.course_id, c.course_name, b.batch_id, b.batch_name,
           (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS total_modules,
           (SELECT COUNT(*)
              FROM modules m
              JOIN student_module_progress smp ON smp.module_id = m.module_id AND smp.student_id = ?
             WHERE m.course_id = c.course_id AND smp.progress_status = 'completed') AS completed_modules,
           COALESCE((SELECT AVG(COALESCE(smp2.progress_percentage, 0))
              FROM modules m2
              LEFT JOIN student_module_progress smp2 ON smp2.module_id = m2.module_id AND smp2.student_id = ?
             WHERE m2.course_id = c.course_id), 0) AS module_progress,
           (SELECT COUNT(*) FROM assessments a
             WHERE a.batch_id = b.batch_id AND a.status IN ('published','closed','archived')) AS total_assessments,
           (SELECT COUNT(*) FROM assessments a2
             WHERE a2.batch_id = b.batch_id
               AND a2.status IN ('published','closed','archived')
               AND ((a2.assessment_type = 'assignment' AND EXISTS (
                        SELECT 1 FROM assignment_submissions s
                         WHERE s.assignment_id = a2.assessment_id AND s.student_id = ?))
                    OR (a2.assessment_type IN ('quiz','exam') AND EXISTS (
                        SELECT 1 FROM assessment_attempts aa
                         WHERE aa.assessment_id = a2.assessment_id AND aa.student_id = ?
                           AND aa.attempt_status IN ('submitted','graded'))))) AS completed_assessments
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name, b.batch_name", [$studentId, $studentId, $studentId, $studentId, $studentId]);

$totalModules = $completedModules = $totalAssessments = $completedAssessments = 0;
$courseProgressValues = [];

foreach ($courseProgressData as &$course) {
    $tm = (int) $course['total_modules'];
    $ta = (int) $course['total_assessments'];
    $moduleProgress = $clamp($course['module_progress']);
    $assessmentProgress = $ta > 0 ? $clamp((int) $course['completed_assessments'] / $ta * 100) : 0;

    if ($tm > 0 && $ta > 0) {
        $overall = ($moduleProgress + $assessmentProgress) / 2;
    } elseif ($tm > 0) {
        $overall = $moduleProgress;
    } else {
        $overall = $ta > 0 ? $assessmentProgress : 0;
    }

    $course['module_progress'] = $moduleProgress;
    $course['assessment_progress'] = $assessmentProgress;
    $course['progress'] = $clamp($overall);

    $totalModules += $tm;
    $completedModules += (int) $course['completed_modules'];
    $totalAssessments += $ta;
    $completedAssessments += (int) $course['completed_assessments'];
    $courseProgressValues[] = $course['progress'];
}
unset($course);

$overallProgress = $courseProgressValues ? round(array_sum($courseProgressValues) / count($courseProgressValues), 1) : 0;

$pageTitle = 'Learning Progress';
$pageSubtitle = 'Module and assessment completion for each course';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-chart-line"></i></span>
        <div class="stat-body"><div class="stat-label">Overall completion</div><div class="stat-value"><?= e($overallProgress) ?>%</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-layer-group"></i></span>
        <div class="stat-body"><div class="stat-label">Modules completed</div><div class="stat-value"><?= $completedModules ?> / <?= $totalModules ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-list-check"></i></span>
        <div class="stat-body"><div class="stat-label">Assessments done</div><div class="stat-value"><?= $completedAssessments ?> / <?= $totalAssessments ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Enrolled courses</div><div class="stat-value"><?= count($courseProgressData) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-bars-progress"></i> Progress by course</h2>
        <p>Module progress comes from materials you have opened; assessments count once submitted.</p>
    </div>
    <?php if (!$courseProgressData): ?>
        <div class="empty-state">
            <i class="fa-solid fa-chart-line"></i>
            <h3>No progress data yet</h3>
            <p>Enrol in a course to start tracking your learning progress.</p>
            <a class="btn btn-primary" href="<?= e(url('student/courses.php')) ?>"><i class="fa-solid fa-book-open"></i> Browse courses</a>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($courseProgressData as $course): ?>
                <div class="list-item progress-item">
                    <div class="flex-1">
                        <div class="progress-item-head">
                            <div>
                                <h4><?= e($course['course_name']) ?></h4>
                                <p><?= e($course['batch_name']) ?> · <?= status_badge($course['enrollment_status']) ?></p>
                            </div>
                            <strong class="progress-item-value"><?= e($course['progress']) ?>%</strong>
                        </div>
                        <div class="progress-row">
                            <span>Overall</span>
                            <div class="progress"><span style="width:<?= e($course['progress']) ?>%"></span></div>
                            <strong><?= e($course['progress']) ?>%</strong>
                        </div>
                        <div class="progress-row">
                            <span>Modules <?= (int) $course['completed_modules'] ?>/<?= (int) $course['total_modules'] ?></span>
                            <div class="progress tone-success"><span style="width:<?= e($course['module_progress']) ?>%"></span></div>
                            <strong><?= e($course['module_progress']) ?>%</strong>
                        </div>
                        <div class="progress-row">
                            <span>Assessments <?= (int) $course['completed_assessments'] ?>/<?= (int) $course['total_assessments'] ?></span>
                            <div class="progress tone-warning"><span style="width:<?= e($course['assessment_progress']) ?>%"></span></div>
                            <strong><?= e($course['assessment_progress']) ?>%</strong>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
