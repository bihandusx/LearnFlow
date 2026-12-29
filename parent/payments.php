<?php
/**
 * Payments for the active child.
 *
 * Lists outstanding course fees (PaymentRepository::outstandingForStudent)
 * and tute purchases awaiting payment, each with a "Pay now" button to the
 * shared demo checkout (payments/checkout.php), which charges the ACTIVE
 * child. Below is the full payment history with receipt links.
 */
require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Payments';
$pageSubtitle = $activeChild ? 'Fees and payment history for ' . $activeChild['fullname'] : 'Fees and payment history';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$fees = PaymentRepository::outstandingForStudent($conn, $activeChildId);

$tutes = Db::all(
    $conn,
    "SELECT tp.purchase_id, tp.amount, tp.purchase_date, lr.title
       FROM tute_purchases tp
       JOIN learning_resources lr ON lr.resource_id = tp.tute_resource_id
      WHERE tp.student_id = ? AND tp.purchase_status = 'pending'
      ORDER BY tp.purchase_date DESC",
    [$activeChildId]
);

$history = Db::all(
    $conn,
    "SELECT p.payment_id, p.amount, p.payment_method, p.payment_status, p.payment_date, p.paid_at,
            p.receipt_no, p.payment_type, p.card_last4,
            COALESCE(c.course_name, lr.title, 'Payment') AS item_name, c.course_code,
            pu.fullname AS paid_by_name
       FROM payments p
       LEFT JOIN course_payments cp ON cp.payment_id = p.payment_id
       LEFT JOIN enrollments e ON e.enrollment_id = cp.enrollment_id
       LEFT JOIN batches b ON b.batch_id = e.batch_id
       LEFT JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN tute_payments tpay ON tpay.payment_id = p.payment_id
       LEFT JOIN tute_purchases tpu ON tpu.purchase_id = tpay.purchase_id
       LEFT JOIN learning_resources lr ON lr.resource_id = tpu.tute_resource_id
       LEFT JOIN user_accounts pu ON pu.user_id = p.paid_by_user_id
      WHERE p.student_id = ?
      ORDER BY COALESCE(p.paid_at, p.payment_date) DESC, p.payment_id DESC",
    [$activeChildId]
);

$feesTotal = array_sum(array_map(static fn ($f) => (float) $f['outstanding_amount'], $fees))
           + array_sum(array_map(static fn ($t) => (float) $t['amount'], $tutes));
$paid = array_filter($history, static fn ($p) => $p['payment_status'] === 'paid');
$paidTotal = array_sum(array_map(static fn ($p) => (float) $p['amount'], $paid));
$lastPaid = $paid ? reset($paid) : null;
$methods = ['card' => 'Card', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'other' => 'Other'];

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon <?= $feesTotal > 0 ? 'tone-danger' : 'tone-success' ?>"><i class="fa-solid fa-file-invoice-dollar"></i></span>
        <div class="stat-body">
            <div class="stat-label">Amount due</div>
            <div class="stat-value"><?= money_html($feesTotal) ?></div>
            <div class="stat-meta"><?= count($fees) + count($tutes) ?> item(s) awaiting payment</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body">
            <div class="stat-label">Total paid</div>
            <div class="stat-value"><?= money_html($paidTotal) ?></div>
            <div class="stat-meta"><?= count($paid) ?> payment(s)</div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-clock-rotate-left"></i></span>
        <div class="stat-body">
            <div class="stat-label">Last payment</div>
            <div class="stat-value stat-value-sm"><?= $lastPaid ? e(format_date($lastPaid['paid_at'] ?: $lastPaid['payment_date'])) : '-' ?></div>
            <?php if ($lastPaid): ?><div class="stat-meta"><?= e(money($lastPaid['amount'])) ?></div><?php endif; ?>
        </div>
    </div>
</div>

<div class="alert alert-info mt-4">
    <i class="fa-solid fa-flask"></i>
    <span>Payments use the institute's <strong>demo checkout</strong>: no real money is charged. Fees you pay here are credited to <strong><?= e($activeChild['fullname']) ?></strong>.</span>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-book-open"></i> Course fees due</h2></div>
    <?php if (!$fees): ?>
        <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>All course fees are paid</h3></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Course</th><th>Enrolment</th><th class="text-right">Fee</th><th class="text-right">Paid</th><th class="text-right">Outstanding</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($fees as $f): ?>
                    <tr>
                        <td><span class="cell-main"><?= e($f['course_name']) ?></span><span class="cell-sub"><?= e($f['batch_name']) ?></span></td>
                        <td><?= status_badge(strtolower($f['enrollment_status']), $f['enrollment_status']) ?></td>
                        <td class="text-right nowrap"><?= e(money($f['course_fee'])) ?></td>
                        <td class="text-right nowrap"><?= e(money($f['amount_paid'])) ?></td>
                        <td class="text-right nowrap"><strong><?= e(money($f['outstanding_amount'])) ?></strong></td>
                        <td class="actions">
                            <a href="<?= e(url('payments/checkout.php', ['type' => 'course', 'id' => (int) $f['enrollment_id']])) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-credit-card"></i> Pay now</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($tutes): ?>
    <section class="card mt-4">
        <div class="card-header"><h2><i class="fa-solid fa-book"></i> Tutes awaiting payment</h2></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Tute</th><th>Ordered</th><th class="text-right">Amount</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($tutes as $t): ?>
                    <tr>
                        <td class="cell-main"><?= e($t['title']) ?></td>
                        <td class="nowrap"><?= e(format_date($t['purchase_date'])) ?></td>
                        <td class="text-right nowrap"><strong><?= e(money($t['amount'])) ?></strong></td>
                        <td class="actions">
                            <a href="<?= e(url('payments/checkout.php', ['type' => 'tute', 'id' => (int) $t['purchase_id']])) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-credit-card"></i> Pay now</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-clock-rotate-left"></i> Payment history</h2>
        <a href="<?= e(url('parent/receipts.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-receipt"></i> Receipts</a>
    </div>
    <?php if (!$history): ?>
        <div class="empty-state"><i class="fa-solid fa-receipt"></i><p>No payments recorded yet.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>For</th><th>Method</th><th class="text-right">Amount</th><th>Status</th><th class="actions">Receipt</th></tr></thead>
                <tbody>
                <?php foreach ($history as $p): ?>
                    <tr>
                        <td class="nowrap"><?= e(format_date($p['paid_at'] ?: $p['payment_date'])) ?></td>
                        <td>
                            <span class="cell-main"><?= e($p['item_name']) ?></span>
                            <span class="cell-sub"><?= e($p['payment_type'] === 'tute' ? 'Tute' : 'Course fee') ?><?= $p['paid_by_name'] ? ' · paid by ' . e($p['paid_by_name']) : '' ?></span>
                        </td>
                        <td class="nowrap"><?= e($methods[$p['payment_method']] ?? '-') ?><?= $p['card_last4'] ? ' •••• ' . e($p['card_last4']) : '' ?></td>
                        <td class="text-right nowrap"><?= e(money($p['amount'])) ?></td>
                        <td><?= status_badge($p['payment_status']) ?></td>
                        <td class="actions">
                            <?php if ($p['payment_status'] === 'paid'): ?>
                                <a href="<?= e(url('payments/receipt.php', ['payment_id' => (int) $p['payment_id']])) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-receipt"></i> <?= e($p['receipt_no'] ?: 'View') ?></a>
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
