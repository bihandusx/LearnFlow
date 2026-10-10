<?php
/**
 * Discussions (student).
 * Forums of the student's enrolled batches with filters and activity counts.
 */
require __DIR__ . '/includes/bootstrap.php';

$userId = (int) Auth::id();
$courseId = max(0, input_int('course_id'));
$batchId = max(0, input_int('batch_id'));
$search = input('search');
$like = '%' . $search . '%';

$courses = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$userId]);

$batches = Db::all($conn, "
    SELECT DISTINCT b.batch_id, b.batch_name, c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
       AND (? = 0 OR c.course_id = ?)
     ORDER BY c.course_name, b.batch_name", [$userId, $courseId, $courseId]);

$stats = Db::one($conn, "
    SELECT COUNT(DISTINCT df.forum_id) AS total_forums,
           COUNT(DISTINCT CASE WHEN dp.user_id = ? THEN dp.post_id END) AS my_posts,
           COUNT(DISTINCT CASE WHEN dr.user_id = ? THEN dr.reply_id END) AS my_replies
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN discussion_forums df ON df.batch_id = b.batch_id
      LEFT JOIN discussion_posts dp ON dp.forum_id = df.forum_id
      LEFT JOIN discussion_replies dr ON dr.post_id = dp.post_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')", [$userId, $userId, $userId]) ?? [];

$forums = Db::all($conn, "
    SELECT DISTINCT df.forum_id, df.title, df.description, df.created_at, df.status,
           b.batch_id, b.batch_name, c.course_id, c.course_name, e.enrollment_status,
           (SELECT COUNT(*) FROM discussion_posts p WHERE p.forum_id = df.forum_id) AS post_count,
           (SELECT COUNT(*) FROM discussion_replies r JOIN discussion_posts p2 ON p2.post_id = r.post_id
             WHERE p2.forum_id = df.forum_id) AS reply_count,
           (SELECT MAX(p3.created_at) FROM discussion_posts p3 WHERE p3.forum_id = df.forum_id) AS last_post_at
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN discussion_forums df ON df.batch_id = b.batch_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
       AND (? = 0 OR c.course_id = ?)
       AND (? = 0 OR b.batch_id = ?)
       AND (? = '' OR df.title LIKE ? OR COALESCE(df.description, '') LIKE ? OR c.course_name LIKE ? OR b.batch_name LIKE ?)
     ORDER BY CASE df.status WHEN 'open' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END,
              COALESCE(last_post_at, df.created_at) DESC, df.title",
    [$userId, $courseId, $courseId, $batchId, $batchId, $search, $like, $like, $like, $like]);

$pageTitle = 'Discussions';
$pageSubtitle = 'Ask questions and join your course forums';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-comments"></i></span>
        <div class="stat-body"><div class="stat-label">Forums</div><div class="stat-value"><?= (int) ($stats['total_forums'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-message"></i></span>
        <div class="stat-body"><div class="stat-label">My posts</div><div class="stat-value"><?= (int) ($stats['my_posts'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-reply"></i></span>
        <div class="stat-body"><div class="stat-label">My replies</div><div class="stat-value"><?= (int) ($stats['my_replies'] ?? 0) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-comments"></i> Forums</h2>
        <p>Only forums of your enrolled batches are shown.</p>
    </div>
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="course_id">Course</label>
                <select id="course_id" name="course_id" class="form-control">
                    <option value="0">All courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['course_id'] ?>" <?= $courseId === (int) $course['course_id'] ? 'selected' : '' ?>><?= e($course['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="batch_id">Batch</label>
                <select id="batch_id" name="batch_id" class="form-control">
                    <option value="0">All batches</option>
                    <?php foreach ($batches as $batch): ?>
                        <option value="<?= (int) $batch['batch_id'] ?>" <?= $batchId === (int) $batch['batch_id'] ? 'selected' : '' ?>><?= e($batch['batch_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="search">Search</label>
                <input type="search" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search forums">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a class="btn btn-ghost" href="<?= e(url('student/discussions.php')) ?>">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$forums): ?>
        <div class="empty-state">
            <i class="fa-solid fa-comments"></i>
            <h3>No forums found</h3>
            <p>No matching forum is available for your enrolled batches.</p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($forums as $forum): ?>
                <a class="list-item list-link" href="<?= e(url('student/discussion_details.php', ['id' => (int) $forum['forum_id']])) ?>">
                    <div class="list-item-main">
                        <span class="stat-icon<?= $forum['status'] === 'open' ? '' : ' tone-neutral' ?>"><i class="fa-solid fa-comments"></i></span>
                        <div class="flex-1">
                            <h4><?= e($forum['title']) ?></h4>
                            <p><?= e($forum['description'] ?: 'No description has been added for this forum.') ?></p>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-book-open"></i> <?= e($forum['course_name']) ?></span>
                                <span><i class="fa-solid fa-layer-group"></i> <?= e($forum['batch_name']) ?></span>
                                <span><i class="fa-solid fa-message"></i> <?= (int) $forum['post_count'] ?> posts</span>
                                <span><i class="fa-solid fa-reply"></i> <?= (int) $forum['reply_count'] ?> replies</span>
                                <?php if ($forum['last_post_at']): ?><span><i class="fa-solid fa-clock"></i> <?= e(time_ago($forum['last_post_at'])) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?= status_badge($forum['status']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
