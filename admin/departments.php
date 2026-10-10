<?php
/**
 * Departments (Registrar / Super Admin).
 *
 * Create, edit and delete academic departments. Each department may have a
 * head (an active Academic Coordinator), who can then manage every course of
 * that department in the coordinator portal.
 * A department can only be deleted while it has no courses; otherwise it
 * should be marked inactive so historic data stays intact.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$coordinators = Db::all($conn, "SELECT user_id, fullname FROM user_accounts WHERE role = 'AcademicCoordinator' AND status = 'active' ORDER BY fullname");
$editId = input_int('edit');
$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'save') {
            $id = input_int('department_id');
            $code = strtoupper(input('department_code'));
            $v = (new Validator($_POST))
                ->required('department_code', 'Code')->max('department_code', 20, 'Code')
                ->check($code === '' || (bool) preg_match('/^[A-Z0-9-]{2,20}$/', $code), 'department_code', 'Code may only contain letters, numbers and dashes (2–20 characters).')
                ->required('department_name', 'Name')->max('department_name', 150, 'Name')
                ->max('description', 2000, 'Description')
                ->in('head_coordinator_id', array_map(static fn ($c) => (string) $c['user_id'], $coordinators), 'Department head')
                ->required('status', 'Status')->in('status', ['active', 'inactive'], 'Status');
            if ($code !== '' && Db::value($conn, 'SELECT COUNT(*) FROM departments WHERE department_code = ? AND department_id <> ?', [$code, $id])) {
                $v->check(false, 'department_code', 'Another department already uses this code.');
            }
            if (input('department_name') !== '' && Db::value($conn, 'SELECT COUNT(*) FROM departments WHERE department_name = ? AND department_id <> ?', [input('department_name'), $id])) {
                $v->check(false, 'department_name', 'Another department already has this name.');
            }

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $id;
            } else {
                $params = [$code, input('department_name'), input('description') ?: null, input_int('head_coordinator_id') ?: null, input('status')];
                if ($id) {
                    Db::exec($conn, 'UPDATE departments SET department_code = ?, department_name = ?, description = ?, head_coordinator_id = ?, status = ? WHERE department_id = ?', array_merge($params, [$id]));
                    AuditLog::record($conn, 'department_updated', 'department', $id, "Department $code updated");
                    Flash::success('Department saved.');
                } else {
                    $id = Db::insert($conn, 'INSERT INTO departments (department_code, department_name, description, head_coordinator_id, status) VALUES (?, ?, ?, ?, ?)', $params);
                    AuditLog::record($conn, 'department_created', 'department', $id, "Department $code created");
                    Flash::success('Department ' . input('department_name') . ' created.');
                }
                if (input_int('head_coordinator_id')) {
                    Notifier::send($conn, input_int('head_coordinator_id'), 'Department head', 'You are the head of ' . input('department_name') . '. You can manage all of its courses.', 'coordinator/courses.php');
                }
                redirect('admin/departments.php');
            }
        } elseif ($action === 'delete') {
            $id = input_int('department_id');
            $dept = Db::one($conn, 'SELECT department_code, department_name FROM departments WHERE department_id = ?', [$id]);
            if (!$dept) {
                throw new RuntimeException('Department not found.');
            }
            $courseCount = (int) Db::value($conn, 'SELECT COUNT(*) FROM courses WHERE department_id = ?', [$id]);
            if ($courseCount > 0) {
                throw new RuntimeException("{$dept['department_name']} still has $courseCount course(s). Move them to another department or mark the department inactive instead.");
            }
            Db::exec($conn, 'DELETE FROM departments WHERE department_id = ?', [$id]);
            AuditLog::record($conn, 'department_deleted', 'department', $id, "Department {$dept['department_code']} deleted");
            Flash::success("Department {$dept['department_name']} deleted.");
            redirect('admin/departments.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect('admin/departments.php');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect('admin/departments.php');
    }
}

$departments = Db::all(
    $conn,
    "SELECT d.*, u.fullname AS head_name,
            (SELECT COUNT(*) FROM courses c WHERE c.department_id = d.department_id) AS courses,
            (SELECT COUNT(*) FROM teachers t JOIN user_accounts tu ON tu.user_id = t.teacher_id
              WHERE t.department_id = d.department_id AND tu.status = 'active') AS teachers
       FROM departments d
       LEFT JOIN user_accounts u ON u.user_id = d.head_coordinator_id
      ORDER BY d.department_name"
);

// Form values: POST after a validation error, the department being edited, or defaults.
$editing = $editId ? Db::one($conn, 'SELECT * FROM departments WHERE department_id = ?', [$editId]) : null;
$form = $errors ? array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST) : ($editing ?? ['status' => 'active']);
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Departments';
$pageSubtitle = 'Academic departments and their heads';
require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-sitemap"></i> Departments</h2>
        <a class="btn btn-primary btn-sm" href="#department-form"><i class="fa-solid fa-plus"></i> New department</a>
    </div>
    <?php if (!$departments): ?>
        <div class="empty-state"><i class="fa-solid fa-sitemap"></i><h3>No departments yet</h3><p>Create the first department below.</p></div>
    <?php else: ?>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Department</th><th>Head</th><th>Courses</th><th>Teachers</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($departments as $d): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><?= e($d['department_code']) ?> — <?= e($d['department_name']) ?></div>
                                <?php if ($d['description']): ?><div class="cell-sub"><?= e(mb_strimwidth($d['description'], 0, 110, '…')) ?></div><?php endif; ?>
                            </td>
                            <td><?= e($d['head_name'] ?? '—') ?></td>
                            <td><a href="<?= e(url('admin/courses.php', ['department_id' => (int) $d['department_id']])) ?>"><?= (int) $d['courses'] ?></a></td>
                            <td><?= (int) $d['teachers'] ?></td>
                            <td><?= status_badge($d['status']) ?></td>
                            <td class="actions">
                                <div class="action-group">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/departments.php', ['edit' => (int) $d['department_id']])) ?>#department-form"><i class="fa-solid fa-pen"></i> Edit</a>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="department_id" value="<?= (int) $d['department_id'] ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete <?= e($d['department_name']) ?>? This cannot be undone." <?= $d['courses'] ? 'disabled title="Has courses — mark inactive instead"' : '' ?>><i class="fa-solid fa-trash"></i> Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-4" id="department-form">
    <div class="card-header">
        <h2><i class="fa-solid fa-<?= $editing ? 'pen' : 'plus' ?>"></i> <?= $editing ? 'Edit ' . e($editing['department_name']) : 'New department' ?></h2>
        <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/departments.php')) ?>">Cancel editing</a><?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/departments.php')) ?>" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="department_id" value="<?= (int) ($editing['department_id'] ?? 0) ?>">
            <div class="form-field<?= $hasError('department_code') ?>">
                <label for="department_code">Code <span class="req">*</span></label>
                <input type="text" id="department_code" name="department_code" class="form-control" maxlength="20" value="<?= e($form['department_code'] ?? '') ?>" placeholder="e.g. COMP" required>
                <?= $fieldError('department_code') ?>
            </div>
            <div class="form-field<?= $hasError('department_name') ?>">
                <label for="department_name">Name <span class="req">*</span></label>
                <input type="text" id="department_name" name="department_name" class="form-control" maxlength="150" value="<?= e($form['department_name'] ?? '') ?>" required>
                <?= $fieldError('department_name') ?>
            </div>
            <div class="form-field<?= $hasError('head_coordinator_id') ?>">
                <label for="head_coordinator_id">Department head</label>
                <select id="head_coordinator_id" name="head_coordinator_id" class="form-control">
                    <option value="">No head assigned</option>
                    <?php foreach ($coordinators as $c): ?>
                        <option value="<?= (int) $c['user_id'] ?>" <?= (string) ($form['head_coordinator_id'] ?? '') === (string) $c['user_id'] ? 'selected' : '' ?>><?= e($c['fullname']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('head_coordinator_id') ?>
            </div>
            <div class="form-field<?= $hasError('status') ?>">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <?php foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= ($form['status'] ?? 'active') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('status') ?>
            </div>
            <div class="form-field span-2<?= $hasError('description') ?>">
                <label for="description">Description</label>
                <textarea id="description" name="description" class="form-control" rows="3" maxlength="2000"><?= e($form['description'] ?? '') ?></textarea>
                <?= $fieldError('description') ?>
            </div>
            <div class="form-actions span-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $editing ? 'Save changes' : 'Create department' ?></button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
