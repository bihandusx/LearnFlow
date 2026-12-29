<?php
/**
 * Teacher form fields shared by add_teacher.php and edit_teacher.php.
 * Expects: $values (field => value), $errors (field => message), $departments.
 */
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';
$value = static fn (string $k) => e($values[$k] ?? '');
?>
<div class="form-section-title">Account</div>
<div class="form-field<?= $hasError('fullname') ?>">
    <label for="fullname">Full name <span class="req">*</span></label>
    <input type="text" id="fullname" name="fullname" class="form-control" maxlength="150" value="<?= $value('fullname') ?>" required>
    <?= $fieldError('fullname') ?>
</div>
<div class="form-field<?= $hasError('email') ?>">
    <label for="email">Email address <span class="req">*</span></label>
    <input type="email" id="email" name="email" class="form-control" maxlength="190" value="<?= $value('email') ?>" required>
    <?= $fieldError('email') ?>
</div>
<div class="form-field<?= $hasError('phone') ?>">
    <label for="phone">Phone</label>
    <input type="tel" id="phone" name="phone" class="form-control" maxlength="30" value="<?= $value('phone') ?>">
    <?= $fieldError('phone') ?>
</div>
<div class="form-field<?= $hasError('address') ?>">
    <label for="address">Address</label>
    <input type="text" id="address" name="address" class="form-control" maxlength="255" value="<?= $value('address') ?>">
    <?= $fieldError('address') ?>
</div>

<div class="form-section-title">Teaching profile</div>
<div class="form-field<?= $hasError('qualification') ?>">
    <label for="qualification">Highest qualification <span class="req">*</span></label>
    <input type="text" id="qualification" name="qualification" class="form-control" maxlength="255" value="<?= $value('qualification') ?>" placeholder="e.g. BSc (Hons) in Computer Science" required>
    <?= $fieldError('qualification') ?>
</div>
<div class="form-field<?= $hasError('specialization') ?>">
    <label for="specialization">Specialization</label>
    <input type="text" id="specialization" name="specialization" class="form-control" maxlength="255" value="<?= $value('specialization') ?>" placeholder="e.g. Web development">
    <?= $fieldError('specialization') ?>
</div>
<div class="form-field<?= $hasError('department_id') ?>">
    <label for="department_id">Department</label>
    <select id="department_id" name="department_id" class="form-control">
        <option value="">Not assigned</option>
        <?php foreach ($departments as $d): ?>
            <option value="<?= (int) $d['department_id'] ?>" <?= (string) ($values['department_id'] ?? '') === (string) $d['department_id'] ? 'selected' : '' ?>><?= e($d['department_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $fieldError('department_id') ?>
</div>
<div class="form-field<?= $hasError('employment_type') ?>">
    <label for="employment_type">Employment type <span class="req">*</span></label>
    <select id="employment_type" name="employment_type" class="form-control">
        <?php foreach (AdminRepository::EMPLOYMENT_TYPES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= ($values['employment_type'] ?? 'full_time') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $fieldError('employment_type') ?>
</div>
<div class="form-field<?= $hasError('experience_years') ?>">
    <label for="experience_years">Years of experience</label>
    <input type="number" id="experience_years" name="experience_years" class="form-control" min="0" max="60" value="<?= $value('experience_years') ?>">
    <?= $fieldError('experience_years') ?>
</div>
