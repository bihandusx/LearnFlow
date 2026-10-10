<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Teacher Dashboard';
$activeNav = 'dashboard.php';
require '../includes/layout_top.php';
?>

            <section class="overview-cards">
                <article class="summary-card"><div><p class="card-label">Welcome back</p><h2>Ready to shape the next generation?</h2></div><div class="summary-icon"><i class="fas fa-chalkboard-teacher"></i></div></article>
                <article class="stat-card"><div><p class="card-label">Active classes</p><h3>8</h3></div><span class="stat-badge">Updated today</span></article>
                <article class="stat-card"><div><p class="card-label">Pending tasks</p><h3>14</h3></div><span class="stat-badge">Review now</span></article>
            </section>
            <section class="card-grid">
                <a href="courses.php" class="dashboard-card"><div class="card-icon bg-blue"><i class="fas fa-book-open"></i></div><h3>Manage Courses</h3><p>Create and organize course content.</p></a>
                <a href="students.php" class="dashboard-card"><div class="card-icon bg-green"><i class="fas fa-users"></i></div><h3>Manage Students</h3><p>Track participation and support student progress.</p></a>
                <a href="assignments.php" class="dashboard-card"><div class="card-icon bg-purple"><i class="fas fa-file-alt"></i></div><h3>Assignments</h3><p>Review submissions and share briefs.</p></a>
                <a href="quizzes.php" class="dashboard-card"><div class="card-icon bg-teal"><i class="fas fa-question-circle"></i></div><h3>Quizzes</h3><p>Design exams and practice tests.</p></a>
                <a href="attendance.php" class="dashboard-card"><div class="card-icon bg-orange"><i class="fas fa-calendar-check"></i></div><h3>Attendance</h3><p>Keep classroom records current.</p></a>
                <a href="announcements.php" class="dashboard-card"><div class="card-icon bg-cyan"><i class="fas fa-bullhorn"></i></div><h3>Announcements</h3><p>Post updates and class notices.</p></a>
                <a href="modules.php" class="dashboard-card"><div class="card-icon bg-indigo"><i class="fas fa-layer-group"></i></div><h3>Modules</h3><p>Arrange lessons into structured modules.</p></a>
                <a href="resources.php" class="dashboard-card"><div class="card-icon bg-red"><i class="fas fa-folder-open"></i></div><h3>Resources</h3><p>Upload learning materials and references.</p></a>
            </section>
<?php require '../includes/layout_bottom.php'; ?>
