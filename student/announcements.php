<?php
/**
 * Announcements (student).
 * Published, non-expired announcements: institute-wide ones plus those of
 * batches the student is (or was) enrolled in. Filter by scope, course, text.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

$selectedScope = in_array(input('scope', 'all'), ['all', 'system', 'course'], true) ? input('scope', 'all') : 'all';
$selectedCourseId = input_int('course_id');
$searchTerm = input('q');

$announcements = Db::all($conn, "
    SELECT a.announcement_id, a.batch_id, a.title, a.content, a.posted_at, a.expiry_date,
           b.batch_name, c.course_id, c.course_name,
           u.fullname AS author_name, u.role AS author_role
      FROM announcements a
      LEFT JOIN batches b ON b.batch_id = a.batch_id
      LEFT JOIN courses c ON c.course_id = b.course_id
      JOIN user_accounts u ON u.user_id = a.author_user_id
     WHERE a.status = 'published'
       AND (a.expiry_date IS NULL OR a.expiry_date >= NOW())
       AND (a.batch_id IS NULL OR EXISTS (
            SELECT 1 FROM enrollments e2
             WHERE e2.student_id = ? AND e2.batch_id = a.batch_id
               AND e2.enrollment_status IN ('Active','Completed')))
     ORDER BY a.posted_at DESC, a.announcement_id DESC", [$studentId]);

$courseOptions = [];
$systemCount = 0;
foreach ($announcements as $a) {
    if (empty($a['batch_id'])) {
        $systemCount++;
    } elseif (!empty($a['course_id'])) {
        $courseOptions[(int) $a['course_id']] = $a['course_name'];
    }
}
asort($courseOptions);

$filtered = array_values(array_filter($announcements, static function ($a) use ($selectedScope, $selectedCourseId, $searchTerm) {
    if ($selectedScope === 'system' && !empty($a['batch_id'])) {
        return false;
    }
    if ($selectedScope === 'course' && empty($a['batch_id'])) {
        return false;
    }
    if ($selectedCourseId > 0 && (int) ($a['course_id'] ?? 0) !== $selectedCourseId) {
        return false;
    }
    if ($searchTerm !== '') {
        $text = implode(' ', [$a['title'], $a['content'], $a['course_name'] ?? '', $a['batch_name'] ?? '', $a['author_name']]);
        return stripos($text, $searchTerm) !== false;
    }
    return true;
}));

$scopeUrl = static fn (string $scope): string => url('student/announcements.php', array_filter(['scope' => $scope, 'course_id' => $selectedCourseId ?: null, 'q' => $searchTerm ?: null]));

$pageTitle = 'Announcements';
$pageSubtitle = 'News from the institute and your teachers';
require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-header">
        <div class="tabs mb-0">
            <a class="tab<?= $selectedScope === 'all' ? ' active' : '' ?>" href="<?= e($scopeUrl('all')) ?>">All <span class="count"><?= count($announcements) ?></span></a>
            <a class="tab<?= $selectedScope === 'system' ? ' active' : '' ?>" href="<?= e($scopeUrl('system')) ?>">Institute <span class="count"><?= $systemCount ?></span></a>
            <a class="tab<?= $selectedScope === 'course' ? ' active' : '' ?>" href="<?= e($scopeUrl('course')) ?>">My courses <span class="count"><?= count($announcements) - $systemCount ?></span></a>
        </div>
        <form method="get" class="filter-form">
            <input type="hidden" name="scope" value="<?= e($selectedScope) ?>">
            <label class="sr-only" for="course_id">Course</label>
            <select id="course_id" name="course_id" class="form-control form-control-sm">
                <option value="0">All courses</option>
                <?php foreach ($courseOptions as $id => $name): ?>
                    <option value="<?= (int) $id ?>" <?= $selectedCourseId === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="sr-only" for="q">Search</label>
            <input type="search" id="q" name="q" class="form-control form-control-sm" value="<?= e($searchTerm) ?>" placeholder="Search announcements">
            <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
        </form>
    </div>

    <?php if (!$filtered): ?>
        <div class="empty-state">
            <i class="fa-solid fa-bullhorn"></i>
            <h3>No announcements</h3>
            <p>There are no announcements matching your filters.</p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($filtered as $a): ?>
                <article class="list-item">
                    <div class="list-item-main">
                        <span class="stat-icon<?= empty($a['batch_id']) ? ' tone-info' : '' ?>"><i class="fa-solid <?= empty($a['batch_id']) ? 'fa-building-columns' : 'fa-bullhorn' ?>"></i></span>
                        <div class="flex-1">
                            <h4><?= e($a['title']) ?></h4>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-user"></i> <?= e($a['author_name']) ?> (<?= e(role_label($a['author_role'])) ?>)</span>
                                <span><i class="fa-solid fa-clock"></i> <?= e(format_datetime($a['posted_at'])) ?></span>
                                <?php if ($a['expiry_date']): ?><span><i class="fa-solid fa-hourglass-end"></i> Until <?= e(format_date($a['expiry_date'])) ?></span><?php endif; ?>
                            </div>
                            <div class="announcement-body"><?= nl2br(e($a['content'])) ?></div>
                        </div>
                    </div>
                    <?php if (empty($a['batch_id'])): ?>
                        <span class="badge badge-info badge-plain">Institute</span>
                    <?php else: ?>
                        <span class="badge badge-primary badge-plain"><?= e($a['course_name']) ?> · <?= e($a['batch_name']) ?></span>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
