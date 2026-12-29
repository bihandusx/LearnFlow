<?php
/**
 * Announcements (coordinator).
 *
 * Coordinators post announcements to the batches of their courses
 * (announcements.batch_id; NULL = institute-wide, which only admins post).
 * Rules:
 *  - only batches of the coordinator's courses can be targeted;
 *  - coordinators edit and delete their own announcements;
 *  - announcements written by teachers in their batches can be archived
 *    (moderation) but not rewritten;
 *  - when an announcement is published, the batch's active students are notified;
 *  - the expiry date (optional) must be in the future.
 */
require __DIR__ . '/includes/bootstrap.php';

const ANNOUNCEMENT_STATUSES = ['draft', 'published', 'archived'];

$errors = [];
$editId = -1;
$tab = input('tab') === 'institute' ? 'institute' : 'courses';
$batchFilter = input_int('batch_filter');

/** Notify active students of a batch about a published announcement. */
function notifyBatch(mysqli $conn, int $batchId, string $title): void
{
    $students = Db::all($conn, "SELECT student_id FROM enrollments WHERE batch_id = ? AND enrollment_status = 'Active'", [$batchId]);
    foreach ($students as $s) {
        Notifier::send($conn, (int) $s['student_id'], 'New announcement', $title, 'student/announcements.php');
    }
}

if (is_post()) {
    $action = input('action');
    $announcementId = input_int('announcement_id');
    $back = 'coordinator/announcements.php' . ($batchFilter ? '?batch_filter=' . $batchFilter : '');

    try {
        if ($action !== 'create') {
            $existing = Db::one($conn, 'SELECT * FROM announcements WHERE announcement_id = ?', [$announcementId]);
            if (!$existing || !$existing['batch_id'] || !CoordinatorRepository::ownsBatch($conn, $coordinatorId, (int) $existing['batch_id'])) {
                throw new RuntimeException('You can only manage announcements of batches in your courses.');
            }
            $isMine = (int) $existing['author_user_id'] === $coordinatorId;
            if (!$isMine && $action !== 'archive') {
                throw new RuntimeException('Announcements written by teachers can only be archived, not edited or deleted.');
            }
        }

        if ($action === 'delete') {
            Db::exec($conn, 'DELETE FROM announcements WHERE announcement_id = ?', [$announcementId]);
            AuditLog::record($conn, 'announcement_deleted', 'announcement', $announcementId, $existing['title']);
            Flash::success('Announcement deleted.');
            redirect($back);
        }

        if ($action === 'archive') {
            Db::exec($conn, "UPDATE announcements SET status = 'archived' WHERE announcement_id = ?", [$announcementId]);
            AuditLog::record($conn, 'announcement_archived', 'announcement', $announcementId, $existing['title']);
            Flash::success('Announcement archived. Students no longer see it.');
            redirect($back);
        }

        if ($action === 'create' || $action === 'update') {
            $batchId = $action === 'create' ? input_int('batch_id') : (int) $existing['batch_id'];
            $v = (new Validator($_POST))
                ->required('title', 'Title')->max('title', 180, 'Title')
                ->required('content', 'Message')->max('content', 10000, 'Message')
                ->date('expiry_date', 'Expiry date')
                ->required('status', 'Status')->in('status', ANNOUNCEMENT_STATUSES, 'Status');
            $v->check(CoordinatorRepository::ownsBatch($conn, $coordinatorId, $batchId), 'batch_id', 'Choose one of the batches of your courses.');
            $v->check(input('expiry_date') === '' || input('expiry_date') > date('Y-m-d'), 'expiry_date', 'The expiry date must be in the future.');

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $action === 'create' ? 0 : $announcementId;
            } else {
                $expiry = input('expiry_date') !== '' ? input('expiry_date') . ' 23:59:59' : null;
                if ($action === 'create') {
                    $announcementId = Db::insert($conn, 'INSERT INTO announcements (batch_id, author_user_id, title, content, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?)', [$batchId, $coordinatorId, input('title'), input('content'), $expiry, input('status')]);
                    AuditLog::record($conn, 'announcement_created', 'announcement', $announcementId, input('title'));
                    $wasPublished = false;
                } else {
                    Db::exec($conn, 'UPDATE announcements SET title = ?, content = ?, expiry_date = ?, status = ? WHERE announcement_id = ?', [input('title'), input('content'), $expiry, input('status'), $announcementId]);
                    AuditLog::record($conn, 'announcement_updated', 'announcement', $announcementId, input('title'));
                    $wasPublished = $existing['status'] === 'published';
                }
                if (input('status') === 'published' && !$wasPublished) {
                    notifyBatch($conn, $batchId, input('title'));
                }
                Flash::success(input('status') === 'published' ? 'Announcement published. Students of the batch were notified.' : 'Announcement saved as ' . input('status') . '.');
                redirect($back);
            }
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect($back);
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
        redirect($back);
    }
}

// ---- GET ----
$in = CoordinatorRepository::in($myCourseIds);
if ($tab === 'institute') {
    $announcements = Db::all(
        $conn,
        "SELECT a.*, u.fullname AS author, u.role AS author_role, NULL AS batch_name, NULL AS course_code
           FROM announcements a JOIN user_accounts u ON u.user_id = a.author_user_id
          WHERE a.batch_id IS NULL AND a.status = 'published' ORDER BY a.posted_at DESC"
    );
} else {
    $params = $myCourseIds;
    $extra = '';
    if ($batchFilter) {
        $extra = ' AND a.batch_id = ?';
        $params[] = $batchFilter;
    }
    $announcements = Db::all(
        $conn,
        "SELECT a.*, u.fullname AS author, u.role AS author_role, b.batch_name, c.course_code
           FROM announcements a
           JOIN user_accounts u ON u.user_id = a.author_user_id
           JOIN batches b ON b.batch_id = a.batch_id
           JOIN courses c ON c.course_id = b.course_id
          WHERE b.course_id IN ($in) $extra
          ORDER BY FIELD(a.status, 'draft', 'published', 'expired', 'archived'), a.posted_at DESC",
        $params
    );
}
$batches = CoordinatorRepository::batches($conn, $coordinatorId);
$openBatches = array_values(array_filter($batches, static fn ($b) => in_array($b['status'], ['planned', 'active'], true)));

$pageTitle = 'Announcements';
$pageSubtitle = 'Messages to the students of your batches';
require '../includes/layout_top.php';

$fields = static function (?array $a, array $errors, bool $useOld) {
    $val = static fn (string $key, string $default = '') => $useOld ? old($key, $default) : e($a[$key] ?? $default);
    $status = $useOld ? ($_POST['status'] ?? 'published') : ($a['status'] ?? 'published');
    $expiry = $useOld ? old('expiry_date') : e($a && $a['expiry_date'] ? substr($a['expiry_date'], 0, 10) : '');
    ?>
    <div class="form-field span-2<?= isset($errors['title']) ? ' has-error' : '' ?>">
        <label>Title <span class="req">*</span></label>
        <input type="text" name="title" class="form-control" maxlength="180" required value="<?= $val('title') ?>">
        <?php if (isset($errors['title'])): ?><div class="field-error"><?= e($errors['title']) ?></div><?php endif; ?>
    </div>
    <div class="form-field span-2<?= isset($errors['content']) ? ' has-error' : '' ?>">
        <label>Message <span class="req">*</span></label>
        <textarea name="content" class="form-control" rows="4" maxlength="10000" required><?= $val('content') ?></textarea>
        <?php if (isset($errors['content'])): ?><div class="field-error"><?= e($errors['content']) ?></div><?php endif; ?>
    </div>
    <div class="form-field<?= isset($errors['expiry_date']) ? ' has-error' : '' ?>">
        <label>Show until</label>
        <input type="date" name="expiry_date" class="form-control" min="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>" value="<?= $expiry ?>">
        <?php if (isset($errors['expiry_date'])): ?><div class="field-error"><?= e($errors['expiry_date']) ?></div><?php endif; ?>
    </div>
    <div class="form-field">
        <label>Status</label>
        <select name="status" class="form-control">
            <?php foreach (ANNOUNCEMENT_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
};
?>
<div class="grid-2 layout-main-side">
    <section class="card">
        <div class="card-header">
            <div class="tabs mb-0">
                <a class="tab<?= $tab === 'courses' ? ' active' : '' ?>" href="?tab=courses">My batches</a>
                <a class="tab<?= $tab === 'institute' ? ' active' : '' ?>" href="?tab=institute">Institute-wide</a>
            </div>
            <?php if ($tab === 'courses'): ?>
                <form method="get" class="filter-form" data-auto-submit>
                    <select name="batch_filter" class="form-control form-control-sm" aria-label="Batch">
                        <option value="">All batches</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= (int) $b['batch_id'] ?>" <?= $batchFilter === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
        </div>
        <?php if (!$announcements): ?>
            <div class="empty-state"><i class="fa-solid fa-bullhorn"></i><h3>No announcements</h3><p><?= $tab === 'courses' ? 'Post the first announcement with the form.' : 'There are no institute-wide announcements.' ?></p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($announcements as $a): ?>
                    <?php
                    $id = (int) $a['announcement_id'];
                    $mine = (int) $a['author_user_id'] === $coordinatorId;
                    $expired = $a['expiry_date'] && strtotime($a['expiry_date']) < time();
                    ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($a['title']) ?></h4>
                                <?= $expired && $a['status'] === 'published' ? status_badge('expired') : status_badge($a['status']) ?>
                                <?php if ($a['batch_name']): ?><span class="chip"><?= e($a['course_code'] . ' · ' . $a['batch_name']) ?></span><?php endif; ?>
                            </div>
                            <p class="announcement-body"><?= nl2br(e($a['content'])) ?></p>
                            <p class="text-xs">
                                <?= e($mine ? 'You' : $a['author'] . ' (' . role_label($a['author_role']) . ')') ?> · <?= e(format_datetime($a['posted_at'])) ?>
                                <?php if ($a['expiry_date']): ?> · until <?= e(format_date($a['expiry_date'])) ?><?php endif; ?>
                            </p>
                            <?php if ($tab === 'courses' && $mine): ?>
                                <details class="disclosure mt-2"<?= $editId === $id ? ' open' : '' ?>>
                                    <summary><i class="fa-solid fa-pen"></i> Edit</summary>
                                    <div class="disclosure-body">
                                        <form method="post" class="form-grid" novalidate>
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="announcement_id" value="<?= $id ?>">
                                            <input type="hidden" name="batch_filter" value="<?= $batchFilter ?: '' ?>">
                                            <?php $fields($a, $editId === $id ? $errors : [], $editId === $id); ?>
                                            <div class="form-actions span-2">
                                                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </div>
                        <?php if ($tab === 'courses'): ?>
                            <?php if ($mine): ?>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="announcement_id" value="<?= $id ?>">
                                    <input type="hidden" name="batch_filter" value="<?= $batchFilter ?: '' ?>">
                                    <button type="submit" class="btn btn-danger-soft btn-sm" aria-label="Delete" data-confirm="Delete the announcement &quot;<?= e($a['title']) ?>&quot;?"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php elseif ($a['status'] !== 'archived'): ?>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="archive">
                                    <input type="hidden" name="announcement_id" value="<?= $id ?>">
                                    <input type="hidden" name="batch_filter" value="<?= $batchFilter ?: '' ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Archive this teacher announcement? Students will no longer see it."><i class="fa-solid fa-box-archive"></i> Archive</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-bullhorn"></i> New announcement</h2></div>
        <div class="card-body">
            <?php if (!$openBatches): ?>
                <div class="empty-state"><i class="fa-solid fa-people-group"></i><p>You have no planned or active batches.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="batch_filter" value="<?= $batchFilter ?: '' ?>">
                    <div class="form-field span-2<?= isset($errors['batch_id']) && $editId === 0 ? ' has-error' : '' ?>">
                        <label>Batch <span class="req">*</span></label>
                        <select name="batch_id" class="form-control" required>
                            <option value="">Choose a batch</option>
                            <?php foreach ($openBatches as $b): ?>
                                <option value="<?= (int) $b['batch_id'] ?>" <?= (int) ($_POST['batch_id'] ?? $batchFilter) === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['batch_id']) && $editId === 0): ?><div class="field-error"><?= e($errors['batch_id']) ?></div><?php endif; ?>
                    </div>
                    <?php $fields(null, $editId === 0 ? $errors : [], $editId === 0); ?>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Post</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
