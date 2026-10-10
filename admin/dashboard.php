<?php
/**
 * Admin dashboard (every admin level).
 *
 * Institute-wide KPIs, then panels that depend on the admin level:
 *  - Registrar / Super Admin: recent registrations and the approvals backlog.
 *  - Finance Officer / Super Admin: recent payments and payments awaiting verification.
 * Quick actions only link to pages the signed-in admin may open.
 */
require __DIR__ . '/includes/bootstrap.php';

$isRegistrar = Auth::hasAdminLevel(['registrar']);
$isFinance = Auth::hasAdminLevel(['finance_officer']);

$kpi = Db::one(
    $conn,
    "SELECT
        (SELECT COUNT(*) FROM user_accounts WHERE role = 'Student' AND status = 'active')             AS students,
        (SELECT COUNT(*) FROM user_accounts WHERE role = 'Teacher' AND status = 'active')             AS teachers,
        (SELECT COUNT(*) FROM user_accounts WHERE role = 'AcademicCoordinator' AND status = 'active') AS coordinators,
        (SELECT COUNT(*) FROM courses WHERE status = 'active')                                        AS courses,
        (SELECT COUNT(*) FROM batches WHERE status = 'active')                                        AS batches,
        (SELECT COUNT(*) FROM user_accounts WHERE role = 'Teacher' AND status = 'pending')
          + (SELECT COUNT(*) FROM parent_link_requests WHERE status = 'pending')                      AS approvals,
        (SELECT COALESCE(SUM(amount), 0) FROM payments
          WHERE payment_status = 'paid' AND paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01'))            AS paid_this_month,
        (SELECT COUNT(*) FROM payments WHERE payment_status = 'pending')                              AS pending_payments"
);

// Outstanding fees only count enrolments that are still running.
$outstanding = (float) Db::value(
    $conn,
    "SELECT COALESCE(SUM(o.outstanding_amount), 0)
       FROM vw_outstanding_course_fees o
       JOIN enrollments e ON e.enrollment_id = o.enrollment_id
      WHERE e.enrollment_status IN ('Pending', 'Active')"
);

$recentUsers = $isRegistrar ? Db::all(
    $conn,
    "SELECT user_id, fullname, email, role, status, created_at
       FROM user_accounts WHERE role <> 'Admin'
      ORDER BY created_at DESC, user_id DESC LIMIT 6"
) : [];

$recentPayments = $isFinance ? Db::all(
    $conn,
    "SELECT p.payment_id, p.amount, p.payment_method, p.payment_type, p.receipt_no, p.paid_at,
            u.fullname AS student_name, s.registration_no
       FROM payments p
       JOIN students s ON s.student_id = p.student_id
       JOIN user_accounts u ON u.user_id = p.student_id
      WHERE p.payment_status = 'paid'
      ORDER BY p.paid_at DESC LIMIT 6"
) : [];

// [label, icon, href, visible?]
$quickActions = array_filter([
    ['Add student', 'user-plus', 'admin/add_student.php', $isRegistrar],
    ['Add teacher', 'chalkboard-user', 'admin/add_teacher.php', $isRegistrar],
    ['Add course', 'book-medical', 'admin/add_course.php', $isRegistrar],
    ['Approval queue', 'clipboard-check', 'admin/approvals.php', $isRegistrar],
    ['Record payment', 'cash-register', 'admin/payments.php#record', $isFinance],
    ['Verify payments', 'magnifying-glass-dollar', 'admin/payments.php?status=pending', $isFinance],
    ['Outstanding fees', 'file-invoice-dollar', 'admin/outstanding_fees.php', $isFinance],
    ['Admin staff', 'id-badge', 'admin/staff.php', Auth::hasAdminLevel([])],
    ['Audit log', 'clock-rotate-left', 'admin/audit_log.php', Auth::hasAdminLevel([])],
    ['Post announcement', 'bullhorn', 'admin/announcements.php', true],
    ['Messages', 'envelope', 'admin/messages.php', true],
], static fn (array $a) => $a[3]);

$pageTitle = 'Dashboard';
$pageSubtitle = 'Welcome back, ' . Auth::name() . ' · ' . (AdminRepository::ADMIN_LEVELS[Auth::adminLevel()] ?? 'Administrator');
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Active students</div><div class="stat-value"><?= (int) $kpi['students'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Teachers</div><div class="stat-value"><?= (int) $kpi['teachers'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-user-tie"></i></span>
        <div class="stat-body"><div class="stat-label">Coordinators</div><div class="stat-value"><?= (int) $kpi['coordinators'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body">
            <div class="stat-label">Active courses</div>
            <div class="stat-value"><?= (int) $kpi['courses'] ?></div>
            <div class="stat-meta"><?= (int) $kpi['batches'] ?> active batches</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-clipboard-check"></i></span>
        <div class="stat-body"><div class="stat-label">Pending approvals</div><div class="stat-value"><?= (int) $kpi['approvals'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body">
            <div class="stat-label">Paid this month</div>
            <div class="stat-value stat-value-money"><?= money_html($kpi['paid_this_month']) ?></div>
            <div class="stat-meta"><?= (int) $kpi['pending_payments'] ?> payment(s) awaiting verification</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-file-invoice-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Total outstanding</div><div class="stat-value stat-value-money"><?= money_html($outstanding) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-bolt"></i> Quick actions</h2></div>
    <div class="card-body">
        <div class="quick-actions">
            <?php foreach ($quickActions as [$label, $icon, $href]): ?>
                <a class="quick-action" href="<?= e(url($href)) ?>"><i class="fa-solid fa-<?= e($icon) ?>"></i> <?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<div class="grid-2 mt-4">
    <?php if ($isRegistrar): ?>
        <section class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-user-clock"></i> Recent registrations</h2>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/students.php')) ?>">All students</a>
            </div>
            <?php if (!$recentUsers): ?>
                <div class="empty-state"><i class="fa-solid fa-users"></i><p>No registrations yet.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recentUsers as $u): ?>
                        <div class="list-item">
                            <div class="list-item-main">
                                <span class="avatar"><?= e(initials($u['fullname'])) ?></span>
                                <div>
                                    <h4><?= e($u['fullname']) ?></h4>
                                    <p><?= e(role_label($u['role'])) ?> · <?= e($u['email']) ?> · <?= e(time_ago($u['created_at'])) ?></p>
                                </div>
                            </div>
                            <?= status_badge($u['status']) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($isFinance): ?>
        <section class="card">
            <div class="card-header">
                <h2><i class="fa-solid fa-receipt"></i> Recent payments</h2>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/payments.php')) ?>">All payments</a>
            </div>
            <?php if (!$recentPayments): ?>
                <div class="empty-state"><i class="fa-solid fa-receipt"></i><p>No payments recorded yet.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recentPayments as $p): ?>
                        <div class="list-item">
                            <div class="list-item-main">
                                <span class="stat-icon tone-success"><i class="fa-solid fa-money-bill-wave"></i></span>
                                <div>
                                    <h4><?= e(money($p['amount'])) ?> · <?= e($p['student_name']) ?></h4>
                                    <p>
                                        <?= e(ucfirst($p['payment_type'])) ?> fee · <?= e(AdminRepository::PAYMENT_METHODS[$p['payment_method']] ?? $p['payment_method']) ?>
                                        · <?= e(time_ago($p['paid_at'])) ?>
                                    </p>
                                </div>
                            </div>
                            <a class="btn btn-ghost btn-sm" href="<?= e(url('payments/receipt.php', ['payment_id' => (int) $p['payment_id']])) ?>"><i class="fa-solid fa-receipt"></i> <?= e($p['receipt_no']) ?></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php require '../includes/layout_bottom.php'; ?>
