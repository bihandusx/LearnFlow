<?php
/**
 * Shared "Notifications" page for every role (wrapped by <role>/notifications.php).
 * Lists the signed-in user's notifications with unread/all filter and
 * mark-as-read actions (POST + CSRF).
 */

if (is_post()) {
    $id = input_int('notification_id');
    if ($id > 0) {
        Db::exec($conn, 'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?', [$id, Auth::id()]);
    } else {
        Db::exec($conn, 'UPDATE notifications SET is_read = 1 WHERE user_id = ?', [Auth::id()]);
        Flash::success('All notifications marked as read.');
    }
    redirect(Portal::currentPath() . (input('filter') === 'unread' ? '?filter=unread' : ''));
}

$filter = input('filter') === 'unread' ? 'unread' : 'all';
$notifications = Db::all(
    $conn,
    'SELECT notification_id, title, message, link_url, is_read, created_at
       FROM notifications
      WHERE user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '') . '
      ORDER BY created_at DESC
      LIMIT 100',
    [Auth::id()]
);
$unreadCount = (int) Db::value($conn, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [Auth::id()]);

/** Only follow links that stay inside this application. */
$safeLink = static function (?string $link): ?string {
    $link = trim((string) $link);
    if ($link === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $link)) {
        return null;
    }
    return str_starts_with($link, '/') ? $link : url($link);
};

$pageTitle = 'Notifications';
$pageSubtitle = $unreadCount ? "$unreadCount unread" : 'You are all caught up';
require BASE_PATH . '/includes/partials/layout_top.php';
?>
<section class="card">
    <div class="card-header">
        <div class="tabs">
            <a class="tab<?= $filter === 'all' ? ' active' : '' ?>" href="?filter=all">All</a>
            <a class="tab<?= $filter === 'unread' ? ' active' : '' ?>" href="?filter=unread">Unread <span class="count"><?= $unreadCount ?></span></a>
        </div>
        <?php if ($unreadCount): ?>
            <form method="post">
                <?= Csrf::field() ?>
                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-check-double"></i> Mark all as read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$notifications): ?>
        <div class="empty-state">
            <i class="fa-solid fa-bell-slash"></i>
            <h3>No notifications</h3>
            <p><?= $filter === 'unread' ? 'You have read everything.' : 'Updates about your courses, payments and meetings will appear here.' ?></p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($notifications as $n): ?>
                <?php $link = $safeLink($n['link_url']); ?>
                <div class="list-item<?= $n['is_read'] ? '' : ' unread' ?>">
                    <span class="stat-icon<?= $n['is_read'] ? ' tone-neutral' : '' ?>"><i class="fa-solid fa-bell"></i></span>
                    <div class="flex-1">
                        <strong><?= e($n['title']) ?></strong>
                        <p class="text-muted"><?= e($n['message']) ?></p>
                        <small class="text-muted"><?= e(time_ago($n['created_at'])) ?></small>
                    </div>
                    <div class="table-actions">
                        <?php if ($link): ?>
                            <a class="btn btn-ghost btn-sm" href="<?= e($link) ?>">Open</a>
                        <?php endif; ?>
                        <?php if (!$n['is_read']): ?>
                            <form method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="notification_id" value="<?= (int) $n['notification_id'] ?>">
                                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                <button type="submit" class="btn btn-ghost btn-sm" title="Mark as read"><i class="fa-solid fa-check"></i></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require BASE_PATH . '/includes/partials/layout_bottom.php'; ?>
