<?php
/**
 * Shared top half of every portal page (all roles).
 *
 * Variables (set by the role bootstrap through Portal::context, or by the page):
 *   $pageTitle     - page heading, e.g. 'Courses'                  (page)
 *   $pageSubtitle  - optional one-line description under the title (page)
 *   $activeNav     - legacy: file name of the active menu item      (page, optional)
 *   $portalLabel, $portalIcon, $portalRole, $navGroups, $userName   (bootstrap)
 *   $extraCss      - optional role/page stylesheet(s) inside assets/css
 *
 * Renders: <head>, sidebar (grouped, collapsible), top bar (theme toggle,
 * notifications, profile menu, parent child switcher) and flash messages.
 */

$pageTitle    = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$activeNav    = $activeNav ?? null;
$portalRole   = $portalRole ?? (Auth::role() ?? '');
$roleFolder   = [
    'Admin' => 'admin', 'AcademicCoordinator' => 'coordinator', 'Teacher' => 'teacher',
    'Student' => 'student', 'Parent' => 'parent',
][$portalRole] ?? '';

$stylesheets = ['css/tokens.css', 'css/base.css', 'css/layout.css', 'css/components.css'];
foreach ((array) ($extraCss ?? []) as $sheet) {
    if ($sheet) {
        $stylesheets[] = 'css/' . ltrim(str_replace('css/', '', $sheet), '/');
    }
}

// Notifications for the bell menu.
$notifUnread = 0;
$notifLatest = [];
if (Auth::check()) {
    try {
        $notifUnread = (int) Db::value($conn, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [Auth::id()]);
        $notifLatest = Db::all($conn, 'SELECT notification_id, title, message, link_url, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6', [Auth::id()]);
    } catch (Throwable $e) {
        app_log('error', 'Notifications load failed: ' . $e->getMessage());
    }
}

$flashMessages = Flash::pull();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(Csrf::token()); ?>">
    <title><?php echo e($pageTitle); ?> | LearnFlow</title>
    <script>
        /* Apply the saved theme before first paint to avoid a light/dark flash. */
        (function () {
            try {
                var t = localStorage.getItem('lf-theme');
                if (!t) { t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
                document.documentElement.setAttribute('data-theme', t);
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <?php foreach ($stylesheets as $sheet): ?>
    <link rel="stylesheet" href="<?php echo e(asset($sheet)); ?>">
    <?php endforeach; ?>
</head>
<body class="role-<?php echo e(strtolower($portalRole)); ?>">
<div class="dashboard-shell" id="appShell">

    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <main class="content-area">
        <?php require __DIR__ . '/topbar.php'; ?>

        <div class="dashboard-main">
            <?php if ($flashMessages): ?>
                <div class="flash-stack">
                    <?php foreach ($flashMessages as $flash): ?>
                        <?php $tone = ['error' => 'danger'][$flash['type']] ?? $flash['type']; ?>
                        <div class="alert alert-<?php echo e($tone); ?>" role="alert">
                            <i class="fa-solid <?php echo e(['success' => 'fa-circle-check', 'danger' => 'fa-circle-exclamation', 'warning' => 'fa-triangle-exclamation'][$tone] ?? 'fa-circle-info'); ?>"></i>
                            <span><?php echo e($flash['message']); ?></span>
                            <button type="button" class="alert-close" data-dismiss-alert aria-label="Dismiss"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
