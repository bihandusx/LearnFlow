<?php
/**
 * Receipts (student).
 * Paid payments of the student; each receipt opens in payments/receipt.php
 * (printable / save as PDF from the browser).
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

// Old links used receipts.php?payment_id=N; the shared receipt page checks ownership.
if (input_int('payment_id') > 0) {
    redirect(url('payments/receipt.php', ['payment_id' => input_int('payment_id')]));
}

$typeFilter = in_array(input('type'), ['course', 'tute'], true) ? input('type') : '';
$search = input('search');
$like = '%' . $search . '%';

$receipts = Db::all($conn, "
    SELECT p.payment_id, p.amount, p.payment_method, p.payment_type, p.receipt_no, p.card_last4,
           COALESCE(p.paid_at, p.payment_date) AS paid_on,
           course_c.course_name, course_b.batch_name, lr.title AS tute_title, tute_c.course_name AS tute_course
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
     WHERE p.student_id = ? AND p.payment_status = 'paid'
       AND (? = '' OR p.payment_type = ?)
       AND (? = '' OR p.receipt_no LIKE ? OR course_c.course_name LIKE ? OR lr.title LIKE ?)
     ORDER BY paid_on DESC, p.payment_id DESC",
    [$studentId, $typeFilter, $typeFilter, $search, $like, $like, $like]);

$totals = Db::one($conn, "SELECT COUNT(*) AS receipts, COALESCE(SUM(amount), 0) AS total,
                                 COALESCE(SUM(CASE WHEN payment_type = 'course' THEN amount END), 0) AS course_total,
                                 COALESCE(SUM(CASE WHEN payment_type = 'tute' THEN amount END), 0) AS tute_total
                            FROM payments WHERE student_id = ? AND payment_status = 'paid'", [$studentId]);

$methodLabels = ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'card' => 'Card', 'other' => 'Other'];

$pageTitle = 'Receipts';
$pageSubtitle = 'Official receipts for your completed payments';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-receipt"></i></span>
        <div class="stat-body"><div class="stat-label">Receipts</div><div class="stat-value"><?= (int) $totals['receipts'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-sack-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Total paid</div><div class="stat-value"><?= money_html($totals['total']) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Course fees</div><div class="stat-value"><?= money_html($totals['course_total']) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-book"></i></span>
        <div class="stat-body"><div class="stat-label">Tutes</div><div class="stat-value"><?= money_html($totals['tute_total']) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-receipt"></i> Receipts</h2>
        <a href="<?= e(url('student/payments.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-wallet"></i> Payments</a>
    </div>
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="type">Type</label>
                <select id="type" name="type" class="form-control">
                    <option value="">All types</option>
                    <option value="course" <?= $typeFilter === 'course' ? 'selected' : '' ?>>Course fees</option>
                    <option value="tute" <?= $typeFilter === 'tute' ? 'selected' : '' ?>>Tutes</option>
                </select>
            </div>
            <div class="form-field">
                <label for="search">Search</label>
                <input type="search" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Receipt no, course or tute">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a href="<?= e(url('student/receipts.php')) ?>" class="btn btn-ghost">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$receipts): ?>
        <div class="empty-state">
            <i class="fa-solid fa-receipt"></i>
            <h3>No receipts found</h3>
            <p>Receipts are issued automatically for every completed payment.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Receipt no</th><th>Paid on</th><th>For</th><th>Method</th><th>Amount</th><th class="actions">Receipt</th></tr></thead>
                <tbody>
                <?php foreach ($receipts as $receipt): ?>
                    <?php $isTute = $receipt['payment_type'] === 'tute'; ?>
                    <tr>
                        <td class="nowrap"><strong><?= e($receipt['receipt_no'] ?: 'Receipt #' . $receipt['payment_id']) ?></strong></td>
                        <td class="nowrap"><?= e(format_datetime($receipt['paid_on'])) ?></td>
                        <td>
                            <span class="cell-main"><?= e($isTute ? ($receipt['tute_title'] ?: 'Tute purchase') : ($receipt['course_name'] ?: 'Course fee')) ?></span>
                            <span class="cell-sub"><?= $isTute ? 'Tute' . ($receipt['tute_course'] ? ' · ' . e($receipt['tute_course']) : '') : 'Course fee' . ($receipt['batch_name'] ? ' · ' . e($receipt['batch_name']) : '') ?></span>
                        </td>
                        <td>
                            <?= e($methodLabels[$receipt['payment_method']] ?? ucfirst((string) $receipt['payment_method'])) ?>
                            <?php if ($receipt['card_last4']): ?><span class="cell-sub">Card ending <?= e($receipt['card_last4']) ?></span><?php endif; ?>
                        </td>
                        <td class="nowrap"><?= e(money($receipt['amount'])) ?></td>
                        <td class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('payments/receipt.php', ['payment_id' => (int) $receipt['payment_id']])) ?>"><i class="fa-solid fa-eye"></i> View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
