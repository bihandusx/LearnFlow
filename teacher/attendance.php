<?php
/**
 * Attendance (teacher).
 *
 *   1. choose one of my batches            (?batch_id=)
 *   2. choose a class session of the batch (?session_id=) or start a new one
 *   3. mark every enrolled student present / absent / late / excused
 *
 * Business rules:
 *  - only batches I am assigned to (lead or assistant) are available;
 *  - attendance can be recorded only for sessions that are not cancelled and
 *    whose date is today or in the past;
 *  - students with Active or Completed enrolments are listed (the attendance
 *    trigger rejects anyone else);
 *  - saving inserts or updates one row per student (unique session+student),
 *    and a scheduled session is marked completed;
 *  - attendance % = (present + late) / sessions marked for the student in the batch.
 */
require __DIR__ . '/includes/bootstrap.php';

const ATTENDANCE_STATUSES = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'excused' => 'Excused'];

$me = (int) Auth::id();
$batchId = input_int('batch_id');
$errors = [];

if (is_post()) {
    $action = input('action');

    if ($action === 'create_session') {
        if (!TeacherRepository::ownsBatch($conn, $me, $batchId)) {
            Flash::error('Choose one of your batches.');
            redirect('teacher/attendance.php');
        }
        $v = (new Validator($_POST))
            ->required('class_date', 'Date')->date('class_date', 'Date')
            ->required('start_time', 'Start time')->time('start_time', 'Start time')
            ->required('end_time', 'End time')->time('end_time', 'End time')
            ->max('topic', 255, 'Topic')
            ->max('venue', 150, 'Venue');
        $v->check(input('end_time') === '' || input('end_time') > input('start_time'), 'end_time', 'The end time must be after the start time.');
        $classroomId = input_int('classroom_id');
        if ($classroomId) {
            $v->check((bool) Db::value($conn, "SELECT COUNT(*) FROM classrooms WHERE classroom_id = ? AND status = 'available'", [$classroomId]), 'classroom_id', 'Choose an available classroom.');
        }
        if (!$v->fails() && Db::value($conn, 'SELECT COUNT(*) FROM class_sessions WHERE batch_id = ? AND class_date = ? AND start_time = ?', [$batchId, input('class_date'), input('start_time')])) {
            $v->check(false, 'start_time', 'This batch already has a session at that date and time.');
        }

        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            $slotId = Db::value(
                $conn,
                "SELECT slot_id FROM timetable_slots WHERE batch_id = ? AND day_of_week = ? AND start_time = ? AND status = 'active' LIMIT 1",
                [$batchId, (int) date('N', strtotime(input('class_date'))), input('start_time') . (strlen(input('start_time')) === 5 ? ':00' : '')]
            );
            try {
                $sessionId = Db::insert(
                    $conn,
                    "INSERT INTO class_sessions (batch_id, teacher_id, class_date, start_time, end_time, venue, classroom_id, slot_id, topic, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'scheduled')",
                    [$batchId, $me, input('class_date'), input('start_time'), input('end_time'), input('venue') ?: null,
                     $classroomId ?: null, $slotId ? (int) $slotId : null, input('topic') ?: null]
                );
                AuditLog::record($conn, 'class_session_created', 'class_session', $sessionId, 'Session on ' . input('class_date') . ' for batch #' . $batchId);
                Flash::success('Class session created. You can now take attendance.');
                redirect('teacher/attendance.php?batch_id=' . $batchId . '&session_id=' . $sessionId);
            } catch (Throwable $e) {
                $errors['form'] = Db::friendlyError($e);
            }
        }
    } elseif ($action === 'save') {
        $session = TeacherRepository::session($conn, $me, input_int('session_id'));
        if (!$session) {
            Flash::error('Class session not found.');
            redirect('teacher/attendance.php');
        }
        $batchId = (int) $session['batch_id'];
        $back = 'teacher/attendance.php?batch_id=' . $batchId . '&session_id=' . (int) $session['session_id'];
        if ($session['status'] === 'cancelled' || $session['class_date'] > date('Y-m-d')) {
            Flash::error('Attendance can only be taken for sessions held today or earlier.');
            redirect($back);
        }

        $roster = array_map('intval', array_column(TeacherRepository::batchRoster($conn, $batchId), 'student_id'));
        $marks = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
        $rows = [];
        foreach ($marks as $studentId => $status) {
            if (in_array((int) $studentId, $roster, true) && is_string($status) && isset(ATTENDANCE_STATUSES[$status])) {
                $rows[(int) $studentId] = $status;
            }
        }
        if (!$rows) {
            Flash::error('Mark at least one student.');
            redirect($back);
        }

        try {
            Db::transaction($conn, function (mysqli $conn) use ($rows, $session): void {
                foreach ($rows as $studentId => $status) {
                    Db::exec(
                        $conn,
                        'INSERT INTO attendance (session_id, student_id, attendance_status, marked_at) VALUES (?, ?, ?, NOW())
                         ON DUPLICATE KEY UPDATE attendance_status = VALUES(attendance_status), marked_at = NOW()',
                        [(int) $session['session_id'], $studentId, $status]
                    );
                }
            });
            if ($session['status'] === 'scheduled') {
                try {
                    Db::exec($conn, "UPDATE class_sessions SET status = 'completed' WHERE session_id = ?", [(int) $session['session_id']]);
                } catch (Throwable $e) {
                    app_log('warning', 'Could not complete session #' . $session['session_id'] . ': ' . $e->getMessage());
                }
            }
            $tally = array_count_values($rows);
            AuditLog::record($conn, 'attendance_saved', 'class_session', (int) $session['session_id'], 'Attendance saved: ' . http_build_query($tally, '', ', '));
            Flash::success('Attendance saved for ' . count($rows) . ' student' . (count($rows) === 1 ? '' : 's') . '.');
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e));
        }
        redirect($back);
    }
}

$batches = TeacherRepository::batches($conn, $me, false);
$batch = $batchId ? TeacherRepository::batch($conn, $me, $batchId) : null;
if ($batchId && !$batch) {
    abort(404, 'This batch does not exist or you are not assigned to it.');
}

$session = null;
$sessions = $roster = $existing = $rates = [];
$slotToday = null;
if ($batch) {
    $sessions = Db::all(
        $conn,
        "SELECT cs.*, cr.room_name, u.fullname AS teacher_name,
                (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id) AS marked,
                (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.attendance_status IN ('present','late')) AS attended
           FROM class_sessions cs
           LEFT JOIN classrooms cr ON cr.classroom_id = cs.classroom_id
           LEFT JOIN user_accounts u ON u.user_id = cs.teacher_id
          WHERE cs.batch_id = ?
          ORDER BY cs.class_date DESC, cs.start_time DESC",
        [$batchId]
    );
    $roster = TeacherRepository::batchRoster($conn, $batchId);
    foreach (TeacherRepository::students($conn, $me, $batchId) as $s) {
        $rates[(int) $s['student_id']] = $s['sessions_marked'] ? round(100 * $s['sessions_attended'] / $s['sessions_marked']) : null;
    }

    $sessionId = input_int('session_id');
    if ($sessionId) {
        $session = TeacherRepository::session($conn, $me, $sessionId);
        if (!$session || (int) $session['batch_id'] !== $batchId) {
            abort(404, 'This class session does not belong to the selected batch.');
        }
        foreach (Db::all($conn, 'SELECT student_id, attendance_status FROM attendance WHERE session_id = ?', [$sessionId]) as $a) {
            $existing[(int) $a['student_id']] = $a['attendance_status'];
        }
    }
    $todaySlots = array_values(array_filter(TeacherRepository::timetable($conn, $me, (int) date('N')), static fn ($s) => (int) $s['batch_id'] === $batchId));
    $slotToday = $todaySlots[0] ?? null;
}
$classrooms = Db::all($conn, "SELECT classroom_id, room_code, room_name FROM classrooms WHERE status = 'available' ORDER BY room_name");
$canMark = $session && $session['status'] !== 'cancelled' && $session['class_date'] <= date('Y-m-d');
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

$pageTitle = 'Attendance';
$pageSubtitle = $batch ? $batch['course_name'] . ' — ' . $batch['batch_name'] : 'Choose a batch to take or review attendance';
require '../includes/layout_top.php';
?>
<div class="toolbar">
    <form method="get" class="filter-form" data-auto-submit>
        <select name="batch_id" class="form-control" aria-label="Batch">
            <option value="">Choose a batch</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['batch_id'] ?>" <?= $batchId === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?> (<?= e(ucfirst($b['teaching_role'])) ?>)</option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-ghost btn-sm">Open</button></noscript>
    </form>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<?php if (!$batch): ?>
    <section class="card">
        <?php if (!$batches): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><h3>No batches assigned</h3><p>Attendance becomes available once you are assigned to a batch.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($batches as $b): ?>
                    <a class="list-item list-link" href="<?= e(url('teacher/attendance.php', ['batch_id' => (int) $b['batch_id']])) ?>">
                        <div class="list-item-main">
                            <span class="stat-icon tone-info"><i class="fa-solid fa-people-group"></i></span>
                            <div><h4><?= e($b['batch_name']) ?></h4><p><?= e($b['course_name']) ?> · <?= (int) $b['enrolled'] ?> students</p></div>
                        </div>
                        <i class="fa-solid fa-chevron-right text-muted"></i>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php else: ?>

    <?php if ($session): ?>
        <section class="card mb-3">
            <div class="card-header">
                <div>
                    <h2><i class="fa-solid fa-calendar-check"></i> <?= e(format_date($session['class_date'], 'l, d M Y')) ?> · <?= e(substr($session['start_time'], 0, 5) . '–' . substr($session['end_time'], 0, 5)) ?></h2>
                    <p><?= e($session['topic'] ?? 'No topic') ?> · <?= e($session['room_name'] ?? $session['venue'] ?? 'Room not set') ?> · <?= e((int) $session['teacher_id'] === $me ? 'You' : $session['teacher_name']) ?></p>
                </div>
                <?= status_badge($session['status']) ?>
            </div>
            <?php if (!$roster): ?>
                <div class="empty-state"><i class="fa-solid fa-user-slash"></i><p>No students with an active enrolment in this batch.</p></div>
            <?php elseif (!$canMark): ?>
                <div class="alert alert-info"><i class="fa-solid fa-circle-info"></i><span>Attendance can be taken on or after the session date<?= $session['status'] === 'cancelled' ? ' (this session was cancelled)' : '' ?>.</span></div>
            <?php else: ?>
                <form method="post">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="session_id" value="<?= (int) $session['session_id'] ?>">
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>Student</th><th>Attendance in batch</th><th class="actions">This session</th></tr></thead>
                            <tbody>
                            <?php foreach ($roster as $st): ?>
                                <?php
                                $sid = (int) $st['student_id'];
                                $current = $existing[$sid] ?? 'present';
                                $rate = $rates[$sid] ?? null;
                                ?>
                                <tr>
                                    <td>
                                        <div class="person-cell">
                                            <span class="avatar avatar-sm"><?= e(initials($st['fullname'])) ?></span>
                                            <div>
                                                <a class="cell-main" href="<?= e(url('teacher/student_details.php', ['id' => $sid])) ?>"><?= e($st['fullname']) ?></a>
                                                <span class="cell-sub"><?= e($st['registration_no']) ?><?= isset($existing[$sid]) ? '' : ' · not marked yet' ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="attendance-rate">
                                        <?php if ($rate === null): ?>
                                            <span class="text-muted">No records</span>
                                        <?php else: ?>
                                            <div class="progress tone-<?= $rate >= 80 ? 'success' : ($rate >= 60 ? 'warning' : 'danger') ?>"><span style="width: <?= (int) $rate ?>%"></span></div>
                                            <span class="cell-sub"><?= (int) $rate ?>%</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="actions">
                                        <div class="segmented" role="radiogroup" aria-label="Attendance for <?= e($st['fullname']) ?>">
                                            <?php foreach (ATTENDANCE_STATUSES as $value => $label): ?>
                                                <label class="seg-<?= e($value) ?>"><input type="radio" name="status[<?= $sid ?>]" value="<?= e($value) ?>" <?= $current === $value ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer attendance-footer">
                        <span class="text-muted text-sm"><?= $existing ? 'Last saved ' . count($existing) . ' of ' . count($roster) . ' students.' : 'Unmarked students default to Present.' ?></span>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save attendance</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="grid-2 teacher-split">
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-list"></i> Class sessions</h2></div>
            <?php if (!$sessions): ?>
                <div class="empty-state"><i class="fa-solid fa-calendar-plus"></i><h3>No sessions yet</h3><p>Start a session to take attendance.</p></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Date</th><th>Topic</th><th>Marked</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($sessions as $s): ?>
                            <tr class="<?= $session && (int) $session['session_id'] === (int) $s['session_id'] ? 'is-selected' : '' ?>">
                                <td>
                                    <a class="cell-main" href="<?= e(url('teacher/attendance.php', ['batch_id' => $batchId, 'session_id' => (int) $s['session_id']])) ?>"><?= e(format_date($s['class_date'], 'D, d M Y')) ?></a>
                                    <span class="cell-sub"><?= e(substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5)) ?></span>
                                </td>
                                <td><?= e($s['topic'] ?? '—') ?></td>
                                <td><?= (int) $s['marked'] ?> / <?= count($roster) ?><?= (int) $s['marked'] ? '<span class="cell-sub">' . (int) $s['attended'] . ' attended</span>' : '' ?></td>
                                <td><?= status_badge($s['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-calendar-plus"></i> Start a session</h2></div>
            <div class="card-body">
                <?php if ($slotToday): ?>
                    <p class="field-hint mb-2"><i class="fa-solid fa-circle-info"></i> Pre-filled from today's timetable slot.</p>
                <?php endif; ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create_session">
                    <input type="hidden" name="batch_id" value="<?= $batchId ?>">
                    <div class="form-field<?= isset($errors['class_date']) ? ' has-error' : '' ?>">
                        <label for="class_date">Date <span class="req">*</span></label>
                        <input type="date" id="class_date" name="class_date" class="form-control" value="<?= old('class_date', date('Y-m-d')) ?>" required>
                        <?= $fieldError('class_date') ?>
                    </div>
                    <div class="form-field<?= isset($errors['classroom_id']) ? ' has-error' : '' ?>">
                        <label for="classroom_id">Classroom</label>
                        <select id="classroom_id" name="classroom_id" class="form-control">
                            <option value="">Not set</option>
                            <?php $roomDefault = (int) ($_POST['classroom_id'] ?? ($slotToday['classroom_id'] ?? 0)); ?>
                            <?php foreach ($classrooms as $room): ?>
                                <option value="<?= (int) $room['classroom_id'] ?>" <?= $roomDefault === (int) $room['classroom_id'] ? 'selected' : '' ?>><?= e($room['room_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('classroom_id') ?>
                    </div>
                    <div class="form-field<?= isset($errors['start_time']) ? ' has-error' : '' ?>">
                        <label for="start_time">Start <span class="req">*</span></label>
                        <input type="time" id="start_time" name="start_time" class="form-control" value="<?= old('start_time', $slotToday ? substr($slotToday['start_time'], 0, 5) : '') ?>" required>
                        <?= $fieldError('start_time') ?>
                    </div>
                    <div class="form-field<?= isset($errors['end_time']) ? ' has-error' : '' ?>">
                        <label for="end_time">End <span class="req">*</span></label>
                        <input type="time" id="end_time" name="end_time" class="form-control" value="<?= old('end_time', $slotToday ? substr($slotToday['end_time'], 0, 5) : '') ?>" required>
                        <?= $fieldError('end_time') ?>
                    </div>
                    <div class="form-field span-2<?= isset($errors['topic']) ? ' has-error' : '' ?>">
                        <label for="topic">Topic</label>
                        <input type="text" id="topic" name="topic" class="form-control" maxlength="255" value="<?= old('topic') ?>">
                        <?= $fieldError('topic') ?>
                    </div>
                    <div class="form-field span-2<?= isset($errors['venue']) ? ' has-error' : '' ?>">
                        <label for="venue">Venue note</label>
                        <input type="text" id="venue" name="venue" class="form-control" maxlength="150" value="<?= old('venue') ?>" placeholder="Optional, e.g. online link or other room">
                        <?= $fieldError('venue') ?>
                    </div>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create session</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
<?php endif; ?>
<?php require '../includes/layout_bottom.php'; ?>
