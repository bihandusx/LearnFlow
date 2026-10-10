<?php
require __DIR__ . '/includes/bootstrap.php';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $moduleName = trim($_POST['module_name'] ?? '');
    $moduleOrder = trim($_POST['module_order'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $batchId = trim($_POST['batch_id'] ?? '');

    if ($moduleName === '' || $moduleOrder === '' || $description === '' || $batchId === '') {
        $message = 'Please fill in all fields.';
    } else {
        $stmt = $conn->prepare('INSERT INTO modules (module_name, module_order, description, course_id) VALUES (?, ?, ?, ?)');
        if ($stmt) {
            $stmt->bind_param('sisi', $moduleName, $moduleOrder, $description, $batchId);
            if ($stmt->execute()) {
                header('Location: modules.php');
                exit;
            } else {
                $message = 'Unable to add module.';
            }
            $stmt->close();
        } else {
            $message = 'Database error.';
        }
    }
}
$pageTitle = 'Add Module';
$activeNav = 'add_module.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Module management</p>
                        <h2>Create a new learning module.</h2>
                    </div>
                </section>

                <section class="panel">
                    <?php if ($message !== ''): ?>
                        <p class="card-label" style="margin-bottom: 12px; color: #c92a2a;"><?php echo htmlspecialchars($message); ?></p>
                    <?php endif; ?>

                    <form class="form-grid" method="POST" action="add_module.php">
                        <div class="form-field">
                            <label for="module_name">Module Name</label>
                            <input id="module_name" name="module_name" type="text" required>
                        </div>
                        <div class="form-field">
                            <label for="module_order">Module Order</label>
                            <input id="module_order" name="module_order" type="number" required>
                        </div>
                        <div class="form-field full-width">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" rows="4" required></textarea>
                        </div>
                        <div class="form-field">
                            <label for="batch_id">Course</label>
                            <select id="batch_id" name="batch_id" required>
                                <option value="">-- Select a course --</option>
                                <?php
                                $courseList = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name");
                                while ($c = $courseList->fetch_assoc()):
                                ?>
                                    <option value="<?php echo (int) $c['course_id']; ?>">
                                        <?php echo htmlspecialchars($c['course_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="form-field full-width">
                            <button class="btn btn-primary" type="submit">Save Module</button>
                        </div>
                    </form>
                </section>
<?php require '../includes/layout_bottom.php'; ?>