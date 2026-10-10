<?php
require __DIR__ . '/includes/bootstrap.php';
$moduleId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$message = '';
$module = null;

if ($moduleId > 0) {
    $stmt = $conn->prepare('SELECT module_id, module_name, module_order, description, course_id FROM modules WHERE module_id = ?');
    if ($stmt) {
        $stmt->bind_param('i', $moduleId);
        $stmt->execute();
        $result = $stmt->get_result();
        $module = $result->fetch_assoc();
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $moduleId = isset($_POST['module_id']) ? (int) $_POST['module_id'] : 0;
    $moduleName = trim($_POST['module_name'] ?? '');
    $moduleOrder = trim($_POST['module_order'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $batchId = trim($_POST['batch_id'] ?? '');

    if ($moduleId > 0 && $moduleName !== '' && $moduleOrder !== '' && $description !== '' && $batchId !== '') {
        $stmt = $conn->prepare('UPDATE modules SET module_name = ?, module_order = ?, description = ?, course_id = ? WHERE module_id = ?');
        if ($stmt) {
            $stmt->bind_param('sissi', $moduleName, $moduleOrder, $description, $batchId, $moduleId);
            if ($stmt->execute()) {
                header('Location: modules.php');
                exit;
            } else {
                $message = 'Unable to update module.';
            }
            $stmt->close();
        } else {
            $message = 'Database error.';
        }
    } else {
        $message = 'Please fill in all fields.';
    }
}

if ($module === null) {
    $module = array('module_id' => 0, 'module_name' => '', 'module_order' => '', 'description' => '', 'course_id' => '');
}
$pageTitle = 'Edit Module';
$activeNav = 'edit_module.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Module management</p>
                        <h2>Update an existing learning module.</h2>
                    </div>
                </section>

                <section class="panel">
                    <?php if ($message !== ''): ?>
                        <p class="card-label" style="margin-bottom: 12px; color: #c92a2a;"><?php echo htmlspecialchars($message); ?></p>
                    <?php endif; ?>

                    <form class="form-grid" method="POST" action="edit_module.php">
                        <input type="hidden" name="module_id" value="<?php echo (int) $module['module_id']; ?>">
                        <div class="form-field">
                            <label for="module_name">Module Name</label>
                            <input id="module_name" name="module_name" type="text" value="<?php echo htmlspecialchars($module['module_name']); ?>" required>
                        </div>
                        <div class="form-field">
                            <label for="module_order">Module Order</label>
                            <input id="module_order" name="module_order" type="number" value="<?php echo htmlspecialchars($module['module_order']); ?>" required>
                        </div>
                        <div class="form-field full-width">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" rows="4" required><?php echo htmlspecialchars($module['description']); ?></textarea>
                        </div>
                        <div class="form-field">
                            <label for="batch_id">Batch ID</label>
                            <input id="batch_id" name="batch_id" type="number" value="<?php echo htmlspecialchars($module['course_id']); ?>" required>
                        </div>
                        <div class="form-field full-width">
                            <button class="btn btn-primary" type="submit">Update Module</button>
                        </div>
                    </form>
                </section>
<?php require '../includes/layout_bottom.php'; ?>
