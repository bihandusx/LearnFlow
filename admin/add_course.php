<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Add Course';
$activeNav = 'courses.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['course_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status      = $_POST['status'] ?? 'Draft';

    if (!in_array($status, array('Active', 'Draft'), true)) {
        $status = 'Draft';
    }

    if ($name === '' || $description === '') {
        $error = "Please fill in the course name and description.";
    } else {
        $stmt = $conn->prepare("INSERT INTO courses (course_name, description, status) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $description, $status);
        if ($stmt->execute()) {
            header("Location: courses.php");
            exit();
        } else {
            $error = "Couldn't save that course: " . $conn->error;
        }
        $stmt->close();
    }
}

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Course catalogue</p>
        <h2>Add a new course.</h2>
    </div>
</section>

<section class="panel">
    <?php if ($error !== ""): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form class="form-grid" method="POST" action="add_course.php">
        <div class="form-field full-width">
            <label for="course_name">Course name</label>
            <input id="course_name" name="course_name" type="text" value="<?php echo htmlspecialchars($_POST['course_name'] ?? ''); ?>" required>
        </div>
        <div class="form-field full-width">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4" required><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
        </div>
        <div class="form-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="Draft">Draft</option>
                <option value="Active">Active</option>
            </select>
        </div>
        <div class="form-field full-width">
            <button class="btn btn-primary" type="submit"><i class="fas fa-plus"></i> Save course</button>
            <a href="courses.php" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</section>
<?php require '../includes/layout_bottom.php'; ?>
