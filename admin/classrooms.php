<?php
/**
 * Classrooms (Registrar / Super Admin).
 *
 * Rooms, labs and online "rooms" that coordinators use in the timetable.
 * Capacity must be positive (CHECK constraint). A room that is already used by
 * timetable slots or class sessions cannot be deleted — set it to
 * "maintenance" or "inactive" instead so the history stays correct.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['registrar']);

const ROOM_TYPES = ['classroom' => 'Classroom', 'lecture_hall' => 'Lecture hall', 'computer_lab' => 'Computer lab', 'online' => 'Online'];
const ROOM_STATUSES = ['available' => 'Available', 'maintenance' => 'Maintenance', 'inactive' => 'Inactive'];

$editId = input_int('edit');
$errors = [];

if (is_post()) {
    $action = input('action');
    try {
        if ($action === 'save') {
            $id = input_int('classroom_id');
            $code = strtoupper(input('room_code'));
            $v = (new Validator($_POST))
                ->required('room_code', 'Room code')
                ->check($code === '' || (bool) preg_match('/^[A-Z0-9-]{1,30}$/', $code), 'room_code', 'Room code may only contain letters, numbers and dashes (max 30).')
                ->required('room_name', 'Room name')->max('room_name', 120, 'Room name')
                ->required('capacity', 'Capacity')->numeric('capacity', 'Capacity', 1, 1000)
                ->check(input('capacity') === '' || ctype_digit(input('capacity')), 'capacity', 'Capacity must be a whole number.')
                ->required('room_type', 'Room type')->in('room_type', array_keys(ROOM_TYPES), 'Room type')
                ->max('location', 150, 'Location')
                ->required('status', 'Status')->in('status', array_keys(ROOM_STATUSES), 'Status');
            if ($code !== '' && Db::value($conn, 'SELECT COUNT(*) FROM classrooms WHERE room_code = ? AND classroom_id <> ?', [$code, $id])) {
                $v->check(false, 'room_code', 'Another room already uses this code.');
            }

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $id;
            } else {
                $params = [$code, input('room_name'), input_int('capacity'), input('room_type'), input('location') ?: null, input('status')];
                if ($id) {
                    Db::exec($conn, 'UPDATE classrooms SET room_code = ?, room_name = ?, capacity = ?, room_type = ?, location = ?, status = ? WHERE classroom_id = ?', array_merge($params, [$id]));
                    AuditLog::record($conn, 'classroom_updated', 'classroom', $id, "Classroom $code updated");
                    Flash::success('Classroom saved.');
                } else {
                    $id = Db::insert($conn, 'INSERT INTO classrooms (room_code, room_name, capacity, room_type, location, status) VALUES (?, ?, ?, ?, ?, ?)', $params);
                    AuditLog::record($conn, 'classroom_created', 'classroom', $id, "Classroom $code created");
                    Flash::success("Classroom $code created.");
                }
                redirect('admin/classrooms.php');
            }
        } elseif ($action === 'delete') {
            $id = input_int('classroom_id');
            $room = Db::one($conn, 'SELECT room_code FROM classrooms WHERE classroom_id = ?', [$id]);
            if (!$room) {
                throw new RuntimeException('Classroom not found.');
            }
            $uses = (int) Db::value($conn, 'SELECT (SELECT COUNT(*) FROM timetable_slots WHERE classroom_id = ?) + (SELECT COUNT(*) FROM class_sessions WHERE classroom_id = ?)', [$id, $id]);
            if ($uses > 0) {
                throw new RuntimeException("{$room['room_code']} is used in the timetable or class sessions. Set its status to Maintenance or Inactive instead.");
            }
            Db::exec($conn, 'DELETE FROM classrooms WHERE classroom_id = ?', [$id]);
            AuditLog::record($conn, 'classroom_deleted', 'classroom', $id, "Classroom {$room['room_code']} deleted");
            Flash::success("Classroom {$room['room_code']} deleted.");
            redirect('admin/classrooms.php');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
        redirect('admin/classrooms.php');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect('admin/classrooms.php');
    }
}

$rooms = Db::all(
    $conn,
    'SELECT r.*,
            (SELECT COUNT(*) FROM timetable_slots ts WHERE ts.classroom_id = r.classroom_id) AS slots,
            (SELECT COUNT(*) FROM class_sessions cs WHERE cs.classroom_id = r.classroom_id) AS sessions
       FROM classrooms r
      ORDER BY r.room_code'
);
$capacity = array_sum(array_map(static fn ($r) => $r['status'] === 'available' && $r['room_type'] !== 'online' ? (int) $r['capacity'] : 0, $rooms));

$editing = $editId ? Db::one($conn, 'SELECT * FROM classrooms WHERE classroom_id = ?', [$editId]) : null;
$form = $errors ? array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST) : ($editing ?? ['capacity' => '30', 'room_type' => 'classroom', 'status' => 'available']);
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';

$pageTitle = 'Classrooms';
$pageSubtitle = 'Rooms, labs and online spaces used in the timetable';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-door-open"></i></span>
        <div class="stat-body"><div class="stat-label">Rooms</div><div class="stat-value"><?= count($rooms) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-chair"></i></span>
        <div class="stat-body"><div class="stat-label">Physical seats available</div><div class="stat-value"><?= $capacity ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-screwdriver-wrench"></i></span>
        <div class="stat-body"><div class="stat-label">Under maintenance</div><div class="stat-value"><?= count(array_filter($rooms, static fn ($r) => $r['status'] === 'maintenance')) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-door-open"></i> Classrooms</h2>
        <a class="btn btn-primary btn-sm" href="#classroom-form"><i class="fa-solid fa-plus"></i> New classroom</a>
    </div>
    <?php if (!$rooms): ?>
        <div class="empty-state"><i class="fa-solid fa-door-closed"></i><h3>No classrooms yet</h3><p>Add the first room below.</p></div>
    <?php else: ?>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Room</th><th>Type</th><th>Capacity</th><th>Location</th><th>Timetable slots</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($rooms as $r): ?>
                        <?php $inUse = $r['slots'] + $r['sessions'] > 0; ?>
                        <tr>
                            <td><div class="cell-main"><?= e($r['room_code']) ?></div><div class="cell-sub"><?= e($r['room_name']) ?></div></td>
                            <td><?= e(ROOM_TYPES[$r['room_type']] ?? $r['room_type']) ?></td>
                            <td><?= (int) $r['capacity'] ?></td>
                            <td><?= e($r['location'] ?? '—') ?></td>
                            <td><?= (int) $r['slots'] ?></td>
                            <td><?= status_badge($r['status'] === 'available' ? 'active' : ($r['status'] === 'maintenance' ? 'pending' : 'inactive'), ROOM_STATUSES[$r['status']] ?? $r['status']) ?></td>
                            <td class="actions">
                                <div class="action-group">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/classrooms.php', ['edit' => (int) $r['classroom_id']])) ?>#classroom-form"><i class="fa-solid fa-pen"></i> Edit</a>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="classroom_id" value="<?= (int) $r['classroom_id'] ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete <?= e($r['room_code']) ?>?" <?= $inUse ? 'disabled title="Used in the timetable — mark inactive instead"' : '' ?>><i class="fa-solid fa-trash"></i> Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-4" id="classroom-form">
    <div class="card-header">
        <h2><i class="fa-solid fa-<?= $editing ? 'pen' : 'plus' ?>"></i> <?= $editing ? 'Edit ' . e($editing['room_code']) : 'New classroom' ?></h2>
        <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/classrooms.php')) ?>">Cancel editing</a><?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/classrooms.php')) ?>" class="form-grid cols-3" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="classroom_id" value="<?= (int) ($editing['classroom_id'] ?? 0) ?>">
            <div class="form-field<?= $hasError('room_code') ?>">
                <label for="room_code">Room code <span class="req">*</span></label>
                <input type="text" id="room_code" name="room_code" class="form-control" maxlength="30" value="<?= e($form['room_code'] ?? '') ?>" placeholder="e.g. LAB-C" required>
                <?= $fieldError('room_code') ?>
            </div>
            <div class="form-field<?= $hasError('room_name') ?>">
                <label for="room_name">Room name <span class="req">*</span></label>
                <input type="text" id="room_name" name="room_name" class="form-control" maxlength="120" value="<?= e($form['room_name'] ?? '') ?>" required>
                <?= $fieldError('room_name') ?>
            </div>
            <div class="form-field<?= $hasError('capacity') ?>">
                <label for="capacity">Capacity <span class="req">*</span></label>
                <input type="number" id="capacity" name="capacity" class="form-control" min="1" max="1000" value="<?= e($form['capacity'] ?? '') ?>" required>
                <?= $fieldError('capacity') ?>
            </div>
            <div class="form-field<?= $hasError('room_type') ?>">
                <label for="room_type">Type</label>
                <select id="room_type" name="room_type" class="form-control">
                    <?php foreach (ROOM_TYPES as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($form['room_type'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('room_type') ?>
            </div>
            <div class="form-field<?= $hasError('location') ?>">
                <label for="location">Location / link</label>
                <input type="text" id="location" name="location" class="form-control" maxlength="150" value="<?= e($form['location'] ?? '') ?>" placeholder="Building and floor, or meeting link">
                <?= $fieldError('location') ?>
            </div>
            <div class="form-field<?= $hasError('status') ?>">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <?php foreach (ROOM_STATUSES as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($form['status'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('status') ?>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $editing ? 'Save changes' : 'Create classroom' ?></button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
