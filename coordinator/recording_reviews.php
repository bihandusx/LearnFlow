<?php
/**
 * Recording review (coordinator).
 *
 * Lecture recordings are learning resources of type "recording" with extra
 * details in `recordings` (duration, recorded date). They use the same
 * approval columns as other resources, so coordinators approve or reject
 * them here (CoordinatorRepository::reviewResource: own courses only,
 * reason required for rejection, uploader notified, audit logged).
 */
require __DIR__ . '/includes/bootstrap.php';

$status = in_array(input('status'), ['pending', 'approved', 'rejected', 'all'], true) ? input('status') : 'pending';
$courseFilter = input_int('course_id');

if (is_post()) {
    try {
        $decision = input('decision');
        CoordinatorRepository::reviewResource($conn, $coordinatorId, input_int('resource_id'), $decision, mb_substr(input('note'), 0, 500));
        Flash::success($decision === 'approved' ? 'Recording approved and visible to students.' : 'Recording rejected. The teacher has been notified.');
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
    }
    redirect('coordinator/recording_reviews.php?' . http_build_query(['status' => $status, 'course_id' => $courseFilter ?: null]));
}

$in = CoordinatorRepository::in($myCourseIds);
$where = "lr.resource_type = 'recording' AND m.course_id IN ($in)";
$params = $myCourseIds;
if ($status !== 'all') {
    $where .= ' AND lr.approval_status = ?';
    $params[] = $status;
}
if ($courseFilter) {
    $where .= ' AND m.course_id = ?';
    $params[] = $courseFilter;
}

$recordings = Db::all(
    $conn,
    "SELECT lr.resource_id, lr.title, lr.description, lr.upload_date, lr.approval_status,
            r.duration_seconds, r.recorded_date, m.module_name, c.course_code, c.course_name,
            u.fullname AS uploader, ru.fullname AS reviewer,
            (SELECT COUNT(*) FROM resource_access_logs l WHERE l.resource_id = lr.resource_id) AS views
       FROM learning_resources lr
       JOIN modules m ON m.module_id = lr.module_id
       JOIN courses c ON c.course_id = m.course_id
       JOIN user_accounts u ON u.user_id = lr.uploaded_by_user_id
       LEFT JOIN recordings r ON r.resource_id = lr.resource_id
       LEFT JOIN user_accounts ru ON ru.user_id = lr.approved_by_coordinator_id
      WHERE $where
      ORDER BY FIELD(lr.approval_status, 'pending', 'approved', 'rejected'), lr.upload_date DESC",
    $params
);

$summary = Db::one(
    $conn,
    "SELECT COUNT(*) AS total, SUM(lr.approval_status = 'pending') AS pending,
            SUM(lr.approval_status = 'approved') AS approved, COALESCE(SUM(r.duration_seconds), 0) AS seconds
       FROM learning_resources lr
       JOIN modules m ON m.module_id = lr.module_id
       LEFT JOIN recordings r ON r.resource_id = lr.resource_id
      WHERE lr.resource_type = 'recording' AND m.course_id IN ($in)",
    $myCourseIds
);
$courses = CoordinatorRepository::courses($conn, $coordinatorId);

/** "1 h 10 min" from seconds. */
$duration = static function ($seconds): string {
    if (!$seconds) {
        return '—';
    }
    $minutes = (int) round($seconds / 60);
    return $minutes >= 60 ? intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min' : $minutes . ' min';
};

$pageTitle = 'Recording Review';
$pageSubtitle = 'Approve lecture recordings of your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-video"></i></span>
        <div class="stat-body"><div class="stat-label">Recordings</div><div class="stat-value"><?= (int) $summary['total'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Pending review</div><div class="stat-value"><?= (int) $summary['pending'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-circle-check"></i></span>
        <div class="stat-body"><div class="stat-label">Approved</div><div class="stat-value"><?= (int) $summary['approved'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-clock"></i></span>
        <div class="stat-body"><div class="stat-label">Total length</div><div class="stat-value"><?= e($duration((int) $summary['seconds'])) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <div class="tabs mb-0">
            <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label): ?>
                <a class="tab<?= $status === $key ? ' active' : '' ?>" href="?<?= e(http_build_query(['status' => $key, 'course_id' => $courseFilter ?: null])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <form method="get" class="filter-form" data-auto-submit>
            <input type="hidden" name="status" value="<?= e($status) ?>">
            <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                <option value="">All my courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$recordings): ?>
        <div class="empty-state"><i class="fa-solid fa-video-slash"></i><h3>No recordings</h3><p>Nothing to show for this filter.</p></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($recordings as $r): ?>
                <div class="list-item">
                    <div class="list-item-main">
                        <span class="stat-icon tone-info"><i class="fa-solid fa-circle-play"></i></span>
                        <div class="flex-1">
                            <div class="meeting-head">
                                <h4><?= e($r['title']) ?></h4>
                                <?= status_badge($r['approval_status']) ?>
                            </div>
                            <p><?= e($r['course_code']) ?> · <?= e($r['module_name']) ?> · by <?= e($r['uploader']) ?></p>
                            <p>
                                <i class="fa-solid fa-clock"></i> <?= e($duration($r['duration_seconds'])) ?>
                                · recorded <?= e(format_date($r['recorded_date'])) ?>
                                · uploaded <?= e(time_ago($r['upload_date'])) ?>
                                · <?= (int) $r['views'] ?> views
                                <?php if ($r['reviewer']): ?> · reviewed by <?= e($r['reviewer']) ?><?php endif; ?>
                            </p>
                            <?php if ($r['description']): ?><p class="text-sm"><?= e($r['description']) ?></p><?php endif; ?>
                            <?php if ($r['approval_status'] === 'pending'): ?>
                                <form method="post" class="action-group mt-1">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="resource_id" value="<?= (int) $r['resource_id'] ?>">
                                    <input type="hidden" name="status" value="<?= e($status) ?>">
                                    <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                    <input type="text" name="note" class="form-control form-control-sm" maxlength="500" placeholder="Note (required to reject)">
                                    <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm" data-confirm="Approve this recording for students?"><i class="fa-solid fa-check"></i> Approve</button>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-danger-soft btn-sm"><i class="fa-solid fa-xmark"></i> Reject</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('coordinator/resource_file.php', ['id' => $r['resource_id']])) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-play"></i> Watch</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
