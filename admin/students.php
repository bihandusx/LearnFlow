<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Students';
$activeNav = 'students.php';

$students = array();
$result = $conn->query("SELECT user_id, fullname, email FROM user_accounts WHERE role = 'Student' ORDER BY fullname ASC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
}

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Student accounts</p>
        <h2>Manage students on the platform.</h2>
    </div>
    <div class="page-actions">
        <a href="add_student.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add Student</a>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <p class="card-label">All students</p>
        <h3><?php echo count($students); ?> registered</h3>
    </div>

    <?php if (empty($students)): ?>
        <p class="empty-state">No students yet — add your first one above.</p>
    <?php else: ?>
        <div class="table-card">
            <table class="table">
                <thead>
                    <tr><th>Name</th><th>Email</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($s['fullname']); ?></strong></td>
                            <td><?php echo htmlspecialchars($s['email']); ?></td>
                            <td>
                                <div class="action-group">
                                    <form method="POST" action="delete_student.php" onsubmit="return confirm('Remove this student account?');">
                                        <input type="hidden" name="id" value="<?php echo (int) $s['user_id']; ?>">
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
