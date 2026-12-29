<?php
/**
 * Parents (Registrar / Super Admin).
 *
 * Lists parent accounts with the children linked to them (parent_student).
 * Parents normally request links themselves and the registrar approves them
 * in the Approval Queue; this page lets the registrar link a parent manually
 * after verifying them in person (any matching pending request is closed as
 * approved) and unlink a child. Parent accounts can be suspended/re-activated.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'link') {
            $parentId = input_int('parent_id');
            $regNo = strtoupper(input('registration_no'));
            $v = (new Validator($_POST))
                ->required('parent_id', 'Parent')
                ->required('registration_no', 'Registration number')
                ->required('relationship_type', 'Relationship')->in('relationship_type', RegistrationService::RELATIONSHIPS, 'Relationship');
            $parent = Db::value($conn, "SELECT fullname FROM user_accounts WHERE user_id = ? AND role = 'Parent'", [$parentId]);
            $student = $regNo !== '' ? Db::one($conn, 'SELECT s.student_id, u.fullname FROM students s JOIN user_accounts u ON u.user_id = s.student_id WHERE s.registration_no = ?', [$regNo]) : null;
            $v->check($parentId === 0 || (bool) $parent, 'parent_id', 'Choose a parent from the list.');
            $v->check($regNo === '' || (bool) $student, 'registration_no', 'No student has this registration number.');
            if ($parent && $student && ParentRepository::isLinked($conn, $parentId, (int) $student['student_id'])) {
                $v->check(false, 'registration_no', "$parent is already linked to {$student['fullname']}.");
            }

            if (!$v->fails()) {
                Db::transaction($conn, function () use ($conn, $parentId, $student, $regNo) {
                    Db::exec(
                        $conn,
                        'INSERT INTO parent_student (parent_id, student_id, relationship_type) VALUES (?, ?, ?)',
                        [$parentId, (int) $student['student_id'], input('relationship_type')]
                    );
                    Db::exec(
                        $conn,
                        "UPDATE parent_link_requests
                            SET status = 'approved', review_note = 'Linked manually by the registrar', reviewed_by_admin_id = ?, reviewed_at = NOW()
                          WHERE parent_id = ? AND registration_no = ? AND status = 'pending'",
                        [Auth::id(), $parentId, $regNo]
                    );
                });
                AuditLog::record($conn, 'parent_linked', 'parent', $parentId, "Parent manually linked to $regNo");
                Notifier::send($conn, $parentId, 'Child linked to your account', "You can now follow {$student['fullname']} ($regNo) in your parent portal.", 'parent/dashboard.php');
                Flash::success("$parent is now linked to {$student['fullname']}.");
                redirect('admin/parents.php');
            }
            $errors = $v->errors();
        } elseif ($action === 'unlink') {
            $parentId = input_int('parent_id');
            $studentId = input_int('student_id');
            $link = Db::one(
                $conn,
                'SELECT pu.fullname AS parent_name, su.fullname AS student_name, s.registration_no
                   FROM parent_student ps
                   JOIN user_accounts pu ON pu.user_id = ps.parent_id
                   JOIN user_accounts su ON su.user_id = ps.student_id
                   JOIN students s ON s.student_id = ps.student_id
                  WHERE ps.parent_id = ? AND ps.student_id = ?',
                [$parentId, $studentId]
            );
            if (!$link) {
                throw new RuntimeException('That link no longer exists.');
            }
            Db::exec($conn, 'DELETE FROM parent_student WHERE parent_id = ? AND student_id = ?', [$parentId, $studentId]);
            AuditLog::record($conn, 'parent_unlinked', 'parent', $parentId, "Parent unlinked from {$link['registration_no']}");
            Notifier::send($conn, $parentId, 'Child unlinked', "{$link['student_name']} is no longer linked to your account. Contact the institute office if this is unexpected.", 'parent/children.php');
            Flash::success("{$link['parent_name']} was unlinked from {$link['student_name']}.");
            redirect('admin/parents.php');
        } elseif ($action === 'status') {
            $user = AdminRepository::setStatus($conn, input_int('user_id'), 'Parent', input('status'));
            Flash::success($user['fullname'] . (input('status') === 'suspended' ? ' was suspended.' : ' was re-activated.'));
            back('admin/parents.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        back('admin/parents.php');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        back('admin/parents.php');
    }
}

$q = mb_substr(input('q'), 0, 100);
$where = "u.role = 'Parent'";
$params = [];
if ($q !== '') {
    $where .= ' AND (u.fullname LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $params = ["%$q%", "%$q%", "%$q%"];
}
$total = (int) Db::value($conn, "SELECT COUNT(*) FROM user_accounts u WHERE $where", $params);
$pager = AdminRepository::paginate($total, input_int('page', 1), 20);

$parents = Db::all(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.status, u.created_at,
            (SELECT COUNT(*) FROM parent_link_requests r WHERE r.parent_id = u.user_id AND r.status = 'pending') AS pending_requests
       FROM user_accounts u
      WHERE $where
      ORDER BY u.fullname
      LIMIT ? OFFSET ?",
    array_merge($params, [$pager['perPage'], $pager['offset']])
);

// Children of the parents on this page, grouped by parent.
$children = [];
if ($parents) {
    $ids = array_map(static fn ($p) => (int) $p['user_id'], $parents);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    foreach (Db::all(
        $conn,
        "SELECT ps.parent_id, ps.student_id, ps.relationship_type, u.fullname, s.registration_no
           FROM parent_student ps
           JOIN user_accounts u ON u.user_id = ps.student_id
           JOIN students s ON s.student_id = ps.student_id
          WHERE ps.parent_id IN ($placeholders)
          ORDER BY u.fullname",
        $ids
    ) as $row) {
        $children[(int) $row['parent_id']][] = $row;
    }
}

$allParents = Db::all($conn, "SELECT user_id, fullname, email FROM user_accounts WHERE role = 'Parent' AND status = 'active' ORDER BY fullname");
$summary = Db::one(
    $conn,
    "SELECT (SELECT COUNT(*) FROM user_accounts WHERE role = 'Parent') AS parents,
            (SELECT COUNT(*) FROM parent_student) AS links,
            (SELECT COUNT(*) FROM students s JOIN user_accounts u ON u.user_id = s.student_id
              WHERE u.status = 'active' AND NOT EXISTS (SELECT 1 FROM parent_student ps WHERE ps.student_id = s.student_id)) AS unlinked_students,
            (SELECT COUNT(*) FROM parent_link_requests WHERE status = 'pending') AS pending"
);
$pendingRequests = (int) $summary['pending'];

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Parents';
$pageSubtitle = 'Parent accounts and parent–student links';
require '../includes/layout_top.php';
?>
<?php if ($pendingRequests): ?>
    <div class="alert alert-warning mb-2">
        <i class="fa-solid fa-link"></i>
        <span><?= $pendingRequests ?> parent link request(s) are waiting for verification. <a href="<?= e(url('admin/approvals.php', ['tab' => 'links'])) ?>">Review them in the Approval Queue</a>.</span>
    </div>
<?php endif; ?>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-link"></i> Link a child manually</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid cols-1" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="link">
                <div class="form-field<?= $hasError('parent_id') ?>">
                    <label for="parent_id">Parent</label>
                    <select id="parent_id" name="parent_id" class="form-control" required>
                        <option value="">Choose a parent</option>
                        <?php foreach ($allParents as $p): ?>
                            <option value="<?= (int) $p['user_id'] ?>" <?= input('parent_id') === (string) $p['user_id'] ? 'selected' : '' ?>><?= e($p['fullname'] . ' — ' . $p['email']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('parent_id') ?>
                </div>
                <div class="form-field<?= $hasError('registration_no') ?>">
                    <label for="registration_no">Student registration number</label>
                    <input type="text" id="registration_no" name="registration_no" class="form-control" maxlength="60" value="<?= old('registration_no') ?>" placeholder="LF-STU-0001" required>
                    <?= $fieldError('registration_no') ?>
                </div>
                <div class="form-field<?= $hasError('relationship_type') ?>">
                    <label for="relationship_type">Relationship</label>
                    <select id="relationship_type" name="relationship_type" class="form-control">
                        <?php foreach (RegistrationService::RELATIONSHIPS as $rel): ?>
                            <option value="<?= e($rel) ?>" <?= input('relationship_type') === $rel ? 'selected' : '' ?>><?= e($rel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('relationship_type') ?>
                </div>
                <p class="field-hint"><i class="fa-solid fa-shield-halved"></i> Only link after verifying the parent's identity. Linked parents can see the child's grades, attendance and payments.</p>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-link"></i> Link</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-chart-simple"></i> Summary</h2></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Parent accounts</dt><dd><?= (int) $summary['parents'] ?></dd>
                <dt>Parent–student links</dt><dd><?= (int) $summary['links'] ?></dd>
                <dt>Active students without a parent</dt><dd><?= (int) $summary['unlinked_students'] ?></dd>
                <dt>Pending link requests</dt><dd><?= $pendingRequests ?></dd>
            </dl>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-people-roof"></i> All parents</h2></div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <div class="search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or phone" aria-label="Search parents">
                </div>
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Search</button>
                <?php if ($q !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/parents.php')) ?>">Clear</a><?php endif; ?>
            </form>
        </div>

        <?php if (!$parents): ?>
            <div class="empty-state"><i class="fa-solid fa-people-roof"></i><h3>No parents found</h3></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Parent</th><th>Linked children</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($parents as $p): ?>
                        <?php $pid = (int) $p['user_id']; ?>
                        <tr>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar"><?= e(initials($p['fullname'])) ?></span>
                                    <div>
                                        <div class="cell-main"><?= e($p['fullname']) ?></div>
                                        <div class="cell-sub"><?= e($p['email']) ?><?= $p['phone'] ? ' · ' . e($p['phone']) : '' ?></div>
                                        <?php if ($p['pending_requests']): ?><div class="cell-sub text-warning"><?= (int) $p['pending_requests'] ?> pending request(s)</div><?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if (empty($children[$pid])): ?>
                                    <span class="text-muted">No linked children</span>
                                <?php else: ?>
                                    <?php foreach ($children[$pid] as $child): ?>
                                        <form method="post" class="inline-form mb-1">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="unlink">
                                            <input type="hidden" name="parent_id" value="<?= $pid ?>">
                                            <input type="hidden" name="student_id" value="<?= (int) $child['student_id'] ?>">
                                            <span class="chip"><?= e($child['fullname']) ?> · <?= e($child['registration_no']) ?> · <?= e($child['relationship_type']) ?></span>
                                            <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Unlink <?= e($child['fullname']) ?> from <?= e($p['fullname']) ?>? The parent will lose access to this child's records." aria-label="Unlink"><i class="fa-solid fa-link-slash"></i></button>
                                        </form>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($p['status']) ?></td>
                            <td class="actions">
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="user_id" value="<?= $pid ?>">
                                    <?php if ($p['status'] === 'active'): ?>
                                        <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend <?= e($p['fullname']) ?>?"><i class="fa-solid fa-user-lock"></i> Suspend</button>
                                    <?php else: ?>
                                        <button type="submit" name="status" value="active" class="btn btn-success btn-sm"><i class="fa-solid fa-user-check"></i> Activate</button>
                                    <?php endif; ?>
                                </form>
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
