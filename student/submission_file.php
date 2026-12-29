<?php
/**
 * Download / open the student's OWN assignment submission file.
 *   GET ?id={submission_id}[&download=1]
 * uploads/ is not web-accessible, so the file is streamed from here.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/uploads.php';

$submission = Db::one(
    $conn,
    'SELECT submission_id, assignment_id, file_url FROM assignment_submissions WHERE submission_id = ? AND student_id = ?',
    [input_int('id'), (int) Auth::id()]
);

if (!$submission) {
    abort(404, 'Submission not found.');
}

$path = student_upload_path($submission['file_url']);
if ($path === null) {
    app_log('warning', 'Submission file missing: #' . $submission['submission_id'] . ' ' . $submission['file_url']);
    Flash::error('The submitted file could not be found. Please contact your teacher.');
    redirect(url('student/assignment_details.php', ['id' => (int) $submission['assignment_id']]));
}

student_send_file($path, input('download') === '1');
