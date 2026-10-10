<?php
/**
 * Include this at the very top of every admin page (before any output).
 * Provides: $conn, $userName, $portalLabel, $portalIcon, $navItems, $assetPath.
 * Redirects to login if the visitor isn't a logged-in Admin.
 */

session_start();

require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Admin') {
    header("Location: ../auth/login.php");
    exit();
}

$userName    = $_SESSION['name'];
$portalLabel = 'Admin Portal';
$portalIcon  = 'user-shield';
$assetPath   = '../assets/';

$navItems = array(
    array('href' => 'dashboard.php',     'icon' => 'tachometer-alt',     'label' => 'Dashboard'),
    array('href' => 'teachers.php',      'icon' => 'chalkboard-teacher', 'label' => 'Teachers'),
    array('href' => 'students.php',      'icon' => 'user-graduate',      'label' => 'Students'),
    array('href' => 'courses.php',       'icon' => 'book-open',          'label' => 'Courses'),
    array('href' => 'announcements.php', 'icon' => 'bullhorn',           'label' => 'Announcements'),
    array('href' => 'profile.php',       'icon' => 'user',               'label' => 'Profile'),
    array('href' => '../auth/logout.php','icon' => 'sign-out-alt',       'label' => 'Logout'),
);
