<?php
/**
 * Academic coordinators (Registrar / Super Admin).
 *
 *  - Create a coordinator: privileged accounts can only be inserted through
 *    sp_create_privileged_user; a temporary password is shown once.
 *  - Assign / unassign courses (course_coordinator_assignments). Marking an
 *    assignment as "lead" also sets courses.coordinator_id; a course has at
 *    most one lead coordinator.
 *  - Department heads are chosen on the Departments page.
 *  - Suspend / re-activate accounts.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'create') {
            $departmentIds = array_map('strval', array_column(AdminRepository::departments($conn, false), 'department_id'));
            $v = (new Validator($_POST))
                ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
                ->required('email', 'Email address')->email('email')
                ->phone('phone')
                ->in('department_id', $departmentIds, 'Department')
                ->max('designation', 100, 'Designation');
            if (input('email') !== '' && AdminRepository::emailTaken($conn, input('email'))) {
                $v->check(false, 'email', 'An account with this email already exists.');
            }

            if (!$v->fails()) {
                $result = Db::transaction($conn, function () use ($conn) {
                    $result = AdminRepository::createPrivilegedUser($conn, input('fullname'), input('email'), 'AcademicCoordinator', input('phone'));
                    Db::exec(
                        $conn,
                        'UPDATE course_coordinators SET department_id = ?, designation = ? WHERE coordinator_id = ?',
                        [input_int('department_id') ?: null, input('designation') ?: null, $result['user_id']]
                    );
                    AuditLog::record($conn, 'coordinator_created', 'coordinator', $result['user_id'], 'Coordinator account created for ' . strtolower(input('email')));
                    return $result;
                });
                Flash::success('Coordinator account created for ' . input('fullname') . '. Assign courses below.');
                Flash::warning('Temporary password for ' . strtolower(input('email')) . ': ' . $result['password'] . ' — share it securely now; it will not be shown again.');
                redirect('admin/coordinators.php');
            }
            $errors = $v->errors();
        } elseif ($action === 'assign') {
            $coordinatorId = input_int('coordinator_id');
            $courseId = input_int('course_id');
            $isLead = input('is_lead') === '1';
            $coordinator = Db::value($conn, "SELECT fullname FROM user_accounts WHERE user_id = ? AND role = 'AcademicCoordinator' AND status = 'active'", [$coordinatorId]);
            $course = Db::one($conn, 'SELECT course_code, course_name FROM courses WHERE course_id = ?', [$courseId]);
            if (!$coordinator || !$course) {
                throw new RuntimeException('Choose an active coordinator and a course.');
            }
            $existing = Db::one($conn, 'SELECT is_lead FROM course_coordinator_assignments WHERE course_id = ? AND coordinator_id = ?', [$courseId, $coordinatorId]);
            if ($existing && ($existing['is_lead'] || !$isLead)) {
                throw new RuntimeException("$coordinator is already assigned to {$course['course_code']}.");
            }

            Db::transaction($conn, function () use ($conn, $coordinatorId, $courseId, $isLead, $existing) {
                if ($isLead) {
                    Db::exec($conn, 'UPDATE course_coordinator_assignments SET is_lead = 0 WHERE course_id = ?', [$courseId]);
                    Db::exec($conn, 'UPDATE courses SET coordinator_id = ? WHERE course_id = ?', [$coordinatorId, $courseId]);
                }
                if ($existing) {
                    // Promote an existing co-coordinator to lead.
                    Db::exec($conn, 'UPDATE course_coordinator_assignments SET is_lead = 1 WHERE course_id = ? AND coordinator_id = ?', [$courseId, $coordinatorId]);
                } else {
                    Db::exec($conn, 'INSERT INTO course_coordinator_assignments (course_id, coordinator_id, is_lead) VALUES (?, ?, ?)', [$courseId, $coordinatorId, $isLead ? 1 : 0]);
                }
            });
            AuditLog::record($conn, 'coordinator_assigned', 'course', $courseId, "$coordinator assigned to {$course['course_code']}" . ($isLead ? ' as lead' : ''));
            Notifier::send($conn, $coordinatorId, 'New course assignment', 'You were assigned to ' . $course['course_code'] . ' — ' . $course['course_name'] . ($isLead ? ' as lead coordinator.' : '.'), 'coordinator/courses.php');
            Flash::success("$coordinator now coordinates {$course['course_code']}" . ($isLead ? ' (lead).' : '.'));
            redirect('admin/coordinators.php');
        } elseif ($action === 'unassign') {
            $coordinatorId = input_int('coordinator_id');
            $courseId = input_int('course_id');
            $row = Db::one(
                $conn,
                'SELECT a.is_lead, c.course_code, u.fullname
                   FROM course_coordinator_assignments a
                   JOIN courses c ON c.course_id = a.course_id
                   JOIN user_accounts u ON u.user_id = a.coordinator_id
                  WHERE a.course_id = ? AND a.coordinator_id = ?',
                [$courseId, $coordinatorId]
            );
            if (!$row) {
                throw new RuntimeException('That assignment no longer exists.');
            }
            Db::transaction($conn, function () use ($conn, $coordinatorId, $courseId) {
                Db::exec($conn, 'DELETE FROM course_coordinator_assignments WHERE course_id = ? AND coordinator_id = ?', [$courseId, $coordinatorId]);
                Db::exec($conn, 'UPDATE courses SET coordinator_id = NULL WHERE course_id = ? AND coordinator_id = ?', [$courseId, $coordinatorId]);
            });
            AuditLog::record($conn, 'coordinator_unassigned', 'course', $courseId, "{$row['fullname']} removed from {$row['course_code']}");
            Flash::success("{$row['fullname']} no longer coordinates {$row['course_code']}." . ($row['is_lead'] ? ' The course now has no lead coordinator.' : ''));
            redirect('admin/coordinators.php');
        } elseif ($action === 'status') {
            $user = AdminRepository::setStatus($conn, input_int('user_id'), 'AcademicCoordinator', input('status'));
            Flash::success($user['fullname'] . (input('status') === 'suspended' ? ' was suspended.' : ' was re-activated.'));
            redirect('admin/coordinators.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect('admin/coordinators.php');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect('admin/coordinators.php');
    }
}

$coordinators = Db::all(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.status, u.last_login_at, cc.designation, d.department_name,
            (SELECT GROUP_CONCAT(CONCAT(c.course_code, IF(a.is_lead, ' (lead)', '')) ORDER BY c.course_code SEPARATOR '||')
               FROM course_coordinator_assignments a JOIN courses c ON c.course_id = a.course_id
              WHERE a.coordinator_id = u.user_id) AS courses,
            (SELECT GROUP_CONCAT(hd.department_code ORDER BY hd.department_code SEPARATOR ', ')
               FROM departments hd WHERE hd.head_coordinator_id = u.user_id) AS heads
       FROM user_accounts u
       JOIN course_coordinators cc ON cc.coordinator_id = u.user_id
       LEFT JOIN departments d ON d.department_id = cc.department_id
      WHERE u.role = 'AcademicCoordinator'
      ORDER BY u.fullname"
);
$assignments = Db::all(
    $conn,
    'SELECT a.course_id, a.coordinator_id, a.is_lead, a.assigned_at, c.course_code, c.course_name, u.fullname
       FROM course_coordinator_assignments a
       JOIN courses c ON c.course_id = a.course_id
       JOIN user_accounts u ON u.user_id = a.coordinator_id
      ORDER BY c.course_code, a.is_lead DESC, u.fullname'
);
$courses = Db::all($conn, "SELECT course_id, course_code, course_name FROM courses WHERE status <> 'completed' ORDER BY course_code");
$departments = AdminRepository::departments($conn);
$activeCoordinators = array_filter($coordinators, static fn ($c) => $c['status'] === 'active');

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Coordinators';
$pageSubtitle = 'Academic coordinators, course assignments and department heads';
require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-user-tie"></i> Academic coordinators</h2></div>
    <?php if (!$coordinators): ?>
        <div class="empty-state"><i class="fa-solid fa-user-tie"></i><h3>No coordinators yet</h3><p>Create the first coordinator below.</p></div>
    <?php else: ?>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Coordinator</th><th>Department</th><th>Courses</th><th>Heads</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($coordinators as $c): ?>
                        <tr>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar"><?= e(initials($c['fullname'])) ?></span>
                                    <div>
                                        <div class="cell-main"><?= e($c['fullname']) ?></div>
                                        <div class="cell-sub"><?= e($c['email']) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($c['department_name'] ?? '—') ?><?php if ($c['designation']): ?><span class="cell-sub"><?= e($c['designation']) ?></span><?php endif; ?></td>
                            <td>
                                <?php if ($c['courses']): ?>
                                    <div class="chip-list"><?php foreach (explode('||', $c['courses']) as $code): ?><span class="chip"><?= e($code) ?></span><?php endforeach; ?></div>
                                <?php else: ?>
                                    <span class="text-muted">None</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($c['heads'] ?? '—') ?></td>
                            <td><?= status_badge($c['status']) ?></td>
                            <td class="actions">
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="user_id" value="<?= (int) $c['user_id'] ?>">
                                    <?php if ($c['status'] === 'active'): ?>
                                        <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend <?= e($c['fullname']) ?>? They will be signed out immediately."><i class="fa-solid fa-user-lock"></i> Suspend</button>
                                    <?php else: ?>
                                        <button type="submit" name="status" value="active" class="btn btn-success btn-sm" data-confirm="Re-activate <?= e($c['fullname']) ?>?"><i class="fa-solid fa-user-check"></i> Activate</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-plus"></i> New coordinator</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid cols-1" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="create">
                <div class="form-field<?= $hasError('fullname') ?>">
                    <label for="fullname">Full name <span class="req">*</span></label>
                    <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= old('fullname') ?>" required>
                    <?= $fieldError('fullname') ?>
                </div>
                <div class="form-field<?= $hasError('email') ?>">
                    <label for="email">Email address <span class="req">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" maxlength="190" value="<?= old('email') ?>" required>
                    <?= $fieldError('email') ?>
                </div>
                <div class="form-field<?= $hasError('phone') ?>">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= old('phone') ?>">
                    <?= $fieldError('phone') ?>
                </div>
                <div class="form-field<?= $hasError('department_id') ?>">
                    <label for="department_id">Department</label>
                    <select id="department_id" name="department_id" class="form-control">
                        <option value="">Not assigned</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['department_id'] ?>" <?= input('department_id') === (string) $d['department_id'] ? 'selected' : '' ?>><?= e($d['department_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('department_id') ?>
                </div>
                <div class="form-field<?= $hasError('designation') ?>">
                    <label for="designation">Designation</label>
                    <input type="text" id="designation" name="designation" class="form-control" maxlength="100" value="<?= old('designation') ?>" placeholder="e.g. Programme Coordinator">
                    <?= $fieldError('designation') ?>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Create coordinator</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-link"></i> Assign a course</h2></div>
        <div class="card-body">
            <?php if (!$activeCoordinators || !$courses): ?>
                <div class="empty-state"><i class="fa-solid fa-link-slash"></i><p>You need at least one active coordinator and one course.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid cols-1">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="assign">
                    <div class="form-field">
                        <label for="assign_coordinator">Coordinator</label>
                        <select id="assign_coordinator" name="coordinator_id" class="form-control" required>
                            <?php foreach ($activeCoordinators as $c): ?>
                                <option value="<?= (int) $c['user_id'] ?>"><?= e($c['fullname']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="assign_course">Course</label>
                        <select id="assign_course" name="course_id" class="form-control" required>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?= (int) $course['course_id'] ?>"><?= e($course['course_code'] . ' — ' . $course['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <label class="check-row"><input type="checkbox" name="is_lead" value="1"> <span>Make lead coordinator (replaces the current lead)</span></label>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-link"></i> Assign</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-list-check"></i> Course assignments</h2></div>
    <?php if (!$assignments): ?>
        <div class="empty-state"><i class="fa-solid fa-inbox"></i><p>No courses are assigned to coordinators yet.</p></div>
    <?php else: ?>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Course</th><th>Coordinator</th><th>Role</th><th>Assigned</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($assignments as $a): ?>
                        <tr>
                            <td><div class="cell-main"><?= e($a['course_code']) ?></div><div class="cell-sub"><?= e($a['course_name']) ?></div></td>
                            <td><?= e($a['fullname']) ?></td>
                            <td><?= $a['is_lead'] ? status_badge('success', 'Lead') : status_badge('neutral', 'Co-coordinator') ?></td>
                            <td><?= e(format_date($a['assigned_at'])) ?></td>
                            <td class="actions">
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="unassign">
                                    <input type="hidden" name="course_id" value="<?= (int) $a['course_id'] ?>">
                                    <input type="hidden" name="coordinator_id" value="<?= (int) $a['coordinator_id'] ?>">
                                    <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Remove <?= e($a['fullname']) ?> from <?= e($a['course_code']) ?>?"><i class="fa-solid fa-link-slash"></i> Unassign</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
