<?php
/**
 * POST: change which linked child the parent is viewing (top-bar switcher).
 * The requested child must be linked to this parent in parent_student.
 */
require __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    abort(404);
}

$studentId = input_int('student_id');

if ($studentId > 0 && ParentRepository::isLinked($conn, $parentId, $studentId)) {
    $_SESSION['active_child_id'] = $studentId;
    foreach ($children as $child) {
        if ((int) $child['student_id'] === $studentId) {
            Flash::info('Now viewing ' . $child['fullname'] . '.');
        }
    }
} else {
    Flash::error('That student is not linked to your account.');
}

back('parent/dashboard.php');
