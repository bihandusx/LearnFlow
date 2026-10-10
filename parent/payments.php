<?php
require __DIR__ . '/includes/bootstrap.php';
if (
    !isset($_SESSION['user_id'], $_SESSION['role'])
    || $_SESSION['role'] !== 'Parent'
) {
    header("Location: ../auth/login.php");
    exit();
}

$parentId = (int) $_SESSION['user_id'];

$ensureParent = $conn->prepare("INSERT IGNORE INTO parents (parent_id) VALUES (?)");
$ensureParent->bind_param("i", $parentId);
$ensureParent->execute();
$ensureParent->close();

$parentStmt = $conn->prepare(
    "SELECT u.user_id, u.fullname
     FROM user_accounts u
     INNER JOIN parents p ON p.parent_id = u.user_id
     WHERE u.user_id = ? AND u.role = 'Parent'
     LIMIT 1"
);
$parentStmt->bind_param("i", $parentId);
$parentStmt->execute();
$parentResult = $parentStmt->get_result();
$parent = $parentResult ? $parentResult->fetch_assoc() : null;
$parentStmt->close();

if (!$parent) {
    header("Location: ../auth/login.php");
    exit();
}

$parentName = $parent['fullname'];

$studentStmt = $conn->prepare(
    "SELECT s.student_id AS StudentID, su.fullname AS StudentName
     FROM parent_student ps
     INNER JOIN students s ON s.student_id = ps.student_id
     INNER JOIN user_accounts su ON su.user_id = s.student_id
     WHERE ps.parent_id = ?
     LIMIT 1"
);
$studentStmt->bind_param("i", $parentId);
$studentStmt->execute();
$studentResult = $studentStmt->get_result();
$linkedStudent = $studentResult ? $studentResult->fetch_assoc() : null;
$studentStmt->close();

function parent_initials($name)
{
    $parts = preg_split('/\s+/', trim((string) $name));
    $initials = '';

    if (!empty($parts[0])) {
        $initials .= strtoupper(substr($parts[0], 0, 1));
    }

    if (count($parts) > 1 && !empty($parts[count($parts) - 1])) {
        $initials .= strtoupper(substr($parts[count($parts) - 1], 0, 1));
    }

    return $initials !== '' ? $initials : 'P';
}

function payments_course_slug($courseName)
{
    $slug = strtolower(trim((string) $courseName));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: 'course';
}

function payments_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

function payments_format_lkr($amount)
{
    return 'LKR ' . number_format((float) $amount, 0);
}

function payments_format_date($date, $format = 'd M Y')
{
    $ts = $date ? strtotime((string) $date) : false;
    return $ts ? date($format, $ts) : '';
}

function payments_display_status($status, $dueDate)
{
    $status = strtolower((string) $status);
    if ($status === 'paid') {
        return 'Paid';
    }
    if ($status === 'failed' || $status === 'cancelled' || $status === 'refunded') {
        return ucfirst($status);
    }

    $dueTs = $dueDate ? strtotime((string) $dueDate) : false;
    $today = strtotime(date('Y-m-d'));

    if ($dueTs && $dueTs < $today) {
        return 'Overdue';
    }

    return 'Due';
}

$parentInitials = parent_initials($parentName);

$paymentRows = [];
$courseOptions = [];
$outstanding = 0.0;
$totalPaid = 0.0;
$nextDueTs = null;
$studentFirstName = 'Student';

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = payments_first_name($linkedStudent['StudentName']);

    $paymentStmt = $conn->prepare(
        "SELECT p.payment_id AS PaymentID, p.amount AS Amount, p.payment_date AS PaymentDate,
                p.payment_method AS PaymentMethod, p.payment_status AS Status,
                COALESCE(c.course_name, 'Tuition Fee') AS ItemTitle,
                NULL AS DueDate, p.receipt_no AS ReceiptNumber,
                c.course_id AS CourseID, COALESCE(c.course_name, 'General') AS CourseName
         FROM payments p
         LEFT JOIN course_payments cp ON cp.payment_id = p.payment_id
         LEFT JOIN enrollments e ON e.enrollment_id = cp.enrollment_id
         LEFT JOIN batches b ON b.batch_id = e.batch_id
         LEFT JOIN courses c ON c.course_id = b.course_id
         WHERE p.student_id = ?
         ORDER BY p.payment_date DESC, p.payment_id DESC"
    );
    $paymentStmt->bind_param("i", $studentId);
    $paymentStmt->execute();
    $paymentResult = $paymentStmt->get_result();

    while ($row = $paymentResult->fetch_assoc()) {
        $displayStatus = payments_display_status($row['Status'], $row['DueDate']);
        $amount = (float) $row['Amount'];
        $courseId = (int) $row['CourseID'];
        $courseOptions[$courseId] = $row['CourseName'];

        if ($displayStatus === 'Paid') {
            $totalPaid += $amount;
            $dateLabel = 'Paid: ' . payments_format_date($row['PaymentDate']);
        } elseif ($displayStatus === 'Due' || $displayStatus === 'Overdue') {
            $outstanding += $amount;
            $dateLabel = 'Recorded: ' . payments_format_date($row['PaymentDate']);
            $dueTs = $row['DueDate'] ? strtotime((string) $row['DueDate']) : false;
            if ($dueTs && ($nextDueTs === null || $dueTs < $nextDueTs)) {
                $nextDueTs = $dueTs;
            }
        } else {
            $dateLabel = $displayStatus . ': ' . payments_format_date($row['PaymentDate']);
        }

        $paymentRows[] = [
            'item_title' => $row['ItemTitle'] ?: 'Tuition Fee',
            'course_name' => $row['CourseName'],
            'course_slug' => payments_course_slug($row['CourseName']),
            'amount_label' => payments_format_lkr($amount),
            'date_label' => $dateLabel,
            'status' => $displayStatus,
            'status_slug' => strtolower($displayStatus),
            'is_paid' => $displayStatus === 'Paid',
        ];
    }

    $paymentStmt->close();
}

$hasRecords = count($paymentRows) > 0;
$pageTitle = htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8') . "'s Payment Status";
$nextDueLabel = $nextDueTs ? date('d M', $nextDueTs) : '—';
$pageTitle = 'LEARNFLOW';
$activeNav = 'payments.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="payments-page-header">


                <div>

                    <h1>
                        <?php echo $pageTitle; ?>
                    </h1>

                    <p>
                        Overview of tuition fees, dues and payment history.
                    </p>

                </div>


                <div class="payments-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo htmlspecialchars(payments_format_lkr($outstanding), ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <span>
                            Outstanding
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo htmlspecialchars(payments_format_lkr($totalPaid), ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <span>
                            Total Paid
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo htmlspecialchars($nextDueLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <span>
                            Next Due
                        </span>

                    </div>


                </div>


            </div>



            <!-- FILTERS -->

            <div class="payments-filter-card">


                <select
                    id="courseFilter"
                    class="payments-filter"
                >

                    <option value="all">
                        All Courses
                    </option>

                    <?php foreach ($courseOptions as $courseName): ?>
                        <option value="<?php echo htmlspecialchars(payments_course_slug($courseName), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($courseName, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>

                </select>



                <select
                    id="statusFilter"
                    class="payments-filter"
                >

                    <option value="all">
                        All Status
                    </option>

                    <option value="paid">
                        Paid
                    </option>

                    <option value="due">
                        Due
                    </option>

                    <option value="overdue">
                        Overdue
                    </option>

                </select>


            </div>



            <!-- PAYMENTS TABLE -->

            <div
                class="payments-table-card"
                <?php echo $hasRecords ? '' : 'style="display: none;"'; ?>
            >


                <table
                    class="payments-table"
                    id="paymentsTable"
                >


                    <thead>

                        <tr>

                            <th>Item</th>

                            <th>Course</th>

                            <th>Amount</th>

                            <th>Due / Paid Date</th>

                            <th>Status</th>

                            <th>Action</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($paymentRows as $row): ?>
                            <tr
                                class="payments-row"
                                data-course="<?php echo htmlspecialchars($row['course_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-status="<?php echo htmlspecialchars($row['status_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                            >

                                <td>

                                    <span class="payments-item">

                                        <i class="fa-solid fa-file-invoice-dollar"></i>

                                        <?php echo htmlspecialchars($row['item_title'], ENT_QUOTES, 'UTF-8'); ?>

                                    </span>

                                </td>

                                <td><?php echo htmlspecialchars($row['course_name'], ENT_QUOTES, 'UTF-8'); ?></td>

                                <td class="payments-amount"><?php echo htmlspecialchars($row['amount_label'], ENT_QUOTES, 'UTF-8'); ?></td>

                                <td><?php echo htmlspecialchars($row['date_label'], ENT_QUOTES, 'UTF-8'); ?></td>

                                <td>

                                    <span class="status-badge status-<?php echo htmlspecialchars($row['status_slug'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>

                                </td>

                                <td>

                                    <?php if ($row['is_paid']): ?>
                                        <a
                                            href="receipts.php"
                                            class="view-receipt-link"
                                        >

                                            View Receipt

                                        </a>
                                    <?php else: ?>
                                        <button
                                            type="button"
                                            class="pay-now-btn"
                                        >

                                            Pay Now

                                        </button>
                                    <?php endif; ?>

                                </td>

                            </tr>
                        <?php endforeach; ?>

                    </tbody>


                </table>


            </div>



            <!-- NO RESULTS -->

            <div
                id="noPayments"
                class="no-results"
                <?php echo $hasRecords ? '' : 'style="display: flex;"'; ?>
            >

                <i class="fa-solid fa-credit-card"></i>

                <h3>
                    No Payment Records Found
                </h3>

                <p>
                    <?php echo $hasRecords
                        ? 'Try changing your filter options.'
                        : 'There are no payment records to show yet.'; ?>
                </p>

            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<script>

document.addEventListener(
    "DOMContentLoaded",
    function () {


        const courseFilter =
            document.getElementById("courseFilter");


        const statusFilter =
            document.getElementById("statusFilter");


        const paymentRows =
            document.querySelectorAll(".payments-row");


        const paymentsTableCard =
            document.querySelector(".payments-table-card");


        const noPayments =
            document.getElementById("noPayments");


        const emptyMessage =
            noPayments.querySelector("p");


        const payNowButtons =
            document.querySelectorAll(".pay-now-btn");


        const hasServerRecords =
            <?php echo $hasRecords ? 'true' : 'false'; ?>;



        function filterPayments() {


            const selectedCourse =
                courseFilter.value;


            const selectedStatus =
                statusFilter.value;


            let visibleCount = 0;



            paymentRows.forEach(
                function (row) {


                    const course =
                        row.getAttribute("data-course");


                    const status =
                        row.getAttribute("data-status");


                    const matchesCourse =
                        selectedCourse === "all" ||
                        course === selectedCourse;


                    const matchesStatus =
                        selectedStatus === "all" ||
                        status === selectedStatus;



                    if (matchesCourse && matchesStatus) {

                        row.style.display = "";

                        visibleCount++;

                    }

                    else {

                        row.style.display = "none";

                    }


                }
            );



            if (!hasServerRecords || visibleCount === 0) {

                paymentsTableCard.style.display = "none";

                noPayments.style.display = "flex";

                emptyMessage.textContent = hasServerRecords
                    ? "Try changing your filter options."
                    : "There are no payment records to show yet.";

            }

            else {

                paymentsTableCard.style.display = "block";

                noPayments.style.display = "none";

            }


        }



        courseFilter.addEventListener("change", filterPayments);


        statusFilter.addEventListener("change", filterPayments);



        /* -------------------------
           PAY NOW BUTTONS
        ------------------------- */

        payNowButtons.forEach(
            function (button) {


                button.addEventListener(
                    "click",
                    function () {


                        alert(
                            "The online payment gateway will be connected to the backend later."
                        );


                    }
                );


            }
        );


    }
);


</script>
<?php require '../includes/layout_bottom.php'; ?>
