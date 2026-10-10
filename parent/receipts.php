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

function receipts_course_slug($courseName)
{
    $slug = strtolower(trim((string) $courseName));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: 'course';
}

function receipts_course_icon($courseName)
{
    $name = strtolower((string) $courseName);

    if (strpos($name, 'math') !== false) {
        return 'fa-calculator';
    }
    if (strpos($name, 'physics') !== false) {
        return 'fa-atom';
    }
    if (strpos($name, 'chemistry') !== false) {
        return 'fa-flask';
    }
    if (strpos($name, 'english') !== false) {
        return 'fa-language';
    }
    if (strpos($name, 'web') !== false || strpos($name, 'develop') !== false) {
        return 'fa-code';
    }

    return 'fa-book';
}

function receipts_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

function receipts_format_lkr($amount)
{
    return 'LKR ' . number_format((float) $amount, 0);
}

function receipts_format_date($date, $format = 'd M Y')
{
    $ts = $date ? strtotime((string) $date) : false;
    return $ts ? date($format, $ts) : '';
}

$parentInitials = parent_initials($parentName);

$receiptRows = [];
$courseOptions = [];
$monthOptions = [];
$totalPaid = 0.0;
$currentYear = (int) date('Y');
$studentFirstName = 'Student';

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = receipts_first_name($linkedStudent['StudentName']);

    $receiptStmt = $conn->prepare(
        "SELECT p.payment_id AS PaymentID, p.amount AS Amount, p.payment_date AS PaymentDate,
                p.payment_method AS PaymentMethod,
                COALESCE(c.course_name, 'Tuition Fee') AS ItemTitle,
                p.receipt_no AS ReceiptNumber,
                c.course_id AS CourseID, COALESCE(c.course_name, 'General') AS CourseName
         FROM payments p
         LEFT JOIN course_payments cp ON cp.payment_id = p.payment_id
         LEFT JOIN enrollments e ON e.enrollment_id = cp.enrollment_id
         LEFT JOIN batches b ON b.batch_id = e.batch_id
         LEFT JOIN courses c ON c.course_id = b.course_id
         WHERE p.student_id = ?
           AND p.payment_status = 'paid'
           AND p.receipt_no IS NOT NULL
           AND p.receipt_no <> ''
         ORDER BY p.payment_date DESC, p.payment_id DESC"
    );
    $receiptStmt->bind_param("i", $studentId);
    $receiptStmt->execute();
    $receiptResult = $receiptStmt->get_result();

    $latestPaidTs = null;

    while ($row = $receiptResult->fetch_assoc()) {
        $amount = (float) $row['Amount'];
        $totalPaid += $amount;
        $courseId = (int) $row['CourseID'];
        $courseOptions[$courseId] = $row['CourseName'];

        $paidTs = $row['PaymentDate'] ? strtotime((string) $row['PaymentDate']) : false;
        $monthKey = $paidTs ? date('Y-m', $paidTs) : '';
        if ($paidTs) {
            $monthOptions[$monthKey] = date('F Y', $paidTs);
            if ($latestPaidTs === null || $paidTs > $latestPaidTs) {
                $latestPaidTs = $paidTs;
            }
        }

        $receiptNumber = (string) $row['ReceiptNumber'];

        $receiptRows[] = [
            'item_title' => $row['ItemTitle'] ?: 'Tuition Fee',
            'receipt_number' => $receiptNumber,
            'receipt_number_slug' => strtolower($receiptNumber),
            'course_name' => $row['CourseName'],
            'course_slug' => receipts_course_slug($row['CourseName']),
            'course_icon' => receipts_course_icon($row['CourseName']),
            'amount_label' => receipts_format_lkr($amount),
            'paid_on' => receipts_format_date($row['PaymentDate']),
            'method' => $row['PaymentMethod']
                ? ucwords(str_replace('_', ' ', (string) $row['PaymentMethod']))
                : '—',
            'month_key' => $monthKey,
        ];
    }

    $receiptStmt->close();

    if ($latestPaidTs) {
        $currentYear = (int) date('Y', $latestPaidTs);
    }
}

krsort($monthOptions);

$hasRecords = count($receiptRows) > 0;
$receiptCount = count($receiptRows);
$pageTitle = 'LEARNFLOW';
$activeNav = 'receipts.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="receipts-page-header">


                <div>

                    <h1>
                        Payment Receipts
                    </h1>

                    <p>
                        A record of every completed payment made for <?php echo htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8'); ?>'s tuition.
                    </p>

                </div>


                <div class="receipts-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $receiptCount; ?>
                        </strong>

                        <span>
                            Total Receipts
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo htmlspecialchars(receipts_format_lkr($totalPaid), ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <span>
                            Total Paid
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $currentYear; ?>
                        </strong>

                        <span>
                            Current Year
                        </span>

                    </div>


                </div>


            </div>



            <!-- SEARCH AND FILTERS -->

            <div class="receipts-filter-card">


                <div class="receipts-search">


                    <i class="fa-solid fa-magnifying-glass"></i>


                    <input
                        type="text"
                        id="receiptSearch"
                        placeholder="Search by receipt number..."
                    >


                </div>



                <select
                    id="courseFilter"
                    class="receipts-filter"
                >

                    <option value="all">
                        All Courses
                    </option>

                    <?php foreach ($courseOptions as $courseName): ?>
                        <option value="<?php echo htmlspecialchars(receipts_course_slug($courseName), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($courseName, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>

                </select>



                <select
                    id="monthFilter"
                    class="receipts-filter"
                >

                    <option value="all">
                        All Months
                    </option>

                    <?php foreach ($monthOptions as $monthKey => $monthLabel): ?>
                        <option value="<?php echo htmlspecialchars($monthKey, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($monthLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>

                </select>


            </div>



            <!-- RECEIPT CARDS -->

            <div
                class="receipts-grid"
                id="receiptsGrid"
                <?php echo $hasRecords ? '' : 'style="display: none;"'; ?>
            >

                <?php foreach ($receiptRows as $row): ?>
                    <div
                        class="receipt-card"
                        data-course="<?php echo htmlspecialchars($row['course_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-month="<?php echo htmlspecialchars($row['month_key'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-number="<?php echo htmlspecialchars($row['receipt_number_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                    >


                        <div class="receipt-card-top">

                            <div class="receipt-icon">

                                <i class="fa-solid fa-receipt"></i>

                            </div>

                            <span class="status-badge status-paid">
                                Paid
                            </span>

                        </div>


                        <div class="receipt-card-body">

                            <h3>
                                <?php echo htmlspecialchars($row['item_title'], ENT_QUOTES, 'UTF-8'); ?>
                            </h3>

                            <span class="receipt-number">
                                Receipt #<?php echo htmlspecialchars($row['receipt_number'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>

                            <p class="receipt-course">

                                <i class="fa-solid <?php echo htmlspecialchars($row['course_icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                <?php echo htmlspecialchars($row['course_name'], ENT_QUOTES, 'UTF-8'); ?>

                            </p>

                            <div class="receipt-meta">

                                <div class="receipt-meta-row">
                                    <span>Amount</span>
                                    <span><?php echo htmlspecialchars($row['amount_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>

                                <div class="receipt-meta-row">
                                    <span>Paid On</span>
                                    <span><?php echo htmlspecialchars($row['paid_on'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>

                                <div class="receipt-meta-row">
                                    <span>Method</span>
                                    <span><?php echo htmlspecialchars($row['method'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>

                            </div>

                        </div>


                        <div class="receipt-card-footer">

                            <button
                                class="receipt-download-btn"
                                onclick="downloadReceipt('<?php echo htmlspecialchars($row['receipt_number'], ENT_QUOTES, 'UTF-8'); ?>')"
                            >

                                <i class="fa-solid fa-download"></i>

                                Download PDF

                            </button>

                        </div>


                    </div>
                <?php endforeach; ?>


            </div>



            <!-- NO RESULTS -->

            <div
                id="noReceipts"
                class="no-results"
                <?php echo $hasRecords ? '' : 'style="display: flex;"'; ?>
            >

                <i class="fa-solid fa-receipt"></i>

                <h3>
                    No Receipts Found
                </h3>

                <p>
                    <?php echo $hasRecords
                        ? 'Try changing your search or filter options.'
                        : 'There are no payment receipts to show yet.'; ?>
                </p>

            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<script>


const searchInput =
    document.getElementById("receiptSearch");


const courseFilter =
    document.getElementById("courseFilter");


const monthFilter =
    document.getElementById("monthFilter");


const receiptCards =
    document.querySelectorAll(".receipt-card");


const receiptsGrid =
    document.getElementById("receiptsGrid");


const noReceipts =
    document.getElementById("noReceipts");


const emptyMessage =
    noReceipts.querySelector("p");


const hasServerRecords =
    <?php echo $hasRecords ? 'true' : 'false'; ?>;



function filterReceipts() {


    const searchValue =
        searchInput.value
            .toLowerCase()
            .trim();


    const selectedCourse =
        courseFilter.value;


    const selectedMonth =
        monthFilter.value;


    let visibleCount = 0;



    receiptCards.forEach(
        function (card) {


            const number =
                card.getAttribute("data-number") || "";


            const course =
                card.getAttribute("data-course");


            const month =
                card.getAttribute("data-month");


            const matchesSearch =
                searchValue === "" ||
                number.includes(searchValue);


            const matchesCourse =
                selectedCourse === "all" ||
                course === selectedCourse;


            const matchesMonth =
                selectedMonth === "all" ||
                month === selectedMonth;



            if (
                matchesSearch &&
                matchesCourse &&
                matchesMonth
            ) {

                card.style.display = "flex";

                visibleCount++;

            }

            else {

                card.style.display = "none";

            }


        }
    );



    if (!hasServerRecords || visibleCount === 0) {

        receiptsGrid.style.display = "none";

        noReceipts.style.display = "flex";

        emptyMessage.textContent = hasServerRecords
            ? "Try changing your search or filter options."
            : "There are no payment receipts to show yet.";

    }

    else {

        receiptsGrid.style.display = "";

        noReceipts.style.display = "none";

    }


}



searchInput.addEventListener("input", filterReceipts);


courseFilter.addEventListener("change", filterReceipts);


monthFilter.addEventListener("change", filterReceipts);



/* =========================================================
   FRONTEND PLACEHOLDER ACTION
========================================================= */

function downloadReceipt(receiptNumber) {

    alert(
        "The PDF download for receipt \"" +
        receiptNumber +
        "\" will be connected to the backend later."
    );

}


</script>
<?php require '../includes/layout_bottom.php'; ?>
