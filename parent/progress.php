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

function progress_course_icon($courseName)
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

function progress_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

/**
 * Standard letter grade from marks out of 100.
 * A >= 90, B+ >= 80, B >= 70, C+ >= 65, C >= 55, S >= 40, F < 40
 */
function progress_marks_to_grade($marks)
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

function progress_short_exam_title($title)
{
    $title = trim((string) $title);
    if (strcasecmp($title, 'Mid-Term Examination') === 0) {
        return 'Mid-Term';
    }
    return $title !== '' ? $title : 'Exam';
}

function progress_trend_from_scores(array $scores)
{
    $scored = array_values(array_filter($scores, static function ($v) {
        return $v !== null;
    }));

    if (count($scored) < 2) {
        return ['label' => 'Stable', 'slug' => 'stable', 'icon' => 'fa-minus'];
    }

    $first = (int) $scored[0];
    $last = (int) $scored[count($scored) - 1];

    if ($last > $first) {
        return ['label' => 'Improving', 'slug' => 'up', 'icon' => 'fa-arrow-trend-up'];
    }
    if ($last < $first) {
        return ['label' => 'Declining', 'slug' => 'down', 'icon' => 'fa-arrow-trend-down'];
    }

    return ['label' => 'Stable', 'slug' => 'stable', 'icon' => 'fa-minus'];
}

/**
 * Batch module completion % for an enrolled course.
 * completed/total modules for BatchID; null when the batch has no modules.
 * See scripts/academic_progress_calculation.md
 */
function progress_module_pct($moduleTotal, $moduleCompleted)
{
    $total = (int) $moduleTotal;
    if ($total <= 0) {
        return null;
    }

    return (int) round(((int) $moduleCompleted / $total) * 100);
}

$parentInitials = parent_initials($parentName);

$studentFirstName = 'Student';
$trendRows = [];
$columnTitles = ['Test 1', 'Test 2', 'Mid-Term'];
$allMarks = [];
$improvingCount = 0;
$needsAttentionCount = 0;
$averageGrade = '—';
$hasExamData = false;
$overviewCourses = [];
$overallProgressDisplay = '—';

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = progress_first_name($linkedStudent['StudentName']);

    $overviewStmt = $conn->prepare(
        "SELECT c.course_id AS CourseID, c.course_name AS CourseName,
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
                    AND smp.progress_status = 'completed') AS ModuleCompleted
         FROM enrollments e
         INNER JOIN batches b ON b.batch_id = e.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         LEFT JOIN subjects sub ON sub.subject_id = c.subject_id
         WHERE e.student_id = ?
         ORDER BY c.course_name ASC"
    );
    $overviewStmt->bind_param("i", $studentId);
    $overviewStmt->execute();
    $overviewResult = $overviewStmt->get_result();
    $progressPcts = [];
    while ($row = $overviewResult->fetch_assoc()) {
        $courseId = (int) $row['CourseID'];
        $teacherName = trim((string) ($row['TeacherName'] ?? ''));
        $stream = trim((string) ($row['Stream'] ?? ''));
        $progressPct = progress_module_pct($row['ModuleCount'], $row['ModuleCompleted']);
        if ($progressPct !== null) {
            $progressPcts[] = $progressPct;
        }
        $overviewCourses[] = [
            'course_id' => $courseId,
            'course_name' => $row['CourseName'],
            'teacher_name' => $teacherName !== '' ? $teacherName : '—',
            'stream' => $stream !== '' ? $stream : 'General',
            'icon' => progress_course_icon($row['CourseName']),
            'progress_pct' => $progressPct,
            'module_count' => (int) $row['ModuleCount'],
        ];
    }
    $overviewStmt->close();

    if (count($progressPcts) > 0) {
        $overallProgressDisplay = (int) round(array_sum($progressPcts) / count($progressPcts)) . '%';
    }

    $examStmt = $conn->prepare(
        "SELECT c.course_id AS CourseID, c.course_name AS CourseName,
                ax.title AS Title, ax.total_marks AS TotalMarks,
                ex.exam_date AS ExamDate, att.score AS Marks, att.grade AS Grade
         FROM assessment_attempts att
         INNER JOIN assessments ax ON ax.assessment_id = att.assessment_id
         INNER JOIN exams ex ON ex.exam_id = ax.assessment_id
         INNER JOIN batches b ON b.batch_id = ax.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         WHERE att.student_id = ?
           AND ax.assessment_type = 'exam'
           AND att.score IS NOT NULL
         ORDER BY c.course_name ASC, ex.exam_date ASC, ax.assessment_id ASC"
    );
    $examStmt->bind_param("i", $studentId);
    $examStmt->execute();
    $examResult = $examStmt->get_result();

    $byCourse = [];
    while ($row = $examResult->fetch_assoc()) {
        $courseId = (int) $row['CourseID'];
        if (!isset($byCourse[$courseId])) {
            $byCourse[$courseId] = [
                'course_name' => $row['CourseName'],
                'exams' => [],
            ];
        }

        $total = (int) ($row['TotalMarks'] ?? 100);
        if ($total <= 0) {
            $total = 100;
        }
        $marks = $row['Marks'] !== null ? (int) $row['Marks'] : null;
        if ($marks !== null) {
            // Normalize to out-of-100 for display when TotalMarks differs
            $pct = (int) round(($marks / $total) * 100);
            $allMarks[] = $pct;
        }

        $byCourse[$courseId]['exams'][] = [
            'title' => $row['Title'],
            'marks' => $marks !== null ? (int) round(($marks / $total) * 100) : null,
            'exam_date' => $row['ExamDate'],
        ];
    }
    $examStmt->close();

    foreach ($byCourse as $course) {
        $exams = $course['exams'];
        $lastThree = array_slice($exams, -3);
        if (count($lastThree) === 0) {
            continue;
        }

        $scores = [];
        $titles = [];
        foreach ($lastThree as $exam) {
            $scores[] = $exam['marks'];
            $titles[] = progress_short_exam_title($exam['title']);
        }

        while (count($scores) < 3) {
            $scores[] = null;
            $titles[] = '—';
        }

        $trend = progress_trend_from_scores($scores);
        if ($trend['label'] === 'Improving') {
            $improvingCount++;
        } elseif ($trend['label'] === 'Declining') {
            $needsAttentionCount++;
        }

        $trendRows[] = [
            'course_name' => $course['course_name'],
            'course_icon' => progress_course_icon($course['course_name']),
            'scores' => $scores,
            'titles' => $titles,
            'trend' => $trend,
        ];
    }

    if (!empty($trendRows)) {
        $hasExamData = true;
        // Prefer column headers from a row that has three titled exams
        foreach ($trendRows as $row) {
            $usable = true;
            foreach ($row['titles'] as $t) {
                if ($t === '—') {
                    $usable = false;
                    break;
                }
            }
            if ($usable) {
                $columnTitles = $row['titles'];
                break;
            }
        }
    }

    if (count($allMarks) > 0) {
        $mean = array_sum($allMarks) / count($allMarks);
        $averageGrade = progress_marks_to_grade($mean);
    }
}

$pageTitle = htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8') . "'s Academic Progress";
$pageTitle = 'LEARNFLOW';
$activeNav = 'progress.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="progress-page-header">


                <div>

                    <h1>
                        <?php echo $pageTitle; ?>
                    </h1>

                    <p>
                        A summary of course completion and academic performance this term.
                    </p>

                </div>


                <div class="progress-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo htmlspecialchars($overallProgressDisplay, ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <span>
                            Overall Progress
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo htmlspecialchars($averageGrade, ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <span>
                            Average Grade
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $improvingCount; ?>
                        </strong>

                        <span>
                            Improving
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $needsAttentionCount; ?>
                        </strong>

                        <span>
                            Needs Attention
                        </span>

                    </div>


                </div>


            </div>



            <!-- =================================================
                 COURSE PROGRESS OVERVIEW
                 (batch module completion: completed / total modules)
            ================================================== -->

            <div class="progress-section">


                <div class="dashboard-card">


                    <div class="card-header">


                        <h3>
                            Course Progress Overview
                        </h3>


                        <a
                            href="courses.php"
                            class="view-all"
                        >

                            View Courses

                        </a>


                    </div>


                    <?php if (!$linkedStudent): ?>

                        <p>
                            No linked student found for this parent account.
                        </p>

                    <?php elseif (empty($overviewCourses)): ?>

                        <p>
                            No course enrollments found for
                            <?php echo htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8'); ?>.
                        </p>

                    <?php else: ?>

                        <?php foreach ($overviewCourses as $ov): ?>

                            <div class="course-item">


                                <div class="course-icon">

                                    <i class="fa-solid <?php echo htmlspecialchars($ov['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                </div>


                                <div class="course-info">

                                    <h4>
                                        <?php echo htmlspecialchars($ov['course_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </h4>

                                    <p>
                                        <?php
                                        echo htmlspecialchars(
                                            $ov['teacher_name'] . ' • ' . $ov['stream'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>
                                    </p>

                                </div>


                                <div class="progress-container">

                                    <?php if ($ov['progress_pct'] !== null): ?>

                                    <div class="progress-label">

                                        <span>
                                            Progress
                                        </span>

                                        <span>
                                            <?php echo (int) $ov['progress_pct']; ?>%
                                        </span>

                                    </div>


                                    <div class="progress-bar">

                                        <div
                                            class="progress-fill"
                                            style="width: <?php echo (int) $ov['progress_pct']; ?>%;"
                                        ></div>

                                    </div>

                                    <?php endif; ?>


                                </div>


                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>


                </div>


            </div>



            <!-- =================================================
                 PERFORMANCE TREND (live)
            ================================================== -->

            <div class="progress-section">


                <div class="dashboard-card">


                    <div class="card-header">


                        <h3>
                            Test & Exam Performance Trend
                        </h3>


                        <a
                            href="results.php"
                            class="view-all"
                        >

                            View All Results

                        </a>


                    </div>



                    <div class="performance-table-card">

                        <?php if (!$linkedStudent): ?>

                            <p>
                                No linked student found for this parent account.
                            </p>

                        <?php elseif (!$hasExamData): ?>

                            <p>
                                No exam results available yet for
                                <?php echo htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8'); ?>.
                            </p>

                        <?php else: ?>

                        <table class="performance-table">


                            <thead>

                                <tr>

                                    <th>Course</th>

                                    <?php foreach ($columnTitles as $colTitle): ?>
                                        <th>
                                            <?php echo htmlspecialchars($colTitle, ENT_QUOTES, 'UTF-8'); ?>
                                        </th>
                                    <?php endforeach; ?>

                                    <th>Trend</th>

                                </tr>

                            </thead>


                            <tbody>

                                <?php foreach ($trendRows as $row): ?>

                                <tr>

                                    <td>

                                        <span class="performance-course">

                                            <i class="fa-solid <?php echo htmlspecialchars($row['course_icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                            <?php echo htmlspecialchars($row['course_name'], ENT_QUOTES, 'UTF-8'); ?>

                                        </span>

                                    </td>

                                    <?php foreach ($row['scores'] as $score): ?>
                                        <td>
                                            <?php
                                            echo $score === null
                                                ? '—'
                                                : htmlspecialchars((string) $score, ENT_QUOTES, 'UTF-8') . '%';
                                            ?>
                                        </td>
                                    <?php endforeach; ?>

                                    <td>

                                        <span class="trend-indicator trend-<?php echo htmlspecialchars($row['trend']['slug'], ENT_QUOTES, 'UTF-8'); ?>">

                                            <i class="fa-solid <?php echo htmlspecialchars($row['trend']['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                                            <?php echo htmlspecialchars($row['trend']['label'], ENT_QUOTES, 'UTF-8'); ?>

                                        </span>

                                    </td>

                                </tr>

                                <?php endforeach; ?>

                            </tbody>


                        </table>

                        <?php endif; ?>


                    </div>


                </div>


            </div>



            <!-- =================================================
                 TEACHER REMARKS (commented out — no remarks table yet)
            ==================================================

            <div class="progress-section">


                <div class="dashboard-card">


                    <div class="card-header">


                        <h3>
                            Teacher Remarks
                        </h3>


                    </div>



                    <div class="remark-item">


                        <div class="remark-header">

                            <span class="remark-course">

                                <i class="fa-solid fa-flask"></i>

                                Chemistry

                            </span>

                            <span class="remark-date">
                                30 Jul 2026
                            </span>

                        </div>


                        <p class="remark-text">

                            Alex's performance has declined slightly over the last two
                            tests. Additional practice on organic chemistry topics is
                            recommended before the mid-term examination.

                        </p>


                    </div>



                    <div class="remark-item">


                        <div class="remark-header">

                            <span class="remark-course">

                                <i class="fa-solid fa-calculator"></i>

                                Combined Mathematics

                            </span>

                            <span class="remark-date">
                                26 Jul 2026
                            </span>

                        </div>


                        <p class="remark-text">

                            Great improvement in calculus problem-solving. Alex is
                            actively participating in class discussions and completing
                            all assignments on time.

                        </p>


                    </div>



                    <div class="remark-item">


                        <div class="remark-header">

                            <span class="remark-course">

                                <i class="fa-solid fa-atom"></i>

                                Physics

                            </span>

                            <span class="remark-date">
                                20 Jul 2026
                            </span>

                        </div>


                        <p class="remark-text">

                            Steady progress in mechanics and wave theory. Encourage
                            Alex to revise past paper questions ahead of the next
                            assessment.

                        </p>


                    </div>


                </div>


            </div>

            ================================================== -->


        </section>
<script src="../assets/js/parent.js"></script>
<?php require '../includes/layout_bottom.php'; ?>
