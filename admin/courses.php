<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Courses';
$activeNav = 'courses.php';

// Make sure the table exists
$conn->query("
    CREATE TABLE IF NOT EXISTS courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        course_name VARCHAR(150) NOT NULL,
        description TEXT NOT NULL,
        status ENUM('Active','Draft') NOT NULL DEFAULT 'Draft',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )
");

$notice = "";
if (isset($_GET['deleted'])) {
    $notice = "Course deleted.";
}

$courses = array();
$result = $conn->query("SELECT * FROM courses ORDER BY created_at DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $courses[] = $row;
    }
}

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Course catalogue</p>
        <h2>Manage the courses offered on LearnFlow.</h2>
    </div>
    <div class="page-actions">
        <a href="add_course.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add Course</a>
    </div>
</section>

<?php if ($notice !== ""): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($notice); ?></div>
<?php endif; ?>

<section class="panel">
    <div class="panel-header">
        <p class="card-label">All courses</p>
        <h3><?php echo count($courses); ?> listed</h3>
    </div>

    <?php if (empty($courses)): ?>
        <p class="empty-state">No courses yet — add your first one above.</p>
    <?php else: ?>
        <div class="table-card">
            <table class="table">
                <thead>
                    <tr><th>Course name</th><th>Description</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($courses as $c): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($c['course_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars(mb_strimwidth($c['description'], 0, 80, '…')); ?></td>
                            <td><span class="status-pill <?php echo $c['status'] === 'Active' ? 'active' : 'draft'; ?>"><?php echo htmlspecialchars($c['status']); ?></span></td>
                            <td>
                                <div class="action-group">
                                    <a href="edit_course.php?id=<?php echo (int) $c['id']; ?>" class="btn btn-ghost">Edit</a>
                                    <form method="POST" action="delete_course.php" onsubmit="return confirm('Delete this course?');">
                                        <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                                        <button class="btn btn-secondary" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
