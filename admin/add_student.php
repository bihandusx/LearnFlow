<?php
/**
 * Add student (Registrar / Super Admin).
 *
 * Creates an active Student account for walk-in registrations:
 *  - a random temporary password is shown ONCE and must be changed at first sign-in;
 *  - the next LF-STU-#### registration number is assigned;
 *  - the NIC is stored encrypted (AES-256-GCM) with a blind index for uniqueness;
 *  - optionally the student is enrolled into an open batch (Pending until paid).
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

$batches = AdminRepository::openBatches($conn);
$batchIds = array_map(static fn ($b) => (string) $b['batch_id'], $batches);
$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
        ->required('email', 'Email address')->email('email')
        ->phone('phone')
        ->max('address', 255, 'Address')
        ->required('date_of_birth', 'Date of birth')->date('date_of_birth', 'Date of birth')
        ->in('gender', array_keys(AdminRepository::GENDERS), 'Gender')
        ->nic('nic')
        ->max('guardian_name', 150, 'Guardian name')
        ->phone('guardian_phone', 'Guardian phone')
        ->in('batch_id', $batchIds, 'Batch');

    $v->check(input('date_of_birth') === '' || input('date_of_birth') < date('Y-m-d'), 'date_of_birth', 'Date of birth must be in the past.');
    if (input('email') !== '' && AdminRepository::emailTaken($conn, input('email'))) {
        $v->check(false, 'email', 'An account with this email already exists.');
    }
    if (input('nic') !== '' && RegistrationService::nicTaken($conn, input('nic'))) {
        $v->check(false, 'nic', 'Another student is already registered with this NIC.');
    }

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            $result = AdminRepository::createStudent($conn, [
                'fullname'       => input('fullname'),
                'email'          => input('email'),
                'phone'          => input('phone'),
                'address'        => input('address'),
                'date_of_birth'  => input('date_of_birth'),
                'gender'         => input('gender'),
                'nic'            => input('nic'),
                'guardian_name'  => input('guardian_name'),
                'guardian_phone' => input('guardian_phone'),
                'batch_id'       => input_int('batch_id'),
            ]);
            Flash::success('Student ' . $result['registration_no'] . ' created' . ($result['enrollment_id'] ? ' and enrolled' : '') . '.');
            Flash::warning('Temporary password for ' . strtolower(input('email')) . ': ' . $result['password'] . ' — share it securely now; it will not be shown again. The student must change it at first sign-in.');
            redirect('admin/edit_student.php?id=' . $result['user_id']);
        } catch (mysqli_sql_exception $e) {
            $errors['form'] = Db::friendlyError($e, 'The student could not be created.');
        } catch (RuntimeException $e) {
            $errors['form'] = Db::userMessage($e);
        }
    }
}

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Add Student';
$pageSubtitle = 'Create a student account and optionally enrol them in a batch';
require '../includes/layout_top.php';
?>
<div class="page-actions mb-2">
    <a href="<?= e(url('admin/students.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to students</a>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger mb-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-user-plus"></i> Student details</h2></div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>
            <div class="form-section-title">Account</div>
            <div class="form-field<?= $hasError('fullname') ?>">
                <label for="fullname">Full name <span class="req">*</span></label>
                <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= old('fullname') ?>" required>
                <?= $fieldError('fullname') ?>
            </div>
            <div class="form-field<?= $hasError('email') ?>">
                <label for="email">Email address <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" maxlength="190" value="<?= old('email') ?>" required>
                <?= $fieldError('email') ?>
            </div>
            <div class="form-field<?= $hasError('phone') ?>">
                <label for="phone">Phone</label>
                <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= old('phone') ?>" placeholder="07X XXX XXXX">
                <?= $fieldError('phone') ?>
            </div>
            <div class="form-field<?= $hasError('address') ?>">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" class="form-control" maxlength="255" value="<?= old('address') ?>">
                <?= $fieldError('address') ?>
            </div>

            <div class="form-section-title">Personal</div>
            <div class="form-field<?= $hasError('date_of_birth') ?>">
                <label for="date_of_birth">Date of birth <span class="req">*</span></label>
                <input type="date" id="date_of_birth" name="date_of_birth" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= old('date_of_birth') ?>" required>
                <?= $fieldError('date_of_birth') ?>
            </div>
            <div class="form-field<?= $hasError('gender') ?>">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" class="form-control">
                    <option value="">Not specified</option>
                    <?php foreach (AdminRepository::GENDERS as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= input('gender') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('gender') ?>
            </div>
            <div class="form-field<?= $hasError('nic') ?>">
                <label for="nic">NIC number</label>
                <input type="text" id="nic" name="nic" class="form-control" maxlength="12" value="<?= old('nic') ?>" placeholder="200012345678 or 991234567V">
                <span class="field-hint"><i class="fa-solid fa-lock"></i> Stored encrypted.</span>
                <?= $fieldError('nic') ?>
            </div>
            <div class="form-field<?= $hasError('guardian_name') ?>">
                <label for="guardian_name">Guardian name</label>
                <input type="text" id="guardian_name" name="guardian_name" class="form-control" maxlength="150" value="<?= old('guardian_name') ?>">
                <?= $fieldError('guardian_name') ?>
            </div>
            <div class="form-field<?= $hasError('guardian_phone') ?>">
                <label for="guardian_phone">Guardian phone</label>
                <input type="tel" id="guardian_phone" name="guardian_phone" class="form-control" maxlength="30" value="<?= old('guardian_phone') ?>">
                <?= $fieldError('guardian_phone') ?>
            </div>

            <div class="form-section-title">Enrolment (optional)</div>
            <div class="form-field span-2<?= $hasError('batch_id') ?>">
                <label for="batch_id">Enrol in batch</label>
                <select id="batch_id" name="batch_id" class="form-control">
                    <option value="">Do not enrol now</option>
                    <?php foreach ($batches as $b): ?>
                        <?php $full = $b['max_students'] !== null && (int) $b['seats_used'] >= (int) $b['max_students']; ?>
                        <option value="<?= (int) $b['batch_id'] ?>" <?= input('batch_id') === (string) $b['batch_id'] ? 'selected' : '' ?> <?= $full ? 'disabled' : '' ?>>
                            <?= e($b['course_code'] . ' — ' . $b['batch_name'] . ' · ' . money($b['course_fee']) . ' · ' . $b['seats_used'] . '/' . ($b['max_students'] ?? '∞') . ' seats' . ($full ? ' (full)' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="field-hint">The enrolment stays <strong>Pending</strong> until the first course-fee payment is recorded.</span>
                <?= $fieldError('batch_id') ?>
            </div>

            <div class="form-actions span-2">
                <a href="<?= e(url('admin/students.php')) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Create student</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
