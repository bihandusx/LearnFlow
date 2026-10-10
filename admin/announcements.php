<?php
/**
 * Announcements (every admin level).
 *
 * Institute-wide (batch = NULL) or batch-specific announcements. Admins can
 * also moderate announcements written by teachers and coordinators.
 *  - Drafts are only visible here; publishing a draft resets its posted date.
 *  - An optional expiry date hides the announcement after that day.
 *  - "Notify" sends a bell notification to the audience: everyone (students,
 *    parents, teachers, coordinators) or the batch's students, their parents
 *    and the batch teachers.
 */
require __DIR__ . '/includes/bootstrap.php';

const ANNOUNCEMENT_STATUSES = ['published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived'];

// Running batches first; finished ones stay selectable so old announcements keep their audience.
$batches = Db::all(
    $conn,
    "SELECT b.batch_id, b.batch_name, b.status, c.course_code
       FROM batches b JOIN courses c ON c.course_id = b.course_id
      ORDER BY b.status NOT IN ('planned', 'active'), c.course_code, b.batch_name"
);
$editId = input_int('edit');
$errors = [];

/** Send a notification to everyone who can see the announcement; returns how many. */
$notifyAudience = static function (?int $batchId, string $title) use ($conn): int {
    if ($batchId === null) {
        $recipients = Db::all($conn, "SELECT user_id, role FROM user_accounts WHERE status = 'active' AND role IN ('Student', 'Parent', 'Teacher', 'AcademicCoordinator')");
    } else {
        $recipients = Db::all(
            $conn,
            "SELECT e.student_id AS user_id, 'Student' AS role FROM enrollments e
              WHERE e.batch_id = ? AND e.enrollment_status IN ('Pending', 'Active')
             UNION
             SELECT ps.parent_id, 'Parent' FROM parent_student ps JOIN enrollments e ON e.student_id = ps.student_id
              WHERE e.batch_id = ? AND e.enrollment_status IN ('Pending', 'Active')
             UNION
             SELECT bt.teacher_id, 'Teacher' FROM batch_teachers bt WHERE bt.batch_id = ?",
            [$batchId, $batchId, $batchId]
        );
    }
    foreach ($recipients as $r) {
        Notifier::send($conn, (int) $r['user_id'], 'New announcement', $title, dirname(Auth::homeFor($r['role'])) . '/announcements.php');
    }
    return count($recipients);
};

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'save') {
            $id = input_int('announcement_id');
            $existing = $id ? Db::one($conn, 'SELECT announcement_id, status FROM announcements WHERE announcement_id = ?', [$id]) : null;
            if ($id && !$existing) {
                throw new RuntimeException('Announcement not found.');
            }
            $v = (new Validator($_POST))
                ->required('title', 'Title')->max('title', 180, 'Title')
                ->required('content', 'Message')->max('content', 20000, 'Message')
                ->in('batch_id', array_map(static fn ($b) => (string) $b['batch_id'], $batches), 'Audience')
                ->date('expiry_date', 'Expiry date')
                ->required('status', 'Status')->in('status', array_keys(ANNOUNCEMENT_STATUSES), 'Status');
            $v->check(input('expiry_date') === '' || input('expiry_date') >= date('Y-m-d'), 'expiry_date', 'Expiry date cannot be in the past.');

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $id;
            } else {
                $batchId = input_int('batch_id') ?: null;
                $expiry = input('expiry_date') !== '' ? input('expiry_date') . ' 23:59:59' : null;
                if ($existing) {
                    // Publishing a draft makes it "new" again.
                    $republish = $existing['status'] === 'draft' && input('status') === 'published';
                    Db::exec(
                        $conn,
                        'UPDATE announcements SET title = ?, content = ?, batch_id = ?, expiry_date = ?, status = ?'
                        . ($republish ? ', posted_at = NOW()' : '') . ' WHERE announcement_id = ?',
                        [input('title'), input('content'), $batchId, $expiry, input('status'), $id]
                    );
                    AuditLog::record($conn, 'announcement_updated', 'announcement', $id, 'Announcement "' . input('title') . '" updated');
                    $message = 'Announcement saved.';
                } else {
                    $id = Db::insert(
                        $conn,
                        'INSERT INTO announcements (batch_id, author_user_id, title, content, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?)',
                        [$batchId, Auth::id(), input('title'), input('content'), $expiry, input('status')]
                    );
                    AuditLog::record($conn, 'announcement_created', 'announcement', $id, 'Announcement "' . input('title') . '" created');
                    $message = input('status') === 'published' ? 'Announcement published.' : 'Draft saved.';
                }
                if (input('notify') === '1' && input('status') === 'published') {
                    $message .= ' ' . $notifyAudience($batchId, input('title')) . ' people were notified.';
                }
                Flash::success($message);
                redirect('admin/announcements.php');
            }
        } elseif ($action === 'delete') {
            $id = input_int('announcement_id');
            $title = Db::value($conn, 'SELECT title FROM announcements WHERE announcement_id = ?', [$id]);
            if ($title === null) {
                throw new RuntimeException('Announcement not found.');
            }
            Db::exec($conn, 'DELETE FROM announcements WHERE announcement_id = ?', [$id]);
            AuditLog::record($conn, 'announcement_deleted', 'announcement', $id, "Announcement \"$title\" deleted");
            Flash::success('Announcement deleted.');
            back('admin/announcements.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect('admin/announcements.php');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect('admin/announcements.php');
    }
}

// ---- List ----
$filter = in_array(input('filter'), ['live', 'draft', 'expired', 'archived', 'all'], true) ? input('filter') : 'live';
$filterSql = [
    'live'     => "a.status = 'published' AND (a.expiry_date IS NULL OR a.expiry_date >= NOW())",
    'draft'    => "a.status = 'draft'",
    'expired'  => "(a.status = 'expired' OR (a.status = 'published' AND a.expiry_date < NOW()))",
    'archived' => "a.status = 'archived'",
    'all'      => '1 = 1',
][$filter];

$announcements = Db::all(
    $conn,
    "SELECT a.*, u.fullname AS author_name, u.role AS author_role, b.batch_name, c.course_code
       FROM announcements a
       JOIN user_accounts u ON u.user_id = a.author_user_id
       LEFT JOIN batches b ON b.batch_id = a.batch_id
       LEFT JOIN courses c ON c.course_id = b.course_id
      WHERE $filterSql
      ORDER BY a.posted_at DESC
      LIMIT 100"
);
$counts = Db::one(
    $conn,
    "SELECT SUM(status = 'published' AND (expiry_date IS NULL OR expiry_date >= NOW())) AS live,
            SUM(status = 'draft') AS draft,
            SUM(status = 'expired' OR (status = 'published' AND expiry_date < NOW())) AS expired,
            SUM(status = 'archived') AS archived,
            COUNT(*) AS all_count
       FROM announcements"
);

$editing = $editId ? Db::one($conn, 'SELECT * FROM announcements WHERE announcement_id = ?', [$editId]) : null;
$form = $errors
    ? array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST)
    : ($editing ? array_merge($editing, ['expiry_date' => $editing['expiry_date'] ? substr($editing['expiry_date'], 0, 10) : '']) : ['status' => 'published']);
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Announcements';
$pageSubtitle = 'Institute-wide and batch announcements';
require '../includes/layout_top.php';
?>
<section class="card" id="announcement-form">
    <div class="card-header">
        <h2><i class="fa-solid fa-<?= $editing ? 'pen' : 'bullhorn' ?>"></i> <?= $editing ? 'Edit announcement' : 'New announcement' ?></h2>
        <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/announcements.php')) ?>">Cancel editing</a><?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/announcements.php')) ?>" class="form-grid cols-3" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="announcement_id" value="<?= (int) ($editing['announcement_id'] ?? 0) ?>">
            <div class="form-field full<?= $hasError('title') ?>">
                <label for="title">Title <span class="req">*</span></label>
                <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= e($form['title'] ?? '') ?>" placeholder="e.g. Institute closed on Poya day" required>
                <?= $fieldError('title') ?>
            </div>
            <div class="form-field full<?= $hasError('content') ?>">
                <label for="content">Message <span class="req">*</span></label>
                <textarea id="content" name="content" class="form-control" rows="5" maxlength="20000" required><?= e($form['content'] ?? '') ?></textarea>
                <?= $fieldError('content') ?>
            </div>
            <div class="form-field<?= $hasError('batch_id') ?>">
                <label for="batch_id">Audience</label>
                <select id="batch_id" name="batch_id" class="form-control">
                    <option value="">Everyone (institute-wide)</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= (int) $b['batch_id'] ?>" <?= (string) ($form['batch_id'] ?? '') === (string) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' — ' . $b['batch_name'] . (in_array($b['status'], ['planned', 'active'], true) ? '' : ' (' . $b['status'] . ')')) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('batch_id') ?>
            </div>
            <div class="form-field<?= $hasError('expiry_date') ?>">
                <label for="expiry_date">Show until</label>
                <input type="date" id="expiry_date" name="expiry_date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= e($form['expiry_date'] ?? '') ?>">
                <span class="field-hint">Leave empty to show until archived.</span>
                <?= $fieldError('expiry_date') ?>
            </div>
            <div class="form-field<?= $hasError('status') ?>">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <?php foreach (ANNOUNCEMENT_STATUSES as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($form['status'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('status') ?>
            </div>
            <div class="form-field full">
                <label class="check-row"><input type="checkbox" name="notify" value="1" <?= ($errors ? input('notify') === '1' : !$editing) ? 'checked' : '' ?>> <span>Send a notification to the audience (published announcements only)</span></label>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> <?= $editing ? 'Save changes' : 'Save announcement' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card mt-4">
    <div class="card-header">
        <div class="tabs">
            <?php foreach (['live' => 'Live', 'draft' => 'Drafts', 'expired' => 'Expired', 'archived' => 'Archived', 'all' => 'All'] as $key => $label): ?>
                <a class="tab<?= $filter === $key ? ' active' : '' ?>" href="?filter=<?= $key ?>"><?= e($label) ?> <span class="count"><?= (int) ($counts[$key === 'all' ? 'all_count' : $key] ?? 0) ?></span></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$announcements): ?>
        <div class="empty-state"><i class="fa-solid fa-bullhorn"></i><h3>No announcements here</h3><p>Use the form above to post one.</p></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($announcements as $a): ?>
                <?php $expired = $a['status'] === 'expired' || ($a['status'] === 'published' && $a['expiry_date'] && $a['expiry_date'] < date('Y-m-d H:i:s')); ?>
                <article class="list-item">
                    <div class="flex-1">
                        <div class="flex items-center gap-1 flex-wrap">
                            <h4><?= e($a['title']) ?></h4>
                            <?= $expired ? status_badge('expired') : status_badge($a['status']) ?>
                        </div>
                        <p>
                            <i class="fa-solid fa-<?= $a['batch_id'] ? 'people-group' : 'globe' ?>"></i>
                            <?= $a['batch_id'] ? e($a['course_code'] . ' — ' . $a['batch_name']) : 'Everyone' ?>
                            · <?= e($a['author_name']) ?> (<?= e(role_label($a['author_role'])) ?>)
                            · <?= e(format_datetime($a['posted_at'])) ?>
                            <?php if ($a['expiry_date']): ?> · until <?= e(format_date($a['expiry_date'])) ?><?php endif; ?>
                        </p>
                        <p class="mt-1"><?= e(mb_strimwidth($a['content'], 0, 260, '…')) ?></p>
                    </div>
                    <div class="action-group">
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/announcements.php', ['edit' => (int) $a['announcement_id']])) ?>#announcement-form"><i class="fa-solid fa-pen"></i> Edit</a>
                        <form method="post">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="announcement_id" value="<?= (int) $a['announcement_id'] ?>">
                            <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the announcement &quot;<?= e($a['title']) ?>&quot;?"><i class="fa-solid fa-trash"></i> Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
