<?php
/**
 * POST endpoint (any signed-in role): mark notifications as read.
 * Optional notification_id marks a single one; otherwise all are marked.
 */
require_once __DIR__ . '/../includes/core/bootstrap.php';

Auth::requireRole(Auth::ROLES);

if (!is_post()) {
    abort(404);
}

$id = input_int('notification_id');
if ($id > 0) {
    Db::exec($conn, 'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?', [$id, Auth::id()]);
} else {
    Db::exec($conn, 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [Auth::id()]);
    Flash::success('All notifications marked as read.');
}

back(Auth::homeFor(Auth::role()));
