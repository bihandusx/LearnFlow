<?php
require __DIR__ . '/includes/bootstrap.php';
$modules = array();
$stmt = $conn->prepare('SELECT module_id, module_name, module_order, description, course_id FROM modules ORDER BY module_order ASC, module_name ASC');
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $modules[] = $row;
    }
    $stmt->close();
}
$pageTitle = 'Modules';
$activeNav = 'modules.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Module management</p>
                        <h2>Organize content into structured learning modules.</h2>
                    </div>
                    <div class="page-actions">
                        <a href="add_module.php" class="btn btn-primary">
                            <i class="fas fa-plus"></i>
                            Add Module
                        </a>
                    </div>
                </section>

                <section class="panel-list">
                    <?php if (!empty($modules)): ?>
                        <?php foreach ($modules as $module): ?>
                            <article class="resource-item">
                                <div>
                                    <h3><?php echo htmlspecialchars($module['module_name']); ?></h3>
                                    <p><?php echo nl2br(htmlspecialchars($module['description'])); ?></p>
                                    <p><strong>Order:</strong> <?php echo (int) $module['module_order']; ?> · <strong>Batch ID:</strong> <?php echo (int) $module['course_id']; ?></p>
                                </div>
                                <div class="action-group">
                                    <a href="edit_module.php?id=<?php echo (int) $module['module_id']; ?>" class="btn btn-ghost">Edit</a>
                                    <a href="delete_module.php?id=<?php echo (int) $module['module_id']; ?>" class="btn btn-secondary" onclick="return confirm('Delete this module?');">Delete</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <article class="resource-item">
                            <div>
                                <h3>No modules found</h3>
                                <p>Add your first module to get started.</p>
                            </div>
                        </article>
                    <?php endif; ?>
                </section>
<?php require '../includes/layout_bottom.php'; ?>
