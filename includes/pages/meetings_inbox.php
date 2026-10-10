<?php
/**
 * Shared "Parent Meetings" inbox for teachers and coordinators
 * (wrapped by teacher/meetings.php and coordinator/meetings.php).
 *
 * Staff can confirm a request (adding the room or online link), propose a
 * different time, decline with a reason, or mark a confirmed meeting as
 * completed. Every action notifies the parent (MeetingRepository::respond).
 */

if (is_post()) {
    try {
        MeetingRepository::respond($conn, (int) Auth::id(), input_int('meeting_request_id'), input('action'), [
            'confirmed_date'   => input('confirmed_date'),
            'confirmed_time'   => input('confirmed_time'),
            'location_or_link' => mb_substr(input('location_or_link'), 0, 255),
            'response_note'    => mb_substr(input('response_note'), 0, 1000),
        ]);
        $labels = ['confirm' => 'Meeting confirmed.', 'reschedule' => 'New time proposed to the parent.', 'decline' => 'Request declined.', 'complete' => 'Meeting marked as completed.'];
        Flash::success($labels[input('action')] ?? 'Saved.');
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    }
    redirect(Portal::currentPath() . '?filter=' . urlencode(input('filter', 'open')));
}

$filter = in_array(input('filter'), ['open', 'past', 'all'], true) ? input('filter') : 'open';
$meetings = MeetingRepository::inboxFor($conn, (int) Auth::id(), $filter);
$counts = MeetingRepository::counts($conn, (int) Auth::id());
$openCount = ($counts['pending'] ?? 0) + ($counts['rescheduled'] ?? 0) + ($counts['confirmed'] ?? 0);

$pageTitle = 'Parent Meetings';
$pageSubtitle = 'Requests from parents of your students';
require BASE_PATH . '/includes/partials/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Awaiting reply</div><div class="stat-value"><?= (int) ($counts['pending'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-clock-rotate-left"></i></span>
        <div class="stat-body"><div class="stat-label">New time proposed</div><div class="stat-value"><?= (int) ($counts['rescheduled'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-calendar-check"></i></span>
        <div class="stat-body"><div class="stat-label">Confirmed</div><div class="stat-value"><?= (int) ($counts['confirmed'] ?? 0) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-neutral"><i class="fa-solid fa-flag-checkered"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= (int) ($counts['completed'] ?? 0) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <div class="tabs">
            <a class="tab<?= $filter === 'open' ? ' active' : '' ?>" href="?filter=open">Open <span class="count"><?= $openCount ?></span></a>
            <a class="tab<?= $filter === 'past' ? ' active' : '' ?>" href="?filter=past">Past</a>
            <a class="tab<?= $filter === 'all' ? ' active' : '' ?>" href="?filter=all">All</a>
        </div>
    </div>

    <?php if (!$meetings): ?>
        <div class="empty-state">
            <i class="fa-solid fa-handshake"></i>
            <h3>No meeting requests</h3>
            <p>When a parent of one of your students requests a meeting it will appear here.</p>
        </div>
    <?php else: ?>
        <div class="list">
        <?php foreach ($meetings as $m): ?>
            <?php
            $id = (int) $m['meeting_request_id'];
            $when = $m['confirmed_datetime'] ?: ($m['preferred_date'] . ' ' . $m['preferred_time']);
            ?>
            <div class="list-item meeting-item">
                <div class="flex-1">
                    <div class="meeting-head">
                        <h4><?= e($m['subject']) ?></h4>
                        <?= status_badge($m['meeting_status'], $m['meeting_status'] === 'rescheduled' ? 'New time proposed' : null) ?>
                    </div>
                    <p>
                        <i class="fa-solid fa-user"></i> <?= e($m['parent_name']) ?> · parent of <strong><?= e($m['student_name']) ?></strong> (<?= e($m['registration_no']) ?>)
                        <?php if ($m['parent_phone']): ?> · <i class="fa-solid fa-phone"></i> <?= e($m['parent_phone']) ?><?php endif; ?>
                    </p>
                    <p>
                        <i class="fa-regular fa-calendar"></i>
                        <?= $m['meeting_status'] === 'pending' ? 'Requested for' : 'Scheduled for' ?> <strong><?= e(format_datetime($when)) ?></strong>
                        · <i class="fa-solid <?= $m['meeting_mode'] === 'online' ? 'fa-video' : 'fa-building' ?>"></i> <?= $m['meeting_mode'] === 'online' ? 'Online' : 'In person' ?>
                        <?php if ($m['location_or_link']): ?> · <?= e($m['location_or_link']) ?><?php endif; ?>
                    </p>
                    <?php if ($m['reason']): ?><p class="meeting-reason">“<?= e($m['reason']) ?>”</p><?php endif; ?>
                    <?php if ($m['response_note']): ?><p class="text-muted"><i class="fa-solid fa-reply"></i> <?= e($m['response_note']) ?></p><?php endif; ?>

                    <?php if (in_array($m['meeting_status'], ['pending', 'rescheduled', 'confirmed'], true)): ?>
                        <details class="disclosure mt-2">
                            <summary>Respond</summary>
                            <div class="disclosure-body">
                                <?php if ($m['meeting_status'] === 'pending'): ?>
                                    <form method="post" class="form-grid">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="meeting_request_id" value="<?= $id ?>">
                                        <input type="hidden" name="action" value="confirm">
                                        <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                        <div class="form-field span-2">
                                            <label><?= $m['meeting_mode'] === 'online' ? 'Meeting link' : 'Location' ?></label>
                                            <input type="text" name="location_or_link" class="form-control" maxlength="255" required
                                                   placeholder="<?= $m['meeting_mode'] === 'online' ? 'https://meet.google.com/…' : 'Staff room, Main building' ?>">
                                        </div>
                                        <div class="form-field span-2">
                                            <label>Message to parent (optional)</label>
                                            <input type="text" name="response_note" class="form-control" maxlength="1000">
                                        </div>
                                        <div class="form-actions span-2">
                                            <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-check"></i> Confirm requested time</button>
                                        </div>
                                    </form>
                                    <hr class="divider">
                                <?php endif; ?>

                                <?php if ($m['meeting_status'] === 'confirmed'): ?>
                                    <form method="post" class="form-grid">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="meeting_request_id" value="<?= $id ?>">
                                        <input type="hidden" name="action" value="complete">
                                        <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                        <div class="form-field span-2">
                                            <label>Meeting notes (optional, shared with the parent)</label>
                                            <input type="text" name="response_note" class="form-control" maxlength="1000">
                                        </div>
                                        <div class="form-actions span-2">
                                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-flag-checkered"></i> Mark as completed</button>
                                        </div>
                                    </form>
                                    <hr class="divider">
                                <?php endif; ?>

                                <form method="post" class="form-grid">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="meeting_request_id" value="<?= $id ?>">
                                    <input type="hidden" name="action" value="reschedule">
                                    <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                    <div class="form-field">
                                        <label>Propose date</label>
                                        <input type="date" name="confirmed_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="form-field">
                                        <label>Time</label>
                                        <input type="time" name="confirmed_time" class="form-control" required>
                                    </div>
                                    <div class="form-field span-2">
                                        <label>Location or link</label>
                                        <input type="text" name="location_or_link" class="form-control" maxlength="255" value="<?= e($m['location_or_link'] ?? '') ?>" required>
                                    </div>
                                    <div class="form-field span-2">
                                        <label>Message</label>
                                        <input type="text" name="response_note" class="form-control" maxlength="1000" placeholder="e.g. I teach at that time — could we meet later?">
                                    </div>
                                    <div class="form-actions span-2">
                                        <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-clock-rotate-left"></i> Propose new time</button>
                                    </div>
                                </form>

                                <?php if (in_array($m['meeting_status'], ['pending', 'rescheduled'], true)): ?>
                                    <hr class="divider">
                                    <form method="post" class="form-grid">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="meeting_request_id" value="<?= $id ?>">
                                        <input type="hidden" name="action" value="decline">
                                        <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                        <div class="form-field span-2">
                                            <label>Reason for declining</label>
                                            <input type="text" name="response_note" class="form-control" maxlength="1000" required>
                                        </div>
                                        <div class="form-actions span-2">
                                            <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Decline this meeting request?"><i class="fa-solid fa-xmark"></i> Decline</button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require BASE_PATH . '/includes/partials/layout_bottom.php'; ?>
