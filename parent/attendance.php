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

function attendance_course_slug($courseName)
{
    $slug = strtolower(trim((string) $courseName));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: 'course';
}

function attendance_course_icon($courseName)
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

function attendance_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

$parentInitials = parent_initials($parentName);

$attendanceRows = [];
$courseOptions = [];
$presentCount = 0;
$absentCount = 0;
$attendanceRate = 0;
$studentFirstName = 'Student';

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = attendance_first_name($linkedStudent['StudentName']);

    $attendanceStmt = $conn->prepare(
        "SELECT cs.class_date AS AttendanceDate,
                CASE WHEN a.attendance_status = 'absent' THEN 'Absent' ELSE 'Present' END AS Status,
                c.course_id AS CourseID, c.course_name AS CourseName,
                cs.start_time AS StartTime, cs.end_time AS EndTime
         FROM attendance a
         INNER JOIN class_sessions cs ON cs.session_id = a.session_id
         INNER JOIN batches b ON b.batch_id = cs.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         WHERE a.student_id = ?
         ORDER BY cs.class_date DESC, cs.start_time DESC"
    );
    $attendanceStmt->bind_param("i", $studentId);
    $attendanceStmt->execute();
    $attendanceResult = $attendanceStmt->get_result();

    while ($row = $attendanceResult->fetch_assoc()) {
        $status = $row['Status'] === 'Absent' ? 'Absent' : 'Present';
        if ($status === 'Present') {
            $presentCount++;
        } else {
            $absentCount++;
        }

        $courseId = (int) $row['CourseID'];
        $courseOptions[$courseId] = $row['CourseName'];

        $start = strtotime($row['StartTime']);
        $end = strtotime($row['EndTime']);
        $date = strtotime($row['AttendanceDate']);

        $attendanceRows[] = [
            'date_label' => $date ? date('d M Y', $date) : '',
            'course_name' => $row['CourseName'],
            'course_slug' => attendance_course_slug($row['CourseName']),
            'course_icon' => attendance_course_icon($row['CourseName']),
            'time_label' => ($start && $end)
                ? date('g:i A', $start) . ' - ' . date('g:i A', $end)
                : '',
            'status' => $status,
            'status_slug' => strtolower($status),
        ];
    }

    $attendanceStmt->close();

    $total = $presentCount + $absentCount;
    $attendanceRate = $total > 0 ? (int) round(($presentCount / $total) * 100) : 0;
}

$hasRecords = count($attendanceRows) > 0;
$pageTitle = htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8') . "'s Attendance";
$pageTitle = 'LEARNFLOW';
$activeNav = 'attendance.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="attendance-page-header">


                <div>

                    <h1>
                        <?php echo $pageTitle; ?>
                    </h1>

                    <p>
                        Overview of class attendance for all enrolled courses this term.
                    </p>

                </div>


                <div class="attendance-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo $hasRecords ? $attendanceRate . '%' : '0%'; ?>
                        </strong>

                        <span>
                            Attendance Rate
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $presentCount; ?>
                        </strong>

                        <span>
                            Present
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $absentCount; ?>
                        </strong>

                        <span>
                            Absent
                        </span>

                    </div>


                </div>


            </div>



            <!-- SEARCH AND FILTERS -->

            <div class="attendance-filter-card">


                <div class="attendance-search">


                    <i class="fa-solid fa-magnifying-glass"></i>


                    <input
                        type="text"
                        id="attendanceSearch"
                        placeholder="Search by course..."
                    >


                </div>



                <select
                    id="courseFilter"
                    class="attendance-filter"
                >

                    <option value="all">
                        All Courses
                    </option>

                    <?php foreach ($courseOptions as $courseName): ?>
                        <option value="<?php echo htmlspecialchars(attendance_course_slug($courseName), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($courseName, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>

                </select>



                <select
                    id="statusFilter"
                    class="attendance-filter"
                >

                    <option value="all">
                        All Status
                    </option>

                    <option value="present">
                        Present
                    </option>

                    <option value="absent">
                        Absent
                    </option>

                </select>


            </div>



            <!-- ATTENDANCE TABLE -->

            <div
                class="attendance-table-card"
                <?php echo $hasRecords ? '' : 'style="display: none;"'; ?>
            >


                <table
                    class="attendance-table"
                    id="attendanceTable"
                >


                    <thead>

                        <tr>

                            <th>Date</th>

                            <th>Course</th>

                            <th>Time</th>

                            <th>Status</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($attendanceRows as $row): ?>
                            <tr
                                class="attendance-row"
                                data-course="<?php echo htmlspecialchars($row['course_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-status="<?php echo htmlspecialchars($row['status_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                            >

                                <td><?php echo htmlspecialchars($row['date_label'], ENT_QUOTES, 'UTF-8'); ?></td>

                                <td>

                                    <span class="attendance-course">

                                        <i class="fa-solid <?php echo htmlspecialchars($row['course_icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                        <?php echo htmlspecialchars($row['course_name'], ENT_QUOTES, 'UTF-8'); ?>

                                    </span>

                                </td>

                                <td><?php echo htmlspecialchars($row['time_label'], ENT_QUOTES, 'UTF-8'); ?></td>

                                <td>

                                    <span class="status-badge status-<?php echo htmlspecialchars($row['status_slug'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>

                                </td>

                            </tr>
                        <?php endforeach; ?>

                    </tbody>


                </table>


            </div>



            <!-- NO RESULTS -->

            <div
                id="noAttendance"
                class="no-attendance"
                <?php echo $hasRecords ? '' : 'style="display: flex;"'; ?>
            >

                <i class="fa-solid fa-calendar-xmark"></i>

                <h3>
                    No Attendance Records Found
                </h3>

                <p>
                    <?php echo $hasRecords
                        ? 'Try changing your search or filter options.'
                        : 'There are no attendance records to show yet.'; ?>
                </p>

            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<script>


document.addEventListener(
    "DOMContentLoaded",
    function () {


        const searchInput =
            document.getElementById("attendanceSearch");


        const courseFilter =
            document.getElementById("courseFilter");


        const statusFilter =
            document.getElementById("statusFilter");


        const attendanceRows =
            document.querySelectorAll(".attendance-row");


        const attendanceTableCard =
            document.querySelector(".attendance-table-card");


        const noAttendance =
            document.getElementById("noAttendance");


        const emptyMessage =
            noAttendance.querySelector("p");


        const hasServerRecords =
            attendanceRows.length > 0;



        function filterAttendance() {


            const searchValue =
                searchInput.value
                    .toLowerCase()
                    .trim();


            const selectedCourse =
                courseFilter.value;


            const selectedStatus =
                statusFilter.value;


            let visibleCount = 0;



            attendanceRows.forEach(
                function (row) {


                    const course =
                        row.getAttribute("data-course") || "";


                    const status =
                        row.getAttribute("data-status") || "";


                    const courseText =
                        row
                            .querySelector(".attendance-course")
                            .textContent
                            .toLowerCase()
                            .trim();


                    const matchesSearch =
                        searchValue === "" ||
                        courseText.includes(searchValue);


                    const matchesCourse =
                        selectedCourse === "all" ||
                        course === selectedCourse;


                    const matchesStatus =
                        selectedStatus === "all" ||
                        status === selectedStatus;


                    const isVisible =
                        matchesSearch &&
                        matchesCourse &&
                        matchesStatus;


                    row.style.display =
                        isVisible ? "" : "none";


                    if (isVisible) {
                        visibleCount++;
                    }

                }
            );


            if (!hasServerRecords || visibleCount === 0) {
                attendanceTableCard.style.display = "none";
                noAttendance.style.display = "flex";
                emptyMessage.textContent = hasServerRecords
                    ? "Try changing your search or filter options."
                    : "There are no attendance records to show yet.";
            } else {
                attendanceTableCard.style.display = "";
                noAttendance.style.display = "none";
            }

        }


        searchInput.addEventListener("input", filterAttendance);


        courseFilter.addEventListener("change", filterAttendance);


        statusFilter.addEventListener("change", filterAttendance);


    }
);


</script>
<?php require '../includes/layout_bottom.php'; ?>
