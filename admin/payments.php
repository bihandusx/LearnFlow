<?php
/**
 * Payments (Finance Officer / Super Admin).
 *
 *  - Filterable list of all payments with totals for the current filter.
 *  - Record an offline course payment (cash or bank transfer) received at the
 *    office: it is stored as paid, gets the next LF-R-#### receipt number in
 *    the same transaction, and a Pending enrolment becomes Active.
 *  - Verify a pending cash / bank-transfer payment after checking the slip
 *    (same workflow: receipt, enrolment Active or tute purchase completed), or
 *    mark it failed with a reason. The student and linked parents are notified.
 * Every paid payment links to its printable receipt (payments/receipt.php).
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['finance_officer']);

$methods = AdminRepository::PAYMENT_METHODS;
$statuses = ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];
$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'record') {
            $v = (new Validator($_POST))
                ->required('enrollment_id', 'Enrolment')
                ->required('amount', 'Amount')->numeric('amount', 'Amount', 0.01, 9999999.99)
                ->required('payment_method', 'Method')->in('payment_method', ['cash', 'bank_transfer'], 'Method')
                ->max('reference_no', 150, 'Reference');
            $v->check(input('payment_method') !== 'bank_transfer' || input('reference_no') !== '', 'reference_no', 'Enter the bank reference / slip number for bank transfers.');
            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                $paymentId = AdminRepository::recordOfflinePayment(
                    $conn,
                    input_int('enrollment_id'),
                    round((float) input('amount'), 2),
                    input('payment_method'),
                    input('reference_no'),
                    (int) Auth::id()
                );
                Flash::success('Payment recorded and receipt issued.');
                redirect('payments/receipt.php?payment_id=' . $paymentId);
            }
        } elseif ($action === 'verify') {
            AdminRepository::verifyPayment($conn, input_int('payment_id'), (int) Auth::id());
            Flash::success('Payment verified. A receipt was issued and the student was notified.');
            back('admin/payments.php');
        } elseif ($action === 'fail') {
            $reason = mb_substr(input('reason'), 0, 255);
            if ($reason === '') {
                throw new RuntimeException('Please give a reason so the student knows what went wrong.');
            }
            AdminRepository::failPayment($conn, input_int('payment_id'), (int) Auth::id(), $reason);
            Flash::success('Payment marked as failed. The student was notified.');
            back('admin/payments.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        back('admin/payments.php');
    } catch (RuntimeException $e) {
        if ($action === 'record') {
            $errors['form'] = Db::userMessage($e);
        } else {
            Flash::error(Db::userMessage($e));
            back('admin/payments.php');
        }
    }
}

// ---- Filters ----
$status = array_key_exists(input('status'), $statuses) ? input('status') : '';
$method = array_key_exists(input('method'), $methods) ? input('method') : '';
$type = in_array(input('type'), ['course', 'tute'], true) ? input('type') : '';
$from = AdminRepository::dateFilter(input('from'));
$to = AdminRepository::dateFilter(input('to'));
$q = mb_substr(input('q'), 0, 100);

$where = ['1 = 1'];
$params = [];
foreach (['p.payment_status' => $status, 'p.payment_method' => $method, 'p.payment_type' => $type] as $column => $value) {
    if ($value !== '') {
        $where[] = "$column = ?";
        $params[] = $value;
    }
}
if ($from !== '') {
    $where[] = 'p.payment_date >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'p.payment_date <= ?';
    $params[] = $to . ' 23:59:59';
}
if ($q !== '') {
    $where[] = '(u.fullname LIKE ? OR s.registration_no LIKE ? OR p.receipt_no LIKE ? OR p.reference_no LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$whereSql = implode(' AND ', $where);
$baseFrom = 'FROM payments p JOIN students s ON s.student_id = p.student_id JOIN user_accounts u ON u.user_id = p.student_id';

$totals = Db::one(
    $conn,
    "SELECT COUNT(*) AS n,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount END), 0) AS paid,
            COALESCE(SUM(CASE WHEN p.payment_status = 'pending' THEN p.amount END), 0) AS pending,
            SUM(p.payment_status = 'pending') AS pending_count
       $baseFrom WHERE $whereSql",
    $params
);
$pager = AdminRepository::paginate((int) $totals['n'], input_int('page', 1), 25);

$payments = Db::all(
    $conn,
    "SELECT p.payment_id, p.amount, p.payment_method, p.payment_date, p.payment_status, p.receipt_no, p.reference_no,
            p.gateway, p.card_last4, p.payment_type, p.paid_at,
            u.fullname AS student_name, s.registration_no,
            c.course_code, b.batch_name, lr.title AS tute_title, va.fullname AS verified_by
       $baseFrom
       LEFT JOIN course_payments cp ON cp.payment_id = p.payment_id
       LEFT JOIN enrollments e ON e.enrollment_id = cp.enrollment_id
       LEFT JOIN batches b ON b.batch_id = e.batch_id
       LEFT JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN tute_payments tp ON tp.payment_id = p.payment_id
       LEFT JOIN tute_purchases tpu ON tpu.purchase_id = tp.purchase_id
       LEFT JOIN learning_resources lr ON lr.resource_id = tpu.tute_resource_id
       LEFT JOIN user_accounts va ON va.user_id = p.verified_by_admin_id
      WHERE $whereSql
      ORDER BY p.payment_status = 'pending' DESC, p.payment_date DESC, p.payment_id DESC
      LIMIT ? OFFSET ?",
    array_merge($params, [$pager['perPage'], $pager['offset']])
);

// Enrolments that still owe fees, for the "record payment" form.
$dueEnrolments = Db::all(
    $conn,
    "SELECT o.enrollment_id, o.outstanding_amount, o.course_name, e.enrollment_status, b.batch_name, u.fullname, s.registration_no
       FROM vw_outstanding_course_fees o
       JOIN enrollments e ON e.enrollment_id = o.enrollment_id
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN students s ON s.student_id = o.student_id
       JOIN user_accounts u ON u.user_id = o.student_id
      WHERE o.outstanding_amount > 0 AND e.enrollment_status IN ('Pending', 'Active')
      ORDER BY u.fullname, o.course_name"
);
$selectedEnrolment = (string) input('enrollment_id');

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';
$hasFilters = $status !== '' || $method !== '' || $type !== '' || $from !== '' || $to !== '' || $q !== '';

$pageTitle = 'Payments';
$pageSubtitle = 'Course and tute payments, verification and receipts';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Paid<?= $hasFilters ? ' (filtered)' : '' ?></div><div class="stat-value stat-value-money"><?= money_html($totals['paid']) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body">
            <div class="stat-label">Awaiting verification</div>
            <div class="stat-value stat-value-money"><?= money_html($totals['pending']) ?></div>
            <div class="stat-meta"><?= (int) $totals['pending_count'] ?> payment(s)</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-list"></i></span>
        <div class="stat-body"><div class="stat-label">Payments listed</div><div class="stat-value"><?= (int) $totals['n'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-money-bill-wave"></i> Payments</h2></div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <div class="search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Student, reg. no, receipt, reference" aria-label="Search payments">
                </div>
                <select name="status" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $value => $label): ?><option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <select name="method" aria-label="Method">
                    <option value="">All methods</option>
                    <?php foreach ($methods as $value => $label): ?><option value="<?= e($value) ?>" <?= $method === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <select name="type" aria-label="Type">
                    <option value="">Course &amp; tute</option>
                    <option value="course" <?= $type === 'course' ? 'selected' : '' ?>>Course fees</option>
                    <option value="tute" <?= $type === 'tute' ? 'selected' : '' ?>>Tutes</option>
                </select>
                <input type="date" name="from" value="<?= e($from) ?>" aria-label="From date">
                <input type="date" name="to" value="<?= e($to) ?>" aria-label="To date">
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <?php if ($hasFilters): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/payments.php')) ?>">Clear</a><?php endif; ?>
            </form>
        </div>

        <?php if (!$payments): ?>
            <div class="empty-state"><i class="fa-solid fa-receipt"></i><h3>No payments found</h3><p>Try a different filter.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Date</th><th>Student</th><th>For</th><th>Method</th><th>Amount</th><th>Status</th><th class="actions">Receipt / action</th></tr></thead>
                    <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td class="nowrap"><?= e(format_date($p['payment_date'])) ?><span class="cell-sub"><?= e(format_date($p['payment_date'], 'h:i A')) ?></span></td>
                            <td><div class="cell-main"><?= e($p['student_name']) ?></div><div class="cell-sub"><?= e($p['registration_no']) ?></div></td>
                            <td>
                                <?php if ($p['payment_type'] === 'course'): ?>
                                    <?= e($p['course_code'] ?? 'Course fee') ?><?php if ($p['batch_name']): ?><span class="cell-sub"><?= e($p['batch_name']) ?></span><?php endif; ?>
                                <?php else: ?>
                                    Tute<span class="cell-sub"><?= e($p['tute_title'] ?? '') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($methods[$p['payment_method']] ?? $p['payment_method']) ?>
                                <?php if ($p['card_last4']): ?><span class="cell-sub">•••• <?= e($p['card_last4']) ?><?= $p['gateway'] === 'demo' ? ' · demo' : '' ?></span><?php endif; ?>
                                <?php if ($p['reference_no']): ?><span class="cell-sub"><?= e($p['reference_no']) ?></span><?php endif; ?>
                            </td>
                            <td class="nowrap fw-600"><?= e(money($p['amount'])) ?></td>
                            <td>
                                <?= status_badge($p['payment_status']) ?>
                                <?php if ($p['verified_by']): ?><span class="cell-sub">by <?= e($p['verified_by']) ?></span><?php endif; ?>
                            </td>
                            <td class="actions">
                                <?php if ($p['payment_status'] === 'paid' && $p['receipt_no']): ?>
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('payments/receipt.php', ['payment_id' => (int) $p['payment_id']])) ?>"><i class="fa-solid fa-receipt"></i> <?= e($p['receipt_no']) ?></a>
                                <?php elseif ($p['payment_status'] === 'pending'): ?>
                                    <div class="action-group">
                                        <form method="post">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="verify">
                                            <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
                                            <button type="submit" class="btn btn-success btn-sm" data-confirm="Confirm that <?= e(money($p['amount'])) ?> from <?= e($p['student_name']) ?> was received? A receipt will be issued."><i class="fa-solid fa-check"></i> Verify</button>
                                        </form>
                                        <details class="disclosure">
                                            <summary><i class="fa-solid fa-xmark"></i> Mark failed</summary>
                                            <div class="disclosure-body">
                                                <form method="post" class="form-grid cols-1">
                                                    <?= Csrf::field() ?>
                                                    <input type="hidden" name="action" value="fail">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
                                                    <div class="form-field">
                                                        <label for="reason-<?= (int) $p['payment_id'] ?>">Reason (sent to the student)</label>
                                                        <input type="text" id="reason-<?= (int) $p['payment_id'] ?>" name="reason" class="form-control" maxlength="255" placeholder="e.g. Transfer not received in the bank account" required>
                                                    </div>
                                                    <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Mark this payment as failed?"><i class="fa-solid fa-xmark"></i> Mark failed</button>
                                                </form>
                                            </div>
                                        </details>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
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

<section class="card mt-4" id="record">
    <div class="card-header"><h2><i class="fa-solid fa-cash-register"></i> Record an offline payment</h2></div>
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger mb-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
        <?php endif; ?>
        <?php if (!$dueEnrolments): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>No outstanding course fees</h3><p>Every pending and active enrolment is fully paid.</p></div>
        <?php else: ?>
            <form method="post" action="<?= e(url('admin/payments.php')) ?>#record" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="record">
                <div class="form-field span-2<?= $hasError('enrollment_id') ?>">
                    <label for="enrollment_id">Student enrolment <span class="req">*</span></label>
                    <select id="enrollment_id" name="enrollment_id" class="form-control" required>
                        <option value="">Choose the enrolment being paid for</option>
                        <?php foreach ($dueEnrolments as $d): ?>
                            <option value="<?= (int) $d['enrollment_id'] ?>" <?= $selectedEnrolment === (string) $d['enrollment_id'] ? 'selected' : '' ?>>
                                <?= e($d['fullname'] . ' (' . $d['registration_no'] . ') — ' . $d['course_name'] . ' / ' . $d['batch_name'] . ' — due ' . money($d['outstanding_amount']) . ($d['enrollment_status'] === 'Pending' ? ' · enrolment pending' : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('enrollment_id') ?>
                </div>
                <div class="form-field<?= $hasError('amount') ?>">
                    <label for="amount">Amount (LKR) <span class="req">*</span></label>
                    <input type="number" id="amount" name="amount" class="form-control" min="0.01" step="0.01" value="<?= old('amount') ?>" required>
                    <span class="field-hint">Instalments are allowed; the amount cannot exceed what is outstanding.</span>
                    <?= $fieldError('amount') ?>
                </div>
                <div class="form-field<?= $hasError('payment_method') ?>">
                    <label for="payment_method">Method <span class="req">*</span></label>
                    <select id="payment_method" name="payment_method" class="form-control">
                        <option value="cash" <?= input('payment_method') === 'cash' ? 'selected' : '' ?>>Cash</option>
                        <option value="bank_transfer" <?= input('payment_method') === 'bank_transfer' ? 'selected' : '' ?>>Bank transfer</option>
                    </select>
                    <?= $fieldError('payment_method') ?>
                </div>
                <div class="form-field span-2<?= $hasError('reference_no') ?>">
                    <label for="reference_no">Reference / slip number</label>
                    <input type="text" id="reference_no" name="reference_no" class="form-control" maxlength="150" value="<?= old('reference_no') ?>" placeholder="Required for bank transfers">
                    <?= $fieldError('reference_no') ?>
                </div>
                <div class="form-actions span-2">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-receipt"></i> Record payment &amp; issue receipt</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
