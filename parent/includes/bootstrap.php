<?php
/**
 * Include this at the very top of every parent page (before any output).
 * Provides: $conn, $userName, $portalLabel, $portalIcon, $navItems, $assetPath.
 * Redirects to login if the visitor isn't a logged-in Parent.
 */

session_start();

require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Parent') {
    header("Location: ../auth/login.php");
    exit();
}

$userName    = $_SESSION['name'];
$portalLabel = 'Parent Portal';
$portalIcon  = 'user-friends';
$assetPath   = '../assets/';
$extraCss    = 'parent-extra.css';

$navItems = array(
    array('href' => 'dashboard.php',           'icon' => 'tachometer-alt', 'label' => 'Dashboard'),
    array('href' => 'courses.php',              'icon' => 'book-open',      'label' => 'Courses'),
    array('href' => 'progress.php',             'icon' => 'chart-line',     'label' => 'Progress'),
    array('href' => 'results.php',              'icon' => 'file-signature', 'label' => 'Results'),
    array('href' => 'attendance.php',           'icon' => 'calendar-check', 'label' => 'Attendance'),
    array('href' => 'assignments.php',          'icon' => 'file-alt',       'label' => 'Assignments'),
    array('href' => 'announcements.php',        'icon' => 'bullhorn',       'label' => 'Announcements'),
    array('href' => 'meetings.php',              'icon' => 'handshake',      'label' => 'Meetings'),
    array('href' => 'payments.php',              'icon' => 'credit-card',    'label' => 'Payments'),
    array('href' => 'receipts.php',              'icon' => 'receipt',        'label' => 'Receipts'),
    array('href' => 'emergency-contact.php',     'icon' => 'phone-alt',      'label' => 'Emergency Contact'),
    array('href' => 'contact.php',               'icon' => 'envelope',       'label' => 'Contact'),
    array('href' => 'profile.php',               'icon' => 'user',           'label' => 'Profile'),
    array('href' => '../auth/logout.php',        'icon' => 'sign-out-alt',   'label' => 'Logout'),
);
