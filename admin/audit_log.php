<?php
/**
 * Audit log (Super Admin only).
 *
 * Read-only, paginated view of audit_logs: sign-ins, approvals, account
 * changes, payments, deletions... Filter by action, by user (name or email)
 * and by date range. Entries are written by AuditLog::record() and are never
 * edited or deleted from the UI.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel([]);

$action = mb_substr(input('action'), 0, 150);
$user = mb_substr(input('user'), 0, 100);
$from = AdminRepository::dateFilter(input('from'));
$to = AdminRepository::dateFilter(input('to'));

$where = ['1 = 1'];
$params = [];
if ($action !== '') {
    $where[] = 'l.action = ?';
    $params[] = $action;
}
if ($user !== '') {
    $where[] = '(u.fullname LIKE ? OR u.email LIKE ?)';
    array_push($params, "%$user%", "%$user%");
}
if ($from !== '') {
    $where[] = 'l.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'l.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$whereSql = implode(' AND ', $where);

$total = (int) Db::value($conn, "SELECT COUNT(*) FROM audit_logs l LEFT JOIN user_accounts u ON u.user_id = l.user_id WHERE $whereSql", $params);
$pager = AdminRepository::paginate($total, input_int('page', 1), 25);

$logs = Db::all(
    $conn,
    "SELECT l.log_id, l.action, l.entity_type, l.entity_id, l.description, l.created_at,
            u.fullname, u.email, u.role
       FROM audit_logs l
       LEFT JOIN user_accounts u ON u.user_id = l.user_id
      WHERE $whereSql
      ORDER BY l.created_at DESC, l.log_id DESC
      LIMIT ? OFFSET ?",
    array_merge($params, [$pager['perPage'], $pager['offset']])
);
$actions = array_column(Db::all($conn, 'SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action');
$today = Db::one(
    $conn,
    "SELECT COUNT(*) AS events, SUM(action = 'login') AS logins, SUM(action = 'login_failed') AS failed
       FROM audit_logs WHERE created_at >= CURDATE()"
);

/** Colour important actions so they stand out in the list. */
$actionTone = static function (string $action): string {
    if (preg_match('/failed|deleted|suspended|rejected|unlinked/', $action)) {
        return 'danger';
    }
    if (preg_match('/payment|approved|activated|created|linked/', $action)) {
        return 'success';
    }
    return preg_match('/login|logout/', $action) ? 'info' : 'neutral';
};

$pageTitle = 'Audit Log';
$pageSubtitle = 'Security and business events across the system';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-clock-rotate-left"></i></span>
        <div class="stat-body"><div class="stat-label">Events today</div><div class="stat-value"><?= (int) $today['events'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-right-to-bracket"></i></span>
        <div class="stat-body"><div class="stat-label">Sign-ins today</div><div class="stat-value"><?= (int) $today['logins'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-xmark"></i></span>
        <div class="stat-body"><div class="stat-label">Failed sign-ins today</div><div class="stat-value"><?= (int) $today['failed'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-list"></i> Events</h2></div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <select name="action" aria-label="Action">
                    <option value="">All actions</option>
                    <?php foreach ($actions as $a): ?>
                        <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="search-input">
                    <i class="fa-solid fa-user"></i>
                    <input type="search" name="user" value="<?= e($user) ?>" placeholder="User name or email" aria-label="User">
                </div>
                <input type="date" name="from" value="<?= e($from) ?>" aria-label="From date">
                <input type="date" name="to" value="<?= e($to) ?>" aria-label="To date">
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <?php if ($action !== '' || $user !== '' || $from !== '' || $to !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/audit_log.php')) ?>">Clear</a><?php endif; ?>
            </form>
        </div>

        <?php if (!$logs): ?>
            <div class="empty-state"><i class="fa-solid fa-magnifying-glass"></i><h3>No events found</h3><p>Try a wider date range or another action.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="nowrap"><?= e(format_datetime($log['created_at'])) ?><span class="cell-sub"><?= e(time_ago($log['created_at'])) ?></span></td>
                            <td>
                                <?php if ($log['fullname']): ?>
                                    <div class="cell-main"><?= e($log['fullname']) ?></div><div class="cell-sub"><?= e(role_label($log['role'])) ?> · <?= e($log['email']) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">System / anonymous</span>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($actionTone($log['action']), $log['action']) ?></td>
                            <td class="nowrap"><?= $log['entity_type'] ? e($log['entity_type']) . ($log['entity_id'] ? ' #' . (int) $log['entity_id'] : '') : '—' ?></td>
                            <td class="audit-description"><?= e($log['description'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php require __DIR__ . '/includes/pagination.php'; ?>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
