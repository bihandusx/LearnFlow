<?php
/**
 * Courses (Registrar / Super Admin).
 *
 * Course catalogue with department, fee, batches, coordinators and current
 * enrolments. A course can be deleted (POST only) while it has no batches;
 * once it has been run it should be archived by setting its status to
 * inactive / completed so enrolment and payment history stays intact.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

if (is_post()) {
    try {
        if (input('action') === 'delete') {
            $id = input_int('course_id');
            $course = Db::one($conn, 'SELECT course_code, course_name FROM courses WHERE course_id = ?', [$id]);
            if (!$course) {
                throw new RuntimeException('Course not found.');
            }
            $batchCount = (int) Db::value($conn, 'SELECT COUNT(*) FROM batches WHERE course_id = ?', [$id]);
            if ($batchCount > 0) {
                throw new RuntimeException("{$course['course_code']} has $batchCount batch(es) and cannot be deleted. Set its status to Inactive or Completed to archive it.");
            }
            try {
                Db::exec($conn, 'DELETE FROM courses WHERE course_id = ?', [$id]);
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1451) {
                    throw new RuntimeException("{$course['course_code']} already has modules or other academic records. Archive it by setting its status to Inactive instead.");
                }
                throw $e;
            }
            AuditLog::record($conn, 'course_deleted', 'course', $id, "Course {$course['course_code']} deleted");
            Flash::success("Course {$course['course_code']} — {$course['course_name']} deleted.");
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    }
    back('admin/courses.php');
}

$q = mb_substr(input('q'), 0, 100);
$departmentId = input_int('department_id');
$status = array_key_exists(input('status'), AdminRepository::COURSE_STATUSES) ? input('status') : '';

$where = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(c.course_code LIKE ? OR c.course_name LIKE ?)';
    array_push($params, "%$q%", "%$q%");
}
if ($departmentId) {
    $where[] = 'c.department_id = ?';
    $params[] = $departmentId;
}
if ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
}
$whereSql = implode(' AND ', $where);

$courses = Db::all(
    $conn,
    "SELECT c.course_id, c.course_code, c.course_name, c.course_fee, c.duration_weeks, c.status,
            d.department_name, s.subject_name,
            (SELECT COUNT(*) FROM batches b WHERE b.course_id = c.course_id) AS batches,
            (SELECT COUNT(*) FROM batches b WHERE b.course_id = c.course_id AND b.status IN ('planned', 'active')) AS open_batches,
            (SELECT COUNT(*) FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
              WHERE b.course_id = c.course_id AND e.enrollment_status IN ('Pending', 'Active')) AS students,
            (SELECT GROUP_CONCAT(CONCAT(u.fullname, IF(a.is_lead, ' (lead)', '')) ORDER BY a.is_lead DESC, u.fullname SEPARATOR ', ')
               FROM course_coordinator_assignments a JOIN user_accounts u ON u.user_id = a.coordinator_id
              WHERE a.course_id = c.course_id) AS coordinators
       FROM courses c
       LEFT JOIN departments d ON d.department_id = c.department_id
       LEFT JOIN subjects s ON s.subject_id = c.subject_id
      WHERE $whereSql
      ORDER BY c.course_code",
    $params
);
$departments = AdminRepository::departments($conn, false);
$statusCounts = array_column(Db::all($conn, 'SELECT status, COUNT(*) AS n FROM courses GROUP BY status'), 'n', 'status');

$pageTitle = 'Courses';
$pageSubtitle = 'Course catalogue, fees and coordinators';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Active</div><div class="stat-value"><?= (int) ($statusCounts['active'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-pen-ruler"></i></span>
        <div class="stat-body"><div class="stat-label">Draft</div><div class="stat-value"><?= (int) ($statusCounts['draft'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-box-archive"></i></span>
        <div class="stat-body"><div class="stat-label">Inactive / completed</div><div class="stat-value"><?= (int) ($statusCounts['inactive'] ?? 0) + (int) ($statusCounts['completed'] ?? 0) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-book-open"></i> All courses</h2>
        <a class="btn btn-primary btn-sm" href="<?= e(url('admin/add_course.php')) ?>"><i class="fa-solid fa-plus"></i> Add course</a>
    </div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <div class="search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Code or name" aria-label="Search courses">
                </div>
                <select name="department_id" aria-label="Department">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['department_id'] ?>" <?= $departmentId === (int) $d['department_id'] ? 'selected' : '' ?>><?= e($d['department_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach (AdminRepository::COURSE_STATUSES as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <?php if ($q !== '' || $departmentId || $status !== ''): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/courses.php')) ?>">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!$courses): ?>
            <div class="empty-state"><i class="fa-solid fa-book"></i><h3>No courses found</h3><p>Try another filter or add a course.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Course</th><th>Department</th><th>Fee</th><th>Batches</th><th>Students</th><th>Coordinators</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($courses as $c): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><?= e($c['course_code']) ?></div>
                                <div class="cell-sub"><?= e($c['course_name']) ?><?= $c['duration_weeks'] ? ' · ' . (int) $c['duration_weeks'] . ' weeks' : '' ?></div>
                            </td>
                            <td><?= e($c['department_name'] ?? '—') ?><?php if ($c['subject_name']): ?><span class="cell-sub"><?= e($c['subject_name']) ?></span><?php endif; ?></td>
                            <td class="nowrap"><?= e(money($c['course_fee'])) ?></td>
                            <td><?= (int) $c['batches'] ?><span class="cell-sub"><?= (int) $c['open_batches'] ?> open</span></td>
                            <td><?= (int) $c['students'] ?></td>
                            <td><?= $c['coordinators'] ? e($c['coordinators']) : '<span class="text-muted">None</span>' ?></td>
                            <td><?= status_badge($c['status']) ?></td>
                            <td class="actions">
                                <div class="action-group">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/edit_course.php', ['id' => (int) $c['course_id']])) ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="course_id" value="<?= (int) $c['course_id'] ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete <?= e($c['course_code']) ?>? This cannot be undone." <?= $c['batches'] ? 'disabled title="Has batches — archive instead"' : '' ?>><i class="fa-solid fa-trash"></i> Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
