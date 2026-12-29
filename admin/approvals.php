<?php
/**
 * Approvals queue (Registrar / Super Admin).
 *
 *  - Teacher applications: approve or reject (sp_review_teacher_registration
 *    activates or deactivates the account and records teacher_approvals).
 *  - Parent link requests: approve creates the parent_student link; the
 *    "DOB match" column shows whether the parent knew the child's birthday.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

if (is_post()) {
    $decision = input('decision');
    $note = mb_substr(input('note'), 0, 255);

    if (!in_array($decision, ['approved', 'rejected'], true)) {
        Flash::error('Invalid decision.');
        redirect('admin/approvals.php');
    }
    if ($decision === 'rejected' && $note === '') {
        Flash::error('Please give a reason when rejecting, so the applicant knows what to do next.');
        redirect('admin/approvals.php' . (input('kind') === 'link' ? '?tab=links' : ''));
    }

    try {
        if (input('kind') === 'teacher') {
            $teacherId = input_int('teacher_id');
            $isPending = Db::value($conn, "SELECT COUNT(*) FROM user_accounts WHERE user_id = ? AND role = 'Teacher' AND status = 'pending'", [$teacherId]);
            if (!$isPending) {
                throw new RuntimeException('This application has already been reviewed.');
            }
            RegistrationService::reviewTeacher($conn, Auth::id(), $teacherId, $decision, $note);
            Flash::success('Teacher application ' . $decision . '.');
        } elseif (input('kind') === 'link') {
            RegistrationService::reviewLinkRequest($conn, Auth::id(), input_int('request_id'), $decision, $note);
            Flash::success('Parent link request ' . $decision . '.');
        }
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
    }
    redirect('admin/approvals.php' . (input('kind') === 'link' ? '?tab=links' : ''));
}

$tab = input('tab') === 'links' ? 'links' : 'teachers';

$teacherApps = Db::all(
    $conn,
    "SELECT u.user_id, u.fullname, u.email, u.phone, u.created_at,
            t.specialization, t.experience_years, t.employment_type,
            ta.highest_qualification, ta.experience_summary, ta.cv_link,
            d.department_name
       FROM user_accounts u
       JOIN teachers t ON t.teacher_id = u.user_id
       LEFT JOIN teacher_applications ta ON ta.teacher_id = u.user_id
       LEFT JOIN departments d ON d.department_id = COALESCE(ta.preferred_department_id, t.department_id)
      WHERE u.role = 'Teacher' AND u.status = 'pending'
      ORDER BY u.created_at"
);

$linkRequests = Db::all(
    $conn,
    "SELECT r.*, pu.fullname AS parent_name, pu.email AS parent_email, pu.phone AS parent_phone,
            su.fullname AS student_name
       FROM parent_link_requests r
       JOIN user_accounts pu ON pu.user_id = r.parent_id
       LEFT JOIN user_accounts su ON su.user_id = r.student_id
      WHERE r.status = 'pending'
      ORDER BY r.requested_at"
);

$recent = Db::all(
    $conn,
    "SELECT 'Teacher' AS kind, u.fullname AS subject, ta.decision AS decision, ta.decision_date AS decided_at, ta.remarks AS note
       FROM teacher_approvals ta JOIN user_accounts u ON u.user_id = ta.teacher_id
     UNION ALL
     SELECT 'Parent link', CONCAT(pu.fullname, ' → ', r.registration_no), r.status, r.reviewed_at, r.review_note
       FROM parent_link_requests r JOIN user_accounts pu ON pu.user_id = r.parent_id
      WHERE r.status <> 'pending'
     ORDER BY decided_at DESC
     LIMIT 10"
);

$pageTitle = 'Approvals';
$pageSubtitle = 'Review teacher applications and parent–student link requests';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Teacher applications</div><div class="stat-value"><?= count($teacherApps) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-link"></i></span>
        <div class="stat-body"><div class="stat-label">Parent link requests</div><div class="stat-value"><?= count($linkRequests) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <div class="tabs">
            <a class="tab<?= $tab === 'teachers' ? ' active' : '' ?>" href="?tab=teachers">Teacher applications <span class="count"><?= count($teacherApps) ?></span></a>
            <a class="tab<?= $tab === 'links' ? ' active' : '' ?>" href="?tab=links">Parent links <span class="count"><?= count($linkRequests) ?></span></a>
        </div>
    </div>

    <?php if ($tab === 'teachers'): ?>
        <?php if (!$teacherApps): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>No pending applications</h3><p>New teacher applications from the registration page will appear here.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Applicant</th><th>Qualification</th><th>Department</th><th>Experience</th><th>Applied</th><th class="actions">Decision</th></tr></thead>
                    <tbody>
                    <?php foreach ($teacherApps as $t): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><?= e($t['fullname']) ?></div>
                                <div class="cell-sub"><?= e($t['email']) ?> · <?= e($t['phone'] ?? '—') ?></div>
                            </td>
                            <td>
                                <div class="cell-main"><?= e($t['highest_qualification'] ?? '—') ?></div>
                                <div class="cell-sub"><?= e($t['specialization'] ?? '') ?></div>
                                <?php if (!empty($t['cv_link'])): ?>
                                    <a class="cell-sub" href="<?= e($t['cv_link']) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-file-lines"></i> View CV</a>
                                <?php endif; ?>
                            </td>
                            <td><?= e($t['department_name'] ?? 'Any') ?></td>
                            <td>
                                <div class="cell-main"><?= (int) $t['experience_years'] ?> yrs</div>
                                <div class="cell-sub"><?= e(ucwords(str_replace('_', ' ', $t['employment_type']))) ?></div>
                            </td>
                            <td><?= e(format_date($t['created_at'])) ?></td>
                            <td class="actions">
                                <form method="post" class="action-group">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="kind" value="teacher">
                                    <input type="hidden" name="teacher_id" value="<?= (int) $t['user_id'] ?>">
                                    <input type="text" name="note" class="form-control form-control-sm" placeholder="Remarks (required to reject)" maxlength="255">
                                    <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm" data-confirm="Approve <?= e($t['fullname']) ?> as a teacher?"><i class="fa-solid fa-check"></i> Approve</button>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-danger-soft btn-sm"><i class="fa-solid fa-xmark"></i> Reject</button>
                                </form>
                            </td>
                        </tr>
                        <?php if (!empty($t['experience_summary'])): ?>
                            <tr class="row-detail"><td colspan="6"><span class="text-muted">Experience:</span> <?= e($t['experience_summary']) ?></td></tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?php if (!$linkRequests): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>No pending link requests</h3><p>Requests from parents to follow a student will appear here.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Parent</th><th>Student</th><th>Relationship</th><th>Verification</th><th>Requested</th><th class="actions">Decision</th></tr></thead>
                    <tbody>
                    <?php foreach ($linkRequests as $r): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><?= e($r['parent_name']) ?></div>
                                <div class="cell-sub"><?= e($r['parent_email']) ?> · <?= e($r['parent_phone'] ?? '—') ?></div>
                            </td>
                            <td>
                                <div class="cell-main"><?= e($r['student_name'] ?? 'Not found') ?></div>
                                <div class="cell-sub"><?= e($r['registration_no']) ?></div>
                            </td>
                            <td><?= e($r['relationship_type']) ?></td>
                            <td>
                                <?php if (!$r['student_id']): ?>
                                    <?= status_badge('danger', 'Unknown reg. no') ?>
                                <?php elseif ($r['dob_matches']): ?>
                                    <?= status_badge('success', 'DOB matches') ?>
                                <?php else: ?>
                                    <?= status_badge('warning', 'DOB mismatch') ?>
                                <?php endif; ?>
                            </td>
                            <td><?= e(format_date($r['requested_at'])) ?></td>
                            <td class="actions">
                                <form method="post" class="action-group">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="kind" value="link">
                                    <input type="hidden" name="request_id" value="<?= (int) $r['request_id'] ?>">
                                    <input type="text" name="note" class="form-control form-control-sm" placeholder="Note (required to reject)" maxlength="255">
                                    <?php if ($r['student_id']): ?>
                                        <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm"
                                                data-confirm="<?= $r['dob_matches'] ? 'Link this parent to the student?' : 'The date of birth did not match. Approve only if you verified the parent in person. Continue?' ?>">
                                            <i class="fa-solid fa-check"></i> Approve
                                        </button>
                                    <?php endif; ?>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-danger-soft btn-sm"><i class="fa-solid fa-xmark"></i> Reject</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i> Recent decisions</h2></div>
    <?php if (!$recent): ?>
        <div class="empty-state"><i class="fa-solid fa-inbox"></i><p>No decisions yet.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Type</th><th>Subject</th><th>Decision</th><th>Note</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><?= e($r['kind']) ?></td>
                        <td><?= e($r['subject']) ?></td>
                        <td><?= status_badge($r['decision']) ?></td>
                        <td><?= e($r['note'] ?? '—') ?></td>
                        <td><?= e(format_datetime($r['decided_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
