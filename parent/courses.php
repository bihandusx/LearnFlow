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

function courses_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

function courses_course_icon($courseName)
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

function courses_banner_class($courseName)
{
    $name = strtolower((string) $courseName);

    if (strpos($name, 'math') !== false) {
        return 'mathematics-banner';
    }
    if (strpos($name, 'physics') !== false) {
        return 'physics-banner';
    }
    if (strpos($name, 'chemistry') !== false) {
        return 'chemistry-banner';
    }
    if (strpos($name, 'english') !== false) {
        return 'english-banner';
    }

    return 'english-banner';
}

/**
 * Batch module completion % for an enrolled course.
 * completed/total modules for BatchID; null when the batch has no modules.
 * See scripts/academic_progress_calculation.md
 */
function courses_module_pct($moduleTotal, $moduleCompleted)
{
    $total = (int) $moduleTotal;
    if ($total <= 0) {
        return null;
    }

    return (int) round(((int) $moduleCompleted / $total) * 100);
}

$parentInitials = parent_initials($parentName);

$studentFirstName = 'Student';
$courseCards = [];
$enrolledCount = 0;
$avgAttendanceDisplay = '—';
$assignmentCompletionDisplay = '—';
$averageProgressDisplay = '—';

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = courses_first_name($linkedStudent['StudentName']);

    $enrollStmt = $conn->prepare(
        "SELECT e.enrollment_status AS EnrollmentStatus, e.batch_id AS BatchID,
                c.course_id AS CourseID, c.course_name AS CourseName,
                sub.subject_name AS Stream,
                (SELECT tu.fullname
                   FROM teacher_courses tc
                   INNER JOIN user_accounts tu ON tu.user_id = tc.teacher_id
                  WHERE tc.course_id = c.course_id
                  ORDER BY tu.fullname ASC
                  LIMIT 1) AS TeacherName,
                (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.course_id) AS ModuleCount,
                (SELECT COUNT(*) FROM student_module_progress smp
                  INNER JOIN modules m2 ON m2.module_id = smp.module_id
                  WHERE m2.course_id = c.course_id
                    AND smp.student_id = e.student_id
                    AND smp.progress_status = 'completed') AS ModuleCompleted,
                (SELECT COUNT(*) FROM attendance a
                  INNER JOIN class_sessions cs ON cs.session_id = a.session_id
                  INNER JOIN batches b2 ON b2.batch_id = cs.batch_id
                  WHERE a.student_id = ? AND b2.course_id = c.course_id) AS AttTotal,
                (SELECT COUNT(*) FROM attendance a
                  INNER JOIN class_sessions cs ON cs.session_id = a.session_id
                  INNER JOIN batches b2 ON b2.batch_id = cs.batch_id
                  WHERE a.student_id = ? AND b2.course_id = c.course_id
                    AND a.attendance_status IN ('present','late')) AS AttPresent,
                (SELECT COUNT(*) FROM assignments a
                  INNER JOIN assessments ax ON ax.assessment_id = a.assignment_id
                  WHERE ax.batch_id = e.batch_id) AS AssignTotal,
                (SELECT COUNT(*) FROM assignments a
                  INNER JOIN assessments ax ON ax.assessment_id = a.assignment_id
                  INNER JOIN assignment_submissions s
                    ON s.assignment_id = a.assignment_id AND s.student_id = ?
                  WHERE ax.batch_id = e.batch_id) AS AssignSubmitted,
                (SELECT COUNT(*) FROM discussion_posts dp
                  INNER JOIN discussion_forums df ON df.forum_id = dp.forum_id
                  WHERE df.batch_id = e.batch_id AND dp.user_id = e.student_id) AS ForumPosts
         FROM enrollments e
         INNER JOIN batches b ON b.batch_id = e.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         LEFT JOIN subjects sub ON sub.subject_id = c.subject_id
         WHERE e.student_id = ?
         ORDER BY c.course_name ASC"
    );
    $enrollStmt->bind_param("iiii", $studentId, $studentId, $studentId, $studentId);
    $enrollStmt->execute();
    $enrollResult = $enrollStmt->get_result();

    $attPresentSum = 0;
    $attTotalSum = 0;
    $assignSubmittedSum = 0;
    $assignTotalSum = 0;
    $progressPcts = [];

    while ($row = $enrollResult->fetch_assoc()) {
        $courseId = (int) $row['CourseID'];
        $attTotal = (int) $row['AttTotal'];
        $attPresent = (int) $row['AttPresent'];
        $assignTotal = (int) $row['AssignTotal'];
        $assignSubmitted = (int) $row['AssignSubmitted'];

        $attPresentSum += $attPresent;
        $attTotalSum += $attTotal;
        $assignSubmittedSum += $assignSubmitted;
        $assignTotalSum += $assignTotal;

        $attendancePct = $attTotal > 0
            ? (int) round(($attPresent / $attTotal) * 100)
            : null;

        $statusRaw = trim((string) ($row['EnrollmentStatus'] ?? 'Active'));
        $isCompleted = strcasecmp($statusRaw, 'Completed') === 0;
        $stream = trim((string) ($row['Stream'] ?? ''));
        $teacherName = trim((string) ($row['TeacherName'] ?? ''));
        $progressPct = courses_module_pct($row['ModuleCount'], $row['ModuleCompleted']);
        if ($progressPct !== null) {
            $progressPcts[] = $progressPct;
        }

        $courseCards[] = [
            'course_id' => $courseId,
            'course_name' => $row['CourseName'],
            'stream' => $stream !== '' ? strtoupper($stream) : 'GENERAL',
            'teacher_name' => $teacherName !== '' ? $teacherName : '—',
            'module_count' => (int) $row['ModuleCount'],
            'status_label' => $isCompleted ? 'Completed' : ($statusRaw !== '' ? $statusRaw : 'Active'),
            'is_completed' => $isCompleted,
            'banner_class' => courses_banner_class($row['CourseName']),
            'icon' => courses_course_icon($row['CourseName']),
            'progress_pct' => $progressPct,
            'attendance_display' => $attendancePct !== null ? $attendancePct . '%' : '—',
            'assignments_display' => $assignTotal > 0
                ? $assignSubmitted . '/' . $assignTotal
                : '0/0',
            'forum_posts' => (int) $row['ForumPosts'],
        ];
    }

    $enrollStmt->close();

    $enrolledCount = count($courseCards);

    if (count($progressPcts) > 0) {
        $averageProgressDisplay = (int) round(array_sum($progressPcts) / count($progressPcts)) . '%';
    }

    if ($attTotalSum > 0) {
        $avgAttendanceDisplay = (int) round(($attPresentSum / $attTotalSum) * 100) . '%';
    }

    if ($assignTotalSum > 0) {
        $assignmentCompletionDisplay = (int) round(($assignSubmittedSum / $assignTotalSum) * 100) . '%';
    }
}
$pageTitle = 'LEARNFLOW';
$activeNav = 'courses.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             COURSE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="courses-page-header">


                <div>

                    <h1>
                        <?php echo htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8'); ?>'s Course Participation
                    </h1>

                    <p>
                        Track enrollment, progress and engagement in every course.
                    </p>

                </div>


                <button
                    type="button"
                    class="download-report-btn"
                    id="downloadReportButton"
                >

                    <i class="fa-solid fa-download"></i>

                    Download Report

                </button>


            </div>



            <!-- PARTICIPATION STATISTICS -->

            <div class="stats-grid">


                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-book-open"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo (int) $enrolledCount; ?>
                        </span>

                        <span class="stat-label">
                            Enrolled Courses
                        </span>

                    </div>


                </div>



                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-calendar-check"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo htmlspecialchars($avgAttendanceDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <span class="stat-label">
                            Average Attendance
                        </span>

                    </div>


                </div>



                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-file-circle-check"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo htmlspecialchars($assignmentCompletionDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <span class="stat-label">
                            Assignment Completion
                        </span>

                    </div>


                </div>



                <div class="stat-card">


                    <div class="stat-icon">

                        <i class="fa-solid fa-chart-line"></i>

                    </div>


                    <div class="stat-info">

                        <span class="stat-number">
                            <?php echo htmlspecialchars($averageProgressDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <span class="stat-label">
                            Average Progress
                        </span>

                    </div>


                </div>


            </div>



            <!-- =================================================
                 ENROLLED COURSES
            ================================================== -->

            <div class="course-grid">

                <?php if (!$linkedStudent): ?>

                    <p>
                        No linked student found for this parent account.
                    </p>

                <?php elseif (empty($courseCards)): ?>

                    <p>
                        No course enrollments found for
                        <?php echo htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8'); ?>.
                    </p>

                <?php else: ?>

                    <?php foreach ($courseCards as $card): ?>

                        <div class="course-card">


                            <div class="course-card-banner <?php echo htmlspecialchars($card['banner_class'], ENT_QUOTES, 'UTF-8'); ?>">

                                <i class="fa-solid <?php echo htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                <span>
                                    <?php echo htmlspecialchars($card['stream'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>

                            </div>


                            <div class="course-card-body">


                                <div class="course-status<?php echo $card['is_completed'] ? ' completed-status' : ''; ?>">

                                    <span<?php echo $card['is_completed'] ? '' : ' class="course-active"'; ?>>
                                        <?php echo htmlspecialchars($card['status_label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>

                                </div>


                                <h3>
                                    <?php echo htmlspecialchars($card['course_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </h3>


                                <div class="course-meta">

                                    <span>

                                        <i class="fa-solid fa-user-tie"></i>

                                        <?php echo htmlspecialchars($card['teacher_name'], ENT_QUOTES, 'UTF-8'); ?>

                                    </span>

                                    <span>

                                        <i class="fa-solid fa-layer-group"></i>

                                        <?php echo (int) $card['module_count']; ?> Modules

                                    </span>

                                </div>


                                <div class="course-progress">

                                    <?php if ($card['progress_pct'] !== null): ?>

                                    <div class="course-progress-label">

                                        <span>
                                            Course Progress
                                        </span>

                                        <strong>
                                            <?php echo (int) $card['progress_pct']; ?>%
                                        </strong>

                                    </div>


                                    <div class="course-progress-bar">

                                        <div
                                            class="course-progress-fill<?php echo $card['is_completed'] ? ' completed-fill' : ''; ?>"
                                            style="width: <?php echo (int) $card['progress_pct']; ?>%;"
                                        ></div>

                                    </div>

                                    <?php endif; ?>


                                </div>


                                <div class="participation-metrics">


                                    <div class="participation-metric">

                                        <strong><?php echo htmlspecialchars($card['attendance_display'], ENT_QUOTES, 'UTF-8'); ?></strong>

                                        <span>Attendance</span>

                                    </div>


                                    <div class="participation-metric">

                                        <strong><?php echo htmlspecialchars($card['assignments_display'], ENT_QUOTES, 'UTF-8'); ?></strong>

                                        <span>Assignments</span>

                                    </div>


                                    <div class="participation-metric">

                                        <strong><?php echo (int) $card['forum_posts']; ?></strong>

                                        <span>Forum Posts</span>

                                    </div>


                                </div>


                                <a
                                    href="progress.php"
                                    class="view-details-btn"
                                >

                                    View Details

                                    <i class="fa-solid fa-arrow-right"></i>

                                </a>


                            </div>


                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<script>


document.addEventListener(
    "DOMContentLoaded",
    function () {


        const downloadButton =
            document.getElementById("downloadReportButton");


        if (downloadButton) {


            downloadButton.addEventListener(
                "click",
                function () {


                    alert(
                        "The course participation report download will be connected to the backend later."
                    );


                }
            );


        }


    }
);


</script>
<?php require '../includes/layout_bottom.php'; ?>
