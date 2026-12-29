<?php
/**
 * Announcements (teacher).
 *
 * Teachers post announcements to one of their batches (announcements.batch_id;
 * system-wide announcements with a NULL batch are reserved for admins and
 * coordinators). Students of the batch are notified when an announcement is
 * published. A teacher can edit and delete only their own announcements;
 * announcements from colleagues and the institute are shown read-only.
 * An announcement stops showing to students after its expiry date.
 */
require __DIR__ . '/includes/bootstrap.php';

const ANNOUNCEMENT_STATUSES = ['published' => 'Published', 'draft' => 'Draft (hidden)', 'archived' => 'Archived'];

$me = (int) Auth::id();
$errors = [];
$tab = input('tab') === 'others' ? 'others' : 'mine';

$editing = null;
if (input_int('edit')) {
    $editing = TeacherRepository::announcement($conn, $me, input_int('edit'));
    if (!$editing) {
        abort(404, 'This announcement does not exist or was not written by you.');
    }
}

if (is_post()) {
    $action = input('action');

    if ($action === 'delete') {
        $ann = TeacherRepository::announcement($conn, $me, input_int('announcement_id'));
        if (!$ann) {
            Flash::error('Announcement not found.');
        } else {
            try {
                Db::exec($conn, 'DELETE FROM announcements WHERE announcement_id = ?', [(int) $ann['announcement_id']]);
                AuditLog::record($conn, 'announcement_deleted', 'announcement', (int) $ann['announcement_id'], 'Deleted "' . $ann['title'] . '"');
                Flash::success('Announcement deleted.');
            } catch (Throwable $e) {
                Flash::error(Db::friendlyError($e));
            }
        }
        redirect('teacher/announcements.php');
    }

    if ($action === 'save') {
        $id = input_int('announcement_id');
        $existing = $id ? TeacherRepository::announcement($conn, $me, $id) : null;
        if ($id && !$existing) {
            Flash::error('Announcement not found.');
            redirect('teacher/announcements.php');
        }
        $editing = $existing;
        $batchId = input_int('batch_id');
        $expiry = input('expiry_date');

        $v = (new Validator($_POST))
            ->required('batch_id', 'Batch')
            ->required('title', 'Title')->max('title', 180, 'Title')
            ->required('content', 'Message')->max('content', 10000, 'Message')
            ->date('expiry_date', 'Show until')
            ->required('status', 'Status')->in('status', array_keys(ANNOUNCEMENT_STATUSES), 'Status');
        $v->check(input('batch_id') === '' || TeacherRepository::ownsBatch($conn, $me, $batchId), 'batch_id', 'Choose one of your batches.')
          ->check($expiry === '' || $expiry >= date('Y-m-d'), 'expiry_date', 'The date cannot be in the past.');

        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            $expiryAt = $expiry !== '' ? $expiry . ' 23:59:59' : null;
            $status = input('status');
            try {
                if ($existing) {
                    Db::exec(
                        $conn,
                        'UPDATE announcements SET batch_id = ?, title = ?, content = ?, expiry_date = ?, status = ? WHERE announcement_id = ?',
                        [$batchId, input('title'), input('content'), $expiryAt, $status, $id]
                    );
                } else {
                    $id = Db::insert(
                        $conn,
                        'INSERT INTO announcements (batch_id, author_user_id, title, content, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?)',
                        [$batchId, $me, input('title'), input('content'), $expiryAt, $status]
                    );
                }
                $newlyPublished = $status === 'published' && (!$existing || $existing['status'] !== 'published');
                $notified = $newlyPublished
                    ? TeacherRepository::notifyBatch($conn, $batchId, 'Announcement: ' . input('title'), mb_strimwidth(input('content'), 0, 180, '…'), 'student/announcements.php')
                    : 0;
                AuditLog::record($conn, $existing ? 'announcement_updated' : 'announcement_created', 'announcement', $id, input('title') . ' (' . $status . ')');
                Flash::success(($existing ? 'Announcement updated.' : 'Announcement saved.') . ($notified ? " $notified student" . ($notified === 1 ? '' : 's') . ' notified.' : ''));
                redirect('teacher/announcements.php');
            } catch (Throwable $e) {
                $errors['form'] = Db::friendlyError($e);
            }
        }
    }
}

$batches = TeacherRepository::batches($conn, $me, false);
$myBatchIds = TeacherRepository::batchIds($conn, $me);
$select = "SELECT an.*, b.batch_name, c.course_code, u.fullname AS author_name, u.role AS author_role
             FROM announcements an
             JOIN user_accounts u ON u.user_id = an.author_user_id
             LEFT JOIN batches b ON b.batch_id = an.batch_id
             LEFT JOIN courses c ON c.course_id = b.course_id";
$mine = Db::all($conn, $select . ' WHERE an.author_user_id = ? ORDER BY an.posted_at DESC', [$me]);
$others = Db::all(
    $conn,
    $select . " WHERE an.author_user_id <> ? AND an.status = 'published'
                  AND (an.batch_id IS NULL OR EXISTS (SELECT 1 FROM batch_teachers bt WHERE bt.batch_id = an.batch_id AND bt.teacher_id = ?))
                ORDER BY an.posted_at DESC LIMIT 50",
    [$me, $me]
);
$list = $tab === 'mine' ? $mine : $others;

$form = is_post() ? $_POST : ($editing ? [
    'batch_id' => $editing['batch_id'], 'title' => $editing['title'], 'content' => $editing['content'],
    'expiry_date' => $editing['expiry_date'] ? substr($editing['expiry_date'], 0, 10) : '', 'status' => $editing['status'],
] : ['batch_id' => count($batches) === 1 ? $batches[0]['batch_id'] : '', 'status' => 'published', 'expiry_date' => date('Y-m-d', strtotime('+14 days'))]);
$f = static fn (string $k) => e((string) ($form[$k] ?? ''));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

$pageTitle = 'Announcements';
$pageSubtitle = 'Keep your batches informed';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="grid-2 teacher-split">
    <section class="card">
        <div class="card-header">
            <div class="tabs">
                <a class="tab<?= $tab === 'mine' ? ' active' : '' ?>" href="?tab=mine">My announcements <span class="count"><?= count($mine) ?></span></a>
                <a class="tab<?= $tab === 'others' ? ' active' : '' ?>" href="?tab=others">Institute &amp; colleagues <span class="count"><?= count($others) ?></span></a>
            </div>
        </div>
        <?php if (!$list): ?>
            <div class="empty-state"><i class="fa-solid fa-bullhorn"></i><h3>No announcements</h3><p><?= $tab === 'mine' ? 'Post an announcement to one of your batches.' : 'Announcements from the institute and other teachers of your batches appear here.' ?></p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($list as $a): ?>
                    <?php $expired = $a['expiry_date'] && strtotime($a['expiry_date']) < time(); ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($a['title']) ?></h4>
                                <?= status_badge($expired ? 'expired' : $a['status']) ?>
                            </div>
                            <p class="announcement-text"><?= nl2br(e(mb_strimwidth($a['content'], 0, 400, '…'))) ?></p>
                            <p class="text-xs mt-1">
                                <i class="fa-solid fa-users"></i> <?= e($a['batch_name'] ? $a['course_code'] . ' · ' . $a['batch_name'] : 'Everyone') ?>
                                · <?= e($tab === 'mine' ? 'Posted ' . format_datetime($a['posted_at']) : $a['author_name'] . ' (' . role_label($a['author_role']) . ') · ' . time_ago($a['posted_at'])) ?>
                                <?= $a['expiry_date'] ? ' · until ' . e(format_date($a['expiry_date'])) : '' ?>
                            </p>
                        </div>
                        <?php if ($tab === 'mine' && in_array((int) $a['batch_id'], $myBatchIds, true)): ?>
                            <div class="action-group">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/announcements.php', ['edit' => (int) $a['announcement_id']])) ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="announcement_id" value="<?= (int) $a['announcement_id'] ?>">
                                    <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the announcement <?= e($a['title']) ?>?" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid <?= $editing ? 'fa-pen' : 'fa-bullhorn' ?>"></i> <?= $editing ? 'Edit announcement' : 'New announcement' ?></h2></div>
        <div class="card-body">
            <?php if (!$batches): ?>
                <p class="text-muted">You need to be assigned to a batch to post announcements.</p>
            <?php else: ?>
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="announcement_id" value="<?= $editing ? (int) $editing['announcement_id'] : 0 ?>">
                    <div class="form-field<?= isset($errors['batch_id']) ? ' has-error' : '' ?>">
                        <label for="batch_id">Batch <span class="req">*</span></label>
                        <select id="batch_id" name="batch_id" class="form-control" required>
                            <option value="">Choose a batch</option>
                            <?php foreach ($batches as $b): ?>
                                <option value="<?= (int) $b['batch_id'] ?>" <?= (int) ($form['batch_id'] ?? 0) === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?> (<?= (int) $b['enrolled'] ?> students)</option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('batch_id') ?>
                    </div>
                    <div class="form-field<?= isset($errors['title']) ? ' has-error' : '' ?>">
                        <label for="title">Title <span class="req">*</span></label>
                        <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= $f('title') ?>" required>
                        <?= $fieldError('title') ?>
                    </div>
                    <div class="form-field<?= isset($errors['content']) ? ' has-error' : '' ?>">
                        <label for="content">Message <span class="req">*</span></label>
                        <textarea id="content" name="content" class="form-control" rows="6" maxlength="10000" required><?= $f('content') ?></textarea>
                        <?= $fieldError('content') ?>
                    </div>
                    <div class="form-grid">
                        <div class="form-field<?= isset($errors['expiry_date']) ? ' has-error' : '' ?>">
                            <label for="expiry_date">Show until</label>
                            <input type="date" id="expiry_date" name="expiry_date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= $f('expiry_date') ?>">
                            <?= $fieldError('expiry_date') ?>
                        </div>
                        <div class="form-field<?= isset($errors['status']) ? ' has-error' : '' ?>">
                            <label for="status">Status</label>
                            <select id="status" name="status" class="form-control">
                                <?php foreach (ANNOUNCEMENT_STATUSES as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= ($form['status'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $fieldError('status') ?>
                        </div>
                    </div>
                    <p class="field-hint"><i class="fa-solid fa-bell"></i> Students of the batch get a notification when the announcement is published.</p>
                    <div class="form-actions">
                        <?php if ($editing): ?><a class="btn btn-ghost" href="<?= e(url('teacher/announcements.php')) ?>">Cancel</a><?php endif; ?>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> <?= $editing ? 'Save changes' : 'Post announcement' ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
