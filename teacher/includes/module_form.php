<?php
/**
 * Module form fields shared by add_module.php and edit_module.php.
 *
 * Expects: $errors (field => message), $values (current field values),
 *          $courses (my courses) and $courseLocked (true on edit: a module
 *          stays in its course because resources and progress depend on it).
 */
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
?>
<form method="post" class="form-grid" novalidate>
    <?= Csrf::field() ?>
    <div class="form-field span-2<?= isset($errors['course_id']) ? ' has-error' : '' ?>">
        <label for="course_id">Course</label>
        <select id="course_id" name="course_id" class="form-control" <?= $courseLocked ? 'disabled' : 'required' ?>>
            <option value="">Choose a course</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int) $c['course_id'] ?>" <?= (int) $values['course_id'] === (int) $c['course_id'] ? 'selected' : '' ?>><?= e(($c['course_code'] ? $c['course_code'] . ' — ' : '') . $c['course_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($courseLocked): ?><p class="field-hint">A module cannot be moved to another course.</p><?php endif; ?>
        <?= $fieldError('course_id') ?>
    </div>
    <div class="form-field<?= isset($errors['module_name']) ? ' has-error' : '' ?>">
        <label for="module_name">Module name <span class="req">*</span></label>
        <input type="text" id="module_name" name="module_name" class="form-control" maxlength="150" value="<?= e($values['module_name']) ?>" required>
        <?= $fieldError('module_name') ?>
    </div>
    <div class="form-field<?= isset($errors['module_order']) ? ' has-error' : '' ?>">
        <label for="module_order">Position in course <span class="req">*</span></label>
        <input type="number" id="module_order" name="module_order" class="form-control" min="1" max="999" step="1" value="<?= e((string) $values['module_order']) ?>" required>
        <?= $fieldError('module_order') ?>
    </div>
    <div class="form-field span-2<?= isset($errors['description']) ? ' has-error' : '' ?>">
        <label for="description">Description</label>
        <textarea id="description" name="description" class="form-control" rows="5" maxlength="5000"><?= e($values['description']) ?></textarea>
        <?= $fieldError('description') ?>
    </div>
    <div class="form-actions span-2">
        <a href="<?= e(url('teacher/modules.php', $values['course_id'] ? ['course_id' => (int) $values['course_id']] : [])) ?>" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save module</button>
    </div>
</form>
