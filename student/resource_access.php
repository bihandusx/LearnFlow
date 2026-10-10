<?php
/**
 * Open a learning resource (student).
 *   GET ?resource_id={id}&action=view|download|watch
 *
 * Checks that the resource is approved, that the student has an Active or
 * Completed enrolment in its course, and that paid tutes were purchased.
 * Local files are streamed from uploads/ only; external http(s) links
 * redirect. Each access is logged and updates the student's module progress.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/uploads.php';

$studentId = (int) Auth::id();
$resourceId = input_int('resource_id');
$action = strtolower(input('action', 'view'));

$fail = static function (string $message): void {
    Flash::error($message);
    redirect('student/materials.php');
};

if ($resourceId <= 0 || !in_array($action, ['view', 'download', 'watch'], true)) {
    $fail('That resource link is not valid.');
}

$resource = Db::one($conn, "
    SELECT lr.resource_id, lr.title, lr.file_url, lr.resource_type, m.course_id, m.module_id,
           t.availability_status,
           CASE WHEN lr.resource_type <> 'tute' THEN 1
                WHEN COALESCE(t.price, 0) = 0 THEN 1
                WHEN EXISTS (SELECT 1 FROM tute_purchases tp
                              WHERE tp.student_id = ? AND tp.tute_resource_id = lr.resource_id
                                AND tp.purchase_status = 'completed') THEN 1
                ELSE 0 END AS can_access
      FROM learning_resources lr
      JOIN modules m ON m.module_id = lr.module_id
      LEFT JOIN tutes t ON t.resource_id = lr.resource_id
     WHERE lr.resource_id = ?
       AND lr.approval_status = 'approved'
       AND EXISTS (SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                    WHERE e.student_id = ? AND b.course_id = m.course_id
                      AND e.enrollment_status IN ('Active','Completed'))
     LIMIT 1", [$studentId, $resourceId, $studentId]);

if (!$resource || !(int) $resource['can_access']) {
    $fail('You do not have access to that resource.');
}
if ($resource['resource_type'] === 'tute' && $resource['availability_status'] !== null && $resource['availability_status'] !== 'available') {
    $fail('That tute is no longer available.');
}

$accessType = $resource['resource_type'] === 'recording' ? 'watch' : ($action === 'watch' ? 'view' : $action);

// Validate the destination BEFORE logging, so broken links never count as progress.
$fileUrl = trim((string) $resource['file_url']);
$remoteUrl = preg_match('~^https?://~i', $fileUrl) === 1 ? $fileUrl : null;
$localPath = $remoteUrl === null ? student_upload_path($fileUrl) : null;

if ($remoteUrl === null && $localPath === null) {
    app_log('warning', "Resource $resourceId file missing or outside uploads/: $fileUrl");
    $fail('The file for "' . $resource['title'] . '" is not available right now. Please inform your teacher.');
}

Db::exec($conn, 'INSERT INTO resource_access_logs (student_id, resource_id, access_type, watched_seconds, completed) VALUES (?, ?, ?, NULL, TRUE)',
    [$studentId, $resourceId, $accessType]);

// Opening an approved study material / recording completes it once; tutes are optional.
$moduleId = (int) $resource['module_id'];
$totalResources = (int) Db::value($conn, "
    SELECT COUNT(*) FROM learning_resources
     WHERE module_id = ? AND approval_status = 'approved' AND resource_type IN ('study_material','recording')", [$moduleId]);
$accessedResources = (int) Db::value($conn, "
    SELECT COUNT(DISTINCT ral.resource_id)
      FROM resource_access_logs ral
      JOIN learning_resources lr ON lr.resource_id = ral.resource_id
     WHERE ral.student_id = ? AND lr.module_id = ? AND lr.approval_status = 'approved'
       AND lr.resource_type IN ('study_material','recording') AND ral.completed = TRUE", [$studentId, $moduleId]);

$progress = $totalResources > 0 ? min(100, round($accessedResources / $totalResources * 100, 2)) : 0.0;
$status = $progress >= 100 ? 'completed' : ($progress > 0 ? 'in_progress' : 'not_started');

Db::exec($conn, "
    INSERT INTO student_module_progress (student_id, module_id, progress_percentage, progress_status, last_accessed_at, completed_at)
    VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, IF(? = 'completed', CURRENT_TIMESTAMP, NULL))
    ON DUPLICATE KEY UPDATE
        progress_percentage = VALUES(progress_percentage),
        progress_status = VALUES(progress_status),
        last_accessed_at = CURRENT_TIMESTAMP,
        completed_at = CASE WHEN VALUES(progress_status) = 'completed' THEN COALESCE(completed_at, CURRENT_TIMESTAMP) ELSE completed_at END",
    [$studentId, $moduleId, (float) $progress, $status, $status]);

if ($remoteUrl !== null) {
    redirect($remoteUrl);
}

student_send_file($localPath, $action === 'download');
