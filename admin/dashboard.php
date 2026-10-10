<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Dashboard';
$activeNav = 'dashboard.php';

// Quick counts for the overview cards
$studentCount = 0;
$teacherCount = 0;
$courseCount  = 0;
$announcementCount = 0;

$res = $conn->query("SELECT role, COUNT(*) AS c FROM user_accounts GROUP BY role");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if ($row['role'] === 'Student') $studentCount = (int) $row['c'];
        if ($row['role'] === 'Teacher') $teacherCount = (int) $row['c'];
    }
}

$coursesExists = $conn->query("SHOW TABLES LIKE 'courses'");
if ($coursesExists && $coursesExists->num_rows > 0) {
    $r = $conn->query("SELECT COUNT(*) AS c FROM courses");
    if ($r) $courseCount = (int) $r->fetch_assoc()['c'];
}

$annExists = $conn->query("SHOW TABLES LIKE 'announcements'");
if ($annExists && $annExists->num_rows > 0) {
    $r = $conn->query("SELECT COUNT(*) AS c FROM announcements");
    if ($r) $announcementCount = (int) $r->fetch_assoc()['c'];
}

require '../includes/layout_top.php';
?>
<section class="overview-cards">
    <article class="summary-card">
        <div>
            <p class="card-label">Welcome back</p>
            <h2>Here's what's happening across LearnFlow today.</h2>
        </div>
        <div class="summary-icon"><i class="fas fa-user-shield"></i></div>
    </article>
    <article class="stat-card">
        <div><p class="card-label">Teachers</p><h3><?php echo $teacherCount; ?></h3></div>
        <span class="stat-badge">Active accounts</span>
    </article>
    <article class="stat-card">
        <div><p class="card-label">Students</p><h3><?php echo $studentCount; ?></h3></div>
        <span class="stat-badge">Active accounts</span>
    </article>
</section>

<section class="card-grid">
    <a href="teachers.php" class="dashboard-card">
        <div class="card-icon bg-blue"><i class="fas fa-chalkboard-teacher"></i></div>
        <h3>Manage Teachers</h3>
        <p>Add or remove teacher accounts.</p>
    </a>
    <a href="students.php" class="dashboard-card">
        <div class="card-icon bg-green"><i class="fas fa-user-graduate"></i></div>
        <h3>Manage Students</h3>
        <p>Add or remove student accounts.</p>
    </a>
    <a href="courses.php" class="dashboard-card">
        <div class="card-icon bg-purple"><i class="fas fa-book-open"></i></div>
        <h3>Manage Courses</h3>
        <p><?php echo $courseCount; ?> course<?php echo $courseCount === 1 ? '' : 's'; ?> currently listed.</p>
    </a>
    <a href="announcements.php" class="dashboard-card">
        <div class="card-icon bg-orange"><i class="fas fa-bullhorn"></i></div>
        <h3>Announcements</h3>
        <p><?php echo $announcementCount; ?> posted so far.</p>
    </a>
</section>
<?php require '../includes/layout_bottom.php'; ?>
