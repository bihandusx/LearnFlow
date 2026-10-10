<?php
/**
 * My Batches (teacher).
 *
 * Lists every batch the teacher is assigned to in batch_teachers with the
 * course, academic term, my teaching role (lead / assistant), enrolment
 * numbers, weekly class times and the next scheduled session, plus shortcuts
 * to the batch's students, attendance and course modules. Read-only: batch
 * assignments are managed by academic coordinators.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$batches = TeacherRepository::batches($conn, $me);

// Weekly class times per batch, e.g. "Mon 09:00–11:00".
$slotsByBatch = [];
foreach (TeacherRepository::timetable($conn, $me) as $slot) {
    $slotsByBatch[(int) $slot['batch_id']][] = substr(TeacherRepository::DAYS[(int) $slot['day_of_week']], 0, 3)
        . ' ' . substr($slot['start_time'], 0, 5) . '–' . substr($slot['end_time'], 0, 5);
}

$counts = ['lead' => 0, 'assistant' => 0, 'students' => 0];
foreach ($batches as $b) {
    $counts[$b['teaching_role']]++;
    $counts['students'] += (int) $b['enrolled'];
}

$pageTitle = 'My Batches';
$pageSubtitle = 'Batches you are assigned to as lead or assistant teacher';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-chalkboard-user"></i></span>
        <div class="stat-body"><div class="stat-label">Lead teacher</div><div class="stat-value"><?= $counts['lead'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-user-group"></i></span>
        <div class="stat-body"><div class="stat-label">Assistant</div><div class="stat-value"><?= $counts['assistant'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Active enrolments</div><div class="stat-value"><?= $counts['students'] ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-book-open"></i> Batches</h2></div>
    <?php if (!$batches): ?>
        <div class="empty-state">
            <i class="fa-solid fa-chalkboard-user"></i>
            <h3>No batches assigned yet</h3>
            <p>An academic coordinator assigns teachers to batches. Once assigned, they appear here.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Batch</th><th>Term</th><th>My role</th><th>Students</th><th>Weekly classes</th><th>Next session</th><th>Status</th><th class="actions">Open</th></tr></thead>
                <tbody>
                <?php foreach ($batches as $b): ?>
                    <?php $bid = (int) $b['batch_id']; ?>
                    <tr>
                        <td>
                            <div class="cell-main"><?= e($b['batch_name']) ?></div>
                            <span class="cell-sub"><?= e(($b['course_code'] ? $b['course_code'] . ' — ' : '') . $b['course_name']) ?></span>
                        </td>
                        <td>
                            <div><?= e($b['term_name']) ?></div>
                            <span class="cell-sub"><?= e(format_date($b['start_date'])) ?> – <?= e(format_date($b['end_date'])) ?></span>
                        </td>
                        <td><?= status_badge($b['teaching_role'] === 'lead' ? 'info' : 'neutral', ucfirst($b['teaching_role'])) ?></td>
                        <td>
                            <div class="cell-main"><?= (int) $b['enrolled'] ?><?= $b['max_students'] ? ' / ' . (int) $b['max_students'] : '' ?></div>
                            <?php if ((int) $b['pending']): ?><span class="cell-sub"><?= (int) $b['pending'] ?> awaiting payment</span><?php endif; ?>
                        </td>
                        <td><?= isset($slotsByBatch[$bid]) ? e(implode(', ', $slotsByBatch[$bid])) : '<span class="text-muted">—</span>' ?></td>
                        <td><?= $b['next_session'] ? e(format_datetime($b['next_session'])) : '<span class="text-muted">Not scheduled</span>' ?></td>
                        <td><?= status_badge($b['status']) ?></td>
                        <td class="actions">
                            <div class="action-group">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/students.php', ['batch_id' => $bid])) ?>" title="Students"><i class="fa-solid fa-users"></i> Students</a>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/attendance.php', ['batch_id' => $bid])) ?>" title="Attendance"><i class="fa-solid fa-calendar-check"></i> Attendance</a>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/modules.php', ['course_id' => (int) $b['course_id']])) ?>" title="Modules"><i class="fa-solid fa-layer-group"></i> Modules</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
