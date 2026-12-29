<?php
/**
 * Resource approvals (coordinator).
 *
 * Teachers upload study materials, tutes and recordings to the modules of
 * their courses; students only see them after a coordinator approves them.
 * Business rules (see CoordinatorRepository::reviewResource):
 *  - only resources of modules in the coordinator's own courses are listed
 *    and can be reviewed (the database trigger checks this again);
 *  - rejecting requires a reason, which is sent to the uploader;
 *  - every decision is notified to the uploader and written to the audit log.
 */
require __DIR__ . '/includes/bootstrap.php';

const RESOURCE_TYPES = ['study_material' => 'Study material', 'tute' => 'Tute', 'recording' => 'Recording'];

$tab = in_array(input('tab'), ['pending', 'approved', 'rejected'], true) ? input('tab') : 'pending';
$typeFilter = array_key_exists(input('type'), RESOURCE_TYPES) ? input('type') : '';
$courseFilter = input_int('course_id');

if (is_post()) {
    try {
        $decision = input('decision');
        CoordinatorRepository::reviewResource($conn, $coordinatorId, input_int('resource_id'), $decision, mb_substr(input('note'), 0, 500));
        Flash::success($decision === 'approved' ? 'Resource approved. Students can now access it.' : 'Resource rejected. The teacher has been notified.');
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
    }
    redirect('coordinator/learning_resources.php?' . http_build_query(['tab' => 'pending', 'type' => $typeFilter ?: null, 'course_id' => $courseFilter ?: null]));
}

$in = CoordinatorRepository::in($myCourseIds);
$counts = array_column(Db::all(
    $conn,
    "SELECT lr.approval_status, COUNT(*) AS n FROM learning_resources lr JOIN modules m ON m.module_id = lr.module_id
      WHERE m.course_id IN ($in) GROUP BY lr.approval_status",
    $myCourseIds
), 'n', 'approval_status');

$where = "lr.approval_status = ? AND m.course_id IN ($in)";
$params = [$tab, ...$myCourseIds];
if ($typeFilter) {
    $where .= ' AND lr.resource_type = ?';
    $params[] = $typeFilter;
}
if ($courseFilter) {
    $where .= ' AND m.course_id = ?';
    $params[] = $courseFilter;
}
$resources = Db::all(
    $conn,
    "SELECT lr.*, m.module_name, c.course_code, c.course_name, u.fullname AS uploader, ru.fullname AS reviewer,
            t.price AS tute_price, r.duration_seconds
       FROM learning_resources lr
       JOIN modules m ON m.module_id = lr.module_id
       JOIN courses c ON c.course_id = m.course_id
       JOIN user_accounts u ON u.user_id = lr.uploaded_by_user_id
       LEFT JOIN user_accounts ru ON ru.user_id = lr.approved_by_coordinator_id
       LEFT JOIN tutes t ON t.resource_id = lr.resource_id
       LEFT JOIN recordings r ON r.resource_id = lr.resource_id
      WHERE $where
      ORDER BY lr.upload_date " . ($tab === 'pending' ? 'ASC' : 'DESC') . '
      LIMIT 200',
    $params
);
$courses = CoordinatorRepository::courses($conn, $coordinatorId);

$pageTitle = 'Resource Approvals';
$pageSubtitle = 'Review learning materials before students can see them';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Waiting for review</div><div class="stat-value"><?= (int) ($counts['pending'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-circle-check"></i></span>
        <div class="stat-body"><div class="stat-label">Approved</div><div class="stat-value"><?= (int) ($counts['approved'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-circle-xmark"></i></span>
        <div class="stat-body"><div class="stat-label">Rejected</div><div class="stat-value"><?= (int) ($counts['rejected'] ?? 0) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <div class="tabs mb-0">
            <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label): ?>
                <a class="tab<?= $tab === $key ? ' active' : '' ?>" href="?<?= e(http_build_query(['tab' => $key, 'type' => $typeFilter ?: null, 'course_id' => $courseFilter ?: null])) ?>"><?= e($label) ?> <span class="count"><?= (int) ($counts[$key] ?? 0) ?></span></a>
            <?php endforeach; ?>
        </div>
        <form method="get" class="filter-form" data-auto-submit>
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <select name="type" class="form-control form-control-sm" aria-label="Type">
                <option value="">All types</option>
                <?php foreach (RESOURCE_TYPES as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $typeFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                <option value="">All my courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if (!$resources): ?>
        <div class="empty-state">
            <i class="fa-solid <?= $tab === 'pending' ? 'fa-circle-check' : 'fa-inbox' ?>"></i>
            <h3><?= $tab === 'pending' ? 'Nothing to review' : 'No ' . e($tab) . ' resources' ?></h3>
            <p><?= $tab === 'pending' ? 'New uploads from teachers of your courses will appear here.' : 'Try another filter.' ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Resource</th><th>Course / module</th><th>Uploaded by</th>
                        <th><?= $tab === 'pending' ? 'Uploaded' : 'Reviewed by' ?></th>
                        <th class="actions"><?= $tab === 'pending' ? 'Decision' : 'Status' ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($resources as $r): ?>
                    <tr>
                        <td>
                            <div class="cell-main"><?= e($r['title']) ?></div>
                            <span class="cell-sub">
                                <?= e(RESOURCE_TYPES[$r['resource_type']] ?? $r['resource_type']) ?>
                                <?php if ($r['resource_type'] === 'tute' && $r['tute_price'] !== null): ?> · <?= (float) $r['tute_price'] > 0 ? e(money($r['tute_price'])) : 'Free' ?><?php endif; ?>
                                <?php if ($r['duration_seconds']): ?> · <?= (int) round($r['duration_seconds'] / 60) ?> min<?php endif; ?>
                            </span>
                            <a class="cell-sub" href="<?= e(url('coordinator/resource_file.php', ['id' => $r['resource_id']])) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-up-right-from-square"></i> Open file</a>
                        </td>
                        <td><?= e($r['course_code']) ?><span class="cell-sub"><?= e($r['module_name']) ?></span></td>
                        <td><?= e($r['uploader']) ?></td>
                        <td>
                            <?php if ($tab === 'pending'): ?>
                                <?= e(format_datetime($r['upload_date'])) ?><span class="cell-sub"><?= e(time_ago($r['upload_date'])) ?></span>
                            <?php else: ?>
                                <?= e($r['reviewer'] ?? '—') ?>
                            <?php endif; ?>
                        </td>
                        <td class="actions">
                            <?php if ($tab === 'pending'): ?>
                                <form method="post" class="action-group">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="resource_id" value="<?= (int) $r['resource_id'] ?>">
                                    <input type="hidden" name="type" value="<?= e($typeFilter) ?>">
                                    <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                    <input type="text" name="note" class="form-control form-control-sm" maxlength="500" placeholder="Note (required to reject)">
                                    <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm" data-confirm="Approve &quot;<?= e($r['title']) ?>&quot; for students?"><i class="fa-solid fa-check"></i> Approve</button>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-danger-soft btn-sm"><i class="fa-solid fa-xmark"></i> Reject</button>
                                </form>
                            <?php else: ?>
                                <?= status_badge($r['approval_status']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($r['description']): ?>
                        <tr class="row-detail"><td colspan="5"><span class="text-muted">Description:</span> <?= e($r['description']) ?></td></tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
