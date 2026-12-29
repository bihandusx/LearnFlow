<?php
/**
 * Printable payment receipt (Student, linked Parent or Admin).
 *   GET payments/receipt.php?payment_id={id}
 */
require __DIR__ . '/includes/bootstrap.php';

$receipt = PaymentRepository::receipt($conn, input_int('payment_id'));
if (!$receipt || !PaymentRepository::canView($conn, (int) $receipt['student_id'])) {
    abort(404, 'Receipt not found.');
}

$backTo = [
    'Student' => 'student/receipts.php',
    'Parent'  => 'parent/receipts.php',
    'Admin'   => 'admin/payments.php',
][Auth::role()];

$methods = ['card' => 'Card', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'other' => 'Other'];

$pageTitle = 'Receipt ' . $receipt['receipt_no'];
$pageSubtitle = 'Official payment receipt';
require BASE_PATH . '/includes/partials/layout_top.php';
?>
<div class="page-actions no-print">
    <a href="<?= e(url($backTo)) ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> Back</a>
    <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fa-solid fa-print"></i> Print / Save as PDF</button>
</div>

<article class="card receipt">
    <header class="receipt-header">
        <div class="receipt-brand">
            <span class="receipt-logo"><i class="fa-solid fa-graduation-cap"></i></span>
            <div>
                <strong><?= e(config('name', 'LearnFlow')) ?> Institute</strong>
                <small><?= e(config('tagline', 'Institute Management System')) ?></small>
            </div>
        </div>
        <div class="receipt-meta">
            <span class="receipt-title">PAYMENT RECEIPT</span>
            <strong><?= e($receipt['receipt_no']) ?></strong>
            <?= status_badge('paid', 'Paid') ?>
        </div>
    </header>

    <div class="receipt-body">
        <dl class="kv-list">
            <dt>Student</dt><dd><?= e($receipt['student_name']) ?> (<?= e($receipt['registration_no']) ?>)</dd>
            <dt>Paid for</dt>
            <dd>
                <?= e($receipt['payment_type'] === 'course' ? 'Course fee' : 'Tute') ?>:
                <?= e(trim(($receipt['course_code'] ? $receipt['course_code'] . ' — ' : '') . ($receipt['item_name'] ?? ''))) ?>
                <?php if ($receipt['batch_name']): ?><br><small class="text-muted"><?= e($receipt['batch_name']) ?></small><?php endif; ?>
            </dd>
            <dt>Payment date</dt><dd><?= e(format_datetime($receipt['paid_at'] ?? $receipt['payment_date'])) ?></dd>
            <dt>Method</dt>
            <dd>
                <?= e($methods[$receipt['payment_method']] ?? $receipt['payment_method']) ?>
                <?php if ($receipt['card_last4']): ?> ending in •••• <?= e($receipt['card_last4']) ?><?php endif; ?>
                <?php if ($receipt['gateway'] === 'demo'): ?> <span class="badge badge-info">Demo</span><?php endif; ?>
            </dd>
            <dt>Reference</dt><dd><?= e($receipt['reference_no'] ?? '—') ?></dd>
            <?php if ($receipt['gateway_txn_id']): ?><dt>Transaction ID</dt><dd><?= e($receipt['gateway_txn_id']) ?></dd><?php endif; ?>
            <?php if ($receipt['paid_by_name']): ?><dt>Paid by</dt><dd><?= e($receipt['paid_by_name']) ?></dd><?php endif; ?>
        </dl>

        <div class="receipt-total">
            <span>Amount paid</span>
            <strong><?= e(money($receipt['amount'])) ?></strong>
        </div>
    </div>

    <footer class="receipt-footer">
        This is a computer-generated receipt and does not require a signature.
        <?php if ($receipt['gateway'] === 'demo'): ?>Demo transaction — no real funds were transferred.<?php endif; ?>
    </footer>
</article>
<?php require BASE_PATH . '/includes/partials/layout_bottom.php'; ?>
