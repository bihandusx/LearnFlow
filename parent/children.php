<?php
/**
 * My Children (parent).
 * Shows linked children, the status of link requests, and a form to ask the
 * institute office to link another child (registration number + DOB).
 */
require __DIR__ . '/includes/bootstrap.php';

$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('registration_no', 'Registration number')
        ->check((bool) preg_match('/^[A-Za-z0-9-]{3,60}$/', input('registration_no')), 'registration_no', 'Registration number looks invalid (e.g. LF-STU-0001).')
        ->required('student_dob', "Child's date of birth")->date('student_dob', "Child's date of birth")
        ->required('relationship_type', 'Relationship')->in('relationship_type', RegistrationService::RELATIONSHIPS, 'Relationship');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $result = RegistrationService::requestParentLink($conn, $parentId, input('registration_no'), input('student_dob'), input('relationship_type'));
        $result['ok'] ? Flash::success($result['message']) : Flash::warning($result['message']);
        redirect('parent/children.php');
    }
}

$requests = ParentRepository::linkRequests($conn, $parentId);

$pageTitle = 'My Children';
$pageSubtitle = 'Children linked to your parent account';
require '../includes/layout_top.php';
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-children"></i> Linked children</h2></div>
        <?php if (!$children): ?>
            <div class="empty-state">
                <i class="fa-solid fa-user-plus"></i>
                <h3>No children linked yet</h3>
                <p>Send a link request using your child's registration number. The institute office will verify it.</p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($children as $child): ?>
                    <div class="list-item">
                        <div class="list-item-main">
                            <span class="avatar"><?= e(initials($child['fullname'])) ?></span>
                            <div>
                                <h4><?= e($child['fullname']) ?></h4>
                                <p><?= e($child['registration_no']) ?> · <?= e($child['relationship_type']) ?></p>
                            </div>
                        </div>
                        <?php if ((int) $child['student_id'] === (int) $activeChildId): ?>
                            <?= status_badge('success', 'Viewing') ?>
                        <?php else: ?>
                            <form method="post" action="<?= e(url('parent/switch_child.php')) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="student_id" value="<?= (int) $child['student_id'] ?>">
                                <button type="submit" class="btn btn-secondary btn-sm">View</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-link"></i> Link another child</h2></div>
        <div class="card-body">
            <form method="post" class="form-grid cols-1" novalidate>
                <?= Csrf::field() ?>
                <div class="form-field<?= isset($errors['registration_no']) ? ' has-error' : '' ?>">
                    <label for="registration_no">Registration number</label>
                    <input type="text" id="registration_no" name="registration_no" class="form-control" value="<?= old('registration_no') ?>" placeholder="LF-STU-0001" required>
                    <?php if (isset($errors['registration_no'])): ?><div class="field-error"><?= e($errors['registration_no']) ?></div><?php endif; ?>
                </div>
                <div class="form-field<?= isset($errors['student_dob']) ? ' has-error' : '' ?>">
                    <label for="student_dob">Child's date of birth</label>
                    <input type="date" id="student_dob" name="student_dob" class="form-control" value="<?= old('student_dob') ?>" max="<?= date('Y-m-d') ?>" required>
                    <?php if (isset($errors['student_dob'])): ?><div class="field-error"><?= e($errors['student_dob']) ?></div><?php endif; ?>
                </div>
                <div class="form-field<?= isset($errors['relationship_type']) ? ' has-error' : '' ?>">
                    <label for="relationship_type">Relationship</label>
                    <select id="relationship_type" name="relationship_type" class="form-control">
                        <?php foreach (RegistrationService::RELATIONSHIPS as $rel): ?>
                            <option value="<?= e($rel) ?>" <?= ($_POST['relationship_type'] ?? '') === $rel ? 'selected' : '' ?>><?= e($rel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="field-hint"><i class="fa-solid fa-shield-halved"></i> For your child's safety, every link is verified by the institute office before you can see their records.</p>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Send request</button>
                </div>
            </form>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-list-check"></i> Link requests</h2></div>
    <?php if (!$requests): ?>
        <div class="empty-state"><i class="fa-solid fa-inbox"></i><p>You have not sent any link requests.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Registration no.</th><th>Student</th><th>Relationship</th><th>Requested</th><th>Status</th><th>Note</th></tr></thead>
                <tbody>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><?= e($r['registration_no']) ?></td>
                        <td><?= e($r['status'] === 'approved' ? ($r['student_name'] ?? '—') : '—') ?></td>
                        <td><?= e($r['relationship_type']) ?></td>
                        <td><?= e(format_date($r['requested_at'])) ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td><?= e($r['review_note'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
