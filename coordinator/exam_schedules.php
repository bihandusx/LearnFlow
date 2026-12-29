<?php
/**
 * Exam schedules (coordinator).
 *
 * In the schema an exam is an assessment (assessments.assessment_type = 'exam')
 * plus a row in `exams` with the date, time, venue and pass mark. The
 * assessment belongs to a batch and to a teacher (the examiner who grades it).
 *
 * Business rules:
 *  - only batches of the coordinator's courses can get exams;
 *  - the examiner must be a teacher assigned to that batch
 *    (trg_assessment_teacher_before_insert also checks teacher_courses);
 *  - end time after start time, pass mark not above the total marks;
 *  - the exam window (open/close date of the assessment) is the exam time;
 *  - an exam that students have already attempted cannot be deleted
 *    (close or archive it instead).
 */
require __DIR__ . '/includes/bootstrap.php';

const EXAM_STATUSES = ['draft', 'published', 'closed', 'archived'];

$errors = [];
$editId = 0;
$tab = in_array(input('tab'), ['upcoming', 'past', 'all'], true) ? input('tab') : 'upcoming';
$courseFilter = input_int('course_id');

/** Validate the exam form; returns the Validator. */
function validateExam(mysqli $conn, int $coordinatorId): Validator
{
    $batchId = input_int('batch_id');
    $v = (new Validator($_POST))
        ->required('title', 'Title')->max('title', 180, 'Title')
        ->required('batch_id', 'Batch')
        ->required('teacher_id', 'Examiner')
        ->required('exam_date', 'Exam date')->date('exam_date', 'Exam date')
        ->required('start_time', 'Start time')->time('start_time', 'Start time')
        ->required('end_time', 'End time')->time('end_time', 'End time')
        ->max('venue', 150, 'Venue')
        ->required('total_marks', 'Total marks')->numeric('total_marks', 'Total marks', 1, 1000)
        ->required('passing_marks', 'Pass mark')->numeric('passing_marks', 'Pass mark', 0, 1000)
        ->required('attempt_limit', 'Attempt limit')->numeric('attempt_limit', 'Attempt limit', 1, 10)
        ->required('status', 'Status')->in('status', EXAM_STATUSES, 'Status');
    $v->check(CoordinatorRepository::ownsBatch($conn, $coordinatorId, $batchId), 'batch_id', 'Choose one of the batches of your courses.');
    $v->check(CoordinatorRepository::teachesBatch($conn, input_int('teacher_id'), $batchId), 'teacher_id', 'The examiner must be a teacher assigned to the selected batch.');
    $v->check(input('end_time') === '' || input('end_time') > input('start_time'), 'end_time', 'End time must be after the start time.');
    $v->check(!is_numeric(input('passing_marks')) || !is_numeric(input('total_marks')) || (float) input('passing_marks') <= (float) input('total_marks'), 'passing_marks', 'The pass mark cannot be higher than the total marks.');
    return $v;
}

if (is_post()) {
    $action = input('action');
    $examId = input_int('exam_id');
    $back = 'coordinator/exam_schedules.php?tab=' . $tab;

    try {
        if (in_array($action, ['update', 'delete'], true) && !CoordinatorRepository::ownsAssessment($conn, $coordinatorId, $examId)) {
            throw new RuntimeException('You can only change exams of your own courses.');
        }

        if ($action === 'delete') {
            if (Db::value($conn, 'SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id = ?', [$examId])) {
                throw new RuntimeException('Students have already attempted this exam. Set its status to closed or archived instead.');
            }
            Db::exec($conn, "DELETE FROM assessments WHERE assessment_id = ? AND assessment_type = 'exam'", [$examId]);
            AuditLog::record($conn, 'exam_deleted', 'assessment', $examId);
            Flash::success('Exam deleted.');
            redirect($back);
        }

        if (in_array($action, ['create', 'update'], true)) {
            $v = validateExam($conn, $coordinatorId);
            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $action === 'update' ? $examId : 0;
            } else {
                $date = input('exam_date');
                $start = input('start_time');
                $end = input('end_time');
                $duration = (int) round((strtotime($end) - strtotime($start)) / 60);
                $assessment = [input_int('batch_id'), input_int('teacher_id'), input('title'), input('description') ?: null,
                               "$date $start", "$date $end", (float) input('total_marks'), input('status')];
                $exam = [$date, $start, $end, input('venue') ?: null, $duration, input_int('attempt_limit', 1), (float) input('passing_marks')];

                if ($action === 'create') {
                    $examId = Db::transaction($conn, static function (mysqli $conn) use ($assessment, $exam): int {
                        $id = Db::insert(
                            $conn,
                            "INSERT INTO assessments (batch_id, teacher_id, title, description, open_date, close_date, total_marks, status, assessment_type)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'exam')",
                            $assessment
                        );
                        Db::exec($conn, 'INSERT INTO exams (exam_date, start_time, end_time, venue, duration_minutes, attempt_limit, passing_marks, exam_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$exam, $id]);
                        return $id;
                    });
                    AuditLog::record($conn, 'exam_created', 'assessment', $examId, input('title') . ' on ' . $date);
                    Notifier::send($conn, input_int('teacher_id'), 'Exam scheduled', '"' . input('title') . '" is scheduled on ' . format_date($date) . " {$start}–{$end}. You are the examiner.", 'teacher/grading.php');
                    Flash::success('Exam scheduled.');
                } else {
                    Db::transaction($conn, static function (mysqli $conn) use ($assessment, $exam, $examId): void {
                        Db::exec(
                            $conn,
                            "UPDATE assessments SET batch_id = ?, teacher_id = ?, title = ?, description = ?, open_date = ?, close_date = ?, total_marks = ?, status = ?
                              WHERE assessment_id = ? AND assessment_type = 'exam'",
                            [...$assessment, $examId]
                        );
                        Db::exec($conn, 'UPDATE exams SET exam_date = ?, start_time = ?, end_time = ?, venue = ?, duration_minutes = ?, attempt_limit = ?, passing_marks = ? WHERE exam_id = ?', [...$exam, $examId]);
                    });
                    AuditLog::record($conn, 'exam_updated', 'assessment', $examId, input('title'));
                    Flash::success('Exam updated.');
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
$where = "b.course_id IN ($in)";
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND b.course_id = ?';
    $params[] = $courseFilter;
}
$when = ['upcoming' => ' AND x.exam_date >= CURDATE()', 'past' => ' AND x.exam_date < CURDATE()', 'all' => ''][$tab];
$exams = Db::all(
    $conn,
    "SELECT a.assessment_id, a.batch_id, a.teacher_id, a.title, a.description, a.total_marks, a.status,
            x.exam_date, x.start_time, x.end_time, x.venue, x.duration_minutes, x.attempt_limit, x.passing_marks,
            b.batch_name, c.course_code, c.course_name, u.fullname AS examiner,
            (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = b.batch_id AND e.enrollment_status = 'Active') AS candidates,
            (SELECT COUNT(*) FROM assessment_attempts t WHERE t.assessment_id = a.assessment_id) AS attempts
       FROM exams x
       JOIN assessments a ON a.assessment_id = x.exam_id
       JOIN batches b ON b.batch_id = a.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN user_accounts u ON u.user_id = a.teacher_id
      WHERE $where $when
      ORDER BY x.exam_date " . ($tab === 'past' ? 'DESC' : 'ASC') . ', x.start_time',
    $params
);
$upcomingCount = (int) Db::value($conn, "SELECT COUNT(*) FROM exams x JOIN assessments a ON a.assessment_id = x.exam_id JOIN batches b ON b.batch_id = a.batch_id WHERE x.exam_date >= CURDATE() AND b.course_id IN ($in)", $myCourseIds);
$thisWeek = (int) Db::value($conn, "SELECT COUNT(*) FROM exams x JOIN assessments a ON a.assessment_id = x.exam_id JOIN batches b ON b.batch_id = a.batch_id WHERE x.exam_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY AND b.course_id IN ($in)", $myCourseIds);

$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$batches = array_values(array_filter(CoordinatorRepository::batches($conn, $coordinatorId), static fn ($b) => in_array($b['status'], ['planned', 'active'], true)));
$teachers = Db::all(
    $conn,
    "SELECT DISTINCT u.user_id, u.fullname FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id
       JOIN user_accounts u ON u.user_id = bt.teacher_id
      WHERE b.course_id IN ($in) AND u.status = 'active' ORDER BY u.fullname",
    $myCourseIds
);

$pageTitle = 'Exam Schedules';
$pageSubtitle = 'Schedule and manage the exams of your courses';
require '../includes/layout_top.php';

/** Exam form fields, shared by create and edit. */
$examFields = static function (?array $x, array $errors, bool $useOld) use ($batches, $teachers) {
    $val = static fn (string $key, string $default = '') => $useOld ? old($key, $default) : e($x[$key] ?? $default);
    $sel = static fn (string $key, $default = '') => (string) ($useOld ? ($_POST[$key] ?? $default) : ($x[$key] ?? $default));
    $err = static fn (string $key) => isset($errors[$key]) ? '<div class="field-error">' . e($errors[$key]) . '</div>' : '';
    $cls = static fn (string $key) => isset($errors[$key]) ? ' has-error' : '';
    ?>
    <div class="form-field span-2<?= $cls('title') ?>">
        <label>Title <span class="req">*</span></label>
        <input type="text" name="title" class="form-control" maxlength="180" required value="<?= $val('title') ?>" placeholder="e.g. Final Examination">
        <?= $err('title') ?>
    </div>
    <div class="form-field<?= $cls('batch_id') ?>">
        <label>Batch <span class="req">*</span></label>
        <select name="batch_id" class="form-control" required>
            <option value="">Choose a batch</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['batch_id'] ?>" <?= $sel('batch_id') === (string) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('batch_id') ?>
    </div>
    <div class="form-field<?= $cls('teacher_id') ?>">
        <label>Examiner <span class="req">*</span></label>
        <select name="teacher_id" class="form-control" required>
            <option value="">Choose a teacher</option>
            <?php foreach ($teachers as $t): ?>
                <option value="<?= (int) $t['user_id'] ?>" <?= $sel('teacher_id') === (string) $t['user_id'] ? 'selected' : '' ?>><?= e($t['fullname']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('teacher_id') ?: '<span class="field-hint">Must teach the selected batch.</span>' ?>
    </div>
    <div class="form-field<?= $cls('exam_date') ?>">
        <label>Date <span class="req">*</span></label>
        <input type="date" name="exam_date" class="form-control" required value="<?= $val('exam_date') ?>">
        <?= $err('exam_date') ?>
    </div>
    <div class="form-field<?= $cls('end_time') . $cls('start_time') ?>">
        <label>Time <span class="req">*</span></label>
        <div class="input-pair">
            <input type="time" name="start_time" class="form-control" required value="<?= $useOld ? old('start_time') : e(substr($x['start_time'] ?? '09:00', 0, 5)) ?>" aria-label="Start time">
            <input type="time" name="end_time" class="form-control" required value="<?= $useOld ? old('end_time') : e(substr($x['end_time'] ?? '11:00', 0, 5)) ?>" aria-label="End time">
        </div>
        <?= $err('start_time') . $err('end_time') ?>
    </div>
    <div class="form-field span-2<?= $cls('venue') ?>">
        <label>Venue</label>
        <input type="text" name="venue" class="form-control" maxlength="150" value="<?= $val('venue') ?>" placeholder="e.g. Main Lecture Hall">
        <?= $err('venue') ?>
    </div>
    <div class="form-field<?= $cls('total_marks') ?>">
        <label>Total marks <span class="req">*</span></label>
        <input type="number" name="total_marks" class="form-control" min="1" max="1000" step="0.5" required value="<?= $val('total_marks', '100') ?>">
        <?= $err('total_marks') ?>
    </div>
    <div class="form-field<?= $cls('passing_marks') ?>">
        <label>Pass mark <span class="req">*</span></label>
        <input type="number" name="passing_marks" class="form-control" min="0" max="1000" step="0.5" required value="<?= $val('passing_marks', '50') ?>">
        <?= $err('passing_marks') ?>
    </div>
    <div class="form-field<?= $cls('attempt_limit') ?>">
        <label>Attempts allowed</label>
        <input type="number" name="attempt_limit" class="form-control" min="1" max="10" value="<?= $val('attempt_limit', '1') ?>">
        <?= $err('attempt_limit') ?>
    </div>
    <div class="form-field<?= $cls('status') ?>">
        <label>Status</label>
        <select name="status" class="form-control">
            <?php foreach (EXAM_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $sel('status', 'published') === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-field span-2">
        <label>Instructions</label>
        <textarea name="description" class="form-control" rows="2" maxlength="2000"><?= $val('description') ?></textarea>
    </div>
    <?php
};
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-file-signature"></i></span>
        <div class="stat-body"><div class="stat-label">Upcoming exams</div><div class="stat-value"><?= $upcomingCount ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-calendar-day"></i></span>
        <div class="stat-body"><div class="stat-label">In the next 7 days</div><div class="stat-value"><?= $thisWeek ?></div></div>
    </div>
</div>

<div class="grid-2 mt-4 layout-main-side">
    <section class="card">
        <div class="card-header">
            <div class="tabs mb-0">
                <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All'] as $key => $label): ?>
                    <a class="tab<?= $tab === $key ? ' active' : '' ?>" href="?<?= e(http_build_query(['tab' => $key, 'course_id' => $courseFilter ?: null])) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
            <form method="get" class="filter-form" data-auto-submit>
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                    <option value="">All my courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <?php if (!$exams): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><h3>No exams</h3><p>Nothing to show for this filter.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($exams as $x): ?>
                    <?php $id = (int) $x['assessment_id']; ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($x['title']) ?></h4>
                                <?= status_badge($x['status']) ?>
                            </div>
                            <p>
                                <i class="fa-regular fa-calendar"></i> <strong><?= e(format_date($x['exam_date'], 'D, d M Y')) ?></strong>
                                <?= e(substr($x['start_time'], 0, 5)) ?>–<?= e(substr($x['end_time'], 0, 5)) ?>
                                · <i class="fa-solid fa-location-dot"></i> <?= e($x['venue'] ?: 'Venue to be announced') ?>
                            </p>
                            <p>
                                <?= e($x['course_code']) ?> · <?= e($x['batch_name']) ?> · examiner <?= e($x['examiner']) ?>
                                · pass <?= e((float) $x['passing_marks']) ?>/<?= e((float) $x['total_marks']) ?>
                                · <?= (int) $x['candidates'] ?> candidates · <?= (int) $x['attempts'] ?> attempts
                            </p>
                            <details class="disclosure mt-2"<?= $editId === $id ? ' open' : '' ?>>
                                <summary><i class="fa-solid fa-pen"></i> Edit exam</summary>
                                <div class="disclosure-body">
                                    <form method="post" class="form-grid" novalidate>
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="exam_id" value="<?= $id ?>">
                                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                        <?php $examFields($x, $editId === $id ? $errors : [], $editId === $id); ?>
                                        <div class="form-actions span-2">
                                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        </div>
                        <?php if (!(int) $x['attempts']): ?>
                            <form method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="exam_id" value="<?= $id ?>">
                                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the exam &quot;<?= e($x['title']) ?>&quot;?"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-calendar-plus"></i> Schedule an exam</h2></div>
        <div class="card-body">
            <?php if (!$batches): ?>
                <div class="empty-state"><i class="fa-solid fa-people-group"></i><p>Create a planned or active batch first.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <?php $examFields(null, $editId === 0 ? $errors : [], $editId === 0 && $errors); ?>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Schedule exam</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
