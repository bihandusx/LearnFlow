<?php
/**
 * Edit the student's own assignment submission while the assignment still
 * accepts work and the submission is not graded. A new file replaces the old one.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/uploads.php';

$studentId = (int) Auth::id();
$submissionId = input_int('id');

$submission = Db::one($conn, "
    SELECT sub.submission_id, sub.assignment_id, sub.file_url, sub.text_answer, sub.submission_status,
           a.title, a.status AS assessment_status, a.open_date, a.close_date,
           ass.due_date, ass.submission_type, ass.max_file_size_mb, ass.allow_late_submission,
           b.batch_name, c.course_name, e.enrollment_status
      FROM assignment_submissions sub
      JOIN assignments ass ON ass.assignment_id = sub.assignment_id
      JOIN assessments a ON a.assessment_id = ass.assignment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = a.batch_id AND e.student_id = sub.student_id
     WHERE sub.submission_id = ? AND sub.student_id = ? AND a.assessment_type = 'assignment'
     LIMIT 1", [$submissionId, $studentId]);

if (!$submission) {
    Flash::error('Submission not found.');
    redirect('student/assignments.php');
}

$assignmentId = (int) $submission['assignment_id'];
$detailsUrl = url('student/assignment_details.php', ['id' => $assignmentId]);

$now = new DateTime();
$duePassed = !empty($submission['due_date']) && $now > new DateTime($submission['due_date']);
$canEdit = $submission['submission_status'] !== 'Graded'
    && $submission['assessment_status'] === 'published'
    && $submission['enrollment_status'] === 'Active'
    && (empty($submission['open_date']) || $now >= new DateTime($submission['open_date']))
    && (empty($submission['close_date']) || $now <= new DateTime($submission['close_date']))
    && (!$duePassed || (bool) $submission['allow_late_submission']);

if (!$canEdit) {
    Flash::warning('This submission can no longer be edited.');
    redirect($detailsUrl);
}

$type = $submission['submission_type'];
$maxMb = (int) ($submission['max_file_size_mb'] ?: 10);
$error = '';

if (is_post()) {
    $textAnswer = input('submission_text');
    $upload = in_array($type, ['file', 'both'], true)
        ? student_store_submission($_FILES['assignment_file'] ?? [], $studentId, $assignmentId, $maxMb)
        : ['path' => null, 'error' => null];
    $newFile = $upload['path'];
    $filePath = $newFile ?? $submission['file_url'];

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
            Db::exec($conn, "
                UPDATE assignment_submissions
                   SET text_answer = ?, file_url = ?, submission_status = ?, submission_date = CURRENT_TIMESTAMP
                 WHERE submission_id = ? AND student_id = ? AND submission_status <> 'Graded'",
                [$textAnswer !== '' ? $textAnswer : null, $filePath, $duePassed ? 'Late' : 'Submitted', $submissionId, $studentId]);
            if ($newFile && !empty($submission['file_url'])) {
                student_delete_upload($submission['file_url']);
            }
            Flash::success('Assignment submission updated.');
            redirect($detailsUrl);
        } catch (Throwable $e) {
            $error = Db::friendlyError($e, 'The submission could not be updated. Please try again.');
        }
    }
    if ($newFile) {
        student_delete_upload($newFile);
    }
}

$pageTitle = 'Edit Submission';
$pageSubtitle = $submission['title'] . ' · ' . $submission['course_name'];
require '../includes/layout_top.php';
?>
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-pen"></i> Update your work</h2>
        <span class="text-muted text-sm"><?= e($submission['batch_name']) ?> · due <?= e(format_datetime($submission['due_date'])) ?></span>
    </div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="form-grid cols-1" novalidate>
            <?= Csrf::field() ?>
            <?php if (in_array($type, ['text', 'both'], true)): ?>
                <div class="form-field">
                    <label for="submission_text">Text answer</label>
                    <textarea id="submission_text" name="submission_text" class="form-control" rows="9"><?= old('submission_text', (string) $submission['text_answer']) ?></textarea>
                </div>
            <?php endif; ?>
            <?php if (in_array($type, ['file', 'both'], true)): ?>
                <div class="form-field">
                    <label for="assignment_file"><?= $submission['file_url'] ? 'Replace file' : 'File' ?></label>
                    <?php if ($submission['file_url']): ?>
                        <p class="field-hint">
                            <i class="fa-solid fa-file"></i> Current file:
                            <a href="<?= e(url('student/submission_file.php', ['id' => $submissionId, 'download' => 1])) ?>"><?= e(basename($submission['file_url'])) ?></a>
                        </p>
                    <?php endif; ?>
                    <input type="file" id="assignment_file" name="assignment_file" class="form-control" accept=".pdf,.doc,.docx,.zip,.txt">
                    <span class="field-hint">Leave empty to keep the current file. PDF, DOC, DOCX, ZIP or TXT, max <?= $maxMb ?> MB.</span>
                </div>
            <?php endif; ?>
            <div class="form-actions">
                <a href="<?= e($detailsUrl) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
