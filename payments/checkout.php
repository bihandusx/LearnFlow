<?php
/**
 * Demo checkout (Student or Parent).
 *
 *   GET  payments/checkout.php?type=course&id={enrollment_id}
 *   GET  payments/checkout.php?type=tute&id={purchase_id}
 *
 * Shows the amount due and a realistic card form. No real gateway is used:
 * on submit the card details are only format-checked, the last 4 digits are
 * kept for the receipt, and PaymentRepository::completeDemo() marks the fee
 * as paid and moves the enrolment / tute purchase to the next phase.
 */
require __DIR__ . '/includes/bootstrap.php';

if (!in_array(Auth::role(), ['Student', 'Parent'], true)) {
    abort(403, 'Only students and parents can make payments.');
}
if ($payStudentId === 0) {
    Flash::warning('Link a child to your account before making payments.');
    redirect('parent/children.php');
}

$type = input('type') === 'tute' ? 'tute' : 'course';
$targetId = input_int('id');
$paymentsPage = Auth::role() === 'Parent' ? 'parent/payments.php' : ($type === 'tute' ? 'student/tute_store.php' : 'student/payments.php');

if ($type === 'course') {
    $due = PaymentRepository::courseDue($conn, $payStudentId, $targetId);
    if (!$due || !in_array($due['enrollment_status'], ['Pending', 'Active'], true) || (float) $due['outstanding_amount'] <= 0) {
        Flash::info('There is nothing to pay for this enrolment.');
        redirect($paymentsPage);
    }
    $itemTitle = $due['course_code'] . ' — ' . $due['course_name'];
    $itemSub = 'Batch: ' . $due['batch_name'];
    $outstanding = (float) $due['outstanding_amount'];
} else {
    $due = PaymentRepository::tuteDue($conn, $payStudentId, $targetId);
    if (!$due || $due['purchase_status'] !== 'pending') {
        Flash::info('This tute does not need payment.');
        redirect($paymentsPage);
    }
    $itemTitle = $due['title'];
    $itemSub = 'Printed / digital tute';
    $outstanding = (float) $due['amount'];
}

$studentName = (string) Db::value($conn, 'SELECT fullname FROM user_accounts WHERE user_id = ?', [$payStudentId]);
$minInstalment = min($outstanding, 1000.0);
$errors = [];

if (is_post()) {
    $amount = $type === 'course' && input('pay_option') === 'custom' ? (float) input('amount') : $outstanding;
    $card = preg_replace('/\D/', '', input('card_number'));
    $expiry = input('card_expiry');
    $cvc = input('card_cvc');

    $v = (new Validator($_POST))
        ->required('card_name', 'Name on card')->max('card_name', 100, 'Name on card')
        ->check(strlen($card) >= 13 && strlen($card) <= 19 && PaymentRepository::luhnValid($card), 'card_number', 'Card number is not valid. For the demo use 4242 4242 4242 4242.')
        ->check((bool) preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $m) && (2000 + (int) $m[2]) * 100 + (int) $m[1] >= (int) date('Ym'), 'card_expiry', 'Expiry must be a future month in MM/YY format.')
        ->check((bool) preg_match('/^\d{3,4}$/', $cvc), 'card_cvc', 'CVC must be 3 or 4 digits.')
        ->check($amount >= $minInstalment - 0.001 && $amount <= $outstanding + 0.001, 'amount', 'Amount must be between ' . money($minInstalment) . ' and ' . money($outstanding) . '.');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            $paymentId = PaymentRepository::completeDemo($conn, $type, $payStudentId, $targetId, round($amount, 2), (int) Auth::id(), substr($card, -4));
            Flash::success('Payment successful! ' . ($type === 'course' && $due['enrollment_status'] === 'Pending' ? 'The enrolment is now active.' : 'Your receipt is ready.'));
            redirect('payments/receipt.php?payment_id=' . $paymentId);
        } catch (RuntimeException $e) {
            $errors['form'] = Db::userMessage($e);
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'The payment could not be completed. Please try again.');
        }
    }
}

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

$pageTitle = 'Checkout';
$pageSubtitle = 'Secure demo payment';
require BASE_PATH . '/includes/partials/layout_top.php';
?>
<div class="alert alert-info">
    <i class="fa-solid fa-flask"></i>
    <span><strong>Demo payment mode.</strong> No real money is charged and no card details are stored (only the last 4 digits appear on the receipt). Use card <strong>4242 4242 4242 4242</strong>, any future expiry and any CVC.</span>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<div class="checkout-grid">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-credit-card"></i> Card details</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid" id="checkoutForm" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="type" value="<?= e($type) ?>">
                <input type="hidden" name="id" value="<?= (int) $targetId ?>">

                <?php if ($type === 'course' && $outstanding > $minInstalment): ?>
                    <div class="form-field span-2<?= isset($errors['amount']) ? ' has-error' : '' ?>">
                        <label>Amount to pay</label>
                        <div class="choice-row">
                            <label class="check-row">
                                <input type="radio" name="pay_option" value="full" <?= input('pay_option') !== 'custom' ? 'checked' : '' ?>>
                                <span>Full outstanding — <strong><?= e(money($outstanding)) ?></strong></span>
                            </label>
                            <label class="check-row">
                                <input type="radio" name="pay_option" value="custom" <?= input('pay_option') === 'custom' ? 'checked' : '' ?>>
                                <span>Instalment</span>
                            </label>
                            <input type="number" name="amount" class="form-control form-control-sm" step="0.01"
                                   min="<?= e(number_format($minInstalment, 2, '.', '')) ?>" max="<?= e(number_format($outstanding, 2, '.', '')) ?>"
                                   value="<?= e(input('amount', number_format($minInstalment, 2, '.', ''))) ?>" aria-label="Instalment amount">
                        </div>
                        <?= $fieldError('amount') ?>
                    </div>
                <?php endif; ?>

                <div class="form-field span-2<?= isset($errors['card_name']) ? ' has-error' : '' ?>">
                    <label for="card_name">Name on card</label>
                    <input type="text" id="card_name" name="card_name" class="form-control" value="<?= old('card_name', Auth::name()) ?>" autocomplete="cc-name" required>
                    <?= $fieldError('card_name') ?>
                </div>
                <div class="form-field span-2<?= isset($errors['card_number']) ? ' has-error' : '' ?>">
                    <label for="card_number">Card number</label>
                    <div class="input-icon">
                        <i class="fa-regular fa-credit-card"></i>
                        <input type="text" id="card_number" name="card_number" class="form-control" inputmode="numeric" autocomplete="cc-number"
                               placeholder="4242 4242 4242 4242" maxlength="23" value="<?= old('card_number') ?>" required>
                    </div>
                    <?= $fieldError('card_number') ?>
                </div>
                <div class="form-field<?= isset($errors['card_expiry']) ? ' has-error' : '' ?>">
                    <label for="card_expiry">Expiry (MM/YY)</label>
                    <input type="text" id="card_expiry" name="card_expiry" class="form-control" placeholder="12/28" maxlength="5" autocomplete="cc-exp" value="<?= old('card_expiry') ?>" required>
                    <?= $fieldError('card_expiry') ?>
                </div>
                <div class="form-field<?= isset($errors['card_cvc']) ? ' has-error' : '' ?>">
                    <label for="card_cvc">CVC</label>
                    <input type="password" id="card_cvc" name="card_cvc" class="form-control" placeholder="123" maxlength="4" inputmode="numeric" autocomplete="cc-csc" required>
                    <?= $fieldError('card_cvc') ?>
                </div>

                <div class="form-actions span-2">
                    <a href="<?= e(url($paymentsPage)) ?>" class="btn btn-ghost">Cancel</a>
                    <button type="submit" class="btn btn-primary btn-lg" id="payButton">
                        <i class="fa-solid fa-lock"></i> Pay <span id="payAmount"><?= e(money($outstanding)) ?></span>
                    </button>
                </div>
            </form>
        </div>
    </section>

    <aside class="card">
        <div class="card-header"><h2><i class="fa-solid fa-receipt"></i> Order summary</h2></div>
        <div class="card-body">
            <dl class="kv-list">
                <dt>Student</dt><dd><?= e($studentName) ?></dd>
                <dt>Item</dt><dd><?= e($itemTitle) ?><br><small class="text-muted"><?= e($itemSub) ?></small></dd>
                <?php if ($type === 'course'): ?>
                    <dt>Course fee</dt><dd><?= e(money($due['course_fee'])) ?></dd>
                    <dt>Paid so far</dt><dd><?= e(money($due['amount_paid'])) ?></dd>
                    <dt>Enrolment</dt><dd><?= status_badge(strtolower($due['enrollment_status']), $due['enrollment_status']) ?></dd>
                <?php endif; ?>
                <dt>Amount due</dt><dd><strong class="text-primary"><?= e(money($outstanding)) ?></strong></dd>
            </dl>
            <?php if ($type === 'course' && $due['enrollment_status'] === 'Pending'): ?>
                <p class="field-hint mt-2"><i class="fa-solid fa-circle-info"></i> The enrolment becomes <strong>Active</strong> as soon as the first payment is received.</p>
            <?php endif; ?>
            <p class="field-hint mt-2"><i class="fa-solid fa-shield-halved"></i> Protected by a CSRF token and recorded in the audit log.</p>
        </div>
    </aside>
</div>

<script>
(function () {
    var form = document.getElementById('checkoutForm');
    var number = document.getElementById('card_number');
    var expiry = document.getElementById('card_expiry');
    var payAmount = document.getElementById('payAmount');
    var full = <?= json_encode(money($outstanding)) ?>;

    number.addEventListener('input', function () {
        number.value = number.value.replace(/\D/g, '').slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
    });
    expiry.addEventListener('input', function () {
        var v = expiry.value.replace(/\D/g, '').slice(0, 4);
        expiry.value = v.length > 2 ? v.slice(0, 2) + '/' + v.slice(2) : v;
    });

    function updateAmount() {
        var custom = form.querySelector('input[name="pay_option"][value="custom"]');
        var amount = form.querySelector('input[name="amount"]');
        if (custom && custom.checked && amount) {
            payAmount.textContent = 'LKR ' + Number(amount.value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        } else {
            payAmount.textContent = full;
        }
    }
    form.addEventListener('input', updateAmount);
    form.addEventListener('change', updateAmount);
    updateAmount();

    form.addEventListener('submit', function () {
        var btn = document.getElementById('payButton');
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing…';
    });
})();
</script>
<?php require BASE_PATH . '/includes/partials/layout_bottom.php'; ?>
