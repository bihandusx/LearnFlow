<?php
/**
 * Course form fields shared by add_course.php and edit_course.php.
 * Expects: $values (field => value), $errors (field => message), $departments, $subjects.
 */
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';
$value = static fn (string $k) => e($values[$k] ?? '');
?>
<div class="form-field<?= $hasError('course_code') ?>">
    <label for="course_code">Course code <span class="req">*</span></label>
    <input type="text" id="course_code" name="course_code" class="form-control" maxlength="30" value="<?= $value('course_code') ?>" placeholder="e.g. CS-WAD" required>
    <?= $fieldError('course_code') ?>
</div>
<div class="form-field<?= $hasError('course_name') ?>">
    <label for="course_name">Course name <span class="req">*</span></label>
    <input type="text" id="course_name" name="course_name" class="form-control" maxlength="150" value="<?= $value('course_name') ?>" required>
    <?= $fieldError('course_name') ?>
</div>
<div class="form-field<?= $hasError('department_id') ?>">
    <label for="department_id">Department</label>
    <select id="department_id" name="department_id" class="form-control">
        <option value="">No department</option>
        <?php foreach ($departments as $d): ?>
            <option value="<?= (int) $d['department_id'] ?>" <?= (string) ($values['department_id'] ?? '') === (string) $d['department_id'] ? 'selected' : '' ?>><?= e($d['department_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $fieldError('department_id') ?>
</div>
<div class="form-field<?= $hasError('subject_id') ?>">
    <label for="subject_id">Subject area</label>
    <select id="subject_id" name="subject_id" class="form-control">
        <option value="">Not specified</option>
        <?php foreach ($subjects as $s): ?>
            <option value="<?= (int) $s['subject_id'] ?>" <?= (string) ($values['subject_id'] ?? '') === (string) $s['subject_id'] ? 'selected' : '' ?>><?= e($s['subject_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $fieldError('subject_id') ?>
</div>
<div class="form-field<?= $hasError('course_fee') ?>">
    <label for="course_fee">Course fee (LKR) <span class="req">*</span></label>
    <input type="number" id="course_fee" name="course_fee" class="form-control" min="0" step="0.01" value="<?= $value('course_fee') ?>" required>
    <?= $fieldError('course_fee') ?>
</div>
<div class="form-field<?= $hasError('duration_weeks') ?>">
    <label for="duration_weeks">Duration (weeks)</label>
    <input type="number" id="duration_weeks" name="duration_weeks" class="form-control" min="1" max="520" value="<?= $value('duration_weeks') ?>">
    <?= $fieldError('duration_weeks') ?>
</div>
<div class="form-field<?= $hasError('status') ?>">
    <label for="status">Status <span class="req">*</span></label>
    <select id="status" name="status" class="form-control">
        <?php foreach (AdminRepository::COURSE_STATUSES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= ($values['status'] ?? 'draft') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <span class="field-hint">Only <strong>active</strong> courses are open for new enrolments.</span>
    <?= $fieldError('status') ?>
</div>
<div class="form-field span-2<?= $hasError('description') ?>">
    <label for="description">Description</label>
    <textarea id="description" name="description" class="form-control" rows="4" maxlength="5000"><?= $value('description') ?></textarea>
    <?= $fieldError('description') ?>
</div>
