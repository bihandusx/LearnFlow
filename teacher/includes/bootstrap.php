<?php
/**
 * Include this at the very top of every teacher page (before any output).
 * Provides: $conn, $userName, $portalLabel, $portalIcon, $navItems, $assetPath.
 * Redirects to login if the visitor isn't a logged-in Teacher.
 */

session_start();

require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Teacher') {
    header("Location: ../auth/login.php");
    exit();
}

$userName    = $_SESSION['name'];
$portalLabel = 'Teacher Portal';
$portalIcon  = 'chalkboard-teacher';
$assetPath   = '../assets/';

$navItems = array(
    array('href' => 'dashboard.php',     'icon' => 'tachometer-alt', 'label' => 'Dashboard'),
    array('href' => 'profile.php',       'icon' => 'user',           'label' => 'Profile'),
    array('href' => 'courses.php',       'icon' => 'book-open',      'label' => 'Courses'),
    array('href' => 'students.php',      'icon' => 'users',          'label' => 'Students'),
    array('href' => 'assignments.php',   'icon' => 'file-alt',       'label' => 'Assignments'),
    array('href' => 'quizzes.php',       'icon' => 'check-square',   'label' => 'Quizzes'),
    array('href' => 'attendance.php',    'icon' => 'calendar-check', 'label' => 'Attendance'),
    array('href' => 'announcements.php', 'icon' => 'bullhorn',       'label' => 'Announcements'),
    array('href' => 'modules.php',       'icon' => 'layer-group',    'label' => 'Modules'),
    array('href' => 'resources.php',     'icon' => 'folder-open',    'label' => 'Resources'),
    array('href' => 'recordings.php',    'icon' => 'video',          'label' => 'Recordings'),
    array('href' => 'discussions.php',   'icon' => 'comments',       'label' => 'Discussions'),
    array('href' => '../auth/logout.php','icon' => 'sign-out-alt',   'label' => 'Logout'),
);
