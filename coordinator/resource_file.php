<?php
/**
 * Opens the file of a learning resource for review (coordinator).
 *
 * uploads/ is not web-accessible, so files are streamed through this script
 * after checking that the resource belongs to one of the coordinator's
 * courses. External links (http/https, e.g. a video platform) are redirected.
 * Read-only: nothing is changed, so GET is fine here.
 */
require __DIR__ . '/includes/bootstrap.php';

$resourceId = input_int('id');
if (!CoordinatorRepository::ownsResource($conn, $coordinatorId, $resourceId)) {
    abort(404, 'This resource does not exist or is not part of your courses.');
}

$fileUrl = (string) Db::value($conn, 'SELECT file_url FROM learning_resources WHERE resource_id = ?', [$resourceId]);

if (preg_match('#^https?://#i', $fileUrl)) {
    redirect($fileUrl);
}

// Only files inside uploads/ may be served (blocks ../ path traversal).
$uploadsDir = realpath(BASE_PATH . '/uploads');
$path = realpath(BASE_PATH . '/' . ltrim($fileUrl, '/'));
if (!$uploadsDir || !$path || strpos($path, $uploadsDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    abort(404, 'The file of this resource is not available on the server (demo data may only contain the file name).');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . (inline_safe_mime($mime) ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', basename($path)) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit();
