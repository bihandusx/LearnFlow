<?php
/**
 * Announcements relevant to the active child (read-only).
 *
 * Shows published, unexpired announcements that are either institute-wide
 * (no batch) or posted to a batch the child is enrolled in.
 */
require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Announcements';
$pageSubtitle = $activeChild ? 'News for ' . $activeChild['fullname'] . ' and the institute' : 'Institute and course news';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$announcements = Db::all(
    $conn,
    "SELECT a.announcement_id, a.title, a.content, a.posted_at, a.expiry_date, a.batch_id,
            b.batch_name, c.course_code, c.course_name, u.fullname AS author_name, u.role AS author_role
       FROM announcements a
       LEFT JOIN batches b ON b.batch_id = a.batch_id
       LEFT JOIN courses c ON c.course_id = b.course_id
       LEFT JOIN user_accounts u ON u.user_id = a.author_user_id
      WHERE a.status = 'published'
        AND a.posted_at <= NOW()
        AND (a.expiry_date IS NULL OR a.expiry_date >= NOW())
        AND (a.batch_id IS NULL OR a.batch_id IN (
                SELECT e.batch_id FROM enrollments e
                 WHERE e.student_id = ? AND e.enrollment_status IN ('Active', 'Pending', 'Completed')))
      ORDER BY a.posted_at DESC, a.announcement_id DESC",
    [$activeChildId]
);

$counts = [
    'all'       => count($announcements),
    'institute' => count(array_filter($announcements, static fn ($a) => $a['batch_id'] === null)),
];
$counts['course'] = $counts['all'] - $counts['institute'];

$filter = array_key_exists(input('scope'), $counts) ? input('scope') : 'all';
$visible = array_filter($announcements, static function ($a) use ($filter) {
    return $filter === 'all' || ($filter === 'institute') === ($a['batch_id'] === null);
});

require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-header">
        <div class="tabs mb-0">
            <a class="tab<?= $filter === 'all' ? ' active' : '' ?>" href="?scope=all">All <span class="count"><?= $counts['all'] ?></span></a>
            <a class="tab<?= $filter === 'course' ? ' active' : '' ?>" href="?scope=course">Course <span class="count"><?= $counts['course'] ?></span></a>
            <a class="tab<?= $filter === 'institute' ? ' active' : '' ?>" href="?scope=institute">Institute-wide <span class="count"><?= $counts['institute'] ?></span></a>
        </div>
    </div>

    <?php if (!$visible): ?>
        <div class="empty-state">
            <i class="fa-solid fa-bullhorn"></i>
            <h3>No announcements</h3>
            <p>New announcements from the institute and <?= e($activeChild['fullname']) ?>'s teachers will appear here.</p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($visible as $a): ?>
                <article class="list-item">
                    <div class="list-item-main">
                        <span class="stat-icon <?= $a['batch_id'] === null ? 'tone-info' : '' ?>"><i class="fa-solid <?= $a['batch_id'] === null ? 'fa-building-columns' : 'fa-book-open' ?>"></i></span>
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($a['title']) ?></h4>
                                <?php if ($a['batch_id'] === null): ?>
                                    <span class="chip">Institute-wide</span>
                                <?php else: ?>
                                    <span class="chip"><?= e($a['course_code']) ?> · <?= e($a['batch_name']) ?></span>
                                <?php endif; ?>
                            </div>
                            <p>
                                <?= e($a['author_name'] ?? 'LearnFlow') ?><?= $a['author_role'] ? ' (' . e(role_label($a['author_role'])) . ')' : '' ?>
                                · <?= e(format_datetime($a['posted_at'])) ?>
                                <?php if ($a['expiry_date']): ?> · until <?= e(format_date($a['expiry_date'])) ?><?php endif; ?>
                            </p>
                            <div class="announcement-text"><?= nl2br(e($a['content'])) ?></div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
