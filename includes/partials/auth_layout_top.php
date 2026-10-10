<?php
/**
 * Layout for public authentication pages (login, register, password reset).
 *
 * Variables a page may set before including this file:
 *   $pageTitle   string  Browser title
 *   $authWide    bool    Wider card (registration wizard)
 *   $asideTitle  string  Headline on the brand panel
 *   $asideText   string  Short paragraph on the brand panel
 */
$pageTitle  = $pageTitle ?? 'Sign in';
$authWide   = $authWide ?? false;
$asideTitle = $asideTitle ?? 'One place for your whole institute.';
$asideText  = $asideText ?? 'Courses, timetables, attendance, assessments, payments and parent communication — organised by role.';
$authFlash  = Flash::pull();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <title><?= e($pageTitle) ?> | <?= e(config('name', 'LearnFlow')) ?></title>
    <script>
        (function () {
            var t = null;
            try { t = localStorage.getItem('lf-theme'); } catch (e) {}
            if (!t) { t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/auth.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-shell">
    <aside class="auth-aside">
        <a class="auth-brand" href="<?= e(url('auth/login.php')) ?>">
            <span class="auth-brand-mark"><i class="fa-solid fa-graduation-cap"></i></span>
            <?= e(config('name', 'LearnFlow')) ?>
        </a>

        <div>
            <h2><?= e($asideTitle) ?></h2>
            <p><?= e($asideText) ?></p>
            <ul class="auth-feature-list">
                <li><i class="fa-solid fa-user-shield"></i><span>Role-based portals for students, parents, teachers, coordinators and staff</span></li>
                <li><i class="fa-solid fa-calendar-check"></i><span>Timetables, attendance and parent–teacher meetings</span></li>
                <li><i class="fa-solid fa-lock"></i><span>Secure sessions, encrypted personal data and audit logging</span></li>
            </ul>
        </div>

        <div class="auth-aside-footer">&copy; <?= date('Y') ?> <?= e(config('name', 'LearnFlow')) ?> Institute Management System</div>
    </aside>

    <main class="auth-main">
        <button type="button" class="icon-btn theme-toggle auth-theme-toggle" data-theme-toggle aria-label="Toggle dark mode">
            <i class="fa-solid fa-moon theme-icon-dark"></i>
            <i class="fa-solid fa-sun theme-icon-light"></i>
        </button>

        <div class="auth-card<?= $authWide ? ' wide' : '' ?>">
            <?php foreach ($authFlash as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : ($flash['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-info') ?>"></i>
                    <div><?= e($flash['message']) ?></div>
                </div>
            <?php endforeach; ?>
