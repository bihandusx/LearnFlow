<?php
/**
 * Delete the student's own assignment submission (POST only).
 * Allowed only while the assignment still accepts submissions and the
 * submission has not been graded. The stored file is removed afterwards.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/uploads.php';

if (!is_post()) {
    abort(405, 'Submissions can only be deleted from the assignment page.');
}

$studentId = (int) Auth::id();
$submissionId = input_int('submission_id');

$submission = Db::one($conn, "
    SELECT sub.submission_id, sub.assignment_id, sub.file_url, sub.submission_status,
           a.open_date, a.close_date, a.status AS assessment_status,
           ass.due_date, ass.allow_late_submission, e.enrollment_status
      FROM assignment_submissions sub
      JOIN assignments ass ON ass.assignment_id = sub.assignment_id
      JOIN assessments a ON a.assessment_id = ass.assignment_id
      JOIN enrollments e ON e.batch_id = a.batch_id AND e.student_id = sub.student_id
     WHERE sub.submission_id = ? AND sub.student_id = ?
       AND a.assessment_type = 'assignment'
     LIMIT 1", [$submissionId, $studentId]);

if (!$submission) {
    Flash::error('Submission not found.');
    redirect('student/assignments.php');
}

$assignmentId = (int) $submission['assignment_id'];
$backTo = url('student/assignment_details.php', ['id' => $assignmentId]);

$now = new DateTime();
$openReached = empty($submission['open_date']) || $now >= new DateTime($submission['open_date']);
$closeNotReached = empty($submission['close_date']) || $now <= new DateTime($submission['close_date']);
$duePassed = !empty($submission['due_date']) && $now > new DateTime($submission['due_date']);

$canDelete = $submission['submission_status'] !== 'Graded'
    && $submission['assessment_status'] === 'published'
    && $submission['enrollment_status'] === 'Active'
    && $openReached
    && $closeNotReached
    && (!$duePassed || (bool) $submission['allow_late_submission']);

if (!$canDelete) {
    Flash::warning('This submission can no longer be deleted.');
    redirect($backTo);
}

try {
    $deleted = Db::exec(
        $conn,
        "DELETE FROM assignment_submissions WHERE submission_id = ? AND student_id = ? AND submission_status <> 'Graded'",
        [$submissionId, $studentId]
    );
    if ($deleted !== 1) {
        throw new RuntimeException('Submission was not deleted.');
    }

    student_delete_upload($submission['file_url']);
    Flash::success('Assignment submission deleted.');
} catch (Throwable $e) {
    Flash::error(Db::friendlyError($e, 'Unable to delete the assignment submission.'));
}

redirect($backTo);
