<?php
/**
 * Admin staff (Super Admin only).
 *
 *  - Create an administrator through sp_create_privileged_user, then set the
 *    admin level (super_admin / registrar / finance_officer); a temporary
 *    password is shown once.
 *  - Change another admin's level. The level is read at sign-in, so the change
 *    applies from the admin's next login.
 *  - Suspend / re-activate. You cannot change your own level or status, and
 *    the last active super admin can never be demoted or suspended.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel([]);

$levels = AdminRepository::ADMIN_LEVELS;
$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'create') {
            $v = (new Validator($_POST))
                ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
                ->required('email', 'Email address')->email('email')
                ->phone('phone')
                ->required('admin_level', 'Admin level')->in('admin_level', array_keys($levels), 'Admin level')
                ->max('designation', 100, 'Designation');
            if (input('email') !== '' && AdminRepository::emailTaken($conn, input('email'))) {
                $v->check(false, 'email', 'An account with this email already exists.');
            }

            if (!$v->fails()) {
                $result = Db::transaction($conn, function () use ($conn) {
                    $result = AdminRepository::createPrivilegedUser($conn, input('fullname'), input('email'), 'Admin', input('phone'));
                    // The subtype row defaults to super_admin, so always set the chosen level.
                    Db::exec(
                        $conn,
                        'UPDATE system_administrators SET admin_level = ?, designation = ? WHERE admin_id = ?',
                        [input('admin_level'), input('designation') ?: null, $result['user_id']]
                    );
                    AuditLog::record($conn, 'admin_created', 'admin', $result['user_id'], 'Administrator ' . strtolower(input('email')) . ' created as ' . input('admin_level'));
                    return $result;
                });
                Flash::success('Administrator account created for ' . input('fullname') . ' (' . $levels[input('admin_level')] . ').');
                Flash::warning('Temporary password for ' . strtolower(input('email')) . ': ' . $result['password'] . ' — share it securely now; it will not be shown again.');
                redirect('admin/staff.php');
            }
            $errors = $v->errors();
        } elseif ($action === 'level') {
            $adminId = input_int('admin_id');
            $newLevel = input('admin_level');
            if (!isset($levels[$newLevel])) {
                throw new RuntimeException('Choose a valid admin level.');
            }
            if ($adminId === Auth::id()) {
                throw new RuntimeException('You cannot change your own admin level.');
            }
            $admin = Db::one($conn, 'SELECT u.fullname, u.email, sa.admin_level FROM system_administrators sa JOIN user_accounts u ON u.user_id = sa.admin_id WHERE sa.admin_id = ?', [$adminId]);
            if (!$admin) {
                throw new RuntimeException('Administrator not found.');
            }
            if ($admin['admin_level'] === 'super_admin' && $newLevel !== 'super_admin') {
                $supers = (int) Db::value($conn, "SELECT COUNT(*) FROM system_administrators sa JOIN user_accounts u ON u.user_id = sa.admin_id WHERE sa.admin_level = 'super_admin' AND u.status = 'active'");
                if ($supers <= 1) {
                    throw new RuntimeException('At least one active super admin must remain.');
                }
            }
            Db::exec($conn, 'UPDATE system_administrators SET admin_level = ? WHERE admin_id = ?', [$newLevel, $adminId]);
            AuditLog::record($conn, 'admin_level_changed', 'admin', $adminId, "{$admin['email']}: {$admin['admin_level']} -> $newLevel");
            Notifier::send($conn, $adminId, 'Admin access changed', 'Your admin level is now ' . $levels[$newLevel] . '. Sign out and in again to see the updated menu.');
            Flash::success("{$admin['fullname']} is now {$levels[$newLevel]}. The change applies from their next sign-in.");
            redirect('admin/staff.php');
        } elseif ($action === 'status') {
            $user = AdminRepository::setStatus($conn, input_int('user_id'), 'Admin', input('status'));
            Flash::success($user['fullname'] . (input('status') === 'suspended' ? ' was suspended.' : ' was re-activated.'));
            redirect('admin/staff.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect('admin/staff.php');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect('admin/staff.php');
    }
}

$staff = Db::all(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.status, u.last_login_at, u.must_change_password, sa.admin_level, sa.designation
       FROM user_accounts u JOIN system_administrators sa ON sa.admin_id = u.user_id
      WHERE u.role = 'Admin'
      ORDER BY FIELD(sa.admin_level, 'super_admin', 'registrar', 'finance_officer'), u.fullname"
);

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Admin Staff';
$pageSubtitle = 'Administrator accounts and access levels';
require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-id-badge"></i> Administrators</h2></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Administrator</th><th>Access level</th><th>Last sign-in</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($staff as $s): ?>
                    <?php $isMe = (int) $s['user_id'] === Auth::id(); ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar"><?= e(initials($s['fullname'])) ?></span>
                                <div>
                                    <div class="cell-main"><?= e($s['fullname']) ?><?= $isMe ? ' <span class="badge badge-primary badge-plain">You</span>' : '' ?></div>
                                    <div class="cell-sub"><?= e($s['email']) ?><?= $s['designation'] ? ' · ' . e($s['designation']) : '' ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if ($isMe): ?>
                                <?= status_badge('info', $levels[$s['admin_level']] ?? $s['admin_level']) ?>
                            <?php else: ?>
                                <form method="post" class="inline-form">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="level">
                                    <input type="hidden" name="admin_id" value="<?= (int) $s['user_id'] ?>">
                                    <select name="admin_level" class="form-control form-control-sm" aria-label="Admin level for <?= e($s['fullname']) ?>">
                                        <?php foreach ($levels as $key => $label): ?>
                                            <option value="<?= e($key) ?>" <?= $s['admin_level'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Change the admin level of <?= e($s['fullname']) ?>?"><i class="fa-solid fa-check"></i> Save</button>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $s['last_login_at'] ? e(time_ago($s['last_login_at'])) : '<span class="text-muted">Never</span>' ?>
                            <?php if ($s['must_change_password']): ?><span class="cell-sub text-warning">Temporary password</span><?php endif; ?>
                        </td>
                        <td><?= status_badge($s['status']) ?></td>
                        <td class="actions">
                            <?php if (!$isMe): ?>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="user_id" value="<?= (int) $s['user_id'] ?>">
                                    <?php if ($s['status'] === 'active'): ?>
                                        <button type="submit" name="status" value="suspended" class="btn btn-danger-soft btn-sm" data-confirm="Suspend <?= e($s['fullname']) ?>? They will lose admin access immediately."><i class="fa-solid fa-user-lock"></i> Suspend</button>
                                    <?php else: ?>
                                        <button type="submit" name="status" value="active" class="btn btn-success btn-sm"><i class="fa-solid fa-user-check"></i> Activate</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-user-plus"></i> New administrator</h2></div>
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
                <div class="form-field<?= $hasError('admin_level') ?>">
                    <label for="admin_level">Access level <span class="req">*</span></label>
                    <select id="admin_level" name="admin_level" class="form-control">
                        <?php foreach ($levels as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= input('admin_level', 'registrar') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('admin_level') ?>
                </div>
                <div class="form-field<?= $hasError('designation') ?>">
                    <label for="designation">Designation</label>
                    <input type="text" id="designation" name="designation" class="form-control" maxlength="100" value="<?= old('designation') ?>" placeholder="e.g. Senior Registrar">
                    <?= $fieldError('designation') ?>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Create administrator</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-shield-halved"></i> Access levels</h2></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Super Admin</dt><dd>Everything, including admin staff, audit log and system settings.</dd>
                <dt>Registrar</dt><dd>Students, teachers, coordinators, parents, approvals, departments, courses and classrooms.</dd>
                <dt>Finance Officer</dt><dd>Payments, payment verification and outstanding fees.</dd>
            </dl>
            <p class="field-hint mt-2"><i class="fa-solid fa-circle-info"></i> Every administrator can post announcements and send messages.</p>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
