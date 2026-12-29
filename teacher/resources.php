<?php
/**
 * Learning resources (teacher).
 *
 * Teachers upload study materials and tutes to the modules of the courses
 * they teach. Every new resource starts as "pending" and becomes visible to
 * students only after a coordinator of the course approves it (the course
 * coordinators are notified). Lecture recordings have their own page.
 *
 * Upload rules:
 *  - either a file or an external http(s) link;
 *  - files: pdf, docx, pptx, xlsx, zip, png, jpg, mp4 up to 20 MB, the real
 *    MIME type is checked with finfo, and the file is stored in
 *    uploads/resources/ under a random name (uploads/ is not web-accessible;
 *    files are served by resource_file.php after an ownership check);
 *  - a teacher may delete only their own resources that are still pending or
 *    were rejected (approved material may already be used by students).
 */
require __DIR__ . '/includes/bootstrap.php';

const RESOURCE_MAX_BYTES = 20 * 1024 * 1024;
const RESOURCE_TYPES = ['study_material' => 'Study material', 'tute' => 'Tute'];
const MATERIAL_TYPES = ['Lecture notes', 'Slides', 'Worksheet', 'Reading', 'Past paper', 'Lab sheet', 'Other'];
/** Allowed extensions and the MIME types finfo may report for them (Office files are ZIP containers). */
const RESOURCE_MIME = [
    'pdf'  => ['application/pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
    'zip'  => ['application/zip', 'application/x-zip-compressed'],
    'png'  => ['image/png'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'mp4'  => ['video/mp4'],
];

$me = (int) Auth::id();
$errors = [];

/** Validate the uploaded file; returns [extension, error message|null]. */
function validate_resource_upload(?array $file): array
{
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_NO_FILE) {
        return [null, 'Choose a file to upload.'];
    }
    if (in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($code === UPLOAD_ERR_OK && (int) $file['size'] > RESOURCE_MAX_BYTES)) {
        return [null, 'The file is larger than 20 MB.'];
    }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'The upload failed. Please try again.'];
    }
    if ((int) $file['size'] === 0) {
        return [null, 'The file is empty.'];
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!isset(RESOURCE_MIME[$ext])) {
        return [null, 'Allowed file types: PDF, DOCX, PPTX, XLSX, ZIP, PNG, JPG and MP4.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, RESOURCE_MIME[$ext], true)) {
        return [null, 'The file content does not match its .' . $ext . ' extension.'];
    }
    return [$ext === 'jpeg' ? 'jpg' : $ext, null];
}

if (is_post()) {
    $action = input('action');

    if ($action === 'upload') {
        $module = TeacherRepository::module($conn, $me, input_int('module_id'));
        $type = input('resource_type');
        $source = input('source') === 'url' ? 'url' : 'file';

        $v = (new Validator($_POST))
            ->required('module_id', 'Module')
            ->required('title', 'Title')->max('title', 180, 'Title')
            ->max('description', 2000, 'Description')
            ->required('resource_type', 'Type')->in('resource_type', array_keys(RESOURCE_TYPES), 'Type');
        $v->check($module !== null || input('module_id') === '', 'module_id', 'Choose a module of a course you teach.');
        if ($type === 'study_material') {
            $v->required('material_type', 'Material type')->in('material_type', MATERIAL_TYPES, 'Material type');
        } elseif ($type === 'tute') {
            $v->required('price', 'Price')->numeric('price', 'Price', 0, 100000);
        }

        $ext = null;
        $url = '';
        if ($source === 'url') {
            $url = input('external_url');
            $v->required('external_url', 'Link')->max('external_url', 500, 'Link');
            $v->check($url === '' || (filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $url)), 'external_url', 'Enter a valid http:// or https:// link.');
        } else {
            [$ext, $fileError] = validate_resource_upload($_FILES['resource_file'] ?? null);
            $v->check($fileError === null, 'resource_file', (string) $fileError);
        }

        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            $storedPath = null;
            try {
                if ($source === 'file') {
                    $dir = BASE_PATH . '/uploads/resources';
                    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
                        throw new RuntimeException('The upload folder is not available. Please contact the administrator.');
                    }
                    $name = bin2hex(random_bytes(16)) . '.' . $ext;
                    if (!move_uploaded_file($_FILES['resource_file']['tmp_name'], $dir . '/' . $name)) {
                        throw new RuntimeException('The file could not be saved. Please try again.');
                    }
                    $storedPath = $dir . '/' . $name;
                    $url = 'uploads/resources/' . $name;
                }

                $resourceId = Db::transaction($conn, function (mysqli $conn) use ($module, $me, $type, $url): int {
                    $id = Db::insert(
                        $conn,
                        "INSERT INTO learning_resources (module_id, uploaded_by_user_id, title, description, file_url, approval_status, resource_type)
                         VALUES (?, ?, ?, ?, ?, 'pending', ?)",
                        [(int) $module['module_id'], $me, input('title'), input('description') !== '' ? input('description') : null, $url, $type]
                    );
                    if ($type === 'study_material') {
                        Db::exec($conn, 'INSERT INTO study_materials (resource_id, material_type) VALUES (?, ?)', [$id, input('material_type')]);
                    } else {
                        Db::exec($conn, "INSERT INTO tutes (resource_id, price, availability_status) VALUES (?, ?, 'available')", [$id, round((float) input('price'), 2)]);
                    }
                    return $id;
                });

                AuditLog::record($conn, 'resource_uploaded', 'learning_resource', $resourceId, 'Uploaded "' . input('title') . '" to ' . $module['module_name']);
                TeacherRepository::notifyCoordinators(
                    $conn,
                    (int) $module['course_id'],
                    'Resource awaiting approval',
                    Auth::name() . ' uploaded "' . input('title') . '" to ' . $module['course_name'] . ' / ' . $module['module_name'] . '.',
                    'coordinator/learning_resources.php'
                );
                Flash::success('Resource uploaded. It will be visible to students after a coordinator approves it.');
                redirect('teacher/resources.php?status=pending');
            } catch (RuntimeException $e) {
                $errors['form'] = Db::userMessage($e);
            } catch (Throwable $e) {
                $errors['form'] = Db::friendlyError($e);
            }
            if ($storedPath && is_file($storedPath)) {
                @unlink($storedPath);
            }
        }
    } elseif ($action === 'delete') {
        $resource = TeacherRepository::resource($conn, $me, input_int('resource_id'));
        if (!$resource || (int) $resource['uploaded_by_user_id'] !== $me || $resource['resource_type'] === 'recording') {
            Flash::error('Resource not found.');
        } elseif (!in_array($resource['approval_status'], ['pending', 'rejected'], true)) {
            Flash::error('Approved resources may already be used by students. Ask a coordinator to withdraw it.');
        } else {
            try {
                $path = TeacherRepository::uploadedFilePath((string) $resource['file_url']);
                Db::exec($conn, 'DELETE FROM learning_resources WHERE resource_id = ?', [(int) $resource['resource_id']]);
                if ($path && str_contains($path, DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR)) {
                    @unlink($path);
                }
                AuditLog::record($conn, 'resource_deleted', 'learning_resource', (int) $resource['resource_id'], 'Deleted "' . $resource['title'] . '"');
                Flash::success('Resource deleted.');
            } catch (Throwable $e) {
                Flash::error(Db::friendlyError($e));
            }
        }
        redirect('teacher/resources.php' . (input('status') !== '' ? '?status=' . urlencode(input('status')) : ''));
    }
}

$status = in_array(input('status'), ['pending', 'approved', 'rejected'], true) ? input('status') : 'all';
$courseId = input_int('course_id');
$modules = TeacherRepository::modules($conn, $me);
$courses = TeacherRepository::courses($conn, $me);

$sql = "SELECT lr.*, m.module_name, c.course_id, c.course_code, c.course_name, u.fullname AS uploader_name,
               sm.material_type, t.price
          FROM learning_resources lr
          JOIN modules m ON m.module_id = lr.module_id
          JOIN courses c ON c.course_id = m.course_id
          JOIN user_accounts u ON u.user_id = lr.uploaded_by_user_id
          LEFT JOIN study_materials sm ON sm.resource_id = lr.resource_id
          LEFT JOIN tutes t ON t.resource_id = lr.resource_id
         WHERE lr.resource_type <> 'recording'
           AND EXISTS (SELECT 1 FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id WHERE bt.teacher_id = ? AND b.course_id = m.course_id)";
$params = [$me];
if ($courseId) {
    $sql .= ' AND m.course_id = ?';
    $params[] = $courseId;
}
$all = Db::all($conn, $sql . ' ORDER BY lr.upload_date DESC', $params);
$counts = ['all' => count($all), 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($all as $r) {
    $counts[$r['approval_status']]++;
}
$resources = $status === 'all' ? $all : array_values(array_filter($all, static fn ($r) => $r['approval_status'] === $status));

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$postedType = $_POST['resource_type'] ?? 'study_material';
$postedSource = ($_POST['source'] ?? 'file') === 'url' ? 'url' : 'file';

$pageTitle = 'Learning Resources';
$pageSubtitle = 'Study materials and tutes for the modules of your courses';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<details class="disclosure card mb-3"<?= $errors ? ' open' : '' ?>>
    <summary><i class="fa-solid fa-cloud-arrow-up"></i> Upload a resource</summary>
    <div class="disclosure-body">
        <?php if (!$modules): ?>
            <div class="empty-state"><i class="fa-solid fa-layer-group"></i><h3>No modules yet</h3><p>Create a module first, then upload resources to it.</p>
                <a class="btn btn-primary" href="<?= e(url('teacher/add_module.php')) ?>"><i class="fa-solid fa-plus"></i> Add module</a></div>
        <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?= RESOURCE_MAX_BYTES ?>">
                <div class="form-field<?= isset($errors['module_id']) ? ' has-error' : '' ?>">
                    <label for="module_id">Module <span class="req">*</span></label>
                    <select id="module_id" name="module_id" class="form-control" required>
                        <option value="">Choose a module</option>
                        <?php $currentCourse = null; foreach ($modules as $m): ?>
                            <?php if ($m['course_id'] !== $currentCourse): ?>
                                <?php if ($currentCourse !== null): ?></optgroup><?php endif; ?>
                                <optgroup label="<?= e($m['course_name']) ?>">
                                <?php $currentCourse = $m['course_id']; ?>
                            <?php endif; ?>
                            <option value="<?= (int) $m['module_id'] ?>" <?= (int) ($_POST['module_id'] ?? 0) === (int) $m['module_id'] ? 'selected' : '' ?>><?= (int) $m['module_order'] ?>. <?= e($m['module_name']) ?></option>
                        <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <?= $fieldError('module_id') ?>
                </div>
                <div class="form-field<?= isset($errors['title']) ? ' has-error' : '' ?>">
                    <label for="title">Title <span class="req">*</span></label>
                    <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= old('title') ?>" required>
                    <?= $fieldError('title') ?>
                </div>
                <div class="form-field span-2<?= isset($errors['description']) ? ' has-error' : '' ?>">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="3" maxlength="2000"><?= old('description') ?></textarea>
                    <?= $fieldError('description') ?>
                </div>
                <div class="form-field<?= isset($errors['resource_type']) ? ' has-error' : '' ?>">
                    <label>Type <span class="req">*</span></label>
                    <div class="choice-row">
                        <?php foreach (RESOURCE_TYPES as $key => $label): ?>
                            <label class="check-row"><input type="radio" name="resource_type" value="<?= e($key) ?>" <?= $postedType === $key ? 'checked' : '' ?>> <span><?= e($label) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                    <?= $fieldError('resource_type') ?>
                </div>
                <div class="form-field<?= isset($errors['material_type']) || isset($errors['price']) ? ' has-error' : '' ?>">
                    <label for="material_type">Material type <small class="text-muted">(study material)</small> / price <small class="text-muted">(tute)</small></label>
                    <div class="choice-row">
                        <select id="material_type" name="material_type" class="form-control form-control-sm" aria-label="Material type">
                            <?php foreach (MATERIAL_TYPES as $mt): ?>
                                <option value="<?= e($mt) ?>" <?= ($_POST['material_type'] ?? '') === $mt ? 'selected' : '' ?>><?= e($mt) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="price" class="form-control form-control-sm" min="0" step="0.01" placeholder="Tute price (LKR)" value="<?= old('price', '0') ?>" aria-label="Tute price">
                    </div>
                    <?= $fieldError('material_type') ?><?= $fieldError('price') ?>
                </div>
                <div class="form-field span-2">
                    <label>Source</label>
                    <div class="choice-row">
                        <label class="check-row"><input type="radio" name="source" value="file" <?= $postedSource === 'file' ? 'checked' : '' ?>> <span>Upload a file</span></label>
                        <label class="check-row"><input type="radio" name="source" value="url" <?= $postedSource === 'url' ? 'checked' : '' ?>> <span>External link</span></label>
                    </div>
                </div>
                <div class="form-field<?= isset($errors['resource_file']) ? ' has-error' : '' ?>">
                    <label for="resource_file">File</label>
                    <input type="file" id="resource_file" name="resource_file" class="form-control" accept=".pdf,.docx,.pptx,.xlsx,.zip,.png,.jpg,.jpeg,.mp4">
                    <p class="field-hint">PDF, DOCX, PPTX, XLSX, ZIP, PNG, JPG or MP4 — up to 20 MB.</p>
                    <?= $fieldError('resource_file') ?>
                </div>
                <div class="form-field<?= isset($errors['external_url']) ? ' has-error' : '' ?>">
                    <label for="external_url">External link</label>
                    <input type="url" id="external_url" name="external_url" class="form-control" maxlength="500" placeholder="https://…" value="<?= old('external_url') ?>">
                    <p class="field-hint">Used when "External link" is selected (http or https only).</p>
                    <?= $fieldError('external_url') ?>
                </div>
                <div class="form-actions span-2">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-cloud-arrow-up"></i> Upload for approval</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</details>

<section class="card">
    <div class="card-header">
        <div class="tabs">
            <?php foreach (['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label): ?>
                <a class="tab<?= $status === $key ? ' active' : '' ?>" href="?<?= e(http_build_query(['status' => $key, 'course_id' => $courseId ?: null])) ?>"><?= e($label) ?> <span class="count"><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </div>
        <form method="get" class="filter-form" data-auto-submit>
            <input type="hidden" name="status" value="<?= e($status) ?>">
            <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                <option value="0">All my courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['course_id'] ?>" <?= $courseId === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$resources): ?>
        <div class="empty-state"><i class="fa-solid fa-folder-open"></i><h3>No resources here</h3><p>Uploaded study materials and tutes for your courses will be listed here.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Resource</th><th>Module</th><th>Type</th><th>Uploaded</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($resources as $r): ?>
                    <?php $isRemote = (bool) preg_match('~^https?://~i', (string) $r['file_url']); ?>
                    <tr>
                        <td>
                            <div class="cell-main"><i class="fa-solid <?= $isRemote ? 'fa-link' : 'fa-file-lines' ?> text-muted"></i> <?= e($r['title']) ?></div>
                            <?php if ($r['description']): ?><span class="cell-sub"><?= e(mb_strimwidth($r['description'], 0, 120, '…')) ?></span><?php endif; ?>
                        </td>
                        <td><div><?= e($r['module_name']) ?></div><span class="cell-sub"><?= e($r['course_name']) ?></span></td>
                        <td>
                            <?= e(RESOURCE_TYPES[$r['resource_type']] ?? $r['resource_type']) ?>
                            <span class="cell-sub"><?= $r['resource_type'] === 'tute' ? e(money($r['price'] ?? 0)) : e($r['material_type'] ?? '') ?></span>
                        </td>
                        <td><div><?= e((int) $r['uploaded_by_user_id'] === $me ? 'You' : $r['uploader_name']) ?></div><span class="cell-sub"><?= e(format_date($r['upload_date'])) ?></span></td>
                        <td><?= status_badge($r['approval_status']) ?></td>
                        <td class="actions">
                            <div class="action-group">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/resource_file.php', ['id' => (int) $r['resource_id']])) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid <?= $isRemote ? 'fa-arrow-up-right-from-square' : 'fa-eye' ?>"></i> Open</a>
                                <?php if ((int) $r['uploaded_by_user_id'] === $me && in_array($r['approval_status'], ['pending', 'rejected'], true)): ?>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="resource_id" value="<?= (int) $r['resource_id'] ?>">
                                        <input type="hidden" name="status" value="<?= e($status) ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the resource <?= e($r['title']) ?>?"><i class="fa-solid fa-trash"></i> Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
