<?php
/**
 * Student engagement (coordinator) - monitoring only.
 *
 * Source: vw_student_engagement (resource views/downloads, discussion posts
 * and replies, last resource access per student and course), limited to the
 * coordinator's courses. A student counts as "inactive" when they have not
 * opened any learning resource for INACTIVE_DAYS days (or never).
 */
require __DIR__ . '/includes/bootstrap.php';

const INACTIVE_DAYS = 14;

$courseFilter = input_int('course_id');
$inactiveOnly = input('inactive') === '1';
$search = input('q');

$where = 'v.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')';
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND v.course_id = ?';
    $params[] = $courseFilter;
}
if ($search !== '') {
    $where .= ' AND (u.fullname LIKE ? OR s.registration_no LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$rows = Db::all(
    $conn,
    "SELECT v.*, u.fullname, s.registration_no, c.course_code,
            (v.last_resource_access IS NULL OR v.last_resource_access < NOW() - INTERVAL " . INACTIVE_DAYS . " DAY) AS is_inactive
       FROM vw_student_engagement v
       JOIN user_accounts u ON u.user_id = v.student_id
       JOIN students s ON s.student_id = v.student_id
       JOIN courses c ON c.course_id = v.course_id
      WHERE $where
      ORDER BY (v.resource_interactions + v.discussion_posts + v.discussion_replies) DESC, u.fullname
      LIMIT 300",
    $params
);

$inactiveCount = count(array_filter($rows, static fn ($r) => (int) $r['is_inactive']));
if ($inactiveOnly) {
    $rows = array_values(array_filter($rows, static fn ($r) => (int) $r['is_inactive']));
}

$sum = static fn (string $col) => array_sum(array_column($rows, $col));
// Activity bars are relative to the most active student in the list.
$scores = array_map(static fn ($r) => (int) $r['resource_interactions'] + (int) $r['discussion_posts'] + (int) $r['discussion_replies'], $rows);
$maxScore = max([1, ...$scores]);
$courses = CoordinatorRepository::courses($conn, $coordinatorId);

$pageTitle = 'Student Engagement';
$pageSubtitle = 'How actively students use materials and discussions';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-folder-open"></i></span>
        <div class="stat-body"><div class="stat-label">Resource interactions</div><div class="stat-value"><?= (int) $sum('resource_interactions') ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-comments"></i></span>
        <div class="stat-body"><div class="stat-label">Discussion posts</div><div class="stat-value"><?= (int) $sum('discussion_posts') ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-reply"></i></span>
        <div class="stat-body"><div class="stat-label">Replies</div><div class="stat-value"><?= (int) $sum('discussion_replies') ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-user-clock"></i></span>
        <div class="stat-body"><div class="stat-label">Inactive <?= INACTIVE_DAYS ?>+ days</div><div class="stat-value"><?= $inactiveCount ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-users-viewfinder"></i> Students</h2>
        <form method="get" class="filter-form" data-auto-submit>
            <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                <option value="">All my courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="inactive" class="form-control form-control-sm" aria-label="Activity">
                <option value="">All students</option>
                <option value="1" <?= $inactiveOnly ? 'selected' : '' ?>>Inactive only</option>
            </select>
            <input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Name or reg. no">
        </form>
    </div>
    <?php if (!$rows): ?>
        <div class="empty-state"><i class="fa-solid fa-users-slash"></i><p>No students match the filter.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Student</th><th>Course</th><th>Resources</th><th>Posts</th><th>Replies</th><th>Activity</th><th>Last access</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $i => $r): ?>
                    <?php $score = $scores[$i]; ?>
                    <tr>
                        <td><div class="cell-main"><?= e($r['fullname']) ?></div><span class="cell-sub"><?= e($r['registration_no']) ?></span></td>
                        <td><?= e($r['course_code']) ?></td>
                        <td><?= (int) $r['resource_interactions'] ?></td>
                        <td><?= (int) $r['discussion_posts'] ?></td>
                        <td><?= (int) $r['discussion_replies'] ?></td>
                        <td class="cell-progress">
                            <div class="progress <?= (int) $r['is_inactive'] ? 'tone-danger' : 'tone-success' ?>"><span style="width: <?= round($score / $maxScore * 100) ?>%"></span></div>
                            <span class="cell-sub"><?= $score ?> action(s)</span>
                        </td>
                        <td>
                            <?= $r['last_resource_access'] ? e(time_ago($r['last_resource_access'])) : '<span class="text-muted">Never</span>' ?>
                            <?php if ((int) $r['is_inactive']): ?><span class="cell-sub"><?= status_badge('danger', 'Inactive') ?></span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
