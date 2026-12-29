<?php
/**
 * Learning materials (student).
 * Approved study materials, recordings and tutes of the student's courses.
 * Files are opened through resource_access.php, which checks permission,
 * logs the access and updates module progress. Paid tutes stay locked
 * until purchased in the Tute Store.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

$courseId = input_int('course_id');
$moduleId = input_int('module_id');
$typeFilter = in_array(input('type'), ['study_material', 'recording', 'tute'], true) ? input('type') : '';
$search = input('search');

$courseOptions = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name, c.course_code
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

if ($courseId > 0 && !in_array($courseId, array_map('intval', array_column($courseOptions, 'course_id')), true)) {
    $courseId = 0;
    $moduleId = 0;
}
if ($moduleId > 0) {
    $moduleCourse = (int) Db::value($conn, 'SELECT course_id FROM modules WHERE module_id = ?', [$moduleId]);
    if ($moduleCourse === 0 || ($courseId > 0 && $moduleCourse !== $courseId)) {
        $moduleId = 0;
    }
}

$counts = Db::one($conn, "
    SELECT COUNT(DISTINCT lr.resource_id) AS total_resources,
           COUNT(DISTINCT CASE WHEN lr.resource_type = 'study_material' THEN lr.resource_id END) AS total_materials,
           COUNT(DISTINCT CASE WHEN lr.resource_type = 'recording' THEN lr.resource_id END) AS total_recordings,
           COUNT(DISTINCT CASE WHEN lr.resource_type = 'tute' THEN lr.resource_id END) AS total_tutes
      FROM learning_resources lr
      JOIN modules m ON m.module_id = lr.module_id
     WHERE lr.approval_status = 'approved'
       AND EXISTS (SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                    WHERE e.student_id = ? AND b.course_id = m.course_id
                      AND e.enrollment_status IN ('Active','Completed'))", [$studentId]) ?? [];

$resources = Db::all($conn, "
    SELECT lr.resource_id, lr.title, lr.description, lr.upload_date, lr.resource_type,
           m.module_id, m.module_name, m.module_order, c.course_id, c.course_name,
           uploader.fullname AS uploaded_by, sm.material_type,
           r.duration_seconds, r.recorded_date, t.price, t.availability_status,
           CASE WHEN lr.resource_type <> 'tute' THEN 1
                WHEN COALESCE(t.price, 0) = 0 THEN 1
                WHEN EXISTS (SELECT 1 FROM tute_purchases tp
                              WHERE tp.student_id = ? AND tp.tute_resource_id = lr.resource_id
                                AND tp.purchase_status = 'completed') THEN 1
                ELSE 0 END AS can_access,
           (SELECT COUNT(*) FROM resource_access_logs ral
             WHERE ral.student_id = ? AND ral.resource_id = lr.resource_id) AS access_count
      FROM learning_resources lr
      JOIN modules m ON m.module_id = lr.module_id
      JOIN courses c ON c.course_id = m.course_id
      JOIN user_accounts uploader ON uploader.user_id = lr.uploaded_by_user_id
      LEFT JOIN study_materials sm ON sm.resource_id = lr.resource_id
      LEFT JOIN recordings r ON r.resource_id = lr.resource_id
      LEFT JOIN tutes t ON t.resource_id = lr.resource_id
     WHERE lr.approval_status = 'approved'
       AND EXISTS (SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                    WHERE e.student_id = ? AND b.course_id = c.course_id
                      AND e.enrollment_status IN ('Active','Completed'))
       AND (? = 0 OR c.course_id = ?)
       AND (? = 0 OR m.module_id = ?)
       AND (? = '' OR lr.resource_type = ?)
       AND (? = '' OR lr.title LIKE CONCAT('%', ?, '%') OR COALESCE(lr.description, '') LIKE CONCAT('%', ?, '%')
            OR m.module_name LIKE CONCAT('%', ?, '%') OR c.course_name LIKE CONCAT('%', ?, '%'))
     ORDER BY c.course_name, m.module_order, lr.upload_date DESC, lr.resource_id DESC",
    [$studentId, $studentId, $studentId, $courseId, $courseId, $moduleId, $moduleId,
     $typeFilter, $typeFilter, $search, $search, $search, $search, $search]);

$typeInfo = [
    'study_material' => ['label' => 'Study material', 'icon' => 'fa-file-lines', 'tone' => ''],
    'recording'      => ['label' => 'Recording', 'icon' => 'fa-video', 'tone' => ' tone-info'],
    'tute'           => ['label' => 'Tute', 'icon' => 'fa-book', 'tone' => ' tone-warning'],
];
$duration = static function (?int $seconds): string {
    if (!$seconds) {
        return '';
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    return $h > 0 ? "{$h}h {$m}m" : max(1, $m) . ' min';
};
$accessUrl = static fn (int $id, string $action): string => url('student/resource_access.php', ['resource_id' => $id, 'action' => $action]);
$typeUrl = static fn (string $type): string => url('student/materials.php', array_filter(['type' => $type, 'course_id' => $courseId ?: null, 'search' => $search ?: null]));

$pageTitle = 'Learning Materials';
$pageSubtitle = 'Approved resources from your enrolled courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-folder-open"></i></span>
        <div class="stat-body"><div class="stat-label">All resources</div><div class="stat-value"><?= (int) ($counts['total_resources'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-file-lines"></i></span>
        <div class="stat-body"><div class="stat-label">Study materials</div><div class="stat-value"><?= (int) ($counts['total_materials'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-video"></i></span>
        <div class="stat-body"><div class="stat-label">Recordings</div><div class="stat-value"><?= (int) ($counts['total_recordings'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-book"></i></span>
        <div class="stat-body"><div class="stat-label">Tutes</div><div class="stat-value"><?= (int) ($counts['total_tutes'] ?? 0) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <div class="tabs mb-0">
            <a class="tab<?= $typeFilter === '' ? ' active' : '' ?>" href="<?= e($typeUrl('')) ?>">All</a>
            <?php foreach ($typeInfo as $type => $info): ?>
                <a class="tab<?= $typeFilter === $type ? ' active' : '' ?>" href="<?= e($typeUrl($type)) ?>"><i class="fa-solid <?= $info['icon'] ?>"></i> <?= e($info['label']) ?>s</a>
            <?php endforeach; ?>
        </div>
        <form method="get" class="filter-form">
            <input type="hidden" name="type" value="<?= e($typeFilter) ?>">
            <?php if ($moduleId > 0): ?><input type="hidden" name="module_id" value="<?= $moduleId ?>"><?php endif; ?>
            <label class="sr-only" for="course_id">Course</label>
            <select id="course_id" name="course_id" class="form-control form-control-sm">
                <option value="0">All courses</option>
                <?php foreach ($courseOptions as $option): ?>
                    <option value="<?= (int) $option['course_id'] ?>" <?= $courseId === (int) $option['course_id'] ? 'selected' : '' ?>><?= e(($option['course_code'] ? $option['course_code'] . ' — ' : '') . $option['course_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="sr-only" for="search">Search</label>
            <input type="search" id="search" name="search" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Search materials">
            <button class="btn btn-secondary btn-sm" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
        </form>
    </div>

    <?php if (!$resources): ?>
        <div class="empty-state">
            <i class="fa-solid fa-folder-open"></i>
            <h3>No materials found</h3>
            <p><?= $courseOptions ? 'No approved resources match your filters.' : 'Enrol in a course to access its learning materials.' ?></p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($resources as $res): ?>
                <?php
                $info = $typeInfo[$res['resource_type']];
                $id = (int) $res['resource_id'];
                $unavailable = $res['resource_type'] === 'tute' && $res['availability_status'] !== null && $res['availability_status'] !== 'available';
                ?>
                <div class="list-item">
                    <div class="list-item-main">
                        <span class="stat-icon<?= $info['tone'] ?>"><i class="fa-solid <?= $info['icon'] ?>"></i></span>
                        <div class="flex-1">
                            <h4><?= e($res['title']) ?></h4>
                            <?php if ($res['description']): ?><p><?= e($res['description']) ?></p><?php endif; ?>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-book-open"></i> <?= e($res['course_name']) ?></span>
                                <span><i class="fa-solid fa-layer-group"></i> <?= e($res['module_name']) ?></span>
                                <span><i class="fa-solid fa-tag"></i> <?= e($res['resource_type'] === 'study_material' ? ($res['material_type'] ?: $info['label']) : $info['label']) ?></span>
                                <?php if ($res['resource_type'] === 'recording' && $duration((int) $res['duration_seconds'])): ?>
                                    <span><i class="fa-solid fa-clock"></i> <?= e($duration((int) $res['duration_seconds'])) ?></span>
                                <?php endif; ?>
                                <?php if ($res['resource_type'] === 'tute'): ?>
                                    <span><i class="fa-solid fa-coins"></i> <?= (float) $res['price'] > 0 ? e(money($res['price'])) : 'Free' ?></span>
                                <?php endif; ?>
                                <span><i class="fa-solid fa-user"></i> <?= e($res['uploaded_by']) ?></span>
                                <span><i class="fa-solid fa-calendar"></i> <?= e(format_date($res['upload_date'])) ?></span>
                                <?php if ((int) $res['access_count'] > 0): ?><span class="text-success"><i class="fa-solid fa-circle-check"></i> Opened</span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="table-actions">
                        <?php if ($unavailable): ?>
                            <span class="badge badge-neutral">Unavailable</span>
                        <?php elseif (!(int) $res['can_access']): ?>
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('student/tute_store.php')) ?>"><i class="fa-solid fa-lock"></i> Buy in Tute Store</a>
                        <?php elseif ($res['resource_type'] === 'recording'): ?>
                            <a class="btn btn-primary btn-sm" href="<?= e($accessUrl($id, 'watch')) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-play"></i> Watch</a>
                        <?php else: ?>
                            <a class="btn btn-primary btn-sm" href="<?= e($accessUrl($id, 'view')) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i> View</a>
                            <a class="btn btn-ghost btn-sm" href="<?= e($accessUrl($id, 'download')) ?>"><i class="fa-solid fa-download"></i> Download</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
