<?php
/**
 * Update Emergency Contact Information (parent).
 *
 * One record per child (student_emergency_contacts) maintained by the linked
 * parent for the ACTIVE child: a required primary contact, an optional
 * secondary contact and medical notes. EmergencyContactRepository::save()
 * encrypts allergies, medical conditions and the family doctor (AES-256-GCM)
 * and writes the audit log. The child's teachers and coordinators can read
 * the record (never edit it) so they can act in an emergency.
 */
require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Emergency Contacts';
$pageSubtitle = $activeChild ? 'Who to call if ' . $activeChild['fullname'] . ' needs help' : 'Emergency contact information';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

/*
 * family_doctor_contact is VARCHAR(255) but stores the encrypted value
 * ("enc:v1:" + base64 of IV, tag and text), so plain text must stay within
 * 158 bytes to fit; 150 characters keeps a safe margin.
 */
const DOCTOR_MAX_CHARS = 150;
const DOCTOR_MAX_BYTES = 158;

$errors = [];

if (is_post()) {
    if (!ParentRepository::isLinked($conn, $parentId, $activeChildId)) {
        abort(403);
    }

    $hasSecondary = input('secondary_name') !== '' || input('secondary_relationship') !== '' || input('secondary_phone') !== '';
    $v = (new Validator($_POST))
        ->required('primary_name', 'Contact name')->max('primary_name', 100, 'Contact name')
        ->required('primary_relationship', 'Relationship')->max('primary_relationship', 50, 'Relationship')
        ->required('primary_phone', 'Phone number')->max('primary_phone', 20, 'Phone number')->phone('primary_phone')
        ->max('primary_alt_phone', 20, 'Alternative phone')->phone('primary_alt_phone', 'Alternative phone')
        ->max('secondary_name', 100, 'Contact name')
        ->max('secondary_relationship', 50, 'Relationship')
        ->max('secondary_phone', 20, 'Phone number')->phone('secondary_phone')
        ->check(!$hasSecondary || input('secondary_name') !== '', 'secondary_name', 'Add a name for the secondary contact, or clear its fields.')
        ->check(!$hasSecondary || input('secondary_phone') !== '', 'secondary_phone', 'Add a phone number for the secondary contact.')
        ->in('blood_group', EmergencyContactRepository::BLOOD_GROUPS, 'Blood group')
        ->max('allergies', 1000, 'Allergies')
        ->max('medical_conditions', 1000, 'Medical conditions')
        ->max('family_doctor_contact', DOCTOR_MAX_CHARS, 'Family doctor')
        ->check(strlen(input('family_doctor_contact')) <= DOCTOR_MAX_BYTES, 'family_doctor_contact', 'Family doctor details are too long.');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $data = [];
        foreach (EmergencyContactRepository::FIELDS as $field) {
            $data[$field] = input($field);
        }
        try {
            EmergencyContactRepository::save($conn, $activeChildId, $data, $parentId);
            Flash::success('Emergency contact details saved for ' . $activeChild['fullname'] . '.');
            redirect('parent/emergency-contact.php');
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'The details could not be saved. Please try again.');
        }
    }
}

$record = EmergencyContactRepository::find($conn, $activeChildId) ?? [];

/** Current value of a field: the submitted value after a failed POST, otherwise the saved one. */
$val = static fn (string $k): string => e(is_post() ? input($k) : ($record[$k] ?? ''));
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';
$relationships = ['Mother', 'Father', 'Guardian', 'Grandparent', 'Sibling', 'Uncle', 'Aunt', 'Family friend'];

require '../includes/layout_top.php';
?>
<div class="alert alert-info">
    <i class="fa-solid fa-shield-heart"></i>
    <span>
        <?= e($activeChild['fullname']) ?>'s teachers and course coordinators can view these details in an emergency, but only you can change them.
        Allergies, medical conditions and family doctor details are stored <strong>encrypted</strong>.
    </span>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger mt-3"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card mt-4">
    <div class="card-header">
        <div>
            <h2><i class="fa-solid fa-phone-volume"></i> Emergency contacts for <?= e($activeChild['fullname']) ?></h2>
            <?php if ($record): ?>
                <p>Last updated by <?= e($record['updated_by_name'] ?? 'unknown') ?>, <?= e(time_ago($record['updated_at'])) ?></p>
            <?php else: ?>
                <p>No emergency contact saved yet.</p>
            <?php endif; ?>
        </div>
        <?= $record ? status_badge('success', 'On file') : status_badge('warning', 'Missing') ?>
    </div>
    <div class="card-body">
        <form method="post" class="form-grid" novalidate>
            <?= Csrf::field() ?>

            <h3 class="form-section-title"><i class="fa-solid fa-user-shield"></i> Primary contact</h3>
            <div class="form-field<?= $hasError('primary_name') ?>">
                <label for="primary_name">Full name <span class="req">*</span></label>
                <input type="text" id="primary_name" name="primary_name" class="form-control" maxlength="100" value="<?= $val('primary_name') ?>" autocomplete="name" required>
                <?= $fieldError('primary_name') ?>
            </div>
            <div class="form-field<?= $hasError('primary_relationship') ?>">
                <label for="primary_relationship">Relationship <span class="req">*</span></label>
                <input type="text" id="primary_relationship" name="primary_relationship" class="form-control" maxlength="50" list="relationshipOptions" value="<?= $val('primary_relationship') ?>" required>
                <?= $fieldError('primary_relationship') ?>
            </div>
            <div class="form-field<?= $hasError('primary_phone') ?>">
                <label for="primary_phone">Phone <span class="req">*</span></label>
                <input type="tel" id="primary_phone" name="primary_phone" class="form-control" maxlength="20" value="<?= $val('primary_phone') ?>" placeholder="077 123 4567" autocomplete="tel" required>
                <?= $fieldError('primary_phone') ?>
            </div>
            <div class="form-field<?= $hasError('primary_alt_phone') ?>">
                <label for="primary_alt_phone">Alternative phone</label>
                <input type="tel" id="primary_alt_phone" name="primary_alt_phone" class="form-control" maxlength="20" value="<?= $val('primary_alt_phone') ?>">
                <?= $fieldError('primary_alt_phone') ?>
            </div>

            <h3 class="form-section-title"><i class="fa-solid fa-user-group"></i> Secondary contact <span class="field-hint">(optional)</span></h3>
            <div class="form-field<?= $hasError('secondary_name') ?>">
                <label for="secondary_name">Full name</label>
                <input type="text" id="secondary_name" name="secondary_name" class="form-control" maxlength="100" value="<?= $val('secondary_name') ?>">
                <?= $fieldError('secondary_name') ?>
            </div>
            <div class="form-field<?= $hasError('secondary_relationship') ?>">
                <label for="secondary_relationship">Relationship</label>
                <input type="text" id="secondary_relationship" name="secondary_relationship" class="form-control" maxlength="50" list="relationshipOptions" value="<?= $val('secondary_relationship') ?>">
                <?= $fieldError('secondary_relationship') ?>
            </div>
            <div class="form-field<?= $hasError('secondary_phone') ?>">
                <label for="secondary_phone">Phone</label>
                <input type="tel" id="secondary_phone" name="secondary_phone" class="form-control" maxlength="20" value="<?= $val('secondary_phone') ?>">
                <?= $fieldError('secondary_phone') ?>
            </div>

            <h3 class="form-section-title"><i class="fa-solid fa-notes-medical"></i> Medical information <span class="field-hint"><i class="fa-solid fa-lock"></i> encrypted</span></h3>
            <div class="form-field<?= $hasError('blood_group') ?>">
                <label for="blood_group">Blood group</label>
                <select id="blood_group" name="blood_group" class="form-control">
                    <option value="">Not known</option>
                    <?php foreach (EmergencyContactRepository::BLOOD_GROUPS as $group): ?>
                        <option value="<?= e($group) ?>" <?= $val('blood_group') === e($group) ? 'selected' : '' ?>><?= e($group) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('blood_group') ?>
            </div>
            <div class="form-field<?= $hasError('family_doctor_contact') ?>">
                <label for="family_doctor_contact">Family doctor</label>
                <input type="text" id="family_doctor_contact" name="family_doctor_contact" class="form-control" maxlength="<?= DOCTOR_MAX_CHARS ?>" value="<?= $val('family_doctor_contact') ?>" placeholder="Dr. Name, clinic, phone">
                <?= $fieldError('family_doctor_contact') ?>
            </div>
            <div class="form-field<?= $hasError('allergies') ?>">
                <label for="allergies">Allergies</label>
                <textarea id="allergies" name="allergies" class="form-control" rows="3" maxlength="1000" placeholder="e.g. Penicillin, peanuts"><?= $val('allergies') ?></textarea>
                <?= $fieldError('allergies') ?>
            </div>
            <div class="form-field<?= $hasError('medical_conditions') ?>">
                <label for="medical_conditions">Medical conditions</label>
                <textarea id="medical_conditions" name="medical_conditions" class="form-control" rows="3" maxlength="1000" placeholder="e.g. Asthma - inhaler in school bag"><?= $val('medical_conditions') ?></textarea>
                <?= $fieldError('medical_conditions') ?>
            </div>

            <datalist id="relationshipOptions">
                <?php foreach ($relationships as $rel): ?><option value="<?= e($rel) ?>"><?php endforeach; ?>
            </datalist>

            <div class="form-actions span-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save details</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
