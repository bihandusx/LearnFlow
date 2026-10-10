<?php
/**
 * Include this at the very top of every coordinator page (before any output).
 * Provides: $conn, $userName, $portalLabel, $portalIcon, $navItems, $assetPath.
 * Redirects to login if the visitor isn't a logged-in Academic Coordinator.
 */

session_start();

require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'AcademicCoordinator') {
    header("Location: ../auth/login.php");
    exit();
}

$userName    = $_SESSION['name'];
$portalLabel = 'Academic Coordinator';
$portalIcon  = 'user-tie';
$assetPath   = '../assets/';
$extraCss    = 'coordinator-extra.css';

$navItems = array(
    array('href' => 'dashboard.php',              'icon' => 'tachometer-alt', 'label' => 'Dashboard'),
    array('href' => 'academic_terms.php',          'icon' => 'calendar-alt',   'label' => 'Academic Terms'),
    array('href' => 'academic_schedules.php',      'icon' => 'calendar-week',  'label' => 'Schedules'),
    array('href' => 'semester_plans.php',          'icon' => 'tasks',          'label' => 'Semester Plans'),
    array('href' => 'courses.php',                 'icon' => 'book-open',      'label' => 'Courses'),
    array('href' => 'course_progress.php',         'icon' => 'chart-line',     'label' => 'Course Progress'),
    array('href' => 'content_standards.php',       'icon' => 'clipboard-check','label' => 'Content Standards'),
    array('href' => 'learning_outcomes.php',       'icon' => 'bullseye',       'label' => 'Learning Outcomes'),
    array('href' => 'learning_resources.php',      'icon' => 'folder-open',    'label' => 'Learning Resources'),
    array('href' => 'question_bank.php',           'icon' => 'question-circle','label' => 'Question Bank'),
    array('href' => 'exam_schedules.php',          'icon' => 'file-signature', 'label' => 'Exam Schedules'),
    array('href' => 'Review_assignments.php',      'icon' => 'file-alt',       'label' => 'Review Assignments'),
    array('href' => 'recording_reviews.php',       'icon' => 'video',          'label' => 'Recording Reviews'),
    array('href' => 'teacher_courses.php',         'icon' => 'chalkboard-teacher', 'label' => 'Teacher Courses'),
    array('href' => 'teacher_performance.php',     'icon' => 'user-check',     'label' => 'Teacher Performance'),
    array('href' => 'student_engagement.php',      'icon' => 'users',          'label' => 'Student Engagement'),
    array('href' => 'attendance_statistics.php',   'icon' => 'calendar-check', 'label' => 'Attendance Stats'),
    array('href' => 'academic_reports.php',        'icon' => 'chart-bar',      'label' => 'Academic Reports'),
    array('href' => 'institute_performance.php',   'icon' => 'chart-pie',      'label' => 'Institute Performance'),
    array('href' => 'announcements.php',           'icon' => 'bullhorn',       'label' => 'Announcements'),
    array('href' => 'profile.php',                 'icon' => 'user',           'label' => 'Profile'),
    array('href' => '../auth/logout.php',          'icon' => 'sign-out-alt',   'label' => 'Logout'),
);
