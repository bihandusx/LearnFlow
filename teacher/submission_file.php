<?php
/**
 * Download a student's assignment submission file (GET ?id=submission_id).
 *
 * uploads/ is not web-accessible. The file is streamed only if the
 * submission belongs to an assignment of a batch the teacher is assigned to;
 * the stored path is resolved with realpath() and must stay inside uploads/.
 * Files are always sent as downloads (never rendered inline).
 */
require __DIR__ . '/includes/bootstrap.php';

$sub = TeacherRepository::submission($conn, (int) Auth::id(), input_int('id'));
if (!$sub || empty($sub['file_url'])) {
    abort(404, 'This submission does not exist or belongs to a batch you do not teach.');
}

$path = TeacherRepository::uploadedFilePath((string) $sub['file_url'])
    // The student portal stores "../uploads/assignment_submissions/<name>"; older rows only keep the file name.
    ?? TeacherRepository::uploadedFilePath('uploads/assignment_submissions/' . basename((string) $sub['file_url']));
if ($path === null) {
    abort(404, 'The submitted file could not be found on the server.');
}

AuditLog::record($conn, 'submission_downloaded', 'assignment_submission', (int) $sub['submission_id'], 'Downloaded submission of ' . $sub['student_name']);
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
TeacherRepository::streamFile($path, $sub['student_name'] . ' - ' . $sub['assignment_title'] . '.' . $ext, false);
