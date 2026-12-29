<?php
/**
 * Assignments (teacher).
 *
 * An assignment is an assessment (assessments.assessment_type = 'assignment')
 * plus its subtype row in `assignments` (due date, instructions, submission
 * type, late-submission rule). Teachers create and maintain assignments for
 * the batches they are assigned to; the creator is stored as teacher_id.
 *
 * Business rules:
 *  - close_date of the assessment follows the due date;
 *  - a new assignment must be due in the future, and the due date must be
 *    after the opening date;
 *  - the batch cannot be changed after creation, and total marks cannot drop
 *    below a mark that has already been awarded;
 *  - an assignment that has submissions cannot be deleted (close it instead);
 *  - students of the batch are notified when an assignment is published and
 *    when the due date of a published assignment changes.
 */
require __DIR__ . '/includes/bootstrap.php';

const SUBMISSION_TYPES = ['file' => 'File upload', 'text' => 'Text answer', 'both' => 'File and/or text'];
const ASSIGNMENT_STATUSES = ['draft' => 'Draft (hidden)', 'published' => 'Published', 'closed' => 'Closed'];

$me = (int) Auth::id();
$errors = [];

/** Parse an <input type="datetime-local"> value into 'Y-m-d H:i:s' (or null). */
function parse_local_datetime(string $value): ?string
{
    $d = DateTime::createFromFormat('Y-m-d\TH:i', $value) ?: DateTime::createFromFormat('Y-m-d\TH:i:s', $value);
    return $d ? $d->format('Y-m-d H:i:s') : null;
}

$editing = null;
if (input_int('edit')) {
    $editing = TeacherRepository::assignment($conn, $me, input_int('edit'));
    if (!$editing) {
        abort(404, 'This assignment does not exist or belongs to a batch you do not teach.');
    }
}

if (is_post()) {
    $action = input('action');

    if ($action === 'delete') {
        $assignment = TeacherRepository::assignment($conn, $me, input_int('assessment_id'));
        if (!$assignment) {
            Flash::error('Assignment not found.');
        } elseif ((int) Db::value($conn, 'SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = ?', [(int) $assignment['assessment_id']]) > 0) {
            Flash::error('Students have already submitted work for "' . $assignment['title'] . '". Close it instead of deleting it.');
        } else {
            try {
                Db::exec($conn, 'DELETE FROM assessments WHERE assessment_id = ?', [(int) $assignment['assessment_id']]);
                AuditLog::record($conn, 'assignment_deleted', 'assessment', (int) $assignment['assessment_id'], 'Deleted assignment "' . $assignment['title'] . '"');
                Flash::success('Assignment deleted.');
            } catch (Throwable $e) {
                Flash::error(Db::friendlyError($e));
            }
        }
        redirect('teacher/assignments.php');
    }

    if ($action === 'save') {
        $id = input_int('assessment_id');
        $existing = $id ? TeacherRepository::assignment($conn, $me, $id) : null;
        if ($id && !$existing) {
            Flash::error('Assignment not found.');
            redirect('teacher/assignments.php');
        }
        $editing = $existing;
        $batchId = $existing ? (int) $existing['batch_id'] : input_int('batch_id');
        $openDate = input('open_date') !== '' ? parse_local_datetime(input('open_date')) : null;
        $dueDate = parse_local_datetime(input('due_date'));

        $v = (new Validator($_POST))
            ->required('title', 'Title')->max('title', 180, 'Title')
            ->max('description', 5000, 'Description')
            ->max('instructions', 10000, 'Instructions')
            ->required('due_date', 'Due date')
            ->required('total_marks', 'Total marks')->numeric('total_marks', 'Total marks', 1, 1000)
            ->required('submission_type', 'Submission type')->in('submission_type', array_keys(SUBMISSION_TYPES), 'Submission type')
            ->numeric('max_file_size_mb', 'Maximum file size', 1, 50)
            ->required('status', 'Status')->in('status', array_keys(ASSIGNMENT_STATUSES), 'Status');
        $v->check(TeacherRepository::ownsBatch($conn, $me, $batchId), 'batch_id', 'Choose one of your batches.')
          ->check(input('open_date') === '' || $openDate !== null, 'open_date', 'Opening date is not valid.')
          ->check(input('due_date') === '' || $dueDate !== null, 'due_date', 'Due date is not valid.');
        if ($dueDate && $openDate) {
            $v->check($dueDate > $openDate, 'due_date', 'The due date must be after the opening date.');
        }
        if ($dueDate && !$existing) {
            $v->check(strtotime($dueDate) > time(), 'due_date', 'The due date must be in the future.');
        }
        if ($existing) {
            $maxAwarded = Db::value($conn, 'SELECT MAX(marks) FROM assignment_submissions WHERE assignment_id = ?', [$id]);
            $v->check($maxAwarded === null || (float) input('total_marks') >= (float) $maxAwarded, 'total_marks', 'Total marks cannot be lower than a mark already awarded (' . TeacherRepository::marks($maxAwarded) . ').');
        }

        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            $status = input('status');
            $data = [
                'title' => input('title'),
                'description' => input('description') !== '' ? input('description') : null,
                'instructions' => input('instructions') !== '' ? input('instructions') : null,
                'total' => round((float) input('total_marks'), 2),
                'type' => input('submission_type'),
                'size' => input('max_file_size_mb') !== '' ? (int) input('max_file_size_mb') : null,
                'late' => input('allow_late') === '1' ? 1 : 0,
            ];
            try {
                $savedId = Db::transaction($conn, function (mysqli $conn) use ($existing, $batchId, $me, $openDate, $dueDate, $status, $data): int {
                    if ($existing) {
                        $id = (int) $existing['assessment_id'];
                        Db::exec(
                            $conn,
                            'UPDATE assessments SET title = ?, description = ?, open_date = ?, close_date = ?, total_marks = ?, status = ? WHERE assessment_id = ?',
                            [$data['title'], $data['description'], $openDate, $dueDate, $data['total'], $status, $id]
                        );
                        Db::exec(
                            $conn,
                            'UPDATE assignments SET due_date = ?, instructions = ?, submission_type = ?, max_file_size_mb = ?, allow_late_submission = ? WHERE assignment_id = ?',
                            [$dueDate, $data['instructions'], $data['type'], $data['size'], $data['late'], $id]
                        );
                        return $id;
                    }
                    $id = Db::insert(
                        $conn,
                        "INSERT INTO assessments (batch_id, teacher_id, title, description, open_date, close_date, total_marks, assessment_type, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 'assignment', ?)",
                        [$batchId, $me, $data['title'], $data['description'], $openDate ?? date('Y-m-d H:i:s'), $dueDate, $data['total'], $status]
                    );
                    Db::exec(
                        $conn,
                        'INSERT INTO assignments (assignment_id, due_date, instructions, submission_type, max_file_size_mb, allow_late_submission) VALUES (?, ?, ?, ?, ?, ?)',
                        [$id, $dueDate, $data['instructions'], $data['type'], $data['size'], $data['late']]
                    );
                    return $id;
                });

                $wasPublished = $existing && $existing['status'] === 'published';
                if ($status === 'published' && !$wasPublished) {
                    TeacherRepository::notifyBatch($conn, $batchId, 'New assignment', '"' . $data['title'] . '" is due on ' . format_datetime($dueDate) . '.', 'student/assignment_details.php?id=' . $savedId);
                } elseif ($status === 'published' && $wasPublished && $existing['due_date'] !== $dueDate) {
                    TeacherRepository::notifyBatch($conn, $batchId, 'Assignment due date changed', '"' . $data['title'] . '" is now due on ' . format_datetime($dueDate) . '.', 'student/assignment_details.php?id=' . $savedId);
                }
                AuditLog::record($conn, $existing ? 'assignment_updated' : 'assignment_created', 'assessment', $savedId, ($existing ? 'Updated' : 'Created') . ' assignment "' . $data['title'] . '" (' . $status . ')');
                Flash::success($existing ? 'Assignment updated.' : ($status === 'published' ? 'Assignment published and students notified.' : 'Assignment saved as draft.'));
                redirect('teacher/assignments.php');
            } catch (Throwable $e) {
                $errors['form'] = Db::friendlyError($e);
            }
        }
    }
}

$batches = TeacherRepository::batches($conn, $me, false);
$filterBatch = input_int('batch_id');
$sql = "SELECT a.*, asg.due_date, asg.submission_type, asg.allow_late_submission, b.batch_name, c.course_code, u.fullname AS creator_name,
               (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = a.batch_id AND e.enrollment_status = 'Active') AS enrolled,
               (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.assessment_id) AS submitted,
               (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.assessment_id AND s.submission_status = 'Graded') AS graded
          FROM assessments a
          JOIN assignments asg ON asg.assignment_id = a.assessment_id
          JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
          JOIN batches b ON b.batch_id = a.batch_id
          JOIN courses c ON c.course_id = b.course_id
          JOIN user_accounts u ON u.user_id = a.teacher_id
         WHERE a.assessment_type = 'assignment'";
$params = [$me];
if ($filterBatch && !is_post()) {
    $sql .= ' AND a.batch_id = ?';
    $params[] = $filterBatch;
}
$assignments = Db::all($conn, $sql . ' ORDER BY asg.due_date DESC', $params);

// Form values: posted values after a failed POST, the record being edited, or defaults.
$toLocal = static fn (?string $dt) => $dt ? date('Y-m-d\TH:i', strtotime($dt)) : '';
if (is_post()) {
    $form = $_POST;
    if ($editing) {
        $form['batch_id'] = $editing['batch_id'];
    }
} elseif ($editing) {
    $form = [
        'batch_id' => $editing['batch_id'], 'title' => $editing['title'], 'description' => $editing['description'] ?? '',
        'instructions' => $editing['instructions'] ?? '', 'open_date' => $toLocal($editing['open_date']), 'due_date' => $toLocal($editing['due_date']),
        'total_marks' => TeacherRepository::marks($editing['total_marks']), 'submission_type' => $editing['submission_type'],
        'max_file_size_mb' => (string) ($editing['max_file_size_mb'] ?? ''), 'allow_late' => $editing['allow_late_submission'] ? '1' : '', 'status' => $editing['status'],
    ];
} else {
    $form = ['batch_id' => $filterBatch, 'open_date' => date('Y-m-d\TH:i'), 'due_date' => date('Y-m-d\T23:59', strtotime('+14 days')),
             'total_marks' => '100', 'submission_type' => 'file', 'max_file_size_mb' => '10', 'status' => 'published'];
}
$f = static fn (string $k, string $d = '') => e((string) ($form[$k] ?? $d));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

$pageTitle = 'Assignments';
$pageSubtitle = 'Create assignments for your batches and follow submissions';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<details class="disclosure card mb-3" id="assignment-form"<?= $editing || $errors ? ' open' : '' ?>>
    <summary><i class="fa-solid <?= $editing ? 'fa-pen' : 'fa-plus' ?>"></i> <?= $editing ? 'Edit "' . e($editing['title']) . '"' : 'New assignment' ?></summary>
    <div class="disclosure-body">
        <?php if (!$batches): ?>
            <p class="text-muted">You need to be assigned to a batch to create assignments.</p>
        <?php else: ?>
            <form method="post" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="assessment_id" value="<?= $editing ? (int) $editing['assessment_id'] : 0 ?>">
                <div class="form-field<?= isset($errors['batch_id']) ? ' has-error' : '' ?>">
                    <label for="batch_id">Batch <span class="req">*</span></label>
                    <select id="batch_id" name="batch_id" class="form-control" <?= $editing ? 'disabled' : 'required' ?>>
                        <option value="">Choose a batch</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= (int) $b['batch_id'] ?>" <?= (int) ($form['batch_id'] ?? 0) === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('batch_id') ?>
                </div>
                <div class="form-field<?= isset($errors['title']) ? ' has-error' : '' ?>">
                    <label for="title">Title <span class="req">*</span></label>
                    <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= $f('title') ?>" required>
                    <?= $fieldError('title') ?>
                </div>
                <div class="form-field span-2<?= isset($errors['description']) ? ' has-error' : '' ?>">
                    <label for="description">Short description</label>
                    <textarea id="description" name="description" class="form-control" rows="2" maxlength="5000"><?= $f('description') ?></textarea>
                    <?= $fieldError('description') ?>
                </div>
                <div class="form-field span-2<?= isset($errors['instructions']) ? ' has-error' : '' ?>">
                    <label for="instructions">Instructions</label>
                    <textarea id="instructions" name="instructions" class="form-control" rows="4" maxlength="10000"><?= $f('instructions') ?></textarea>
                    <?= $fieldError('instructions') ?>
                </div>
                <div class="form-field<?= isset($errors['open_date']) ? ' has-error' : '' ?>">
                    <label for="open_date">Opens</label>
                    <input type="datetime-local" id="open_date" name="open_date" class="form-control" value="<?= $f('open_date') ?>">
                    <?= $fieldError('open_date') ?>
                </div>
                <div class="form-field<?= isset($errors['due_date']) ? ' has-error' : '' ?>">
                    <label for="due_date">Due <span class="req">*</span></label>
                    <input type="datetime-local" id="due_date" name="due_date" class="form-control" value="<?= $f('due_date') ?>" required>
                    <?= $fieldError('due_date') ?>
                </div>
                <div class="form-field<?= isset($errors['total_marks']) ? ' has-error' : '' ?>">
                    <label for="total_marks">Total marks <span class="req">*</span></label>
                    <input type="number" id="total_marks" name="total_marks" class="form-control" min="1" max="1000" step="0.5" value="<?= $f('total_marks') ?>" required>
                    <?= $fieldError('total_marks') ?>
                </div>
                <div class="form-field<?= isset($errors['submission_type']) ? ' has-error' : '' ?>">
                    <label for="submission_type">Submission type</label>
                    <select id="submission_type" name="submission_type" class="form-control">
                        <?php foreach (SUBMISSION_TYPES as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= ($form['submission_type'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('submission_type') ?>
                </div>
                <div class="form-field<?= isset($errors['max_file_size_mb']) ? ' has-error' : '' ?>">
                    <label for="max_file_size_mb">Max. file size (MB)</label>
                    <input type="number" id="max_file_size_mb" name="max_file_size_mb" class="form-control" min="1" max="50" value="<?= $f('max_file_size_mb') ?>">
                    <?= $fieldError('max_file_size_mb') ?>
                </div>
                <div class="form-field<?= isset($errors['status']) ? ' has-error' : '' ?>">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <?php foreach (ASSIGNMENT_STATUSES as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= ($form['status'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('status') ?>
                </div>
                <div class="form-field span-2">
                    <label class="check-row"><input type="checkbox" name="allow_late" value="1" <?= ($form['allow_late'] ?? '') === '1' ? 'checked' : '' ?>> <span>Accept late submissions (marked as Late)</span></label>
                </div>
                <div class="form-actions span-2">
                    <?php if ($editing): ?><a class="btn btn-ghost" href="<?= e(url('teacher/assignments.php')) ?>">Cancel</a><?php endif; ?>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $editing ? 'Save changes' : 'Create assignment' ?></button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</details>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-lines"></i> Assignments</h2>
        <form method="get" class="filter-form" data-auto-submit>
            <select name="batch_id" class="form-control form-control-sm" aria-label="Batch">
                <option value="0">All my batches</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= (int) $b['batch_id'] ?>" <?= $filterBatch === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$assignments): ?>
        <div class="empty-state"><i class="fa-solid fa-file-circle-plus"></i><h3>No assignments yet</h3><p>Use "New assignment" above to set work for one of your batches.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Assignment</th><th>Due</th><th>Marks</th><th>Submissions</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($assignments as $a): ?>
                    <?php
                    $overdue = strtotime($a['due_date']) < time();
                    $daysLeft = (int) ceil((strtotime($a['due_date']) - time()) / 86400);
                    $pct = $a['enrolled'] ? min(100, (int) round(100 * $a['submitted'] / $a['enrolled'])) : 0;
                    ?>
                    <tr>
                        <td>
                            <div class="cell-main"><?= e($a['title']) ?></div>
                            <span class="cell-sub"><?= e($a['course_code'] . ' · ' . $a['batch_name']) ?> · by <?= e((int) $a['teacher_id'] === $me ? 'you' : $a['creator_name']) ?></span>
                        </td>
                        <td>
                            <div><?= e(format_datetime($a['due_date'])) ?></div>
                            <span class="cell-sub"><?= $overdue ? ($a['allow_late_submission'] ? 'Past due · late submissions allowed' : 'Past due') : ($daysLeft <= 1 ? 'Due within a day' : 'In ' . $daysLeft . ' days') ?></span>
                        </td>
                        <td><?= e(TeacherRepository::marks($a['total_marks'])) ?></td>
                        <td class="attendance-rate">
                            <div class="progress"><span style="width: <?= $pct ?>%"></span></div>
                            <span class="cell-sub"><?= (int) $a['submitted'] ?> of <?= (int) $a['enrolled'] ?> submitted · <?= (int) $a['graded'] ?> graded</span>
                        </td>
                        <td><?= status_badge($overdue && $a['status'] === 'published' ? 'overdue' : $a['status'], $overdue && $a['status'] === 'published' ? 'Past due' : null) ?></td>
                        <td class="actions">
                            <div class="action-group">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('teacher/grading.php', ['assignment_id' => (int) $a['assessment_id']])) ?>"><i class="fa-solid fa-marker"></i> Grade</a>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/assignments.php', ['edit' => (int) $a['assessment_id']])) ?>#assignment-form"><i class="fa-solid fa-pen"></i> Edit</a>
                                <?php if ((int) $a['submitted'] === 0): ?>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="assessment_id" value="<?= (int) $a['assessment_id'] ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the assignment <?= e($a['title']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
