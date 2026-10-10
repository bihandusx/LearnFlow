<?php
/**
 * File helpers for the student portal. uploads/ is not web-accessible, so
 * files are stored here and delivered only through permission-checking
 * scripts (resource_access.php, submission_file.php).
 */

const STUDENT_SUBMISSION_DIR = 'uploads/submissions';
const STUDENT_SUBMISSION_TYPES = ['pdf', 'doc', 'docx', 'zip', 'txt'];

/**
 * Absolute path of a stored file_url such as "uploads/materials/x.pdf",
 * or null when it does not resolve to an existing file INSIDE uploads/
 * (blocks "../" tricks, symlinks out of uploads/, config files, etc.).
 */
function student_upload_path(?string $fileUrl): ?string
{
    $fileUrl = trim(str_replace('\\', '/', (string) $fileUrl));
    if ($fileUrl === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $fileUrl) || str_contains($fileUrl, "\0")) {
        return null;
    }
    // Older rows were saved relative to the student/ folder ("../uploads/...").
    $fileUrl = preg_replace('~^(\./|\.\./)+~', '', ltrim($fileUrl, '/'));

    $uploads = realpath(BASE_PATH . '/uploads');
    $file = realpath(BASE_PATH . '/' . $fileUrl);
    if ($uploads === false || $file === false || !is_file($file)
        || !str_starts_with($file, $uploads . DIRECTORY_SEPARATOR)
        || basename($file) === '.htaccess') {
        return null;
    }
    return $file;
}

/** Stream a validated file to the browser (inline or as a download) and stop. */
function student_send_file(string $path, bool $download, ?string $name = null): void
{
    $name = str_replace(['"', "\r", "\n"], '', $name ?: basename($path));
    $mime = (function_exists('mime_content_type') ? mime_content_type($path) : null) ?: 'application/octet-stream';
    // Never let the browser render uploaded HTML/SVG/scripts in our origin.
    if (!$download && !preg_match('~^(application/pdf|image/(png|jpe?g|gif|webp)|video/|audio/|text/plain)~', $mime)) {
        $download = true;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit();
}

/**
 * Save an uploaded assignment file. Returns ['path' => project-relative
 * file_url or null when no file was chosen, 'error' => message or null].
 */
function student_store_submission(array $file, int $studentId, int $assignmentId, int $maxMb): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        return ['path' => null, 'error' => 'The file upload failed. Please try again.'];
    }
    if ((int) $file['size'] > max(1, $maxMb) * 1024 * 1024) {
        return ['path' => null, 'error' => "The file is too large. Maximum size is {$maxMb} MB."];
    }
    $extension = strtolower(pathinfo(basename((string) $file['name']), PATHINFO_EXTENSION));
    if (!in_array($extension, STUDENT_SUBMISSION_TYPES, true)) {
        return ['path' => null, 'error' => 'Allowed file types: PDF, DOC, DOCX, ZIP and TXT.'];
    }

    $dir = BASE_PATH . '/' . STUDENT_SUBMISSION_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        app_log('error', 'Cannot create ' . $dir);
        return ['path' => null, 'error' => 'The file could not be saved. Please contact the institute office.'];
    }

    $name = sprintf('submission_%d_%d_%s.%s', $studentId, $assignmentId, bin2hex(random_bytes(8)), $extension);
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return ['path' => null, 'error' => 'Unable to save the uploaded file.'];
    }
    return ['path' => STUDENT_SUBMISSION_DIR . '/' . $name, 'error' => null];
}

/** Remove a stored upload (ignored if it is missing or outside uploads/). */
function student_delete_upload(?string $fileUrl): void
{
    $path = student_upload_path($fileUrl);
    if ($path !== null) {
        @unlink($path);
    }
}
