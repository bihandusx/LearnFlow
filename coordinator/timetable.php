<?php
/**
 * Weekly timetable (coordinator).
 *
 * Shows the recurring weekly slots (timetable_slots) of the batches in the
 * coordinator's courses and lets them:
 *  - add a slot: the teacher must be assigned to that batch (batch_teachers),
 *    the classroom must be available. trg_timetable_slot_before_insert rejects
 *    any slot that overlaps another active slot of the same classroom or the
 *    same teacher - its message is shown to the user;
 *  - delete a slot (already generated class sessions keep their data);
 *  - generate dated class sessions (class_sessions) for a batch and a date
 *    range from its weekly slots. Dates that already have a session at the
 *    same start time are skipped, so generating twice is safe.
 */
require __DIR__ . '/includes/bootstrap.php';

const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
const MAX_GENERATE_DAYS = 180;

$errors = [];
$batchFilter = input_int('batch_id');
$courseFilter = input_int('course_id');

if (is_post()) {
    $action = input('action');
    $back = 'coordinator/timetable.php' . ($batchFilter ? '?batch_id=' . $batchFilter : '');

    try {
        if ($action === 'add_slot') {
            $batchId = input_int('slot_batch_id');
            $teacherId = input_int('teacher_id');
            $classroomId = input_int('classroom_id');

            $v = (new Validator($_POST))
                ->required('slot_batch_id', 'Batch')
                ->required('teacher_id', 'Teacher')
                ->required('day_of_week', 'Day')->in('day_of_week', array_map('strval', array_keys(DAYS)), 'Day')
                ->required('start_time', 'Start time')->time('start_time', 'Start time')
                ->required('end_time', 'End time')->time('end_time', 'End time')
                ->date('effective_from', 'Effective from')->date('effective_to', 'Effective to');
            $v->check(CoordinatorRepository::ownsBatch($conn, $coordinatorId, $batchId), 'slot_batch_id', 'Choose one of the batches of your courses.');
            $v->check(CoordinatorRepository::teachesBatch($conn, $teacherId, $batchId), 'teacher_id', 'This teacher is not assigned to the selected batch. Assign them in Batches & Teachers first.');
            $v->check(input('end_time') === '' || input('end_time') > input('start_time'), 'end_time', 'End time must be after the start time.');
            $v->check(input('effective_to') === '' || input('effective_to') >= input('effective_from'), 'effective_to', 'The end date cannot be before the start date.');
            if ($classroomId) {
                $roomOk = Db::value($conn, "SELECT COUNT(*) FROM classrooms WHERE classroom_id = ? AND status = 'available'", [$classroomId]);
                $v->check((bool) $roomOk, 'classroom_id', 'This classroom is not available.');
            }

            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                $id = Db::insert(
                    $conn,
                    'INSERT INTO timetable_slots (batch_id, teacher_id, classroom_id, day_of_week, start_time, end_time, effective_from, effective_to, created_by_coordinator_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$batchId, $teacherId, $classroomId ?: null, input_int('day_of_week'), input('start_time'), input('end_time'),
                     input('effective_from') ?: null, input('effective_to') ?: null, $coordinatorId]
                );
                AuditLog::record($conn, 'timetable_slot_created', 'timetable_slot', $id, DAYS[input_int('day_of_week')] . ' ' . input('start_time') . '-' . input('end_time') . ' batch #' . $batchId);
                Notifier::send($conn, $teacherId, 'New timetable slot', 'You have a new weekly class on ' . DAYS[input_int('day_of_week')] . ' ' . input('start_time') . '–' . input('end_time') . '.', 'teacher/timetable.php');
                Flash::success('Timetable slot added.');
                redirect($back);
            }
        } elseif ($action === 'delete_slot') {
            $slot = Db::one($conn, 'SELECT slot_id, batch_id FROM timetable_slots WHERE slot_id = ?', [input_int('slot_id')]);
            if (!$slot || !CoordinatorRepository::ownsBatch($conn, $coordinatorId, (int) $slot['batch_id'])) {
                throw new RuntimeException('You can only change the timetable of batches in your courses.');
            }
            Db::exec($conn, 'DELETE FROM timetable_slots WHERE slot_id = ?', [(int) $slot['slot_id']]);
            AuditLog::record($conn, 'timetable_slot_deleted', 'timetable_slot', (int) $slot['slot_id']);
            Flash::success('Timetable slot removed. Class sessions that were already generated are kept.');
            redirect($back);
        } elseif ($action === 'generate') {
            $batchId = input_int('gen_batch_id');
            $from = input('from_date');
            $to = input('to_date');
            $v = (new Validator($_POST))
                ->required('from_date', 'From date')->date('from_date', 'From date')
                ->required('to_date', 'To date')->date('to_date', 'To date');
            $v->check(CoordinatorRepository::ownsBatch($conn, $coordinatorId, $batchId), 'gen_batch_id', 'Choose one of the batches of your courses.');
            $v->check($to === '' || $to >= $from, 'to_date', 'The end date cannot be before the start date.');
            $v->check($from === '' || $to === '' || (strtotime($to) - strtotime($from)) / 86400 <= MAX_GENERATE_DAYS, 'to_date', 'Generate at most ' . MAX_GENERATE_DAYS . ' days at a time.');
            if ($v->fails()) {
                throw new RuntimeException($v->first());
            }

            $result = generateSessions($conn, $batchId, $from, $to);
            AuditLog::record($conn, 'class_sessions_generated', 'batch', $batchId, "$from to $to: {$result['created']} created, {$result['skipped']} skipped");
            Flash::success("{$result['created']} class session(s) created, {$result['skipped']} already existed.");
            redirect($back);
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect($back);
    } catch (Throwable $e) {
        // Clash trigger (SQLSTATE 45000) messages are shown as they are.
        Flash::error(Db::friendlyError($e));
        redirect($back);
    }
}

/**
 * Create class_sessions rows for every date in [from, to] that matches an
 * active weekly slot of the batch, inside the slot's effective period and the
 * batch dates. Existing sessions (same batch, date and start time) are skipped.
 */
function generateSessions(mysqli $conn, int $batchId, string $from, string $to): array
{
    $batch = Db::one($conn, 'SELECT start_date, end_date FROM batches WHERE batch_id = ?', [$batchId]);
    $slots = Db::all(
        $conn,
        "SELECT s.*, r.room_name FROM timetable_slots s LEFT JOIN classrooms r ON r.classroom_id = s.classroom_id
          WHERE s.batch_id = ? AND s.status = 'active'",
        [$batchId]
    );
    if (!$slots) {
        throw new RuntimeException('This batch has no weekly slots yet. Add slots first.');
    }

    $created = 0;
    $skipped = 0;
    Db::transaction($conn, static function (mysqli $conn) use ($batch, $slots, $batchId, $from, $to, &$created, &$skipped): void {
        for ($day = new DateTime($from), $end = new DateTime($to); $day <= $end; $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            if ($date < $batch['start_date'] || ($batch['end_date'] && $date > $batch['end_date'])) {
                continue;
            }
            foreach ($slots as $s) {
                if ((int) $day->format('N') !== (int) $s['day_of_week']
                    || ($s['effective_from'] && $date < $s['effective_from'])
                    || ($s['effective_to'] && $date > $s['effective_to'])) {
                    continue;
                }
                $exists = Db::value($conn, 'SELECT COUNT(*) FROM class_sessions WHERE batch_id = ? AND class_date = ? AND start_time = ?', [$batchId, $date, $s['start_time']]);
                if ($exists) {
                    $skipped++;
                    continue;
                }
                Db::insert(
                    $conn,
                    'INSERT INTO class_sessions (batch_id, teacher_id, class_date, start_time, end_time, venue, classroom_id, slot_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$batchId, (int) $s['teacher_id'], $date, $s['start_time'], $s['end_time'], $s['room_name'], $s['classroom_id'] !== null ? (int) $s['classroom_id'] : null, (int) $s['slot_id']]
                );
                $created++;
            }
        }
    });
    return ['created' => $created, 'skipped' => $skipped];
}

// ---- GET: data for the page ----
$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$batches = CoordinatorRepository::batches($conn, $coordinatorId, $courseFilter);
$openBatches = array_values(array_filter($batches, static fn ($b) => in_array($b['status'], ['planned', 'active'], true)));
if ($batchFilter && !CoordinatorRepository::ownsBatch($conn, $coordinatorId, $batchFilter)) {
    $batchFilter = 0;
}

$where = 'b.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')';
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND b.course_id = ?';
    $params[] = $courseFilter;
}
if ($batchFilter) {
    $where .= ' AND s.batch_id = ?';
    $params[] = $batchFilter;
}
$slots = Db::all(
    $conn,
    "SELECT s.*, b.batch_name, c.course_code, u.fullname AS teacher_name, r.room_code, r.room_name
       FROM timetable_slots s
       JOIN batches b ON b.batch_id = s.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN user_accounts u ON u.user_id = s.teacher_id
       LEFT JOIN classrooms r ON r.classroom_id = s.classroom_id
      WHERE s.status = 'active' AND $where
      ORDER BY s.day_of_week, s.start_time",
    $params
);
$byDay = array_fill_keys(array_keys(DAYS), []);
foreach ($slots as $s) {
    $byDay[(int) $s['day_of_week']][] = $s;
}

// Teachers for the "add slot" form: the selected batch's teachers, otherwise everyone teaching a batch of mine.
$teacherParams = $batchFilter ? [$batchFilter] : $myCourseIds;
$teachers = Db::all(
    $conn,
    'SELECT DISTINCT u.user_id, u.fullname FROM batch_teachers bt
       JOIN batches b ON b.batch_id = bt.batch_id
       JOIN user_accounts u ON u.user_id = bt.teacher_id
      WHERE ' . ($batchFilter ? 'bt.batch_id = ?' : 'b.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')') . "
        AND u.status = 'active'
      ORDER BY u.fullname",
    $teacherParams
);
$classrooms = Db::all($conn, "SELECT classroom_id, room_code, room_name, capacity, room_type FROM classrooms WHERE status = 'available' ORDER BY room_code");
$selectedBatch = null;
foreach ($batches as $b) {
    if ((int) $b['batch_id'] === $batchFilter) {
        $selectedBatch = $b;
    }
}

$sessionCount = (int) Db::value(
    $conn,
    "SELECT COUNT(*) FROM class_sessions cs JOIN batches b ON b.batch_id = cs.batch_id
      WHERE cs.status = 'scheduled' AND cs.class_date >= CURDATE() AND $where",
    $params
);
$weeklyHours = array_sum(array_map(static fn ($s) => (strtotime($s['end_time']) - strtotime($s['start_time'])) / 3600, $slots));

$pageTitle = 'Timetable';
$pageSubtitle = 'Weekly class slots of the batches in your courses';
require '../includes/layout_top.php';

$fieldError = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<div class="field-error">' . e($errors[$key]) . '</div>' : '';
};
$errClass = static fn (string $key): string => isset($errors[$key]) ? ' has-error' : '';
?>
<form method="get" class="toolbar" data-auto-submit>
    <div class="filter-form">
        <select name="course_id" aria-label="Course">
            <option value="">All my courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="batch_id" aria-label="Batch">
            <option value="">All batches</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['batch_id'] ?>" <?= $batchFilter === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Filter</button></noscript>
    </div>
    <div class="chip-row">
        <span class="chip"><i class="fa-solid fa-calendar-week"></i> <?= count($slots) ?> weekly slots</span>
        <span class="chip"><i class="fa-solid fa-clock"></i> <?= e(rtrim(rtrim(number_format($weeklyHours, 1), '0'), '.')) ?> h / week</span>
        <span class="chip"><i class="fa-solid fa-calendar-day"></i> <?= $sessionCount ?> upcoming sessions</span>
    </div>
</form>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-calendar-week"></i> Weekly timetable<?= $selectedBatch ? ' · ' . e($selectedBatch['batch_name']) : '' ?></h2></div>
    <div class="card-body">
        <?php if (!$slots): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><h3>No slots yet</h3><p>Add the first weekly slot below.</p></div>
        <?php else: ?>
            <div class="timetable">
                <?php foreach (DAYS as $num => $dayName): ?>
                    <div class="timetable-day">
                        <h4><?= e($dayName) ?></h4>
                        <?php foreach ($byDay[$num] as $s): ?>
                            <div class="timetable-slot">
                                <strong><?= e(substr($s['start_time'], 0, 5)) ?>–<?= e(substr($s['end_time'], 0, 5)) ?></strong>
                                <span><?= e($s['course_code']) ?> · <?= e($s['batch_name']) ?></span>
                                <span><i class="fa-solid fa-chalkboard-user"></i> <?= e($s['teacher_name']) ?></span>
                                <span><i class="fa-solid fa-door-open"></i> <?= e($s['room_code'] ?? 'No room') ?></span>
                                <form method="post" class="slot-actions">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="delete_slot">
                                    <input type="hidden" name="slot_id" value="<?= (int) $s['slot_id'] ?>">
                                    <input type="hidden" name="batch_id" value="<?= $batchFilter ?: '' ?>">
                                    <button type="submit" class="link-btn text-danger" data-confirm="Remove this <?= e($dayName) ?> slot of <?= e($s['batch_name']) ?>?"><i class="fa-solid fa-trash"></i> Remove</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-plus"></i> Add weekly slot</h2></div>
        <div class="card-body">
            <?php if (!$openBatches): ?>
                <div class="empty-state"><i class="fa-solid fa-people-group"></i><p>Create a planned or active batch first.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="add_slot">
                    <input type="hidden" name="batch_id" value="<?= $batchFilter ?: '' ?>">
                    <?php $chosenBatch = (int) ($_POST['slot_batch_id'] ?? $batchFilter); ?>
                    <div class="form-field span-2<?= $errClass('slot_batch_id') ?>">
                        <label>Batch <span class="req">*</span></label>
                        <select name="slot_batch_id" class="form-control" required>
                            <option value="">Choose a batch</option>
                            <?php foreach ($openBatches as $b): ?>
                                <option value="<?= (int) $b['batch_id'] ?>" <?= $chosenBatch === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('slot_batch_id') ?>
                    </div>
                    <div class="form-field<?= $errClass('teacher_id') ?>">
                        <label>Teacher <span class="req">*</span></label>
                        <select name="teacher_id" class="form-control" required>
                            <option value="">Choose a teacher</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?= (int) $t['user_id'] ?>" <?= (int) ($_POST['teacher_id'] ?? 0) === (int) $t['user_id'] ? 'selected' : '' ?>><?= e($t['fullname']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('teacher_id') ?>
                        <?php if (!$batchFilter): ?><span class="field-hint">Filter by batch above to list only its teachers.</span><?php endif; ?>
                    </div>
                    <div class="form-field<?= $errClass('classroom_id') ?>">
                        <label>Classroom</label>
                        <select name="classroom_id" class="form-control">
                            <option value="">No room</option>
                            <?php foreach ($classrooms as $r): ?>
                                <option value="<?= (int) $r['classroom_id'] ?>" <?= (int) ($_POST['classroom_id'] ?? 0) === (int) $r['classroom_id'] ? 'selected' : '' ?>><?= e($r['room_code'] . ' · ' . $r['room_name'] . ' (' . $r['capacity'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('classroom_id') ?>
                    </div>
                    <div class="form-field<?= $errClass('day_of_week') ?>">
                        <label>Day <span class="req">*</span></label>
                        <select name="day_of_week" class="form-control" required>
                            <?php foreach (DAYS as $num => $dayName): ?>
                                <option value="<?= $num ?>" <?= (int) ($_POST['day_of_week'] ?? 1) === $num ? 'selected' : '' ?>><?= e($dayName) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('day_of_week') ?>
                    </div>
                    <div class="form-field">
                        <label>Time <span class="req">*</span></label>
                        <div class="input-pair">
                            <input type="time" name="start_time" class="form-control" required value="<?= old('start_time', '09:00') ?>" aria-label="Start time">
                            <input type="time" name="end_time" class="form-control" required value="<?= old('end_time', '11:00') ?>" aria-label="End time">
                        </div>
                        <?= $fieldError('start_time') . $fieldError('end_time') ?>
                    </div>
                    <div class="form-field<?= $errClass('effective_from') ?>">
                        <label>Effective from</label>
                        <input type="date" name="effective_from" class="form-control" value="<?= old('effective_from', $selectedBatch['start_date'] ?? '') ?>">
                        <?= $fieldError('effective_from') ?>
                    </div>
                    <div class="form-field<?= $errClass('effective_to') ?>">
                        <label>Effective to</label>
                        <input type="date" name="effective_to" class="form-control" value="<?= old('effective_to', $selectedBatch['end_date'] ?? '') ?>">
                        <?= $fieldError('effective_to') ?>
                    </div>
                    <p class="field-hint span-2"><i class="fa-solid fa-shield-halved"></i> The system refuses a slot when the classroom or the teacher is already booked at that time.</p>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add slot</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-wand-magic-sparkles"></i> Generate class sessions</h2></div>
        <div class="card-body">
            <p class="text-sm text-muted mb-2">Creates dated class sessions (used for attendance) from a batch's weekly slots. Existing sessions are skipped, so you can run it again safely.</p>
            <form method="post" class="form-grid" novalidate>
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="generate">
                <input type="hidden" name="batch_id" value="<?= $batchFilter ?: '' ?>">
                <div class="form-field span-2">
                    <label>Batch <span class="req">*</span></label>
                    <select name="gen_batch_id" class="form-control" required>
                        <?php foreach ($openBatches as $b): ?>
                            <option value="<?= (int) $b['batch_id'] ?>" <?= $batchFilter === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label>From <span class="req">*</span></label>
                    <input type="date" name="from_date" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="form-field">
                    <label>To <span class="req">*</span></label>
                    <input type="date" name="to_date" class="form-control" required value="<?= e(date('Y-m-d', strtotime('+4 weeks'))) ?>">
                </div>
                <div class="form-actions span-2">
                    <button type="submit" class="btn btn-secondary" <?= $openBatches ? '' : 'disabled' ?>><i class="fa-solid fa-calendar-plus"></i> Generate sessions</button>
                </div>
            </form>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
