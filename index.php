<?php
/**
 * LearnFlow entry point.
 * If the visitor already has a session, send them straight to their
 * dashboard; otherwise send them to the login page.
 */
session_start();

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    $destinations = [
        'Student'             => 'student/dashboard.php',
        'Teacher'             => 'teacher/dashboard.php',
        'Parent'              => 'parent/dashboard.php',
        'Admin'                => 'admin/dashboard.php',
        'AcademicCoordinator'  => 'coordinator/dashboard.php',
    ];
    $role = $_SESSION['role'];
    header('Location: ' . ($destinations[$role] ?? 'auth/login.php'));
    exit();
}

header('Location: auth/login.php');
exit();
