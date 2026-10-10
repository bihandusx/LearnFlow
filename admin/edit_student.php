<?php
/**
 * View / edit a student (Registrar / Super Admin).
 *   GET admin/edit_student.php?id={user_id}
 *
 * POST actions (all redirect back here):
 *   save      - update account and personal details (NIC left blank = unchanged)
 *   enrol     - enrol into an open batch (Pending until the fee is paid)
 *   password  - issue a new temporary password (shown once)
 *   status    - suspend / re-activate the account
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$id = input_int('id');
$student = Db::one(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.address, u.status, u.must_change_password, u.created_at, u.last_login_at,
            s.registration_no, s.nic, s.date_of_birth, s.gender, s.guardian_name, s.guardian_phone
       FROM user_accounts u JOIN students s ON s.student_id = u.user_id
      WHERE u.user_id = ? AND u.role = 'Student'",
    [$id]
);
if (!$student) {
    abort(404, 'Student not found.');
}

$self = 'admin/edit_student.php?id=' . $id;
$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'save') {
            $v = (new Validator($_POST))
                ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
                ->required('email', 'Email address')->email('email')
                ->phone('phone')
                ->max('address', 255, 'Address')
                ->required('date_of_birth', 'Date of birth')->date('date_of_birth', 'Date of birth')
                ->in('gender', array_keys(AdminRepository::GENDERS), 'Gender')
                ->nic('nic')
                ->max('guardian_name', 150, 'Guardian name')
                ->phone('guardian_phone', 'Guardian phone');
            $v->check(input('date_of_birth') === '' || input('date_of_birth') < date('Y-m-d'), 'date_of_birth', 'Date of birth must be in the past.');
            if (input('email') !== '' && AdminRepository::emailTaken($conn, input('email'), $id)) {
                $v->check(false, 'email', 'An account with this email already exists.');
            }
            $nic = strtoupper(input('nic'));
            if ($nic !== '' && Db::value($conn, 'SELECT COUNT(*) FROM students WHERE nic_hash = ? AND student_id <> ?', [Crypto::blindIndex($nic), $id])) {
                $v->check(false, 'nic', 'Another student is already registered with this NIC.');
            }

            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                Db::transaction($conn, function () use ($conn, $id, $nic) {
                    Db::exec(
                        $conn,
                        'UPDATE user_accounts SET fullname = ?, email = ?, phone = ?, address = ? WHERE user_id = ?',
                        [input('fullname'), strtolower(input('email')), input('phone') ?: null, input('address') ?: null, $id]
                    );
                    Db::exec(
                        $conn,
                        'UPDATE students SET date_of_birth = ?, gender = ?, guardian_name = ?, guardian_phone = ? WHERE student_id = ?',
                        [input('date_of_birth'), input('gender') ?: null, input('guardian_name') ?: null, input('guardian_phone') ?: null, $id]
                    );
                    if ($nic !== '') {
                        Db::exec($conn, 'UPDATE students SET nic = ?, nic_hash = ? WHERE student_id = ?', [Crypto::encrypt($nic), Crypto::blindIndex($nic), $id]);
                    }
                });
                AuditLog::record($conn, 'student_updated', 'student', $id, 'Student details updated for ' . $student['registration_no']);
                Flash::success('Student details saved.');
                redirect($self);
            }
        } elseif ($action === 'enrol') {
            Db::transaction($conn, fn () => AdminRepository::enrol($conn, $id, input_int('batch_id')));
            Flash::success('Student enrolled. The enrolment becomes active once the course fee is paid.');
            redirect($self);
        } elseif ($action === 'password') {
            $password = AdminRepository::resetPassword($conn, $id, 'Student');
            Flash::warning('New temporary password for ' . $student['email'] . ': ' . $password . ' — share it securely now; it will not be shown again.');
            redirect($self);
        } elseif ($action === 'status') {
            AdminRepository::setStatus($conn, $id, 'Student', input('status'));
            Flash::success(input('status') === 'suspended' ? 'Student suspended.' : 'Student re-activated.');
            redirect($self);
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect($self);
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect($self);
    }
}

$enrolments = Db::all(
    $conn,
    "SELECT e.enrollment_id, e.enrollment_date, e.enrollment_status, b.batch_name, c.course_code, c.course_name,
            o.course_fee, o.amount_paid, o.outstanding_amount
       FROM enrollments e
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN vw_outstanding_course_fees o ON o.enrollment_id = e.enrollment_id
      WHERE e.student_id = ?
      ORDER BY e.enrollment_date DESC",
    [$id]
);
$parents = Db::all(
    $conn,
    'SELECT u.fullname, u.email, u.phone, ps.relationship_type
       FROM parent_student ps JOIN user_accounts u ON u.user_id = ps.parent_id
      WHERE ps.student_id = ? ORDER BY u.fullname',
    [$id]
);
$batches = AdminRepository::openBatches($conn);

// Show only the last characters of the decrypted NIC.
$nicPlain = Crypto::decrypt($student['nic']);
$nicMasked = $nicPlain ? str_repeat('•', max(0, strlen($nicPlain) - 4)) . substr($nicPlain, -4) : '—';

// Re-fill the form from POST after a validation error, otherwise from the database.
$val = static fn (string $k) => e($errors ? ($_POST[$k] ?? '') : ($student[$k] ?? ''));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';
$gender = $errors ? input('gender') : (string) $student['gender'];

$pageTitle = $student['fullname'];
$pageSubtitle = 'Student ' . $student['registration_no'];
require '../includes/layout_top.php';
?>
<div class="page-actions mb-2">
    <a href="<?= e(url('admin/students.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to students</a>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-id-card"></i> Account</h2><?= status_badge($student['status']) ?></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Registration no.</dt><dd><?= e($student['registration_no']) ?></dd>
                <dt>Email</dt><dd><?= e($student['email']) ?></dd>
                <dt>NIC</dt><dd><?= e($nicMasked) ?></dd>
                <dt>Joined</dt><dd><?= e(format_date($student['created_at'])) ?></dd>
                <dt>Last sign-in</dt><dd><?= $student['last_login_at'] ? e(format_datetime($student['last_login_at'])) : 'Never' ?></dd>
                <dt>Password</dt><dd><?= $student['must_change_password'] ? status_badge('warning', 'Temporary — must change') : status_badge('success', 'Set by student') ?></dd>
            </dl>
            <div class="form-actions">
                <form method="post">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="password">
                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Issue a new temporary password for <?= e($student['fullname']) ?>? The current password stops working."><i class="fa-solid fa-key"></i> Reset password</button>
                </form>
                <form method="post">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="status">
                    <?php if ($student['status'] === 'active'): ?>
                        <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend this student? They will be signed out immediately."><i class="fa-solid fa-user-lock"></i> Suspend</button>
                    <?php else: ?>
                        <button type="submit" name="status" value="active" class="btn btn-success btn-sm"><i class="fa-solid fa-user-check"></i> Activate</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-people-roof"></i> Linked parents</h2></div>
        <?php if (!$parents): ?>
            <div class="empty-state"><i class="fa-solid fa-link-slash"></i><p>No parent is linked to this student.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($parents as $p): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="avatar"><?= e(initials($p['fullname'])) ?></span>
                            <div><h4><?= e($p['fullname']) ?></h4><p><?= e($p['relationship_type']) ?> · <?= e($p['email']) ?><?= $p['phone'] ? ' · ' . e($p['phone']) : '' ?></p></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-user-pen"></i> Edit details</h2></div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <div class="form-field<?= $hasError('fullname') ?>">
                <label for="fullname">Full name <span class="req">*</span></label>
                <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= $val('fullname') ?>" required>
                <?= $fieldError('fullname') ?>
            </div>
            <div class="form-field<?= $hasError('email') ?>">
                <label for="email">Email address <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" maxlength="190" value="<?= $val('email') ?>" required>
                <?= $fieldError('email') ?>
            </div>
            <div class="form-field<?= $hasError('phone') ?>">
                <label for="phone">Phone</label>
                <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $val('phone') ?>">
                <?= $fieldError('phone') ?>
            </div>
            <div class="form-field<?= $hasError('address') ?>">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" class="form-control" maxlength="255" value="<?= $val('address') ?>">
                <?= $fieldError('address') ?>
            </div>
            <div class="form-field<?= $hasError('date_of_birth') ?>">
                <label for="date_of_birth">Date of birth <span class="req">*</span></label>
                <input type="date" id="date_of_birth" name="date_of_birth" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= $val('date_of_birth') ?>" required>
                <?= $fieldError('date_of_birth') ?>
            </div>
            <div class="form-field<?= $hasError('gender') ?>">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" class="form-control">
                    <option value="">Not specified</option>
                    <?php foreach (AdminRepository::GENDERS as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $gender === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('gender') ?>
            </div>
            <div class="form-field<?= $hasError('nic') ?>">
                <label for="nic">New NIC number</label>
                <input type="text" id="nic" name="nic" class="form-control" maxlength="12" value="<?= old('nic') ?>" placeholder="Leave blank to keep <?= e($nicMasked) ?>">
                <?= $fieldError('nic') ?>
            </div>
            <div class="form-field<?= $hasError('guardian_name') ?>">
                <label for="guardian_name">Guardian name</label>
                <input type="text" id="guardian_name" name="guardian_name" class="form-control" maxlength="150" value="<?= $val('guardian_name') ?>">
                <?= $fieldError('guardian_name') ?>
            </div>
            <div class="form-field<?= $hasError('guardian_phone') ?>">
                <label for="guardian_phone">Guardian phone</label>
                <input type="tel" id="guardian_phone" name="guardian_phone" class="form-control" maxlength="30" value="<?= $val('guardian_phone') ?>">
                <?= $fieldError('guardian_phone') ?>
            </div>
            <div class="form-actions span-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
            </div>
        </form>
    </div>
</section>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-book-open"></i> Enrolments</h2></div>
    <div class="card-body">
        <?php if (!$enrolments): ?>
            <div class="empty-state"><i class="fa-solid fa-book"></i><p>Not enrolled in any batch yet.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Course</th><th>Batch</th><th>Enrolled</th><th>Fee</th><th>Outstanding</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($enrolments as $en): ?>
                        <tr>
                            <td><div class="cell-main"><?= e($en['course_code']) ?></div><div class="cell-sub"><?= e($en['course_name']) ?></div></td>
                            <td><?= e($en['batch_name']) ?></td>
                            <td><?= e(format_date($en['enrollment_date'])) ?></td>
                            <td><?= e(money($en['course_fee'])) ?><span class="cell-sub">Paid <?= e(money($en['amount_paid'])) ?></span></td>
                            <td class="<?= (float) $en['outstanding_amount'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money($en['outstanding_amount'])) ?></td>
                            <td><?= status_badge(strtolower($en['enrollment_status']), $en['enrollment_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($student['status'] === 'active' && $batches): ?>
            <form method="post" class="inline-form mt-2">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="enrol">
                <label for="batch_id" class="fw-600 text-sm">Enrol in</label>
                <select id="batch_id" name="batch_id" class="form-control form-control-sm" required>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= (int) $b['batch_id'] ?>"><?= e($b['course_code'] . ' — ' . $b['batch_name'] . ' (' . $b['seats_used'] . '/' . ($b['max_students'] ?? '∞') . ')') ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-plus"></i> Enrol</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
