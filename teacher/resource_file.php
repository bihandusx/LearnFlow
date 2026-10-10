<?php
/**
 * Serve a learning resource file to a teacher (GET ?id=resource_id).
 *
 * uploads/ is not web-accessible, so files are streamed from here after
 * checking that the resource belongs to a course the teacher teaches (any
 * approval status, so teachers can review pending uploads). The stored path
 * is resolved with realpath() and must stay inside uploads/. External
 * http(s) resources are simply redirected to.
 */
require __DIR__ . '/includes/bootstrap.php';

$resource = TeacherRepository::resource($conn, (int) Auth::id(), input_int('id'));
if (!$resource) {
    abort(404, 'This resource does not exist or belongs to a course you do not teach.');
}

$fileUrl = trim((string) $resource['file_url']);
if (preg_match('~^https?://~i', $fileUrl)) {
    redirect($fileUrl);
}

$path = TeacherRepository::uploadedFilePath($fileUrl);
if ($path === null) {
    abort(404, 'The file for this resource could not be found on the server.');
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
TeacherRepository::streamFile($path, $resource['title'] . '.' . $ext, in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'mp4'], true));
