<?php
/**
 * Payments (student).
 * Outstanding course fees and unpaid tute purchases (each paid through
 * payments/checkout.php) plus the full payment history.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

$outstandingFees = PaymentRepository::outstandingForStudent($conn, $studentId);

$pendingTutes = Db::all($conn, "
    SELECT tp.purchase_id, tp.purchase_date, tp.amount, lr.title, c.course_name
      FROM tute_purchases tp
      JOIN learning_resources lr ON lr.resource_id = tp.tute_resource_id
      JOIN modules m ON m.module_id = lr.module_id
      JOIN courses c ON c.course_id = m.course_id
     WHERE tp.student_id = ? AND tp.purchase_status = 'pending'
     ORDER BY tp.purchase_date DESC", [$studentId]);

$statusFilter = input('status', 'all');
$statuses = ['paid', 'pending', 'failed', 'cancelled', 'refunded'];
if ($statusFilter !== 'all' && !in_array($statusFilter, $statuses, true)) {
    $statusFilter = 'all';
}

$payments = Db::all($conn, "
    SELECT p.payment_id, p.amount, p.payment_method, p.payment_date, p.payment_status, p.receipt_no,
           p.reference_no, p.payment_type, p.card_last4, p.paid_at,
           course_c.course_name AS course_name, course_b.batch_name AS batch_name,
           lr.title AS tute_title, tute_c.course_name AS tute_course
      FROM payments p
      LEFT JOIN course_payments cp ON cp.payment_id = p.payment_id
      LEFT JOIN enrollments course_e ON course_e.enrollment_id = cp.enrollment_id
      LEFT JOIN batches course_b ON course_b.batch_id = course_e.batch_id
      LEFT JOIN courses course_c ON course_c.course_id = course_b.course_id
      LEFT JOIN tute_payments tpay ON tpay.payment_id = p.payment_id
      LEFT JOIN tute_purchases tp ON tp.purchase_id = tpay.purchase_id
      LEFT JOIN learning_resources lr ON lr.resource_id = tp.tute_resource_id
      LEFT JOIN modules tute_m ON tute_m.module_id = lr.module_id
      LEFT JOIN courses tute_c ON tute_c.course_id = tute_m.course_id
     WHERE p.student_id = ?
     ORDER BY p.payment_date DESC, p.payment_id DESC", [$studentId]);

$totalPaid = 0.0;
$paidCount = 0;
$visiblePayments = [];
foreach ($payments as $payment) {
    if ($payment['payment_status'] === 'paid') {
        $totalPaid += (float) $payment['amount'];
        $paidCount++;
    }
    if ($statusFilter === 'all' || $payment['payment_status'] === $statusFilter) {
        $visiblePayments[] = $payment;
    }
}
$totalDue = array_sum(array_column($outstandingFees, 'outstanding_amount')) + array_sum(array_column($pendingTutes, 'amount'));

$methodLabels = ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'card' => 'Card', 'other' => 'Other'];

$pageTitle = 'Payments';
$pageSubtitle = 'Course fees, tute purchases and payment history';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-<?= $totalDue > 0 ? 'danger' : 'success' ?>"><i class="fa-solid fa-file-invoice-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Amount due</div><div class="stat-value"><?= money_html($totalDue) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Total paid</div><div class="stat-value"><?= money_html($totalPaid) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-receipt"></i></span>
        <div class="stat-body"><div class="stat-label">Paid payments</div><div class="stat-value"><?= $paidCount ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-list-check"></i></span>
        <div class="stat-body"><div class="stat-label">Items to pay</div><div class="stat-value"><?= count($outstandingFees) + count($pendingTutes) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-invoice-dollar"></i> Outstanding</h2>
        <span class="text-muted text-sm">Course fees can be paid in instalments</span>
    </div>
    <?php if (!$outstandingFees && !$pendingTutes): ?>
        <div class="empty-state">
            <i class="fa-solid fa-circle-check"></i>
            <h3>All paid up</h3>
            <p>You have no outstanding course fees or unpaid tute purchases.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Item</th><th>Type</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th class="actions">Action</th></tr></thead>
                <tbody>
                <?php foreach ($outstandingFees as $fee): ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($fee['course_name']) ?></span>
                            <span class="cell-sub"><?= e($fee['batch_name']) ?></span>
                        </td>
                        <td>Course fee</td>
                        <td class="nowrap"><?= e(money($fee['course_fee'])) ?></td>
                        <td class="nowrap"><?= e(money($fee['amount_paid'])) ?></td>
                        <td class="nowrap"><strong><?= e(money($fee['outstanding_amount'])) ?></strong></td>
                        <td><?= $fee['enrollment_status'] === 'Pending' ? status_badge('warning', 'Awaiting first payment') : status_badge('info', 'Instalments') ?></td>
                        <td class="actions"><a class="btn btn-primary btn-sm" href="<?= e(url('payments/checkout.php', ['type' => 'course', 'id' => (int) $fee['enrollment_id']])) ?>"><i class="fa-solid fa-credit-card"></i> Pay</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php foreach ($pendingTutes as $tute): ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($tute['title']) ?></span>
                            <span class="cell-sub"><?= e($tute['course_name']) ?> · requested <?= e(format_date($tute['purchase_date'])) ?></span>
                        </td>
                        <td>Tute</td>
                        <td class="nowrap"><?= e(money($tute['amount'])) ?></td>
                        <td class="nowrap"><?= e(money(0)) ?></td>
                        <td class="nowrap"><strong><?= e(money($tute['amount'])) ?></strong></td>
                        <td><?= status_badge('pending', 'Awaiting payment') ?></td>
                        <td class="actions"><a class="btn btn-primary btn-sm" href="<?= e(url('payments/checkout.php', ['type' => 'tute', 'id' => (int) $tute['purchase_id']])) ?>"><i class="fa-solid fa-credit-card"></i> Pay</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-clock-rotate-left"></i> Payment history</h2>
        <form method="get" class="filter-form" data-auto-submit>
            <label class="sr-only" for="status">Status</label>
            <select id="status" name="status" class="form-control form-control-sm">
                <option value="all">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$visiblePayments): ?>
        <div class="empty-state">
            <i class="fa-solid fa-receipt"></i>
            <h3>No payments</h3>
            <p><?= $payments ? 'No payments match this status.' : 'Your payments will appear here once you pay a course fee or buy a tute.' ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>For</th><th>Method</th><th>Amount</th><th>Status</th><th>Receipt</th></tr></thead>
                <tbody>
                <?php foreach ($visiblePayments as $payment): ?>
                    <?php
                    if ($payment['payment_type'] === 'tute') {
                        $for = $payment['tute_title'] ?: 'Tute purchase';
                        $forSub = 'Tute' . ($payment['tute_course'] ? ' · ' . $payment['tute_course'] : '');
                    } else {
                        $for = $payment['course_name'] ?: 'Course fee';
                        $forSub = 'Course fee' . ($payment['batch_name'] ? ' · ' . $payment['batch_name'] : '');
                    }
                    ?>
                    <tr>
                        <td class="nowrap"><?= e(format_date($payment['paid_at'] ?: $payment['payment_date'])) ?></td>
                        <td>
                            <span class="cell-main"><?= e($for) ?></span>
                            <span class="cell-sub"><?= e($forSub) ?></span>
                        </td>
                        <td>
                            <?= e($methodLabels[$payment['payment_method']] ?? ucfirst((string) $payment['payment_method'])) ?>
                            <?php if ($payment['card_last4']): ?><span class="cell-sub">Card ending <?= e($payment['card_last4']) ?></span><?php elseif ($payment['reference_no']): ?><span class="cell-sub">Ref <?= e($payment['reference_no']) ?></span><?php endif; ?>
                        </td>
                        <td class="nowrap"><?= e(money($payment['amount'])) ?></td>
                        <td>
                            <?= status_badge($payment['payment_status']) ?>
                            <?php if ($payment['payment_status'] === 'pending'): ?><span class="cell-sub">Awaiting verification</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($payment['payment_status'] === 'paid'): ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('payments/receipt.php', ['payment_id' => (int) $payment['payment_id']])) ?>"><i class="fa-solid fa-receipt"></i> <?= e($payment['receipt_no'] ?: 'View') ?></a>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
