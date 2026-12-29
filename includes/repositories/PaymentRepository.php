<?php
/**
 * Fees, demo checkout and receipts.
 *
 * LearnFlow does NOT connect to a real payment gateway (university project).
 * The checkout page shows a realistic card form, but completeDemo() simply
 * records a successful "demo" transaction:
 *   - payments row: status paid, gateway 'demo', receipt LF-R-####, card last 4 only
 *   - links it to the enrolment (course_payments) or tute purchase (tute_payments)
 *   - moves the workflow to the next phase:
 *       enrolment  Pending -> Active   (student can access the course)
 *       tute       pending -> completed (student can download the tute)
 * Full card numbers and CVC codes are never stored.
 */
final class PaymentRepository
{
    /** Course fee status for one enrolment of a student (or null if not theirs). */
    public static function courseDue(mysqli $conn, int $studentId, int $enrollmentId): ?array
    {
        return Db::one(
            $conn,
            "SELECT o.enrollment_id, o.student_id, o.course_id, o.course_name, o.course_fee,
                    o.amount_paid, o.outstanding_amount, e.enrollment_status, b.batch_name, c.course_code
               FROM vw_outstanding_course_fees o
               JOIN enrollments e ON e.enrollment_id = o.enrollment_id
               JOIN batches b ON b.batch_id = e.batch_id
               JOIN courses c ON c.course_id = o.course_id
              WHERE o.enrollment_id = ? AND o.student_id = ?",
            [$enrollmentId, $studentId]
        );
    }

    /** A tute purchase that still needs payment (or null). */
    public static function tuteDue(mysqli $conn, int $studentId, int $purchaseId): ?array
    {
        return Db::one(
            $conn,
            "SELECT tp.purchase_id, tp.student_id, tp.amount, tp.purchase_status, lr.title
               FROM tute_purchases tp
               JOIN learning_resources lr ON lr.resource_id = tp.tute_resource_id
              WHERE tp.purchase_id = ? AND tp.student_id = ?",
            [$purchaseId, $studentId]
        );
    }

    /** All enrolments of a student with an outstanding course fee. */
    public static function outstandingForStudent(mysqli $conn, int $studentId): array
    {
        return Db::all(
            $conn,
            "SELECT o.*, e.enrollment_status, b.batch_name
               FROM vw_outstanding_course_fees o
               JOIN enrollments e ON e.enrollment_id = o.enrollment_id
               JOIN batches b ON b.batch_id = e.batch_id
              WHERE o.student_id = ? AND o.outstanding_amount > 0
                AND e.enrollment_status IN ('Pending', 'Active')
              ORDER BY e.enrollment_status = 'Pending' DESC, o.course_name",
            [$studentId]
        );
    }

    public static function nextReceiptNo(mysqli $conn): string
    {
        $next = (int) Db::value(
            $conn,
            "SELECT COALESCE(MAX(CAST(SUBSTRING(receipt_no, 6) AS UNSIGNED)), 0) + 1
               FROM payments WHERE receipt_no LIKE 'LF-R-%' FOR UPDATE"
        );
        return sprintf('LF-R-%04d', $next);
    }

    /**
     * Record a successful demo payment and advance the workflow.
     *
     * @param string $type      'course' or 'tute'
     * @param int    $targetId  enrollment_id (course) or purchase_id (tute)
     * @return int payment_id
     */
    public static function completeDemo(mysqli $conn, string $type, int $studentId, int $targetId, float $amount, int $payerUserId, string $cardLast4): int
    {
        $paymentId = Db::transaction($conn, function () use ($conn, $type, $studentId, $targetId, $amount, $payerUserId, $cardLast4) {
            $receiptNo = self::nextReceiptNo($conn);
            $txnId = 'DEMO-TXN-' . strtoupper(bin2hex(random_bytes(5)));
            $reference = 'DEMO-' . strtoupper($type) . '-' . $targetId . '-' . date('His');

            // A tute purchase can have only one payment row; reuse it if a
            // previous (pending/failed) attempt exists.
            $existing = $type === 'tute'
                ? Db::one($conn, 'SELECT p.payment_id, p.payment_status FROM tute_payments t JOIN payments p ON p.payment_id = t.payment_id WHERE t.purchase_id = ?', [$targetId])
                : null;

            if ($existing && $existing['payment_status'] === 'paid') {
                throw new RuntimeException('This tute has already been paid for.');
            }

            if ($existing) {
                $paymentId = (int) $existing['payment_id'];
                Db::exec(
                    $conn,
                    "UPDATE payments
                        SET amount = ?, payment_method = 'card', payment_date = NOW(), payment_status = 'paid',
                            receipt_no = ?, reference_no = ?, gateway = 'demo', gateway_txn_id = ?, card_last4 = ?,
                            paid_by_user_id = ?, paid_at = NOW()
                      WHERE payment_id = ?",
                    [$amount, $receiptNo, $reference, $txnId, $cardLast4, $payerUserId, $paymentId]
                );
            } else {
                $paymentId = Db::insert(
                    $conn,
                    "INSERT INTO payments (student_id, amount, payment_method, payment_status, receipt_no, reference_no,
                                           gateway, gateway_txn_id, card_last4, paid_by_user_id, paid_at, payment_type)
                     VALUES (?, ?, 'card', 'paid', ?, ?, 'demo', ?, ?, ?, NOW(), ?)",
                    [$studentId, $amount, $receiptNo, $reference, $txnId, $cardLast4, $payerUserId, $type]
                );
                if ($type === 'course') {
                    Db::exec($conn, 'INSERT INTO course_payments (payment_id, enrollment_id) VALUES (?, ?)', [$paymentId, $targetId]);
                } else {
                    Db::exec($conn, 'INSERT INTO tute_payments (payment_id, purchase_id) VALUES (?, ?)', [$paymentId, $targetId]);
                }
            }

            // Next phase of the workflow.
            if ($type === 'course') {
                Db::exec($conn, "UPDATE enrollments SET enrollment_status = 'Active' WHERE enrollment_id = ? AND enrollment_status = 'Pending'", [$targetId]);
            } else {
                Db::exec($conn, "UPDATE tute_purchases SET purchase_status = 'completed' WHERE purchase_id = ?", [$targetId]);
            }

            return $paymentId;
        });

        $receipt = self::receipt($conn, $paymentId);
        $what = $type === 'course' ? 'course fee' : 'tute';
        AuditLog::record($conn, 'payment_demo', 'payment', $paymentId, "Demo $what payment of " . money($amount) . ' (' . ($receipt['receipt_no'] ?? '') . ')');
        Notifier::send(
            $conn,
            $studentId,
            'Payment received',
            'We received ' . money($amount) . " for your $what. Receipt " . ($receipt['receipt_no'] ?? '') . '.',
            'payments/receipt.php?payment_id=' . $paymentId
        );
        if ($payerUserId !== $studentId) {
            Notifier::send($conn, $payerUserId, 'Payment successful', 'Your payment of ' . money($amount) . ' was successful.', 'payments/receipt.php?payment_id=' . $paymentId);
        }
        Notifier::sendToRole($conn, 'Admin', 'Online payment received', money($amount) . " $what payment recorded (" . ($receipt['receipt_no'] ?? '') . ').', 'admin/payments.php');

        return $paymentId;
    }

    /** Receipt details (null if the payment does not exist or is unpaid). */
    public static function receipt(mysqli $conn, int $paymentId): ?array
    {
        return Db::one(
            $conn,
            "SELECT p.*, su.fullname AS student_name, s.registration_no,
                    pu.fullname AS paid_by_name,
                    COALESCE(c.course_name, lr.title) AS item_name,
                    b.batch_name, c.course_code
               FROM payments p
               JOIN students s ON s.student_id = p.student_id
               JOIN user_accounts su ON su.user_id = p.student_id
               LEFT JOIN user_accounts pu ON pu.user_id = p.paid_by_user_id
               LEFT JOIN course_payments cp ON cp.payment_id = p.payment_id
               LEFT JOIN enrollments e ON e.enrollment_id = cp.enrollment_id
               LEFT JOIN batches b ON b.batch_id = e.batch_id
               LEFT JOIN courses c ON c.course_id = b.course_id
               LEFT JOIN tute_payments tp ON tp.payment_id = p.payment_id
               LEFT JOIN tute_purchases tpu ON tpu.purchase_id = tp.purchase_id
               LEFT JOIN learning_resources lr ON lr.resource_id = tpu.tute_resource_id
              WHERE p.payment_id = ? AND p.payment_status = 'paid'",
            [$paymentId]
        );
    }

    /** Luhn checksum used by real card numbers (format check only in demo mode). */
    public static function luhnValid(string $digits): bool
    {
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }
        return $digits !== '' && $sum % 10 === 0;
    }

    /** May the signed-in user see this student's payments? */
    public static function canView(mysqli $conn, int $studentId): bool
    {
        switch (Auth::role()) {
            case 'Student':
                return Auth::id() === $studentId;
            case 'Parent':
                return ParentRepository::isLinked($conn, (int) Auth::id(), $studentId);
            case 'Admin':
                return true;
            default:
                return false;
        }
    }
}
