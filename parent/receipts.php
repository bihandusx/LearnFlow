<?php
/**
 * Receipts of the active child.
 *
 * Every paid payment has an official receipt; this page lists them and
 * links to the shared printable receipt (payments/receipt.php), which
 * re-checks that the payment belongs to a child linked to this parent.
 */
require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Receipts';
$pageSubtitle = $activeChild ? 'Payment receipts for ' . $activeChild['fullname'] : 'Payment receipts';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$receipts = Db::all(
    $conn,
    "SELECT p.payment_id, p.receipt_no, p.amount, p.payment_method, p.payment_type, p.payment_date, p.paid_at,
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
      WHERE p.student_id = ? AND p.payment_status = 'paid'
      ORDER BY COALESCE(p.paid_at, p.payment_date) DESC, p.payment_id DESC",
    [$activeChildId]
);

$total = array_sum(array_map(static fn ($r) => (float) $r['amount'], $receipts));
$thisYear = array_sum(array_map(
    static fn ($r) => date('Y', strtotime($r['paid_at'] ?: $r['payment_date'])) === date('Y') ? (float) $r['amount'] : 0.0,
    $receipts
));
$methods = ['card' => 'Card', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'other' => 'Other'];

require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-receipt"></i></span>
        <div class="stat-body"><div class="stat-label">Receipts</div><div class="stat-value"><?= count($receipts) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Total paid</div><div class="stat-value"><?= money_html($total) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-calendar"></i></span>
        <div class="stat-body"><div class="stat-label">Paid in <?= date('Y') ?></div><div class="stat-value"><?= money_html($thisYear) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-receipt"></i> Receipts</h2></div>
    <?php if (!$receipts): ?>
        <div class="empty-state">
            <i class="fa-solid fa-receipt"></i>
            <h3>No receipts yet</h3>
            <p>A receipt is issued automatically for every payment made for <?= e($activeChild['fullname']) ?>.</p>
            <a href="<?= e(url('parent/payments.php')) ?>" class="btn btn-secondary"><i class="fa-solid fa-credit-card"></i> View fees</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Receipt no.</th><th>Date</th><th>For</th><th>Method</th><th class="text-right">Amount</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($receipts as $r): ?>
                    <tr>
                        <td class="cell-main nowrap"><?= e($r['receipt_no'] ?: '-') ?></td>
                        <td class="nowrap"><?= e(format_date($r['paid_at'] ?: $r['payment_date'])) ?></td>
                        <td>
                            <span class="cell-main"><?= e(trim(($r['course_code'] ? $r['course_code'] . ' — ' : '') . $r['item_name'])) ?></span>
                            <span class="cell-sub"><?= e($r['payment_type'] === 'tute' ? 'Tute' : 'Course fee') ?><?= $r['paid_by_name'] ? ' · paid by ' . e($r['paid_by_name']) : '' ?></span>
                        </td>
                        <td class="nowrap"><?= e($methods[$r['payment_method']] ?? '-') ?></td>
                        <td class="text-right nowrap"><strong><?= e(money($r['amount'])) ?></strong></td>
                        <td class="actions">
                            <a href="<?= e(url('payments/receipt.php', ['payment_id' => (int) $r['payment_id']])) ?>" class="btn btn-secondary btn-sm"><i class="fa-solid fa-file-invoice"></i> View receipt</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
