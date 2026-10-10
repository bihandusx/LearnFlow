<?php
/**
 * Shared top half of every dashboard page (all roles).
 * Expects these variables to already be set by the including page's bootstrap:
 *   $pageTitle    - string, e.g. 'Teachers'
 *   $activeNav    - string, href of the current page, e.g. 'teachers.php'
 *   $portalLabel  - string, e.g. 'Admin Portal', 'Teacher Portal'
 *   $portalIcon   - string, Font Awesome icon name, e.g. 'user-shield'
 *   $userName     - string, from $_SESSION['name']
 *   $navItems     - array of ['href','icon','label']
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LearnFlow | <?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="stylesheet" href="<?php echo $assetPath; ?>css/style.css">
    <?php if (!empty($extraCss)): foreach ((array) $extraCss as $extraSheet): ?>
    <link rel="stylesheet" href="<?php echo $assetPath . 'css/' . htmlspecialchars($extraSheet); ?>">
    <?php endforeach; endif; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="brand-panel">
            <div class="brand-icon"><i class="fas fa-<?php echo htmlspecialchars($portalIcon); ?>"></i></div>
            <div>
                <p class="brand-label">LearnFlow</p>
                <p class="brand-subtitle"><?php echo htmlspecialchars($portalLabel); ?></p>
            </div>
        </div>

        <nav class="sidebar-menu" aria-label="<?php echo htmlspecialchars($portalLabel); ?> navigation">
            <?php foreach ($navItems as $item): ?>
                <a href="<?php echo htmlspecialchars($item['href']); ?>" class="menu-link<?php echo $activeNav === $item['href'] ? ' active' : ''; ?>">
                    <i class="fas fa-<?php echo htmlspecialchars($item['icon']); ?>"></i>
                    <?php echo htmlspecialchars($item['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="content-area">
        <header class="topbar">
            <div class="topbar-left">
                <button class="mobile-menu-btn" type="button" aria-label="Toggle navigation">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="dashboard-title">
                    <p class="small-label"><?php echo htmlspecialchars($portalLabel); ?></p>
                    <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
                </div>
            </div>

            <div class="topbar-right">
                <div class="project-pill">LearnFlow</div>
                <button class="icon-btn" type="button" aria-label="Notifications">
                    <i class="fas fa-bell"></i>
                </button>
                <div class="profile-chip">
                    <div class="avatar-placeholder"><i class="fas fa-user-circle"></i></div>
                    <div>
                        <span>Hello,</span>
                        <strong><?php echo htmlspecialchars($userName); ?></strong>
                    </div>
                </div>
            </div>
        </header>

        <div class="dashboard-main">
