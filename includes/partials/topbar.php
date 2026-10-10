<?php
/**
 * Top bar: menu button (mobile/tablet), page title, parent child switcher,
 * theme toggle, notifications dropdown and profile menu.
 */
?>
<header class="topbar">
    <div class="topbar-left">
        <button class="mobile-menu-btn" type="button" data-sidebar-open aria-label="Open navigation" aria-controls="appSidebar">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div class="dashboard-title">
            <p class="small-label"><?php echo e($portalLabel); ?></p>
            <h1><?php echo e($pageTitle); ?></h1>
            <?php if ($pageSubtitle !== ''): ?>
                <p class="page-subtitle"><?php echo e($pageSubtitle); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="topbar-right">
        <?php if ($portalRole === 'Parent' && !empty($children)): ?>
            <form method="post" action="<?php echo e(url('parent/switch_child.php')); ?>" class="child-switcher" data-auto-submit>
                <?php echo Csrf::field(); ?>
                <label for="childSwitcher"><i class="fa-solid fa-child-reaching"></i><span class="sr-only">Viewing child</span></label>
                <select id="childSwitcher" name="student_id" aria-label="Select child" <?php echo count($children) < 2 ? 'disabled' : ''; ?>>
                    <?php foreach ($children as $child): ?>
                        <option value="<?php echo (int) $child['student_id']; ?>" <?php echo (int) $child['student_id'] === (int) ($activeChildId ?? 0) ? 'selected' : ''; ?>>
                            <?php echo e($child['fullname']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>

        <button class="icon-btn theme-toggle" type="button" data-theme-toggle aria-label="Toggle dark mode" title="Toggle light / dark mode">
            <i class="fa-solid fa-moon theme-icon-dark"></i>
            <i class="fa-solid fa-sun theme-icon-light"></i>
        </button>

        <div class="dropdown" data-dropdown>
            <button class="icon-btn" type="button" data-dropdown-toggle aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-bell"></i>
                <?php if ($notifUnread > 0): ?>
                    <span class="icon-badge"><?php echo $notifUnread > 9 ? '9+' : (int) $notifUnread; ?></span>
                <?php endif; ?>
            </button>
            <div class="dropdown-menu dropdown-menu-wide" role="menu">
                <div class="dropdown-header">
                    <strong>Notifications</strong>
                    <?php if ($notifUnread > 0): ?>
                        <form method="post" action="<?php echo e(url('account/notifications_read.php')); ?>">
                            <?php echo Csrf::field(); ?>
                            <button type="submit" class="link-btn">Mark all read</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if (!$notifLatest): ?>
                    <p class="dropdown-empty">You're all caught up.</p>
                <?php else: ?>
                    <?php foreach ($notifLatest as $n): ?>
                        <?php $link = $n['link_url'] && preg_match('#^[a-z0-9_\-/]+\.php(\?[^"\'<>]*)?$#i', $n['link_url']) ? url($n['link_url']) : url($roleFolder . '/notifications.php'); ?>
                        <a class="dropdown-item notification-item<?php echo $n['is_read'] ? '' : ' unread'; ?>" href="<?php echo e($link); ?>">
                            <span class="notification-title"><?php echo e($n['title']); ?></span>
                            <span class="notification-text"><?php echo e(mb_strimwidth($n['message'], 0, 90, '…')); ?></span>
                            <span class="notification-time"><?php echo e(time_ago($n['created_at'])); ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
                <a class="dropdown-footer" href="<?php echo e(url($roleFolder . '/notifications.php')); ?>">View all notifications</a>
            </div>
        </div>

        <div class="dropdown" data-dropdown>
            <button class="profile-chip" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                <span class="avatar"><?php echo e(initials($userName)); ?></span>
                <span class="profile-chip-text">
                    <strong><?php echo e($userName); ?></strong>
                    <small><?php echo e(role_label($portalRole)); ?></small>
                </span>
                <i class="fa-solid fa-chevron-down profile-caret"></i>
            </button>
            <div class="dropdown-menu" role="menu">
                <a class="dropdown-item" href="<?php echo e(url($roleFolder . '/profile.php')); ?>"><i class="fa-solid fa-user"></i> My profile</a>
                <a class="dropdown-item" href="<?php echo e(url($roleFolder . '/change_password.php')); ?>"><i class="fa-solid fa-key"></i> Change password</a>
                <div class="dropdown-divider"></div>
                <form method="post" action="<?php echo e(url('auth/logout.php')); ?>">
                    <?php echo Csrf::field(); ?>
                    <button type="submit" class="dropdown-item dropdown-item-danger"><i class="fa-solid fa-right-from-bracket"></i> Sign out</button>
                </form>
            </div>
        </div>
    </div>
</header>
