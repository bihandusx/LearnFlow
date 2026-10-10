<?php
require __DIR__ . '/includes/bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/*
|--------------------------------------------------------------------------
| ACCESS CONTROL
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['user_id'], $_SESSION['role']) ||
    $_SESSION['role'] !== 'Student'
) {
    header("Location: ../auth/login.php");
    exit();
}

$studentId = (int) $_SESSION['user_id'];
/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function money($amount): string
{
    return number_format((float) $amount, 2);
}

function prettyStatus(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

/*
|--------------------------------------------------------------------------
| LOAD STUDENT REGISTRATION NUMBER
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        registration_no

    FROM students

    WHERE student_id = ?

    LIMIT 1
");

$stmt->bind_param(
    "i",
    $studentId
);

$stmt->execute();

$studentRow =
    $stmt
    ->get_result()
    ->fetch_assoc();

$stmt->close();

$registrationNo =
    $studentRow['registration_no']
    ?? '';

/*
|--------------------------------------------------------------------------
| SELECTED RECEIPT
|--------------------------------------------------------------------------
*/

$paymentId =
    isset($_GET['payment_id'])
        ? (int) $_GET['payment_id']
        : 0;

$selectedReceipt = null;


if ($paymentId > 0) {

    $stmt = $conn->prepare("
        SELECT
            p.payment_id,
            p.student_id,
            p.amount,
            p.payment_method,
            p.payment_date,
            p.payment_status,
            p.receipt_no,
            p.reference_no,
            p.payment_type,

            cp.enrollment_id,

            course_c.course_name AS course_payment_course,
            course_b.batch_name AS course_payment_batch,

            tp.purchase_id,

            lr.title AS tute_title,
            tute_c.course_name AS tute_course

        FROM payments p

        LEFT JOIN course_payments cp
            ON cp.payment_id = p.payment_id

        LEFT JOIN enrollments course_e
            ON course_e.enrollment_id = cp.enrollment_id

        LEFT JOIN batches course_b
            ON course_b.batch_id = course_e.batch_id

        LEFT JOIN courses course_c
            ON course_c.course_id = course_b.course_id

        LEFT JOIN tute_payments tpay
            ON tpay.payment_id = p.payment_id

        LEFT JOIN tute_purchases tp
            ON tp.purchase_id = tpay.purchase_id

        LEFT JOIN learning_resources lr
            ON lr.resource_id = tp.tute_resource_id

        LEFT JOIN modules tute_m
            ON tute_m.module_id = lr.module_id

        LEFT JOIN courses tute_c
            ON tute_c.course_id = tute_m.course_id

        WHERE
            p.payment_id = ?
            AND p.student_id = ?
            AND p.payment_status = 'paid'

        LIMIT 1
    ");

    $stmt->bind_param(
        "ii",
        $paymentId,
        $studentId
    );

    $stmt->execute();

    $selectedReceipt =
        $stmt
        ->get_result()
        ->fetch_assoc();

    $stmt->close();


    if (!$selectedReceipt) {

        header("Location: receipts.php");
        exit();
    }
}

/*
|--------------------------------------------------------------------------
| BUILD RECEIPT LABELS
|--------------------------------------------------------------------------
*/

$receiptNumber = '';
$receiptItem = '';
$receiptContext = '';


if ($selectedReceipt) {

    $receiptNumber =
        $selectedReceipt['receipt_no']
        ?: sprintf(
            'LF-R-%06d',
            (int) $selectedReceipt['payment_id']
        );


    if (
        $selectedReceipt['payment_type']
        === 'course'
    ) {

        $receiptItem =
            $selectedReceipt[
                'course_payment_course'
            ]
            ?: 'Course Fee';

        $receiptContext =
            $selectedReceipt[
                'course_payment_batch'
            ]
            ?: 'Course Payment';

    } else {

        $receiptItem =
            $selectedReceipt['tute_title']
            ?: 'Digital Tute';

        $receiptContext =
            $selectedReceipt['tute_course']
            ?: 'Tute Purchase';
    }
}

/*
|--------------------------------------------------------------------------
| DOWNLOAD RECEIPT AS STANDALONE HTML
|--------------------------------------------------------------------------
|
| The project does not depend on an external PDF library.
| This produces a real downloadable receipt file that opens in any browser
| and can also be printed/saved as PDF.
|--------------------------------------------------------------------------
*/

if (
    $selectedReceipt &&
    isset($_GET['download']) &&
    $_GET['download'] === '1'
) {

    $safeFileName =
        preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            $receiptNumber
        );

    header(
        'Content-Type: text/html; charset=UTF-8'
    );

    header(
        'Content-Disposition: attachment; filename="' .
        $safeFileName .
        '.html"'
    );

    echo '<!DOCTYPE html><html><head><meta charset="UTF-8">'
        . '<title>Receipt ' . e($receiptNumber) . '</title>'
        . '<style>body{font-family:Arial,sans-serif;padding:40px;color:#222}'
        . '.box{max-width:600px;margin:auto;border:1px solid #ccc;padding:30px;border-radius:8px}'
        . 'h1{font-size:20px;margin-bottom:0}'
        . 'table{width:100%;border-collapse:collapse;margin-top:20px}'
        . 'td{padding:8px 0;border-bottom:1px solid #eee}'
        . '.label{color:#666;width:40%}'
        . '.total{font-size:18px;font-weight:bold;margin-top:20px;text-align:right}'
        . '</style></head><body><div class="box">'
        . '<h1>LearnFlow - Payment Receipt</h1>'
        . '<p>Receipt No: <strong>' . e($receiptNumber) . '</strong></p>'
        . '<table>'
        . '<tr><td class="label">Student Registration No</td><td>' . e($registrationNo) . '</td></tr>'
        . '<tr><td class="label">Item</td><td>' . e($receiptItem) . '</td></tr>'
        . '<tr><td class="label">Context</td><td>' . e($receiptContext) . '</td></tr>'
        . '<tr><td class="label">Payment Method</td><td>' . e(prettyStatus((string) $selectedReceipt['payment_method'])) . '</td></tr>'
        . '<tr><td class="label">Reference No</td><td>' . e($selectedReceipt['reference_no'] ?? '-') . '</td></tr>'
        . '<tr><td class="label">Payment Date</td><td>' . e($selectedReceipt['payment_date']) . '</td></tr>'
        . '<tr><td class="label">Status</td><td>' . e(prettyStatus((string) $selectedReceipt['payment_status'])) . '</td></tr>'
        . '</table>'
        . '<p class="total">Amount Paid: LKR ' . money($selectedReceipt['amount']) . '</p>'
        . '</div></body></html>';

    exit();
}

$pageTitle = 'Receipts';
$activeNav = 'receipts.php';
require '../includes/layout_top.php';
?>



            <!-- =================================================
                 OVERVIEW
                 ================================================= -->

            <section class="overview-cards">

                <article class="summary-card">

                    <div>

                        <p class="card-label">
                            Payment Records
                        </p>

                        <h2>
                            View and download your confirmed
                            payment receipts.
                        </h2>

                    </div>

                    <div class="summary-icon">

                        <i class="fas fa-receipt"></i>

                    </div>

                </article>


                <article class="stat-card">

                    <div>

                        <p class="card-label">
                            Receipts
                        </p>

                        <h3>
                            <?php echo $totalReceipts; ?>
                        </h3>

                    </div>

                    <span class="stat-badge">
                        Paid transactions
                    </span>

                </article>


                <article class="stat-card">

                    <div>

                        <p class="card-label">
                            Total Paid
                        </p>

                        <h3 class="receipt-total-value">

                            LKR
                            <?php echo money($totalPaid); ?>

                        </h3>

                    </div>

                    <span class="stat-badge">
                        Confirmed payments
                    </span>

                </article>

            </section>


            <!-- =================================================
                 SELECTED RECEIPT
                 ================================================= -->

            <?php if ($selectedReceipt !== null): ?>

                <section class="receipt-section">

                    <div class="receipt-section-header">

                        <div>

                            <p class="card-label">
                                Payment Receipt
                            </p>

                            <h2>
                                <?php echo e($receiptNumber); ?>
                            </h2>

                        </div>


                        <div
                            class="form-actions"
                            style="flex-wrap:wrap;"
                        >

                            <a
                                href="receipts.php"
                                class="secondary-btn"
                            >

                                <i class="fas fa-arrow-left"></i>

                                Back

                            </a>


                            <a
                                href="receipts.php?payment_id=<?php
                                echo (int)
                                    $selectedReceipt[
                                        'payment_id'
                                    ];
                                ?>&download=1"
                                class="secondary-btn"
                            >

                                <i class="fas fa-download"></i>

                                Download

                            </a>


                            <button
                                type="button"
                                class="primary-btn"
                                onclick="window.print();"
                            >

                                <i class="fas fa-print"></i>

                                Print / Save PDF

                            </button>

                        </div>

                    </div>


                    <div
                        class="receipt-document"
                        id="printableReceipt"
                    >

                        <div class="receipt-document-top">

                            <div>

                                <div class="receipt-brand-icon">

                                    <i class="fas fa-graduation-cap"></i>

                                </div>


                                <div>

                                    <h3>
                                        LearnFlow
                                    </h3>

                                    <p>
                                        Digital Payment Receipt
                                    </p>

                                </div>

                            </div>


                            <span class="receipt-paid-badge">
                                Paid
                            </span>

                        </div>


                        <div class="receipt-divider"></div>


                        <div class="receipt-details-grid">


                            <div class="receipt-detail-item">

                                <span>
                                    Receipt Number
                                </span>

                                <strong>
                                    <?php echo e($receiptNumber); ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Payment ID
                                </span>

                                <strong>

                                    #<?php
                                    echo (int)
                                        $selectedReceipt[
                                            'payment_id'
                                        ];
                                    ?>

                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Student
                                </span>

                                <strong>
                                    <?php echo e($studentName); ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Registration Number
                                </span>

                                <strong>
                                    <?php
                                    echo e(
                                        $registrationNo
                                        ?: '-'
                                    );
                                    ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Payment Type
                                </span>

                                <strong>
                                    <?php
                                    echo e(
                                        prettyStatus(
                                            $selectedReceipt[
                                                'payment_type'
                                            ]
                                        )
                                    );
                                    ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Item
                                </span>

                                <strong>
                                    <?php echo e($receiptItem); ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Course / Batch
                                </span>

                                <strong>
                                    <?php echo e($receiptContext); ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Payment Method
                                </span>

                                <strong>
                                    <?php
                                    echo e(
                                        prettyStatus(
                                            $selectedReceipt[
                                                'payment_method'
                                            ]
                                        )
                                    );
                                    ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Reference
                                </span>

                                <strong>
                                    <?php
                                    echo e(
                                        $selectedReceipt[
                                            'reference_no'
                                        ]
                                        ?: '-'
                                    );
                                    ?>
                                </strong>

                            </div>


                            <div class="receipt-detail-item">

                                <span>
                                    Payment Date
                                </span>

                                <strong>
                                    <?php
                                    echo e(
                                        $selectedReceipt[
                                            'payment_date'
                                        ]
                                    );
                                    ?>
                                </strong>

                            </div>


                        </div>


                        <div
                            style="
                                margin-top:24px;
                                padding:18px;
                                border-radius:14px;
                                background:#f8fafc;
                            "
                        >

                            <p class="card-label">
                                Amount Paid
                            </p>

                            <h2
                                style="
                                    margin:4px 0 0;
                                "
                            >

                                LKR
                                <?php
                                echo money(
                                    $selectedReceipt[
                                        'amount'
                                    ]
                                );
                                ?>

                            </h2>

                        </div>


                    </div>


                </section>

            <?php endif; ?>


            <!-- =================================================
                 RECEIPT LIST
                 ================================================= -->

            <section
                class="receipt-section"
                style="margin-top:24px;"
            >

                <div class="receipt-section-header">

                    <div>

                        <p class="card-label">
                            Receipt History
                        </p>

                        <h2>
                            Confirmed Payments
                        </h2>

                        <p>
                            Receipts are available only after a
                            payment has been confirmed as paid.
                        </p>

                    </div>


                    <a
                        href="payments.php"
                        class="secondary-btn"
                    >

                        <i class="fas fa-arrow-left"></i>

                        Payment History

                    </a>

                </div>


                <?php if (empty($receipts)): ?>

                    <div class="course-empty-state">

                        <div class="course-empty-icon">

                            <i class="fas fa-receipt"></i>

                        </div>

                        <h3>
                            No Receipts Yet
                        </h3>

                        <p>
                            A receipt will appear after a payment
                            is confirmed as paid.
                        </p>

                    </div>

                <?php else: ?>


                    <div class="card-grid">


                        <?php foreach ($receipts as $receipt): ?>


                            <?php

                            $displayReceiptNo =
                                $receipt['receipt_no']
                                ?: sprintf(
                                    'LF-R-%06d',
                                    (int) $receipt['payment_id']
                                );


                            if (
                                $receipt['payment_type']
                                === 'course'
                            ) {

                                $item =
                                    $receipt[
                                        'course_payment_course'
                                    ]
                                    ?: 'Course Fee';

                                $context =
                                    $receipt[
                                        'course_payment_batch'
                                    ]
                                    ?: 'Course Payment';

                            } else {

                                $item =
                                    $receipt['tute_title']
                                    ?: 'Digital Tute';

                                $context =
                                    $receipt['tute_course']
                                    ?: 'Tute Purchase';
                            }

                            ?>


                            <article class="dashboard-card">


                                <div class="card-icon bg-green">

                                    <i class="fas fa-receipt"></i>

                                </div>


                                <p class="card-label">

                                    <?php
                                    echo e(
                                        $displayReceiptNo
                                    );
                                    ?>

                                </p>


                                <h3>

                                    <?php echo e($item); ?>

                                </h3>


                                <p>

                                    <?php echo e($context); ?>

                                </p>


                                <p>

                                    <strong>
                                        Amount:
                                    </strong>

                                    LKR
                                    <?php
                                    echo money(
                                        $receipt['amount']
                                    );
                                    ?>

                                </p>


                                <p>

                                    <strong>
                                        Date:
                                    </strong>

                                    <?php
                                    echo e(
                                        $receipt['payment_date']
                                    );
                                    ?>

                                </p>


                                <p>

                                    <strong>
                                        Method:
                                    </strong>

                                    <?php
                                    echo e(
                                        prettyStatus(
                                            $receipt[
                                                'payment_method'
                                            ]
                                        )
                                    );
                                    ?>

                                </p>


                                <div
                                    class="form-actions"
                                    style="
                                        justify-content:flex-start;
                                        flex-wrap:wrap;
                                    "
                                >

                                    <a
                                        href="receipts.php?payment_id=<?php
                                        echo (int)
                                            $receipt[
                                                'payment_id'
                                            ];
                                        ?>"
                                        class="primary-btn"
                                    >

                                        <i class="fas fa-eye"></i>

                                        View Receipt

                                    </a>


                                    <a
                                        href="receipts.php?payment_id=<?php
                                        echo (int)
                                            $receipt[
                                                'payment_id'
                                            ];
                                        ?>&download=1"
                                        class="secondary-btn"
                                    >

                                        <i class="fas fa-download"></i>

                                        Download

                                    </a>

                                </div>


                            </article>


                        <?php endforeach; ?>


                    </div>


                <?php endif; ?>


            </section>
<script src="../assets/js/student.js"></script>
<?php require '../includes/layout_bottom.php'; ?>
