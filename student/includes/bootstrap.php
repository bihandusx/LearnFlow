<?php
/**
 * Include this at the very top of every student page (before any output).
 * Provides: $conn, $userName, $portalLabel, $portalIcon, $navItems, $assetPath.
 * Redirects to login if the visitor isn't a logged-in Student.
 */

session_start();

require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Student') {
    header("Location: ../auth/login.php");
    exit();
}

$userName    = $_SESSION['name'];
$portalLabel = 'Student Portal';
$portalIcon  = 'user-graduate';
$assetPath   = '../assets/';
$extraCss    = 'student-extra.css';

$navItems = array(
    array('href' => 'dashboard.php',     'icon' => 'tachometer-alt', 'label' => 'Dashboard'),
    array('href' => 'courses.php',       'icon' => 'book-open',      'label' => 'Courses'),
    array('href' => 'assignments.php',   'icon' => 'file-alt',       'label' => 'Assignments'),
    array('href' => 'quizzes.php',       'icon' => 'check-square',   'label' => 'Quizzes'),
    array('href' => 'exams.php',         'icon' => 'file-signature', 'label' => 'Exams'),
    array('href' => 'grades.php',        'icon' => 'chart-line',     'label' => 'Grades'),
    array('href' => 'attendance.php',    'icon' => 'calendar-check', 'label' => 'Attendance'),
    array('href' => 'materials.php',     'icon' => 'folder-open',    'label' => 'Materials'),
    array('href' => 'discussions.php',   'icon' => 'comments',       'label' => 'Discussions'),
    array('href' => 'announcements.php', 'icon' => 'bullhorn',       'label' => 'Announcements'),
    array('href' => 'tute_store.php',    'icon' => 'store',          'label' => 'Tute Store'),
    array('href' => 'payments.php',      'icon' => 'credit-card',    'label' => 'Payments'),
    array('href' => 'profile.php',       'icon' => 'user',           'label' => 'Profile'),
    array('href' => '../auth/logout.php','icon' => 'sign-out-alt',   'label' => 'Logout'),
);
