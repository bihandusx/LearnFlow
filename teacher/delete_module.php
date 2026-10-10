<?php
require __DIR__ . '/includes/bootstrap.php';

$moduleId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($moduleId > 0) {
    $stmt = $conn->prepare('DELETE FROM modules WHERE module_id = ?');
    if ($stmt) {
        $stmt->bind_param('i', $moduleId);
        $stmt->execute();
        $stmt->close();
    }
}

header('Location: modules.php');
exit;
