<?php
require_once 'includes/bootstrap.php';

$id = (int) ($_POST['id'] ?? 0);

if ($id > 0) {
    $stmt = $conn->prepare("DELETE FROM user_accounts WHERE user_id = ? AND role = 'Student'");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}

header("Location: students.php");
exit();
