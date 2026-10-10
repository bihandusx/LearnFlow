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

function announcements_course_slug($courseName)
{
    $slug = strtolower(trim((string) $courseName));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: 'course';
}

function announcements_course_icon($courseName)
{
    $name = strtolower((string) $courseName);

    if ($name === '' || $name === 'general') {
        return 'fa-bullhorn';
    }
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

function announcements_first_name($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return !empty($parts[0]) ? $parts[0] : 'Student';
}

$parentInitials = parent_initials($parentName);

$studentFirstName = 'Student';
$announcementCards = [];
$courseOptions = [];
$urgentCount = 0;

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];
    $studentFirstName = announcements_first_name($linkedStudent['StudentName']);

    $enrollStmt = $conn->prepare(
        "SELECT c.course_id AS CourseID, c.course_name AS CourseName
         FROM enrollments e
         INNER JOIN batches b ON b.batch_id = e.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         WHERE e.student_id = ?
         ORDER BY c.course_name ASC"
    );
    $enrollStmt->bind_param("i", $studentId);
    $enrollStmt->execute();
    $enrollResult = $enrollStmt->get_result();

    while ($row = $enrollResult->fetch_assoc()) {
        $slug = announcements_course_slug($row['CourseName']);
        $courseOptions[$slug] = $row['CourseName'];
    }
    $enrollStmt->close();

    $annStmt = $conn->prepare(
        "SELECT a.title AS Title, a.content AS Content, a.posted_at AS PublishDate,
                'Normal' AS Priority, a.batch_id AS BatchID,
                c.course_id AS CourseID, c.course_name AS CourseName
         FROM announcements a
         LEFT JOIN batches b ON b.batch_id = a.batch_id
         LEFT JOIN courses c ON c.course_id = b.course_id
         WHERE a.status = 'published'
           AND (
             a.batch_id IS NULL
             OR a.batch_id IN (
                SELECT e.batch_id FROM enrollments e WHERE e.student_id = ?
             )
           )
         ORDER BY a.posted_at DESC, a.announcement_id DESC"
    );
    $annStmt->bind_param("i", $studentId);
    $annStmt->execute();
    $annResult = $annStmt->get_result();

    while ($row = $annResult->fetch_assoc()) {
        $isGeneral = $row['BatchID'] === null || $row['CourseName'] === null;
        $courseName = $isGeneral ? 'General' : $row['CourseName'];
        $courseSlug = $isGeneral ? 'general' : announcements_course_slug($courseName);
        $priorityLabel = trim((string) ($row['Priority'] ?? ''));
        if ($priorityLabel === '' || $priorityLabel === '0') {
            $priorityLabel = 'Normal';
        }
        $prioritySlug = strtolower($priorityLabel);
        $isUrgent = strcasecmp($priorityLabel, 'Urgent') === 0;
        if ($isUrgent) {
            $urgentCount++;
        }

        $date = strtotime((string) $row['PublishDate']);

        $announcementCards[] = [
            'title' => $row['Title'],
            'content' => $row['Content'],
            'date_label' => $date ? date('j M Y', $date) : '',
            'course_name' => $courseName,
            'course_slug' => $courseSlug,
            'course_icon' => announcements_course_icon($courseName),
            'priority_label' => $priorityLabel,
            'priority_slug' => $prioritySlug,
            'is_urgent' => $isUrgent,
        ];
    }

    $annStmt->close();
}

$hasRecords = count($announcementCards) > 0;
$totalCount = count($announcementCards);
$studentFirstNameSafe = htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8');
$pageTitle = 'LEARNFLOW';
$activeNav = 'announcements.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="announcements-page-header">


                <div>

                    <h1>
                        Teacher Announcements
                    </h1>

                    <p>
                        Updates and notices shared by <?php echo $studentFirstNameSafe; ?>'s teachers and the institute.
                    </p>

                </div>


                <div class="announcements-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $totalCount; ?>
                        </strong>

                        <span>
                            Total
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $urgentCount; ?>
                        </strong>

                        <span>
                            Urgent
                        </span>

                    </div>


                </div>


            </div>



            <!-- SEARCH AND FILTERS -->

            <div class="announcements-filter-card">


                <div class="announcements-search">


                    <i class="fa-solid fa-magnifying-glass"></i>


                    <input
                        type="text"
                        id="announcementSearch"
                        placeholder="Search announcements..."
                    >


                </div>


                <select
                    id="courseFilter"
                    class="announcements-filter"
                >

                    <option value="all">
                        All Courses
                    </option>

                    <option value="general">
                        General
                    </option>

                    <?php foreach ($courseOptions as $slug => $courseName): ?>

                    <option value="<?php echo htmlspecialchars($slug, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars($courseName, ENT_QUOTES, 'UTF-8'); ?>
                    </option>

                    <?php endforeach; ?>

                </select>



                <select
                    id="priorityFilter"
                    class="announcements-filter"
                >

                    <option value="all">
                        All Priorities
                    </option>

                    <option value="urgent">
                        Urgent
                    </option>

                    <option value="normal">
                        Normal
                    </option>

                </select>


            </div>



            <!-- ANNOUNCEMENTS LIST -->

            <div
                class="announcements-list"
                id="announcementsList"
                <?php echo $hasRecords ? '' : 'style="display: none;"'; ?>
            >

                <?php foreach ($announcementCards as $card): ?>

                <div
                    class="announcement-card"
                    data-course="<?php echo htmlspecialchars($card['course_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-priority="<?php echo htmlspecialchars($card['priority_slug'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-title="<?php echo htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-search="<?php echo htmlspecialchars($card['title'] . ' ' . $card['content'], ENT_QUOTES, 'UTF-8'); ?>"
                >


                    <div class="announcement-icon<?php echo $card['is_urgent'] ? ' urgent-icon' : ''; ?>">

                        <i class="fa-solid <?php echo htmlspecialchars($card['course_icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                    </div>


                    <div class="announcement-body">


                        <div class="announcement-top">

                            <div class="announcement-title-row">

                                <h3>
                                    <?php echo htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8'); ?>
                                </h3>

                            </div>

                            <span class="announcement-date">
                                <?php echo htmlspecialchars($card['date_label'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>

                        </div>


                        <span class="announcement-course-tag">

                            <i class="fa-solid <?php echo htmlspecialchars($card['course_icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>

                            <?php echo htmlspecialchars($card['course_name'], ENT_QUOTES, 'UTF-8'); ?>

                        </span>


                        <p class="announcement-text">

                            <?php echo htmlspecialchars($card['content'], ENT_QUOTES, 'UTF-8'); ?>

                        </p>


                        <span class="priority-badge <?php echo $card['is_urgent'] ? 'priority-urgent' : 'priority-normal'; ?>">
                            <?php echo htmlspecialchars($card['priority_label'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>


                    </div>


                </div>

                <?php endforeach; ?>


            </div>



            <!-- NO RESULTS -->

            <div
                id="noAnnouncements"
                class="no-announcements"
                <?php echo $hasRecords ? '' : 'style="display: flex;"'; ?>
            >

                <i class="fa-solid fa-bullhorn"></i>

                <h3>
                    No Announcements Found
                </h3>

                <p>
                    <?php echo $hasRecords
                        ? 'Try changing your search or filter options.'
                        : ($linkedStudent
                            ? 'There are no announcements to show yet.'
                            : 'No student is linked to this account.'); ?>
                </p>

            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<script>


document.addEventListener(
    "DOMContentLoaded",
    function () {


        const searchInput =
            document.getElementById("announcementSearch");


        const courseFilter =
            document.getElementById("courseFilter");


        const priorityFilter =
            document.getElementById("priorityFilter");


        const announcementCards =
            document.querySelectorAll(".announcement-card");


        const announcementsList =
            document.getElementById("announcementsList");


        const noAnnouncements =
            document.getElementById("noAnnouncements");


        const emptyMessage =
            noAnnouncements.querySelector("p");


        const hasServerRecords =
            announcementCards.length > 0;



        function filterAnnouncements() {


            const searchValue =
                searchInput.value
                    .toLowerCase()
                    .trim();


            const selectedCourse =
                courseFilter.value;


            const selectedPriority =
                priorityFilter.value;


            let visibleCount = 0;



            announcementCards.forEach(
                function (card) {


                    const title =
                        (
                            card.getAttribute("data-search") ||
                            card.getAttribute("data-title") ||
                            ""
                        ).toLowerCase();


                    const course =
                        card.getAttribute("data-course");


                    const priority =
                        card.getAttribute("data-priority");


                    const matchesSearch =
                        searchValue === "" ||
                        title.includes(searchValue);


                    const matchesCourse =
                        selectedCourse === "all" ||
                        course === selectedCourse;


                    const matchesPriority =
                        selectedPriority === "all" ||
                        priority === selectedPriority;



                    if (
                        matchesSearch &&
                        matchesCourse &&
                        matchesPriority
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

                announcementsList.style.display = "none";

                noAnnouncements.style.display = "flex";

                emptyMessage.textContent = hasServerRecords
                    ? "Try changing your search or filter options."
                    : emptyMessage.textContent;

            }

            else {

                announcementsList.style.display = "";

                noAnnouncements.style.display = "none";

            }


        }



        searchInput.addEventListener("input", filterAnnouncements);


        courseFilter.addEventListener("change", filterAnnouncements);


        priorityFilter.addEventListener("change", filterAnnouncements);


    }
);


</script>
<?php require '../includes/layout_bottom.php'; ?>
