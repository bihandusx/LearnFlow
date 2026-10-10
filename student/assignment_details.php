<?php
/**
 * Assignment details (student).
 *   GET  ?id={assessment_id}  brief, instructions and the student's submission
 *   POST submit_assignment    first submission (file and/or text; Late after the due date)
 * Edit / delete go through edit_submission.php and delete_submission.php.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/uploads.php';

$studentId = (int) Auth::id();
$assignmentId = input_int('id');

$assignment = Db::one($conn, "
    SELECT a.assessment_id, a.batch_id, a.title, a.description, a.open_date, a.close_date, a.total_marks,
           a.status AS assessment_status, ass.due_date, ass.instructions, ass.submission_type,
           ass.max_file_size_mb, ass.allow_late_submission,
           b.batch_name, c.course_id, c.course_name, teacher.fullname AS teacher_name, e.enrollment_status
      FROM assessments a
      JOIN assignments ass ON ass.assignment_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN user_accounts teacher ON teacher.user_id = a.teacher_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
     WHERE a.assessment_id = ?
       AND a.assessment_type = 'assignment'
       AND a.status IN ('published','closed')
       AND e.enrollment_status IN ('Active','Completed')
     LIMIT 1", [$studentId, $assignmentId]);

if (!$assignment) {
    Flash::error('That assignment is not available.');
    redirect('student/assignments.php');
}

$submission = Db::one($conn, "
    SELECT submission_id, file_url, text_answer, submission_date, submission_status, marks, feedback, graded_at
      FROM assignment_submissions
     WHERE assignment_id = ? AND student_id = ?
     LIMIT 1", [$assignmentId, $studentId]);

$selfUrl = url('student/assignment_details.php', ['id' => $assignmentId]);
$now = new DateTime();
$openReached = empty($assignment['open_date']) || $now >= new DateTime($assignment['open_date']);
$closeNotReached = empty($assignment['close_date']) || $now <= new DateTime($assignment['close_date']);
$duePassed = !empty($assignment['due_date']) && $now > new DateTime($assignment['due_date']);
$allowLate = (bool) $assignment['allow_late_submission'];
$activeEnrollment = $assignment['enrollment_status'] === 'Active';
$published = $assignment['assessment_status'] === 'published';
$maxFileSizeMb = (int) ($assignment['max_file_size_mb'] ?: 10);
$type = $assignment['submission_type'];

$canSubmit = !$submission && $activeEnrollment && $published && $openReached && $closeNotReached && (!$duePassed || $allowLate);
$canEdit = $submission && $submission['submission_status'] !== 'Graded' && $activeEnrollment && $published
    && $openReached && $closeNotReached && (!$duePassed || $allowLate);

$error = '';
if (is_post() && isset($_POST['submit_assignment'])) {
    if (!$canSubmit) {
        Flash::error('This assignment is not accepting a new submission.');
        redirect($selfUrl);
    }

    $textAnswer = input('submission_text');
    $upload = in_array($type, ['file', 'both'], true)
        ? student_store_submission($_FILES['assignment_file'] ?? [], $studentId, $assignmentId, $maxFileSizeMb)
        : ['path' => null, 'error' => null];
    $filePath = $upload['path'];

    if ($upload['error']) {
        $error = $upload['error'];
    } elseif ($type === 'file' && !$filePath) {
        $error = 'This assignment requires a file.';
    } elseif ($type === 'text' && $textAnswer === '') {
        $error = 'This assignment requires a text answer.';
    } elseif ($type === 'both' && $textAnswer === '' && !$filePath) {
        $error = 'Enter a text answer or upload a file.';
    }

    if ($error === '') {
        try {
            Db::insert($conn, 'INSERT INTO assignment_submissions (assignment_id, student_id, file_url, text_answer, submission_status) VALUES (?, ?, ?, ?, ?)',
                [$assignmentId, $studentId, $filePath, $textAnswer !== '' ? $textAnswer : null, $duePassed ? 'Late' : 'Submitted']);
            Flash::success('Assignment submitted.');
            redirect($selfUrl);
        } catch (Throwable $e) {
            $error = Db::friendlyError($e, 'The assignment could not be submitted. Please try again.');
        }
    }
    student_delete_upload($filePath);
}

$lockedReason = '';
if (!$submission && !$canSubmit) {
    if (!$activeEnrollment) {
        $lockedReason = 'Only actively enrolled students can submit work.';
    } elseif (!$published) {
        $lockedReason = 'This assignment is closed.';
    } elseif (!$openReached) {
        $lockedReason = 'This assignment opens on ' . format_datetime($assignment['open_date']) . '.';
    } elseif (!$closeNotReached || ($duePassed && !$allowLate)) {
        $lockedReason = 'The deadline has passed and late submissions are not allowed.';
    } else {
        $lockedReason = 'This assignment is not accepting submissions.';
    }
}

$pageTitle = $assignment['title'];
$pageSubtitle = $assignment['course_name'] . ' · ' . $assignment['batch_name'];
require '../includes/layout_top.php';
?>
<div class="page-actions">
    <a href="<?= e(url('student/assignments.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> All assignments</a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid-2 align-start">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-file-lines"></i> Brief</h2>
            <?= status_badge($assignment['assessment_status']) ?>
        </div>
        <div class="card-body">
            <h3 class="section-label">Description</h3>
            <p><?= nl2br(e($assignment['description'] ?: 'No description provided.')) ?></p>
            <h3 class="section-label mt-2">Instructions</h3>
            <p><?= nl2br(e($assignment['instructions'] ?: 'No additional instructions provided.')) ?></p>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-circle-info"></i> Details</h2></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Teacher</dt><dd><?= e($assignment['teacher_name']) ?></dd>
                <dt>Opens</dt><dd><?= $assignment['open_date'] ? e(format_datetime($assignment['open_date'])) : 'Immediately' ?></dd>
                <dt>Due</dt><dd><?= e(format_datetime($assignment['due_date'])) ?><?= $duePassed ? ' <span class="badge badge-danger">Past due</span>' : '' ?></dd>
                <?php if ($assignment['close_date']): ?><dt>Closes</dt><dd><?= e(format_datetime($assignment['close_date'])) ?></dd><?php endif; ?>
                <dt>Late work</dt><dd><?= $allowLate ? 'Accepted (marked Late)' : 'Not accepted' ?></dd>
                <dt>Total marks</dt><dd><?= e(amount($assignment['total_marks'])) ?></dd>
                <dt>Submission</dt><dd><?= e(['file' => 'File upload', 'text' => 'Text answer', 'both' => 'File and/or text'][$type] ?? $type) ?></dd>
                <?php if ($type !== 'text'): ?><dt>Max file size</dt><dd><?= $maxFileSizeMb ?> MB</dd><?php endif; ?>
            </dl>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-paper-plane"></i> Your submission</h2>
        <?php if ($submission): ?><?= status_badge($submission['submission_status']) ?><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($submission): ?>
            <dl class="kv-list">
                <dt>Submitted</dt><dd><?= e(format_datetime($submission['submission_date'])) ?></dd>
                <dt>Marks</dt><dd><?= $submission['marks'] !== null ? '<strong>' . e(amount($submission['marks'])) . '</strong> / ' . e(amount($assignment['total_marks'])) : 'Not graded yet' ?></dd>
                <?php if ($submission['graded_at']): ?><dt>Graded</dt><dd><?= e(format_datetime($submission['graded_at'])) ?></dd><?php endif; ?>
                <dt>Feedback</dt><dd><?= $submission['feedback'] ? nl2br(e($submission['feedback'])) : '<span class="text-muted">No feedback yet</span>' ?></dd>
                <?php if (!empty($submission['file_url'])): ?>
                    <dt>File</dt>
                    <dd>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/submission_file.php', ['id' => (int) $submission['submission_id']])) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i> Open</a>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/submission_file.php', ['id' => (int) $submission['submission_id'], 'download' => 1])) ?>"><i class="fa-solid fa-download"></i> <?= e(basename($submission['file_url'])) ?></a>
                    </dd>
                <?php endif; ?>
            </dl>
            <?php if (!empty($submission['text_answer'])): ?>
                <h3 class="section-label mt-2">Text answer</h3>
                <div class="message-body"><?= nl2br(e($submission['text_answer'])) ?></div>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <div class="form-actions">
                    <form method="post" action="<?= e(url('student/delete_submission.php')) ?>" data-confirm="Delete this submission? Your uploaded file will be removed.">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="submission_id" value="<?= (int) $submission['submission_id'] ?>">
                        <button type="submit" class="btn btn-danger-soft"><i class="fa-solid fa-trash"></i> Delete</button>
                    </form>
                    <a class="btn btn-primary" href="<?= e(url('student/edit_submission.php', ['id' => (int) $submission['submission_id']])) ?>"><i class="fa-solid fa-pen"></i> Edit submission</a>
                </div>
            <?php endif; ?>
        <?php elseif ($canSubmit): ?>
            <?php if ($duePassed): ?>
                <div class="alert alert-warning mb-2"><i class="fa-solid fa-clock"></i><span>The due date has passed. Your work will be marked <strong>Late</strong>.</span></div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="form-grid cols-1" novalidate>
                <?= Csrf::field() ?>
                <?php if (in_array($type, ['text', 'both'], true)): ?>
                    <div class="form-field">
                        <label for="submission_text">Text answer</label>
                        <textarea id="submission_text" name="submission_text" class="form-control" rows="8" placeholder="Enter your answer here"><?= old('submission_text') ?></textarea>
                    </div>
                <?php endif; ?>
                <?php if (in_array($type, ['file', 'both'], true)): ?>
                    <div class="form-field">
                        <label for="assignment_file">File</label>
                        <input type="file" id="assignment_file" name="assignment_file" class="form-control" accept=".pdf,.doc,.docx,.zip,.txt">
                        <span class="field-hint">PDF, DOC, DOCX, ZIP or TXT. Maximum <?= $maxFileSizeMb ?> MB.</span>
                    </div>
                <?php endif; ?>
                <div class="form-actions">
                    <button type="submit" name="submit_assignment" value="1" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Submit assignment</button>
                </div>
            </form>
        <?php else: ?>
            <div class="empty-state">
                <i class="fa-solid fa-lock"></i>
                <h3>Submission not available</h3>
                <p><?= e($lockedReason) ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
