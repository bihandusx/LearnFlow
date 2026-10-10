<?php
/**
 * Students (Registrar / Super Admin).
 *
 * Searchable list of student accounts (name, email, registration number),
 * filterable by account status and by the course a student is enrolled in.
 * Suspending a student signs them out immediately (Auth::boot re-checks the
 * status on every request); re-activating restores access.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

if (is_post()) {
    try {
        if (input('action') === 'status') {
            $user = AdminRepository::setStatus($conn, input_int('user_id'), 'Student', input('status'));
            Flash::success($user['fullname'] . (input('status') === 'suspended' ? ' was suspended.' : ' was re-activated.'));
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    }
    back('admin/students.php');
}

// ---- Filters ----
$q = mb_substr(input('q'), 0, 100);
$status = in_array(input('status'), ['active', 'suspended', 'inactive'], true) ? input('status') : '';
$courseId = input_int('course_id');

$where = ["u.role = 'Student'"];
$params = [];
if ($q !== '') {
    $where[] = '(u.fullname LIKE ? OR u.email LIKE ? OR s.registration_no LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($status !== '') {
    $where[] = 'u.status = ?';
    $params[] = $status;
}
if ($courseId) {
    $where[] = 'EXISTS (SELECT 1 FROM enrollments e2 JOIN batches b2 ON b2.batch_id = e2.batch_id WHERE e2.student_id = u.user_id AND b2.course_id = ?)';
    $params[] = $courseId;
}
$whereSql = implode(' AND ', $where);

$total = (int) Db::value($conn, "SELECT COUNT(*) FROM user_accounts u JOIN students s ON s.student_id = u.user_id WHERE $whereSql", $params);
$pager = AdminRepository::paginate($total, input_int('page', 1), 20);

$students = Db::all(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.status, u.created_at, u.last_login_at, s.registration_no,
            GROUP_CONCAT(DISTINCT c.course_code ORDER BY c.course_code SEPARATOR ', ') AS courses
       FROM user_accounts u
       JOIN students s ON s.student_id = u.user_id
       LEFT JOIN enrollments e ON e.student_id = u.user_id AND e.enrollment_status IN ('Pending', 'Active')
       LEFT JOIN batches b ON b.batch_id = e.batch_id
       LEFT JOIN courses c ON c.course_id = b.course_id
      WHERE $whereSql
      GROUP BY u.user_id, s.registration_no
      ORDER BY u.created_at DESC, u.user_id DESC
      LIMIT ? OFFSET ?",
    array_merge($params, [$pager['perPage'], $pager['offset']])
);

$counts = Db::one(
    $conn,
    "SELECT SUM(status = 'active') AS active, SUM(status = 'suspended') AS suspended,
            SUM(created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS this_month
       FROM user_accounts WHERE role = 'Student'"
);
$courses = Db::all($conn, 'SELECT course_id, course_code, course_name FROM courses ORDER BY course_name');

$pageTitle = 'Students';
$pageSubtitle = 'Student accounts, registration numbers and enrolments';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Active</div><div class="stat-value"><?= (int) $counts['active'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-lock"></i></span>
        <div class="stat-body"><div class="stat-label">Suspended</div><div class="stat-value"><?= (int) $counts['suspended'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-user-plus"></i></span>
        <div class="stat-body"><div class="stat-label">Joined this month</div><div class="stat-value"><?= (int) $counts['this_month'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-user-graduate"></i> All students</h2>
        <a class="btn btn-primary btn-sm" href="<?= e(url('admin/add_student.php')) ?>"><i class="fa-solid fa-user-plus"></i> Add student</a>
    </div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <div class="search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or reg. no" aria-label="Search students">
                </div>
                <select name="status" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach (['active' => 'Active', 'suspended' => 'Suspended', 'inactive' => 'Inactive'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="course_id" aria-label="Course">
                    <option value="">All courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $courseId === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' — ' . $c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <?php if ($q !== '' || $status !== '' || $courseId): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/students.php')) ?>">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!$students): ?>
            <div class="empty-state">
                <i class="fa-solid fa-user-graduate"></i>
                <h3>No students found</h3>
                <p>Try a different search or add a student account.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Student</th><th>Reg. no</th><th>Current courses</th><th>Last sign-in</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar"><?= e(initials($s['fullname'])) ?></span>
                                    <div>
                                        <div class="cell-main"><?= e($s['fullname']) ?></div>
                                        <div class="cell-sub"><?= e($s['email']) ?><?= $s['phone'] ? ' · ' . e($s['phone']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($s['registration_no']) ?></td>
                            <td><?= $s['courses'] ? e($s['courses']) : '<span class="text-muted">Not enrolled</span>' ?></td>
                            <td><?= $s['last_login_at'] ? e(time_ago($s['last_login_at'])) : '<span class="text-muted">Never</span>' ?></td>
                            <td><?= status_badge($s['status']) ?></td>
                            <td class="actions">
                                <div class="action-group">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/edit_student.php', ['id' => (int) $s['user_id']])) ?>"><i class="fa-solid fa-pen"></i> View / edit</a>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="status">
                                        <input type="hidden" name="user_id" value="<?= (int) $s['user_id'] ?>">
                                        <?php if ($s['status'] === 'active'): ?>
                                            <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend <?= e($s['fullname']) ?>? They will be signed out and cannot log in until re-activated."><i class="fa-solid fa-user-lock"></i> Suspend</button>
                                        <?php else: ?>
                                            <button type="submit" name="status" value="active" class="btn btn-success btn-sm" data-confirm="Re-activate <?= e($s['fullname']) ?>?"><i class="fa-solid fa-user-check"></i> Activate</button>
                                        <?php endif; ?>
                                    </form>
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
