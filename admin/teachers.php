<?php
/**
 * Teachers (Registrar / Super Admin).
 *
 * Lists teacher accounts with department, employment type and the batches they
 * currently teach (assigned by coordinators in batch_teachers).
 * Pending applicants are reviewed in the Approval Queue, not here; active
 * teachers can be suspended and suspended ones re-activated.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

if (is_post()) {
    try {
        if (input('action') === 'status') {
            $user = AdminRepository::setStatus($conn, input_int('user_id'), 'Teacher', input('status'));
            Flash::success($user['fullname'] . (input('status') === 'suspended' ? ' was suspended.' : ' was re-activated.'));
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    }
    back('admin/teachers.php');
}

$q = mb_substr(input('q'), 0, 100);
$status = in_array(input('status'), ['active', 'pending', 'suspended', 'inactive'], true) ? input('status') : '';
$departmentId = input_int('department_id');

$where = ["u.role = 'Teacher'"];
$params = [];
if ($q !== '') {
    $where[] = '(u.fullname LIKE ? OR u.email LIKE ? OR t.specialization LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($status !== '') {
    $where[] = 'u.status = ?';
    $params[] = $status;
}
if ($departmentId) {
    $where[] = 't.department_id = ?';
    $params[] = $departmentId;
}
$whereSql = implode(' AND ', $where);

$total = (int) Db::value($conn, "SELECT COUNT(*) FROM user_accounts u JOIN teachers t ON t.teacher_id = u.user_id WHERE $whereSql", $params);
$pager = AdminRepository::paginate($total, input_int('page', 1), 20);

$teachers = Db::all(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.status, t.qualification, t.specialization, t.employment_type,
            d.department_name,
            (SELECT GROUP_CONCAT(CONCAT(b.batch_name, IF(bt.teaching_role = 'assistant', ' (assistant)', '')) ORDER BY b.batch_name SEPARATOR '||')
               FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id
              WHERE bt.teacher_id = u.user_id AND b.status IN ('planned', 'active')) AS batches
       FROM user_accounts u
       JOIN teachers t ON t.teacher_id = u.user_id
       LEFT JOIN departments d ON d.department_id = t.department_id
      WHERE $whereSql
      ORDER BY u.status = 'pending' DESC, u.fullname
      LIMIT ? OFFSET ?",
    array_merge($params, [$pager['perPage'], $pager['offset']])
);

$counts = Db::one(
    $conn,
    "SELECT SUM(status = 'active') AS active, SUM(status = 'pending') AS pending, SUM(status = 'suspended') AS suspended
       FROM user_accounts WHERE role = 'Teacher'"
);
$departments = AdminRepository::departments($conn, false);

$pageTitle = 'Teachers';
$pageSubtitle = 'Teaching staff, departments and batch assignments';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Active</div><div class="stat-value"><?= (int) $counts['active'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body">
            <div class="stat-label">Awaiting approval</div>
            <div class="stat-value"><?= (int) $counts['pending'] ?></div>
            <?php if ($counts['pending']): ?><div class="stat-meta"><a href="<?= e(url('admin/approvals.php')) ?>">Open approval queue</a></div><?php endif; ?>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-lock"></i></span>
        <div class="stat-body"><div class="stat-label">Suspended</div><div class="stat-value"><?= (int) $counts['suspended'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-chalkboard-user"></i> All teachers</h2>
        <a class="btn btn-primary btn-sm" href="<?= e(url('admin/add_teacher.php')) ?>"><i class="fa-solid fa-user-plus"></i> Add teacher</a>
    </div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <div class="search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or specialization" aria-label="Search teachers">
                </div>
                <select name="status" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach (['active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended', 'inactive' => 'Inactive'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="department_id" aria-label="Department">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['department_id'] ?>" <?= $departmentId === (int) $d['department_id'] ? 'selected' : '' ?>><?= e($d['department_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <?php if ($q !== '' || $status !== '' || $departmentId): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/teachers.php')) ?>">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!$teachers): ?>
            <div class="empty-state"><i class="fa-solid fa-chalkboard-user"></i><h3>No teachers found</h3><p>Try a different search or add a teacher.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Teacher</th><th>Department</th><th>Qualification</th><th>Current batches</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($teachers as $t): ?>
                        <tr>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar"><?= e(initials($t['fullname'])) ?></span>
                                    <div>
                                        <div class="cell-main"><?= e($t['fullname']) ?></div>
                                        <div class="cell-sub"><?= e($t['email']) ?><?= $t['phone'] ? ' · ' . e($t['phone']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?= e($t['department_name'] ?? '—') ?>
                                <span class="cell-sub"><?= e(AdminRepository::EMPLOYMENT_TYPES[$t['employment_type']] ?? $t['employment_type']) ?></span>
                            </td>
                            <td>
                                <?= e($t['qualification'] ?? '—') ?>
                                <?php if ($t['specialization']): ?><span class="cell-sub"><?= e($t['specialization']) ?></span><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t['batches']): ?>
                                    <div class="chip-list">
                                        <?php foreach (explode('||', $t['batches']) as $batch): ?><span class="chip"><?= e($batch) ?></span><?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">None</span>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($t['status']) ?></td>
                            <td class="actions">
                                <div class="action-group">
                                    <?php if ($t['status'] === 'pending'): ?>
                                        <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/approvals.php')) ?>"><i class="fa-solid fa-clipboard-check"></i> Review</a>
                                    <?php else: ?>
                                        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/edit_teacher.php', ['id' => (int) $t['user_id']])) ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                                        <form method="post">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="status">
                                            <input type="hidden" name="user_id" value="<?= (int) $t['user_id'] ?>">
                                            <?php if ($t['status'] === 'active'): ?>
                                                <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend <?= e($t['fullname']) ?>? They will be signed out immediately."><i class="fa-solid fa-user-lock"></i> Suspend</button>
                                            <?php else: ?>
                                                <button type="submit" name="status" value="active" class="btn btn-success btn-sm" data-confirm="Re-activate <?= e($t['fullname']) ?>?"><i class="fa-solid fa-user-check"></i> Activate</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php require __DIR__ . '/includes/pagination.php'; ?>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
