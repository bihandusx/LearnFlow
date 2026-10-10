<?php
/**
 * Academic terms (coordinator).
 *
 * Terms are shared by the whole institute: every batch belongs to one term.
 * Business rules:
 *  - any coordinator can plan a new term (planned_by_coordinator_id = self);
 *  - only the coordinator who planned a term may edit or delete it;
 *  - the end date must not be before the start date (also a CHECK constraint);
 *  - a term that already has batches cannot be deleted (cancel it instead);
 *  - term names must be unique so batch lists stay unambiguous.
 */
require __DIR__ . '/includes/bootstrap.php';

const TERM_STATUSES = ['planned', 'active', 'completed', 'cancelled'];

$errors = [];
$editId = 0;

if (is_post()) {
    $action = input('action');
    $termId = input_int('term_id');

    try {
        if (in_array($action, ['update', 'delete'], true)) {
            $owner = Db::value($conn, 'SELECT planned_by_coordinator_id FROM academic_terms WHERE term_id = ?', [$termId]);
            if ($owner === null) {
                throw new RuntimeException('That term no longer exists.');
            }
            if ((int) $owner !== $coordinatorId) {
                throw new RuntimeException('Only the coordinator who planned this term can change it.');
            }
        }

        if ($action === 'delete') {
            if (Db::value($conn, 'SELECT COUNT(*) FROM batches WHERE term_id = ?', [$termId])) {
                throw new RuntimeException('This term already has batches. Set its status to "cancelled" instead of deleting it.');
            }
            Db::exec($conn, 'DELETE FROM academic_terms WHERE term_id = ?', [$termId]);
            AuditLog::record($conn, 'term_deleted', 'academic_term', $termId);
            Flash::success('Academic term deleted.');
            redirect('coordinator/academic_terms.php');
        }

        if (in_array($action, ['create', 'update'], true)) {
            $v = (new Validator($_POST))
                ->required('term_name', 'Term name')->max('term_name', 100, 'Term name')
                ->required('start_date', 'Start date')->date('start_date', 'Start date')
                ->required('end_date', 'End date')->date('end_date', 'End date')
                ->required('status', 'Status')->in('status', TERM_STATUSES, 'Status');
            $v->check(input('end_date') === '' || input('start_date') === '' || input('end_date') >= input('start_date'), 'end_date', 'End date cannot be before the start date.');
            $duplicate = Db::value($conn, 'SELECT COUNT(*) FROM academic_terms WHERE term_name = ? AND term_id <> ?', [input('term_name'), $termId]);
            $v->check(!$duplicate, 'term_name', 'Another term already uses this name.');

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $action === 'update' ? $termId : 0;
            } else {
                $values = [input('term_name'), input('start_date'), input('end_date'), input('status')];
                if ($action === 'create') {
                    $id = Db::insert($conn, 'INSERT INTO academic_terms (term_name, start_date, end_date, status, planned_by_coordinator_id) VALUES (?, ?, ?, ?, ?)', [...$values, $coordinatorId]);
                    AuditLog::record($conn, 'term_created', 'academic_term', $id, 'Term ' . input('term_name'));
                    Flash::success('Academic term created.');
                } else {
                    Db::exec($conn, 'UPDATE academic_terms SET term_name = ?, start_date = ?, end_date = ?, status = ? WHERE term_id = ?', [...$values, $termId]);
                    AuditLog::record($conn, 'term_updated', 'academic_term', $termId, 'Term ' . input('term_name'));
                    Flash::success('Academic term updated.');
                }
                redirect('coordinator/academic_terms.php');
            }
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect('coordinator/academic_terms.php');
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
        redirect('coordinator/academic_terms.php');
    }
}

$in = CoordinatorRepository::in($myCourseIds);
$terms = Db::all(
    $conn,
    "SELECT t.*, u.fullname AS planner,
            (SELECT COUNT(*) FROM batches b WHERE b.term_id = t.term_id) AS batch_count,
            (SELECT COUNT(*) FROM batches b WHERE b.term_id = t.term_id AND b.course_id IN ($in)) AS my_batch_count
       FROM academic_terms t
       JOIN user_accounts u ON u.user_id = t.planned_by_coordinator_id
      ORDER BY t.start_date DESC",
    $myCourseIds
);

$counts = array_count_values(array_column($terms, 'status'));

$pageTitle = 'Academic Terms';
$pageSubtitle = 'Plan the terms that batches are scheduled in';
require '../includes/layout_top.php';

/** Shared create/edit fields; $t = existing term or null. */
$termFields = static function (?array $t, array $errors, bool $useOld) {
    $val = static fn (string $key, string $default = '') => $useOld ? old($key, $default) : e($t[$key] ?? $default);
    $selected = $useOld ? ($_POST['status'] ?? 'planned') : ($t['status'] ?? 'planned');
    ?>
    <div class="form-field span-2<?= isset($errors['term_name']) ? ' has-error' : '' ?>">
        <label>Term name <span class="req">*</span></label>
        <input type="text" name="term_name" class="form-control" maxlength="100" required value="<?= $val('term_name') ?>" placeholder="e.g. 2027 Term 1">
        <?php if (isset($errors['term_name'])): ?><div class="field-error"><?= e($errors['term_name']) ?></div><?php endif; ?>
    </div>
    <div class="form-field<?= isset($errors['start_date']) ? ' has-error' : '' ?>">
        <label>Start date <span class="req">*</span></label>
        <input type="date" name="start_date" class="form-control" required value="<?= $val('start_date') ?>">
        <?php if (isset($errors['start_date'])): ?><div class="field-error"><?= e($errors['start_date']) ?></div><?php endif; ?>
    </div>
    <div class="form-field<?= isset($errors['end_date']) ? ' has-error' : '' ?>">
        <label>End date <span class="req">*</span></label>
        <input type="date" name="end_date" class="form-control" required value="<?= $val('end_date') ?>">
        <?php if (isset($errors['end_date'])): ?><div class="field-error"><?= e($errors['end_date']) ?></div><?php endif; ?>
    </div>
    <div class="form-field span-2<?= isset($errors['status']) ? ' has-error' : '' ?>">
        <label>Status</label>
        <select name="status" class="form-control">
            <?php foreach (TERM_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $selected === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
};
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-play"></i></span>
        <div class="stat-body"><div class="stat-label">Active</div><div class="stat-value"><?= (int) ($counts['active'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-calendar-plus"></i></span>
        <div class="stat-body"><div class="stat-label">Planned</div><div class="stat-value"><?= (int) ($counts['planned'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-flag-checkered"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= (int) ($counts['completed'] ?? 0) ?></div></div>
    </div>
</div>

<div class="grid-2 mt-4 layout-main-side">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-calendar"></i> Terms</h2></div>
        <?php if (!$terms): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><h3>No terms yet</h3><p>Plan the first academic term using the form.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($terms as $t): ?>
                    <?php $mine = (int) $t['planned_by_coordinator_id'] === $coordinatorId; ?>
                    <div class="list-item">
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($t['term_name']) ?></h4>
                                <?= status_badge($t['status']) ?>
                            </div>
                            <p>
                                <i class="fa-regular fa-calendar"></i> <?= e(format_date($t['start_date'])) ?> – <?= e(format_date($t['end_date'])) ?>
                                · <?= (int) $t['batch_count'] ?> batch(es), <?= (int) $t['my_batch_count'] ?> in your courses
                                · planned by <?= e($mine ? 'you' : $t['planner']) ?>
                            </p>
                            <?php if ($mine): ?>
                                <details class="disclosure mt-2"<?= $editId === (int) $t['term_id'] ? ' open' : '' ?>>
                                    <summary><i class="fa-solid fa-pen"></i> Edit term</summary>
                                    <div class="disclosure-body">
                                        <form method="post" class="form-grid" novalidate>
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="term_id" value="<?= (int) $t['term_id'] ?>">
                                            <?php $termFields($t, $editId === (int) $t['term_id'] ? $errors : [], $editId === (int) $t['term_id']); ?>
                                            <div class="form-actions span-2">
                                                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
                                            </div>
                                        </form>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </div>
                        <?php if ($mine && !(int) $t['batch_count']): ?>
                            <form method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="term_id" value="<?= (int) $t['term_id'] ?>">
                                <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the term <?= e($t['term_name']) ?>?"><i class="fa-solid fa-trash"></i> Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-calendar-plus"></i> Plan a new term</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="create">
                <?php $termFields(null, $editId === 0 ? $errors : [], $editId === 0 && $errors); ?>
                <p class="field-hint span-2"><i class="fa-solid fa-circle-info"></i> Terms are shared by all departments. Only you can edit or delete the terms you plan.</p>
                <div class="form-actions span-2">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create term</button>
                </div>
            </form>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
