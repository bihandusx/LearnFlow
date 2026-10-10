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

function dashboard_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

function dashboard_course_icon($courseName)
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

/**
 * Batch module completion % for an enrolled course.
 * completed/total modules for BatchID; null when the batch has no modules.
 * Same formula as courses.php / progress.php.
 * See scripts/academic_progress_calculation.md
 */
function dashboard_module_pct($moduleTotal, $moduleCompleted)
{
    $total = (int) $moduleTotal;
    if ($total <= 0) {
        return null;
    }

    return (int) round(((int) $moduleCompleted / $total) * 100);
}

/**
 * Standard letter grade from marks out of 100.
 * A >= 90, B+ >= 80, B >= 70, C+ >= 65, C >= 55, S >= 40, F < 40
 */
function dashboard_marks_to_grade($marks)
{
    $marks = (int) round((float) $marks);

    if ($marks >= 90) {
        return 'A';
    }
    if ($marks >= 80) {
        return 'B+';
    }
    if ($marks >= 70) {
        return 'B';
    }
    if ($marks >= 65) {
        return 'C+';
    }
    if ($marks >= 55) {
        return 'C';
    }
    if ($marks >= 40) {
        return 'S';
    }
    return 'F';
}

function dashboard_format_lkr($amount)
{
    return 'LKR ' . number_format((float) $amount, 0);
}

function dashboard_format_date($date, $format = 'd M Y')
{
    $ts = $date ? strtotime((string) $date) : false;
    return $ts ? date($format, $ts) : '';
}

function dashboard_display_payment_status($status, $dueDate)
{
    if ($status === 'Paid') {
        return 'Paid';
    }

    $dueTs = $dueDate ? strtotime((string) $dueDate) : false;
    $today = strtotime(date('Y-m-d'));

    if ($dueTs && $dueTs < $today) {
        return 'Overdue';
    }

    return 'Due';
}

/**
 * @return array{status:string,label:string,is_late:bool}
 */
function dashboard_assignment_derive_status($dueDate, $submittedDate, $marks)
{
    $today = date('Y-m-d');
    $hasSubmission = $submittedDate !== null && $submittedDate !== '';
    $isLate = false;

    if ($hasSubmission && $dueDate !== null && $dueDate !== '' && $submittedDate > $dueDate) {
        $isLate = true;
    }

    if ($hasSubmission) {
        if ($marks === null || $marks === '') {
            return ['status' => 'submitted', 'label' => 'Submitted', 'is_late' => $isLate];
        }
        return ['status' => 'graded', 'label' => 'Graded', 'is_late' => $isLate];
    }

    if ($dueDate !== null && $dueDate !== '' && $dueDate < $today) {
        return ['status' => 'overdue', 'label' => 'Overdue', 'is_late' => false];
    }

    return ['status' => 'pending', 'label' => 'Pending', 'is_late' => false];
}

$parentInitials = parent_initials($parentName);
$parentFirstName = dashboard_first_name($parentName);

$studentFirstName = 'Student';
$attendanceRateDisplay = '0%';
$pendingAssignmentsCount = 0;
$averageGradeDisplay = '—';
$paymentDueDisplay = dashboard_format_lkr(0);
$coursePreview = [];
$upcomingItems = [];
$announcementPreview = [];
$paymentPreview = [];

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = dashboard_first_name($linkedStudent['StudentName']);
    $today = date('Y-m-d');

    // --- Attendance rate ---
    $attStmt = $conn->prepare(
        "SELECT a.attendance_status AS Status
         FROM attendance a
         WHERE a.student_id = ?"
    );
    $attStmt->bind_param("i", $studentId);
    $attStmt->execute();
    $attResult = $attStmt->get_result();
    $presentCount = 0;
    $absentCount = 0;
    while ($row = $attResult->fetch_assoc()) {
        if ($row['Status'] === 'absent') {
            $absentCount++;
        } else {
            $presentCount++;
        }
    }
    $attStmt->close();
    $attTotal = $presentCount + $absentCount;
    $attendanceRateDisplay = ($attTotal > 0
        ? (int) round(($presentCount / $attTotal) * 100)
        : 0) . '%';

    // --- Pending assignments count + upcoming pending list ---
    $assignStmt = $conn->prepare(
        "SELECT asg.assignment_id AS TestID, ax.title AS Title, asg.due_date AS DueDate,
                sub.submission_date AS SubmittedDate, sub.marks AS Marks
         FROM assignments asg
         INNER JOIN assessments ax ON ax.assessment_id = asg.assignment_id
         INNER JOIN enrollments e ON e.batch_id = ax.batch_id AND e.student_id = ?
         LEFT JOIN assignment_submissions sub
           ON sub.assignment_id = asg.assignment_id AND sub.student_id = ?
         ORDER BY asg.due_date ASC, ax.title ASC"
    );
    $assignStmt->bind_param("ii", $studentId, $studentId);
    $assignStmt->execute();
    $assignResult = $assignStmt->get_result();

    while ($row = $assignResult->fetch_assoc()) {
        $derived = dashboard_assignment_derive_status(
            $row['DueDate'],
            $row['SubmittedDate'],
            $row['Marks']
        );

        if ($derived['status'] === 'pending') {
            $pendingAssignmentsCount++;
            $upcomingItems[] = [
                'sort_date' => (string) ($row['DueDate'] ?? '9999-12-31'),
                'title' => $row['Title'],
                'date_label' => 'Due: ' . dashboard_format_date($row['DueDate'], 'd F Y'),
                'status_label' => 'Pending',
                'status_slug' => 'pending',
                'icon' => 'fa-file-pen',
            ];
        }
    }
    $assignStmt->close();

    // --- Average grade (percent + letter) ---
    $examMarksStmt = $conn->prepare(
        "SELECT att.score AS Marks, ax.total_marks AS TotalMarks
         FROM assessment_attempts att
         INNER JOIN assessments ax ON ax.assessment_id = att.assessment_id
         WHERE att.student_id = ? AND ax.assessment_type = 'exam' AND att.score IS NOT NULL"
    );
    $examMarksStmt->bind_param("i", $studentId);
    $examMarksStmt->execute();
    $examMarksResult = $examMarksStmt->get_result();
    $allMarks = [];
    while ($row = $examMarksResult->fetch_assoc()) {
        if ($row['Marks'] === null) {
            continue;
        }
        $total = (int) ($row['TotalMarks'] ?? 100);
        if ($total <= 0) {
            $total = 100;
        }
        $allMarks[] = (int) round(((int) $row['Marks'] / $total) * 100);
    }
    $examMarksStmt->close();

    if (count($allMarks) > 0) {
        $mean = array_sum($allMarks) / count($allMarks);
        $pct = (int) round($mean);
        $letter = dashboard_marks_to_grade($mean);
        $averageGradeDisplay = $pct . '% · ' . $letter;
    }

    // --- Payment outstanding + preview ---
    // The real schema records payments as transactions (payment_status,
    // payment_date) rather than scheduled dues with a due date, so
    // "Due"/"Overdue" here is derived from payment_status only.
    $paymentStmt = $conn->prepare(
        "SELECT p.amount AS Amount, p.payment_date AS PaymentDate, p.payment_status AS Status,
                COALESCE(c.course_name, 'Tuition Fee') AS ItemTitle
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
    $outstanding = 0.0;
    $paymentRows = [];

    while ($row = $paymentResult->fetch_assoc()) {
        $isPaid = $row['Status'] === 'paid';
        $displayStatus = $isPaid ? 'Paid' : ucfirst((string) $row['Status']);
        $amount = (float) $row['Amount'];

        if (!$isPaid) {
            $outstanding += $amount;
            $dateLabel = 'Recorded: ' . dashboard_format_date($row['PaymentDate'], 'd F Y');
        } else {
            $dateLabel = 'Paid: ' . dashboard_format_date($row['PaymentDate'], 'd F Y');
        }

        $paymentRows[] = [
            'title' => $row['ItemTitle'] ?: 'Tuition Fee',
            'date_label' => $dateLabel,
            'status_label' => $displayStatus,
            'status_slug' => strtolower($displayStatus),
            'icon' => $isPaid ? 'fa-receipt' : 'fa-credit-card',
        ];
    }
    $paymentStmt->close();

    $paymentDueDisplay = dashboard_format_lkr($outstanding);
    $paymentPreview = array_slice($paymentRows, 0, 3);

    // --- Course participation preview ---
    // "Stream" doesn't exist on courses in the real schema; the course's
    // subject name is used as the closest equivalent label.
    $enrollStmt = $conn->prepare(
        "SELECT c.course_id AS CourseID, c.course_name AS CourseName, sub.subject_name AS Stream,
                (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS ModuleCount,
                (SELECT COUNT(*) FROM student_module_progress smp
                  INNER JOIN modules m2 ON m2.module_id = smp.module_id
                  WHERE m2.course_id = c.course_id AND smp.student_id = e.student_id
                    AND smp.progress_status = 'completed') AS ModuleCompleted
         FROM enrollments e
         INNER JOIN batches b ON b.batch_id = e.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         LEFT JOIN subjects sub ON sub.subject_id = c.subject_id
         WHERE e.student_id = ?
         ORDER BY c.course_name ASC
         LIMIT 3"
    );
    $enrollStmt->bind_param("i", $studentId);
    $enrollStmt->execute();
    $enrollResult = $enrollStmt->get_result();

    while ($row = $enrollResult->fetch_assoc()) {
        $stream = trim((string) ($row['Stream'] ?? ''));
        if ($stream === '') {
            $stream = 'General';
        }
        $progressPct = dashboard_module_pct($row['ModuleCount'], $row['ModuleCompleted']);

        $coursePreview[] = [
            'course_name' => $row['CourseName'],
            'stream_label' => 'Advanced Level • ' . $stream,
            'icon' => dashboard_course_icon($row['CourseName']),
            'progress_pct' => $progressPct,
        ];
    }
    $enrollStmt->close();

    // --- Upcoming / overdue exams ---
    $examStmt = $conn->prepare(
        "SELECT ax.title AS Title, ex.exam_date AS ExamDate, att.attempt_id AS ResultID
         FROM exams ex
         INNER JOIN assessments ax ON ax.assessment_id = ex.exam_id
         INNER JOIN enrollments e ON e.batch_id = ax.batch_id AND e.student_id = ?
         LEFT JOIN assessment_attempts att ON att.assessment_id = ex.exam_id AND att.student_id = ?
         ORDER BY ex.exam_date ASC, ax.title ASC"
    );
    $examStmt->bind_param("ii", $studentId, $studentId);
    $examStmt->execute();
    $examResult = $examStmt->get_result();

    while ($row = $examResult->fetch_assoc()) {
        $examDate = (string) ($row['ExamDate'] ?? '');
        if ($examDate === '') {
            continue;
        }

        $hasResult = $row['ResultID'] !== null && $row['ResultID'] !== '';

        if ($examDate >= $today) {
            $upcomingItems[] = [
                'sort_date' => $examDate,
                'title' => $row['Title'],
                'date_label' => 'Date: ' . dashboard_format_date($examDate, 'd F Y'),
                'status_label' => 'Upcoming',
                'status_slug' => 'pending',
                'icon' => 'fa-clipboard-check',
            ];
        } elseif (!$hasResult) {
            $upcomingItems[] = [
                'sort_date' => $examDate,
                'title' => $row['Title'],
                'date_label' => 'Date: ' . dashboard_format_date($examDate, 'd F Y'),
                'status_label' => 'Overdue',
                'status_slug' => 'due',
                'icon' => 'fa-clipboard-check',
            ];
        }
    }
    $examStmt->close();

    usort($upcomingItems, static function ($a, $b) {
        return strcmp($a['sort_date'], $b['sort_date']);
    });
    $upcomingItems = array_slice($upcomingItems, 0, 5);

    // --- Announcements preview ---
    $annStmt = $conn->prepare(
        "SELECT a.title AS Title, a.content AS Content, a.posted_at AS PublishDate
         FROM announcements a
         WHERE a.status = 'published'
           AND (
             a.batch_id IS NULL
             OR a.batch_id IN (
                 SELECT e.batch_id FROM enrollments e WHERE e.student_id = ?
             )
           )
         ORDER BY a.posted_at DESC, a.announcement_id DESC
         LIMIT 3"
    );
    $annStmt->bind_param("i", $studentId);
    $annStmt->execute();
    $annResult = $annStmt->get_result();

    while ($row = $annResult->fetch_assoc()) {
        $announcementPreview[] = [
            'title' => $row['Title'],
            'content' => $row['Content'],
            'date_label' => dashboard_format_date($row['PublishDate'], 'j F Y'),
        ];
    }
    $annStmt->close();
}

$parentNameSafe = htmlspecialchars($parentName, ENT_QUOTES, 'UTF-8');
$parentInitialsSafe = htmlspecialchars($parentInitials, ENT_QUOTES, 'UTF-8');
$parentFirstNameSafe = htmlspecialchars($parentFirstName, ENT_QUOTES, 'UTF-8');
$studentFirstNameSafe = htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8');
$pageTitle = 'Dashboard';
$activeNav = 'dashboard.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             DASHBOARD CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- WELCOME BANNER -->

            <div class="welcome-banner">


                <div class="welcome-content">


                    <h1>
                        Welcome back, <?php echo $parentFirstNameSafe; ?>! 👋
                    </h1>


                    <p>
                        <?php if ($linkedStudent): ?>
                            Here's how <?php echo $studentFirstNameSafe; ?> is progressing in their studies.
                        <?php else: ?>
                            Link a student to this account to see learning progress here.
                        <?php endif; ?>
                    </p>


                </div>


                <div class="welcome-icon">

                    <i class="fa-solid fa-people-roof"></i>

                </div>


            </div>


            <?php if (!$linkedStudent): ?>

                <div class="dashboard-card">

                    <p>
                        No linked student found for this parent account.
                    </p>

                </div>

            <?php else: ?>


            <!-- =================================================
                 STATISTICS
            ================================================== -->

            <div class="stats-grid">


                <!-- Attendance -->

                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-calendar-check"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo htmlspecialchars($attendanceRateDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <span class="stat-label">
                            Attendance Rate
                        </span>

                    </div>


                </div>



                <!-- Assignments -->

                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-file-pen"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo (int) $pendingAssignmentsCount; ?>
                        </span>

                        <span class="stat-label">
                            Pending Assignments
                        </span>

                    </div>


                </div>



                <!-- Results -->

                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-award"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo htmlspecialchars($averageGradeDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <span class="stat-label">
                            Average Grade
                        </span>

                    </div>


                </div>



                <!-- Payments -->

                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-credit-card"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo htmlspecialchars($paymentDueDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <span class="stat-label">
                            Payment Due
                        </span>

                    </div>


                </div>


            </div>



            <!-- =================================================
                 DASHBOARD GRID
            ================================================== -->

            <div class="dashboard-grid">


                <!-- LEFT COLUMN -->

                <div>


                    <!-- COURSE PARTICIPATION -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Course Participation
                            </h3>


                            <a
                                href="courses.php"
                                class="view-all"
                            >

                                View All

                            </a>


                        </div>


                        <?php if (empty($coursePreview)): ?>

                            <p>
                                No course enrollments found.
                            </p>

                        <?php else: ?>

                            <?php foreach ($coursePreview as $course): ?>

                                <div class="course-item">


                                    <div class="course-icon">

                                        <i class="fa-solid <?php echo htmlspecialchars($course['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                    </div>


                                    <div class="course-info">

                                        <h4>
                                            <?php echo htmlspecialchars($course['course_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h4>

                                        <p>
                                            <?php echo htmlspecialchars($course['stream_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>

                                    </div>


                                    <div class="progress-container">

                                        <?php if ($course['progress_pct'] !== null): ?>

                                        <div class="progress-label">

                                            <span>
                                                Progress
                                            </span>

                                            <span>
                                                <?php echo (int) $course['progress_pct']; ?>%
                                            </span>

                                        </div>


                                        <div class="progress-bar">

                                            <div
                                                class="progress-fill"
                                                style="width: <?php echo (int) $course['progress_pct']; ?>%;"
                                            ></div>

                                        </div>

                                        <?php endif; ?>


                                    </div>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>



                    <!-- UPCOMING ASSIGNMENTS & EXAMS -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Upcoming Assignments & Exams
                            </h3>


                            <a
                                href="assignments.php"
                                class="view-all"
                            >

                                View All

                            </a>


                        </div>


                        <?php if (empty($upcomingItems)): ?>

                            <p>
                                No upcoming assignments or exams.
                            </p>

                        <?php else: ?>

                            <?php foreach ($upcomingItems as $item): ?>

                                <div class="assignment-item">


                                    <div class="assignment-icon">

                                        <i class="fa-solid <?php echo htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                    </div>


                                    <div class="assignment-info">

                                        <h4>
                                            <?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h4>

                                        <p>
                                            <?php echo htmlspecialchars($item['date_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>

                                    </div>


                                    <span class="status-badge status-<?php echo htmlspecialchars($item['status_slug'], ENT_QUOTES, 'UTF-8'); ?>">

                                        <?php echo htmlspecialchars($item['status_label'], ENT_QUOTES, 'UTF-8'); ?>

                                    </span>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>


                </div>



                <!-- RIGHT COLUMN -->

                <div>


                    <!-- ANNOUNCEMENTS -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Teacher Announcements
                            </h3>


                            <a
                                href="announcements.php"
                                class="view-all"
                            >

                                View All

                            </a>


                        </div>


                        <?php if (empty($announcementPreview)): ?>

                            <p>
                                No announcements yet.
                            </p>

                        <?php else: ?>

                            <?php foreach ($announcementPreview as $ann): ?>

                                <div class="announcement-item">


                                    <h4>
                                        <?php echo htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8'); ?>
                                    </h4>


                                    <p>
                                        <?php echo htmlspecialchars($ann['content'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>


                                    <div class="announcement-date">

                                        <?php echo htmlspecialchars($ann['date_label'], ENT_QUOTES, 'UTF-8'); ?>

                                    </div>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>



                    <!-- PAYMENT STATUS -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Payment Status
                            </h3>


                            <a
                                href="payments.php"
                                class="view-all"
                            >

                                View All

                            </a>


                        </div>


                        <?php if (empty($paymentPreview)): ?>

                            <p>
                                No payment records found.
                            </p>

                        <?php else: ?>

                            <?php foreach ($paymentPreview as $pay): ?>

                                <div class="assignment-item">


                                    <div class="assignment-icon">

                                        <i class="fa-solid <?php echo htmlspecialchars($pay['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                    </div>


                                    <div class="assignment-info">

                                        <h4>
                                            <?php echo htmlspecialchars($pay['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h4>

                                        <p>
                                            <?php echo htmlspecialchars($pay['date_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>

                                    </div>


                                    <span class="status-badge status-<?php echo htmlspecialchars($pay['status_slug'], ENT_QUOTES, 'UTF-8'); ?>">

                                        <?php echo htmlspecialchars($pay['status_label'], ENT_QUOTES, 'UTF-8'); ?>

                                    </span>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>



                    <!-- QUICK ACTIONS -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Quick Actions
                            </h3>


                        </div>



                        <div class="quick-actions">


                            <a
                                href="results.php"
                                class="quick-action"
                            >

                                <i class="fa-solid fa-award"></i>

                                Exam Results

                            </a>


                            <a
                                href="attendance.php"
                                class="quick-action"
                            >

                                <i class="fa-solid fa-calendar-check"></i>

                                Attendance

                            </a>


                            <a
                                href="contact.php"
                                class="quick-action"
                            >

                                <i class="fa-solid fa-comments"></i>

                                Contact Teacher

                            </a>


                            <a
                                href="meetings.php"
                                class="quick-action"
                            >

                                <i class="fa-solid fa-handshake"></i>

                                Request Meeting

                            </a>


                        </div>


                    </div>


                </div>


            </div>


            <?php endif; ?>


        </section>
<script src="../assets/js/parent.js"></script>
<?php require '../includes/layout_bottom.php'; ?>
