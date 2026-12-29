<?php
/**
 * Lecture recordings (teacher).
 *
 * A recording is a learning resource of type "recording" (learning_resources
 * + recordings subtype with duration and recording date) attached to a module
 * of a course I teach. Teachers add links (http / https only, e.g. YouTube,
 * Google Drive, Zoom cloud); like other resources they start as "pending" and
 * students see them after a coordinator approves them.
 *
 * A teacher may delete their own recording links in any status (e.g. a wrong
 * or expired link); recordings added by colleagues are read-only.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$errors = [];

if (is_post()) {
    if (input('action') === 'add') {
        $module = TeacherRepository::module($conn, $me, input_int('module_id'));
        $url = input('recording_url');
        $v = (new Validator($_POST))
            ->required('module_id', 'Module')
            ->required('title', 'Title')->max('title', 180, 'Title')
            ->max('description', 2000, 'Description')
            ->required('recording_url', 'Recording link')->max('recording_url', 500, 'Recording link')
            ->date('recorded_date', 'Recorded on')
            ->numeric('duration_minutes', 'Duration', 1, 600);
        $v->check($module !== null || input('module_id') === '', 'module_id', 'Choose a module of a course you teach.')
          ->check($url === '' || (filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $url)), 'recording_url', 'Enter a valid http:// or https:// link.')
          ->check(input('recorded_date') === '' || input('recorded_date') <= date('Y-m-d'), 'recorded_date', 'The recording date cannot be in the future.');

        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            try {
                $id = Db::transaction($conn, function (mysqli $conn) use ($module, $me, $url): int {
                    $id = Db::insert(
                        $conn,
                        "INSERT INTO learning_resources (module_id, uploaded_by_user_id, title, description, file_url, approval_status, resource_type)
                         VALUES (?, ?, ?, ?, ?, 'pending', 'recording')",
                        [(int) $module['module_id'], $me, input('title'), input('description') !== '' ? input('description') : null, $url]
                    );
                    Db::exec(
                        $conn,
                        'INSERT INTO recordings (resource_id, duration_seconds, recorded_date) VALUES (?, ?, ?)',
                        [$id, input('duration_minutes') !== '' ? (int) round((float) input('duration_minutes') * 60) : null, input('recorded_date') !== '' ? input('recorded_date') : null]
                    );
                    return $id;
                });
                AuditLog::record($conn, 'recording_added', 'learning_resource', $id, 'Added recording "' . input('title') . '"');
                TeacherRepository::notifyCoordinators(
                    $conn,
                    (int) $module['course_id'],
                    'Recording awaiting review',
                    Auth::name() . ' added the recording "' . input('title') . '" to ' . $module['course_name'] . ' / ' . $module['module_name'] . '.',
                    'coordinator/recording_reviews.php'
                );
                Flash::success('Recording added. Students will see it after a coordinator approves it.');
                redirect('teacher/recordings.php');
            } catch (Throwable $e) {
                $errors['form'] = Db::friendlyError($e);
            }
        }
    } elseif (input('action') === 'delete') {
        $rec = TeacherRepository::resource($conn, $me, input_int('resource_id'));
        if (!$rec || $rec['resource_type'] !== 'recording' || (int) $rec['uploaded_by_user_id'] !== $me) {
            Flash::error('Recording not found.');
        } else {
            try {
                Db::exec($conn, 'DELETE FROM learning_resources WHERE resource_id = ?', [(int) $rec['resource_id']]);
                AuditLog::record($conn, 'recording_deleted', 'learning_resource', (int) $rec['resource_id'], 'Deleted recording "' . $rec['title'] . '"');
                Flash::success('Recording deleted.');
            } catch (Throwable $e) {
                Flash::error(Db::friendlyError($e));
            }
        }
        redirect('teacher/recordings.php');
    }
}

$modules = TeacherRepository::modules($conn, $me);
$recordings = Db::all(
    $conn,
    "SELECT lr.*, r.duration_seconds, r.recorded_date, m.module_name, m.module_order, c.course_name, c.course_code,
            u.fullname AS uploader_name,
            (SELECT COUNT(*) FROM resource_access_logs l WHERE l.resource_id = lr.resource_id) AS views
       FROM learning_resources lr
       LEFT JOIN recordings r ON r.resource_id = lr.resource_id
       JOIN modules m ON m.module_id = lr.module_id
       JOIN courses c ON c.course_id = m.course_id
       JOIN user_accounts u ON u.user_id = lr.uploaded_by_user_id
      WHERE lr.resource_type = 'recording'
        AND EXISTS (SELECT 1 FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id WHERE bt.teacher_id = ? AND b.course_id = m.course_id)
      ORDER BY COALESCE(r.recorded_date, DATE(lr.upload_date)) DESC, lr.resource_id DESC",
    [$me]
);

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

$pageTitle = 'Recordings';
$pageSubtitle = 'Lecture recording links for the modules of your courses';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="grid-2 teacher-split">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-video"></i> Recordings</h2></div>
        <?php if (!$recordings): ?>
            <div class="empty-state"><i class="fa-solid fa-video-slash"></i><h3>No recordings yet</h3><p>Add a link to a lecture recording so students can catch up.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($recordings as $r): ?>
                    <?php $isRemote = (bool) preg_match('~^https?://~i', (string) $r['file_url']); ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="stat-icon tone-info"><i class="fa-solid fa-circle-play"></i></span>
                            <div class="flex-1">
                                <h4><?= e($r['title']) ?> <?= status_badge($r['approval_status']) ?></h4>
                                <p><?= e($r['course_name']) ?> · <?= (int) $r['module_order'] ?>. <?= e($r['module_name']) ?></p>
                                <p class="text-xs">
                                    <?= $r['recorded_date'] ? '<i class="fa-solid fa-calendar"></i> ' . e(format_date($r['recorded_date'])) . ' · ' : '' ?>
                                    <?= $r['duration_seconds'] ? '<i class="fa-solid fa-clock"></i> ' . (int) round($r['duration_seconds'] / 60) . ' min · ' : '' ?>
                                    <i class="fa-solid fa-eye"></i> <?= (int) $r['views'] ?> views ·
                                    <?= e((int) $r['uploaded_by_user_id'] === $me ? 'Added by you' : 'Added by ' . $r['uploader_name']) ?>
                                </p>
                            </div>
                        </div>
                        <div class="action-group">
                            <a class="btn btn-ghost btn-sm" href="<?= e($isRemote ? $r['file_url'] : url('teacher/resource_file.php', ['id' => (int) $r['resource_id']])) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square"></i> Open</a>
                            <?php if ((int) $r['uploaded_by_user_id'] === $me): ?>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="resource_id" value="<?= (int) $r['resource_id'] ?>">
                                    <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the recording <?= e($r['title']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-plus"></i> Add a recording</h2></div>
        <div class="card-body">
            <?php if (!$modules): ?>
                <div class="empty-state"><i class="fa-solid fa-layer-group"></i><p>Create a module first.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="add">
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
                        <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= old('title') ?>" placeholder="Week 3 — Sessions and cookies" required>
                        <?= $fieldError('title') ?>
                    </div>
                    <div class="form-field<?= isset($errors['recording_url']) ? ' has-error' : '' ?>">
                        <label for="recording_url">Recording link <span class="req">*</span></label>
                        <input type="url" id="recording_url" name="recording_url" class="form-control" maxlength="500" value="<?= old('recording_url') ?>" placeholder="https://…" required>
                        <?= $fieldError('recording_url') ?>
                    </div>
                    <div class="form-grid">
                        <div class="form-field<?= isset($errors['recorded_date']) ? ' has-error' : '' ?>">
                            <label for="recorded_date">Recorded on</label>
                            <input type="date" id="recorded_date" name="recorded_date" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= old('recorded_date', date('Y-m-d')) ?>">
                            <?= $fieldError('recorded_date') ?>
                        </div>
                        <div class="form-field<?= isset($errors['duration_minutes']) ? ' has-error' : '' ?>">
                            <label for="duration_minutes">Duration (minutes)</label>
                            <input type="number" id="duration_minutes" name="duration_minutes" class="form-control" min="1" max="600" value="<?= old('duration_minutes') ?>">
                            <?= $fieldError('duration_minutes') ?>
                        </div>
                    </div>
                    <div class="form-field<?= isset($errors['description']) ? ' has-error' : '' ?>">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" class="form-control" rows="3" maxlength="2000"><?= old('description') ?></textarea>
                        <?= $fieldError('description') ?>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add recording</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
