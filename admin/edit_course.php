<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Edit Course';
$activeNav = 'courses.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$error = "";

if ($id <= 0) {
    header("Location: courses.php");
    exit();
}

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
        $stmt = $conn->prepare("UPDATE courses SET course_name = ?, description = ?, status = ? WHERE course_id = ?");
        $stmt->bind_param("sssi", $name, $description, $status, $id);
        if ($stmt->execute()) {
            header("Location: courses.php");
            exit();
        } else {
            $error = "Couldn't update that course: " . $conn->error;
        }
        $stmt->close();
    }
}

// Load current values (falls back to submitted values if a POST just failed validation)
$course = null;
$stmt = $conn->prepare("SELECT * FROM courses WHERE course_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$course = $res->fetch_assoc();
$stmt->close();

if (!$course) {
    header("Location: courses.php");
    exit();
}

$displayName   = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['course_name'] ?? '') : $course['course_name'];
$displayDesc   = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['description'] ?? '') : $course['description'];
$displayStatus = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['status'] ?? $course['status']) : $course['status'];

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Course catalogue</p>
        <h2>Edit course.</h2>
    </div>
</section>

<section class="panel">
    <?php if ($error !== ""): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form class="form-grid" method="POST" action="edit_course.php?id=<?php echo (int) $id; ?>">
        <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
        <div class="form-field full-width">
            <label for="course_name">Course name</label>
            <input id="course_name" name="course_name" type="text" value="<?php echo htmlspecialchars($displayName); ?>" required>
        </div>
        <div class="form-field full-width">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4" required><?php echo htmlspecialchars($displayDesc); ?></textarea>
        </div>
        <div class="form-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="Draft" <?php echo $displayStatus === 'Draft' ? 'selected' : ''; ?>>Draft</option>
                <option value="Active" <?php echo $displayStatus === 'Active' ? 'selected' : ''; ?>>Active</option>
            </select>
        </div>
        <div class="form-field full-width">
            <button class="btn btn-primary" type="submit"><i class="fas fa-check"></i> Save changes</button>
            <a href="courses.php" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</section>
<?php require '../includes/layout_bottom.php'; ?>
