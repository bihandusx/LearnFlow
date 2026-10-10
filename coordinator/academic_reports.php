<?php
/**
 * Academic reports (coordinator).
 *
 * A report summarises one student's results in one course for one term
 * (unique per student + course + term). The coordinator picks an enrolment;
 * the metrics are calculated from the database views at that moment:
 *  - overall progress      : vw_student_course_progress
 *  - attendance percentage : vw_student_attendance_summary (that batch)
 *  - assessment performance: average % of graded work in vw_student_grades
 * The grade can be typed in, otherwise it is derived from the performance.
 *
 * Rules: only enrolments in the coordinator's courses
 * (trg_report_generator_before_insert enforces the same in the database);
 * published reports are visible to the student and parents, who are notified;
 * only draft reports can be deleted.
 */
require __DIR__ . '/includes/bootstrap.php';

const REPORT_STATUSES = ['draft', 'published', 'archived'];
const COMPLETION_STATUSES = ['not_started', 'in_progress', 'completed', 'not_completed'];

$errors = [];
$courseFilter = input_int('course_id');
$termFilter = input_int('term_id');
$statusFilter = in_array(input('status'), REPORT_STATUSES, true) ? input('status') : '';

/** Current metrics of a student in a course / batch, rounded to 2 decimals (null = no data). */
function reportMetrics(mysqli $conn, int $studentId, int $courseId, int $batchId): array
{
    $progress = Db::value($conn, 'SELECT progress_percentage FROM vw_student_course_progress WHERE student_id = ? AND course_id = ?', [$studentId, $courseId]);
    $attendance = Db::value($conn, 'SELECT attendance_percentage FROM vw_student_attendance_summary WHERE student_id = ? AND batch_id = ?', [$studentId, $batchId]);
    $performance = Db::value(
        $conn,
        'SELECT AVG(score / total_marks * 100) FROM vw_student_grades WHERE student_id = ? AND course_id = ? AND score IS NOT NULL AND total_marks > 0',
        [$studentId, $courseId]
    );
    $round = static fn ($v) => $v === null ? null : round(min(100, max(0, (float) $v)), 2);
    return [$round($progress), $round($attendance), $round($performance)];
}

/** Letter grade from an assessment percentage (institute grading scale). */
function letterGrade(?float $pct): ?string
{
    if ($pct === null) {
        return null;
    }
    foreach ([85 => 'A', 80 => 'A-', 75 => 'B+', 70 => 'B', 65 => 'B-', 60 => 'C+', 55 => 'C', 50 => 'C-', 40 => 'D'] as $min => $grade) {
        if ($pct >= $min) {
            return $grade;
        }
    }
    return 'F';
}

if (is_post()) {
    $action = input('action');
    $reportId = input_int('report_id');
    $back = 'coordinator/academic_reports.php?' . http_build_query(['course_id' => $courseFilter ?: null, 'term_id' => $termFilter ?: null, 'status' => $statusFilter ?: null]);

    try {
        if ($action !== 'create') {
            $report = Db::one($conn, 'SELECT r.*, u.fullname AS student_name, c.course_name FROM academic_reports r JOIN user_accounts u ON u.user_id = r.student_id JOIN courses c ON c.course_id = r.course_id WHERE r.report_id = ?', [$reportId]);
            if (!$report || !CoordinatorRepository::ownsCourse($conn, $coordinatorId, (int) $report['course_id'])) {
                throw new RuntimeException('You can only manage reports of your own courses.');
            }
        }

        if ($action === 'delete') {
            if ($report['report_status'] !== 'draft') {
                throw new RuntimeException('Only draft reports can be deleted. Archive a published report instead.');
            }
            Db::exec($conn, 'DELETE FROM academic_reports WHERE report_id = ?', [$reportId]);
            AuditLog::record($conn, 'academic_report_deleted', 'academic_report', $reportId);
            Flash::success('Draft report deleted.');
            redirect($back);
        }

        if ($action === 'create' || $action === 'update') {
            $v = (new Validator($_POST))
                ->max('overall_grade', 20, 'Grade')
                ->max('remarks', 2000, 'Remarks')
                ->required('course_completion_status', 'Completion status')->in('course_completion_status', COMPLETION_STATUSES, 'Completion status')
                ->required('report_status', 'Report status')->in('report_status', REPORT_STATUSES, 'Report status');

            if ($action === 'create') {
                $enrolment = Db::one(
                    $conn,
                    'SELECT e.student_id, e.batch_id, b.course_id, b.term_id FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id WHERE e.enrollment_id = ?',
                    [input_int('enrollment_id')]
                );
                $v->required('enrollment_id', 'Student enrolment');
                $v->check($enrolment && CoordinatorRepository::ownsCourse($conn, $coordinatorId, (int) $enrolment['course_id']), 'enrollment_id', 'Choose an enrolment of your courses.');
                if ($enrolment) {
                    $exists = Db::value($conn, 'SELECT COUNT(*) FROM academic_reports WHERE student_id = ? AND course_id = ? AND term_id = ?', [$enrolment['student_id'], $enrolment['course_id'], $enrolment['term_id']]);
                    $v->check(!$exists, 'enrollment_id', 'A report for this student, course and term already exists. Edit it in the list.');
                }
            }

            if ($v->fails()) {
                $errors = $v->errors();
                if ($action === 'update') {
                    throw new RuntimeException($v->first());
                }
            } else {
                $newStatus = input('report_status');
                if ($action === 'create') {
                    [$progress, $attendance, $performance] = reportMetrics($conn, (int) $enrolment['student_id'], (int) $enrolment['course_id'], (int) $enrolment['batch_id']);
                    $grade = input('overall_grade') !== '' ? strtoupper(input('overall_grade')) : letterGrade($performance);
                    $reportId = Db::insert(
                        $conn,
                        'INSERT INTO academic_reports (student_id, course_id, term_id, generated_by_user_id, overall_grade, overall_progress, attendance_percentage,
                                                       assessment_performance, course_completion_status, remarks, report_status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [(int) $enrolment['student_id'], (int) $enrolment['course_id'], (int) $enrolment['term_id'], $coordinatorId, $grade,
                         $progress, $attendance, $performance, input('course_completion_status'), input('remarks') ?: null, $newStatus]
                    );
                    $studentId = (int) $enrolment['student_id'];
                    $wasPublished = false;
                    AuditLog::record($conn, 'academic_report_created', 'academic_report', $reportId, 'Student #' . $studentId);
                    Flash::success('Report generated' . ($grade ? " (grade $grade)" : '') . '.');
                } else {
                    $studentId = (int) $report['student_id'];
                    $wasPublished = $report['report_status'] === 'published';
                    $metrics = [$report['overall_progress'], $report['attendance_percentage'], $report['assessment_performance']];
                    if (input('refresh_metrics') === '1') {
                        $batchId = (int) Db::value($conn, 'SELECT e.batch_id FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id WHERE e.student_id = ? AND b.course_id = ? AND b.term_id = ? LIMIT 1', [$studentId, (int) $report['course_id'], (int) $report['term_id']]);
                        $metrics = reportMetrics($conn, $studentId, (int) $report['course_id'], $batchId);
                    }
                    $grade = input('overall_grade') !== '' ? strtoupper(input('overall_grade')) : letterGrade($metrics[2] !== null ? (float) $metrics[2] : null);
                    Db::exec(
                        $conn,
                        'UPDATE academic_reports SET overall_grade = ?, overall_progress = ?, attendance_percentage = ?, assessment_performance = ?,
                                course_completion_status = ?, remarks = ?, report_status = ?, generated_date = NOW()
                          WHERE report_id = ?',
                        [$grade, ...$metrics, input('course_completion_status'), input('remarks') ?: null, $newStatus, $reportId]
                    );
                    AuditLog::record($conn, 'academic_report_updated', 'academic_report', $reportId, 'Status ' . $newStatus);
                    Flash::success('Report updated.');
                }
                if ($newStatus === 'published' && !$wasPublished) {
                    Notifier::send($conn, $studentId, 'Academic report published', 'Your coordinator published a new academic report.', 'student/progress.php');
                }
                redirect($back);
            }
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect($back);
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
        redirect($back);
    }
}

// ---- GET ----
$in = CoordinatorRepository::in($myCourseIds);
$where = "r.course_id IN ($in)";
$params = $myCourseIds;
foreach (['r.course_id' => $courseFilter, 'r.term_id' => $termFilter] as $col => $val) {
    if ($val) {
        $where .= " AND $col = ?";
        $params[] = $val;
    }
}
if ($statusFilter) {
    $where .= ' AND r.report_status = ?';
    $params[] = $statusFilter;
}
$reports = Db::all(
    $conn,
    "SELECT r.*, u.fullname AS student_name, s.registration_no, c.course_code, t.term_name, g.fullname AS generated_by
       FROM academic_reports r
       JOIN user_accounts u ON u.user_id = r.student_id
       JOIN students s ON s.student_id = r.student_id
       JOIN courses c ON c.course_id = r.course_id
       JOIN academic_terms t ON t.term_id = r.term_id
       JOIN user_accounts g ON g.user_id = r.generated_by_user_id
      WHERE $where
      ORDER BY r.generated_date DESC",
    $params
);

// Enrolments without a report yet (for the "generate" form).
$enrolments = Db::all(
    $conn,
    "SELECT e.enrollment_id, u.fullname, s.registration_no, b.batch_name, c.course_code, t.term_name
       FROM enrollments e
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN academic_terms t ON t.term_id = b.term_id
       JOIN user_accounts u ON u.user_id = e.student_id
       JOIN students s ON s.student_id = e.student_id
      WHERE b.course_id IN ($in) AND e.enrollment_status IN ('Active', 'Completed')
        AND NOT EXISTS (SELECT 1 FROM academic_reports r WHERE r.student_id = e.student_id AND r.course_id = b.course_id AND r.term_id = b.term_id)
      ORDER BY c.course_code, b.batch_name, u.fullname",
    $myCourseIds
);

$statusCounts = array_count_values(array_column($reports, 'report_status'));
$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$terms = CoordinatorRepository::terms($conn, true);
$pct = static fn ($v) => $v === null ? '—' : e(number_format((float) $v, 1)) . '%';

$pageTitle = 'Academic Reports';
$pageSubtitle = 'Term reports for students of your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body"><div class="stat-label">Reports</div><div class="stat-value"><?= count($reports) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-paper-plane"></i></span>
        <div class="stat-body"><div class="stat-label">Published</div><div class="stat-value"><?= (int) ($statusCounts['published'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-pen-ruler"></i></span>
        <div class="stat-body"><div class="stat-label">Drafts</div><div class="stat-value"><?= (int) ($statusCounts['draft'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-user-plus"></i></span>
        <div class="stat-body"><div class="stat-label">Enrolments without report</div><div class="stat-value"><?= count($enrolments) ?></div></div>
    </div>
</div>

<div class="grid-2 mt-4 layout-main-side">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-chart-column"></i> Reports</h2>
            <form method="get" class="filter-form" data-auto-submit>
                <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                    <option value="">All courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="term_id" class="form-control form-control-sm" aria-label="Term">
                    <option value="">All terms</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?= (int) $t['term_id'] ?>" <?= $termFilter === (int) $t['term_id'] ? 'selected' : '' ?>><?= e($t['term_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="form-control form-control-sm" aria-label="Status">
                    <option value="">Any status</option>
                    <?php foreach (REPORT_STATUSES as $s): ?>
                        <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <?php if (!$reports): ?>
            <div class="empty-state"><i class="fa-solid fa-file-circle-plus"></i><h3>No reports</h3><p>Generate a report for an enrolment with the form.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($reports as $r): ?>
                    <?php $id = (int) $r['report_id']; ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($r['student_name']) ?></h4>
                                <span class="grade-pill"><?= e($r['overall_grade'] ?? '—') ?></span>
                                <?= status_badge($r['report_status']) ?>
                                <?= status_badge($r['course_completion_status']) ?>
                            </div>
                            <p><?= e($r['registration_no']) ?> · <?= e($r['course_code']) ?> · <?= e($r['term_name']) ?> · by <?= e($r['generated_by']) ?>, <?= e(format_date($r['generated_date'])) ?></p>
                            <div class="metric-row mt-1">
                                <div class="metric"><span class="metric-label">Progress</span><strong><?= $pct($r['overall_progress']) ?></strong></div>
                                <div class="metric"><span class="metric-label">Attendance</span><strong><?= $pct($r['attendance_percentage']) ?></strong></div>
                                <div class="metric"><span class="metric-label">Assessments</span><strong><?= $pct($r['assessment_performance']) ?></strong></div>
                            </div>
                            <?php if ($r['remarks']): ?><p class="text-sm mt-1"><?= e($r['remarks']) ?></p><?php endif; ?>

                            <details class="disclosure mt-2">
                                <summary><i class="fa-solid fa-pen"></i> Edit report</summary>
                                <div class="disclosure-body">
                                    <form method="post" class="form-grid" novalidate>
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="report_id" value="<?= $id ?>">
                                        <div class="form-field">
                                            <label>Grade</label>
                                            <input type="text" name="overall_grade" class="form-control" maxlength="20" value="<?= e($r['overall_grade'] ?? '') ?>" placeholder="Auto">
                                        </div>
                                        <div class="form-field">
                                            <label>Completion</label>
                                            <select name="course_completion_status" class="form-control">
                                                <?php foreach (COMPLETION_STATUSES as $s): ?>
                                                    <option value="<?= e($s) ?>" <?= $r['course_completion_status'] === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-field">
                                            <label>Report status</label>
                                            <select name="report_status" class="form-control">
                                                <?php foreach (REPORT_STATUSES as $s): ?>
                                                    <option value="<?= e($s) ?>" <?= $r['report_status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-field">
                                            <label>&nbsp;</label>
                                            <label class="check-row"><input type="checkbox" name="refresh_metrics" value="1"> Recalculate metrics now</label>
                                        </div>
                                        <div class="form-field span-2">
                                            <label>Remarks</label>
                                            <textarea name="remarks" class="form-control" rows="2" maxlength="2000"><?= e($r['remarks'] ?? '') ?></textarea>
                                        </div>
                                        <div class="form-actions span-2">
                                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        </div>
                        <?php if ($r['report_status'] === 'draft'): ?>
                            <form method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="report_id" value="<?= $id ?>">
                                <button type="submit" class="btn btn-danger-soft btn-sm" aria-label="Delete draft" data-confirm="Delete this draft report of <?= e($r['student_name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-file-circle-plus"></i> Generate report</h2></div>
        <div class="card-body">
            <?php if (!$enrolments): ?>
                <div class="empty-state"><i class="fa-solid fa-circle-check"></i><p>Every enrolment of your courses already has a report.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="form-field<?= isset($errors['enrollment_id']) ? ' has-error' : '' ?>">
                        <label>Student enrolment <span class="req">*</span></label>
                        <select name="enrollment_id" class="form-control" required>
                            <option value="">Choose a student</option>
                            <?php foreach ($enrolments as $en): ?>
                                <option value="<?= (int) $en['enrollment_id'] ?>" <?= (int) ($_POST['enrollment_id'] ?? 0) === (int) $en['enrollment_id'] ? 'selected' : '' ?>>
                                    <?= e($en['fullname'] . ' (' . $en['registration_no'] . ') · ' . $en['course_code'] . ' ' . $en['batch_name'] . ' · ' . $en['term_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['enrollment_id'])): ?><div class="field-error"><?= e($errors['enrollment_id']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label>Grade</label>
                        <input type="text" name="overall_grade" class="form-control" maxlength="20" value="<?= old('overall_grade') ?>" placeholder="Leave empty to derive from assessments">
                    </div>
                    <div class="form-field">
                        <label>Completion status</label>
                        <select name="course_completion_status" class="form-control">
                            <?php foreach (COMPLETION_STATUSES as $s): ?>
                                <option value="<?= e($s) ?>" <?= ($_POST['course_completion_status'] ?? 'in_progress') === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Remarks</label>
                        <textarea name="remarks" class="form-control" rows="3" maxlength="2000"><?= old('remarks') ?></textarea>
                    </div>
                    <div class="form-field">
                        <label>Save as</label>
                        <select name="report_status" class="form-control">
                            <option value="draft">Draft (not visible to the student)</option>
                            <option value="published" <?= ($_POST['report_status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
                        </select>
                    </div>
                    <p class="field-hint"><i class="fa-solid fa-calculator"></i> Progress, attendance and assessment performance are calculated automatically from the student's records.</p>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-wand-magic-sparkles"></i> Generate</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
