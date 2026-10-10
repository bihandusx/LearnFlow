<?php
/**
 * Grouped, collapsible sidebar. Groups come from config/navigation.php.
 * The group containing the current page starts open; the open/closed state
 * of other groups is remembered in localStorage by assets/js/app.js.
 */
?>
<aside class="sidebar" id="appSidebar" aria-label="<?php echo e($portalLabel); ?> navigation">
    <div class="sidebar-header">
        <a class="brand-panel" href="<?php echo e(url(Auth::homeFor($portalRole))); ?>">
            <span class="brand-icon"><i class="fa-solid fa-graduation-cap"></i></span>
            <span class="brand-text">
                <span class="brand-label">LearnFlow</span>
                <span class="brand-subtitle"><?php echo e($portalLabel); ?></span>
            </span>
        </a>
        <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close menu">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($navGroups as $gi => $group): ?>
            <?php
            $groupActive = false;
            foreach ($group['items'] as $item) {
                if (Portal::isActive($item, $activeNav)) {
                    $groupActive = true;
                    break;
                }
            }
            $single = count($group['items']) === 1;
            $groupId = 'nav-' . $portalRole . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($group['label']));
            ?>
            <?php if ($single): $item = $group['items'][0]; ?>
                <a href="<?php echo e(url($item['href'])); ?>" class="menu-link menu-link-top<?php echo Portal::isActive($item, $activeNav) ? ' active' : ''; ?>"<?php echo Portal::isActive($item, $activeNav) ? ' aria-current="page"' : ''; ?>>
                    <i class="fa-solid fa-<?php echo e($item['icon']); ?>"></i>
                    <span><?php echo e($item['label']); ?></span>
                </a>
            <?php else: ?>
                <div class="nav-group<?php echo $groupActive ? ' open has-active' : ''; ?>" data-nav-group="<?php echo e($groupId); ?>">
                    <button type="button" class="nav-group-toggle" aria-expanded="<?php echo $groupActive ? 'true' : 'false'; ?>" aria-controls="<?php echo e($groupId); ?>">
                        <i class="fa-solid fa-<?php echo e($group['icon']); ?> nav-group-icon"></i>
                        <span><?php echo e($group['label']); ?></span>
                        <i class="fa-solid fa-chevron-down nav-group-caret"></i>
                    </button>
                    <div class="nav-group-items" id="<?php echo e($groupId); ?>">
                        <?php foreach ($group['items'] as $item): ?>
                            <?php $isActive = Portal::isActive($item, $activeNav); ?>
                            <a href="<?php echo e(url($item['href'])); ?>" class="menu-link<?php echo $isActive ? ' active' : ''; ?>"<?php echo $isActive ? ' aria-current="page"' : ''; ?>>
                                <i class="fa-solid fa-<?php echo e($item['icon']); ?>"></i>
                                <span><?php echo e($item['label']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="avatar avatar-sm"><?php echo e(initials($userName)); ?></span>
            <span class="sidebar-user-text">
                <strong><?php echo e($userName); ?></strong>
                <small><?php echo e(role_label($portalRole)); ?><?php echo Auth::adminLevel() ? ' · ' . e(ucwords(str_replace('_', ' ', Auth::adminLevel()))) : ''; ?></small>
            </span>
        </div>
        <form method="post" action="<?php echo e(url('auth/logout.php')); ?>">
            <?php echo Csrf::field(); ?>
            <button type="submit" class="btn btn-ghost btn-block btn-logout"><i class="fa-solid fa-right-from-bracket"></i> Sign out</button>
        </form>
    </div>
</aside>
