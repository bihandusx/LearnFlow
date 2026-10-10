<?php
/**
 * System settings (Super Admin only).
 *
 *  - Editable key/value pairs stored in system_settings (site name, support
 *    email, maintenance flag, ...). Known keys get a matching input and
 *    validation; every change records who made it and is written to the audit log.
 *  - New keys can be added (lower-case letters, digits and underscores).
 *  - Security settings come from config/app.php / environment variables and are
 *    shown read-only, because changing them requires a deployment.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel([]);

/** Known settings: label, input type and help text. Unknown keys use a text input. */
const KNOWN_SETTINGS = [
    'site_name'        => ['label' => 'Institute name', 'type' => 'text', 'hint' => 'Shown in e-mails and printed documents.'],
    'support_email'    => ['label' => 'Support email', 'type' => 'email', 'hint' => 'Where users are told to send questions.'],
    'maintenance_mode' => ['label' => 'Maintenance mode', 'type' => 'bool', 'hint' => 'Flag for planned downtime notices.'],
];

$settings = Db::all(
    $conn,
    'SELECT s.setting_id, s.setting_key, s.setting_value, s.updated_at, u.fullname AS updated_by
       FROM system_settings s LEFT JOIN user_accounts u ON u.user_id = s.updated_by_admin_id
      ORDER BY s.setting_key'
);
$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'save') {
            $submitted = is_array($_POST['settings'] ?? null) ? $_POST['settings'] : [];
            $changes = [];
            foreach ($settings as $s) {
                $key = $s['setting_key'];
                if (!array_key_exists($key, $submitted) || !is_string($submitted[$key])) {
                    continue;
                }
                $value = trim($submitted[$key]);
                $type = KNOWN_SETTINGS[$key]['type'] ?? 'text';
                if ($type === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$key] = 'Enter a valid email address.';
                } elseif ($type === 'bool' && !in_array($value, ['0', '1'], true)) {
                    $errors[$key] = 'Choose on or off.';
                } elseif ($key === 'site_name' && $value === '') {
                    $errors[$key] = 'The institute name is required.';
                } elseif (mb_strlen($value) > 2000) {
                    $errors[$key] = 'Value must be at most 2000 characters.';
                } elseif ($value !== (string) $s['setting_value']) {
                    $changes[$key] = $value;
                }
            }

            if (!$errors) {
                Db::transaction($conn, function () use ($conn, $changes) {
                    foreach ($changes as $key => $value) {
                        Db::exec($conn, 'UPDATE system_settings SET setting_value = ?, updated_by_admin_id = ? WHERE setting_key = ?', [$value, Auth::id(), $key]);
                    }
                });
                if ($changes) {
                    AuditLog::record($conn, 'settings_updated', 'system_settings', null, 'Changed: ' . implode(', ', array_keys($changes)));
                }
                Flash::success($changes ? count($changes) . ' setting(s) saved.' : 'No changes to save.');
                redirect('admin/settings.php');
            }
        } elseif ($action === 'add') {
            $key = strtolower(input('new_key'));
            $v = (new Validator($_POST))
                ->required('new_key', 'Key')
                ->check($key === '' || (bool) preg_match('/^[a-z][a-z0-9_]{1,119}$/', $key), 'new_key', 'Use lower-case letters, digits and underscores (e.g. office_hours).')
                ->max('new_value', 2000, 'Value');
            if ($key !== '' && Db::value($conn, 'SELECT COUNT(*) FROM system_settings WHERE setting_key = ?', [$key])) {
                $v->check(false, 'new_key', 'This setting already exists — edit it above.');
            }
            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                Db::insert($conn, 'INSERT INTO system_settings (setting_key, setting_value, updated_by_admin_id) VALUES (?, ?, ?)', [$key, input('new_value'), Auth::id()]);
                AuditLog::record($conn, 'setting_created', 'system_settings', null, "Setting $key added");
                Flash::success("Setting $key added.");
                redirect('admin/settings.php');
            }
        }
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
        redirect('admin/settings.php');
    }
}

$security = [
    'Session idle timeout'      => (int) (config('session.idle_timeout') / 60) . ' minutes',
    'Session absolute timeout'  => round(config('session.absolute_timeout') / 3600, 1) . ' hours',
    'Session ID rotation'       => 'every ' . (int) (config('session.regenerate_every') / 60) . ' minutes',
    'Account lockout'           => config('login.max_attempts') . ' failed attempts in ' . config('login.decay_minutes') . ' minutes',
    'IP lockout'                => config('login.max_ip_attempts') . ' failed attempts in ' . config('login.decay_minutes') . ' minutes',
    'Password policy'           => 'At least ' . config('password.min_length') . ' characters with upper-case, lower-case and a digit',
    'Environment'               => config('env') . (config('debug') ? ' (debug ON)' : ''),
    'Timezone'                  => config('timezone'),
    'Payments'                  => config('demo_payment') ? 'Demo checkout (no real gateway)' : 'Live gateway',
];

$pageTitle = 'Settings';
$pageSubtitle = 'System settings and security configuration';
require '../includes/layout_top.php';
?>
<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-sliders"></i> System settings</h2></div>
        <div class="card-body">
            <?php if (!$settings): ?>
                <div class="empty-state"><i class="fa-solid fa-sliders"></i><p>No settings yet. Add one below.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save">
                    <?php foreach ($settings as $s): ?>
                        <?php
                        $key = $s['setting_key'];
                        $meta = KNOWN_SETTINGS[$key] ?? ['label' => ucwords(str_replace('_', ' ', $key)), 'type' => 'text', 'hint' => ''];
                        $current = $errors && isset($_POST['settings'][$key]) && is_string($_POST['settings'][$key]) ? $_POST['settings'][$key] : (string) $s['setting_value'];
                        $fieldId = 'setting-' . (int) $s['setting_id'];
                        ?>
                        <div class="form-field<?= isset($errors[$key]) ? ' has-error' : '' ?>">
                            <label for="<?= e($fieldId) ?>"><?= e($meta['label']) ?> <span class="setting-key"><?= e($key) ?></span></label>
                            <?php if ($meta['type'] === 'bool'): ?>
                                <select id="<?= e($fieldId) ?>" name="settings[<?= e($key) ?>]" class="form-control">
                                    <option value="0" <?= $current === '0' ? 'selected' : '' ?>>Off</option>
                                    <option value="1" <?= $current === '1' ? 'selected' : '' ?>>On</option>
                                </select>
                            <?php else: ?>
                                <input type="<?= $meta['type'] === 'email' ? 'email' : 'text' ?>" id="<?= e($fieldId) ?>" name="settings[<?= e($key) ?>]" class="form-control" maxlength="2000" value="<?= e($current) ?>">
                            <?php endif; ?>
                            <span class="field-hint">
                                <?= e($meta['hint']) ?>
                                Last changed <?= e(format_datetime($s['updated_at'])) ?><?= $s['updated_by'] ? ' by ' . e($s['updated_by']) : '' ?>.
                            </span>
                            <?php if (isset($errors[$key])): ?><div class="field-error"><?= e($errors[$key]) ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <div>
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-shield-halved"></i> Security configuration</h2></div>
            <div class="card-body">
                <dl class="kv-list">
                    <?php foreach ($security as $label => $value): ?>
                        <dt><?= e($label) ?></dt><dd><?= e($value) ?></dd>
                    <?php endforeach; ?>
                </dl>
                <p class="field-hint mt-2"><i class="fa-solid fa-lock"></i> Read-only. These values come from <code>config/app.php</code> and environment variables, so they can only be changed by redeploying.</p>
            </div>
        </section>

        <section class="card mt-4">
            <div class="card-header"><h2><i class="fa-solid fa-plus"></i> Add a setting</h2></div>
            <div class="card-body">
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="add">
                    <div class="form-field<?= isset($errors['new_key']) ? ' has-error' : '' ?>">
                        <label for="new_key">Key</label>
                        <input type="text" id="new_key" name="new_key" class="form-control" maxlength="120" value="<?= old('new_key') ?>" placeholder="e.g. office_hours">
                        <?php if (isset($errors['new_key'])): ?><div class="field-error"><?= e($errors['new_key']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field<?= isset($errors['new_value']) ? ' has-error' : '' ?>">
                        <label for="new_value">Value</label>
                        <input type="text" id="new_value" name="new_value" class="form-control" maxlength="2000" value="<?= old('new_value') ?>">
                        <?php if (isset($errors['new_value'])): ?><div class="field-error"><?= e($errors['new_value']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-plus"></i> Add setting</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>
<?php require '../includes/layout_bottom.php'; ?>
