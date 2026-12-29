<?php
/**
 * Request Meetings with Teachers (parent).
 *
 * The parent asks one of the ACTIVE child's teachers or course coordinators
 * (ParentRepository::staffForChild) for a meeting at a preferred time, at
 * least one hour ahead. Staff confirm it, propose another time or decline
 * (includes/pages/meetings_inbox.php). The parent can accept a proposed time
 * and cancel any request that is still pending, rescheduled or confirmed.
 * All rules are enforced in MeetingRepository.
 */
require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Meeting Requests';
$pageSubtitle = $activeChild ? 'Request a meeting with ' . $activeChild['fullname'] . '\'s teachers' : 'Request meetings with teachers';

if (!$activeChildId) {
    require __DIR__ . '/includes/no_child.php';
}

$errors = [];
$modes = ['in_person' => 'In person', 'online' => 'Online'];

if (is_post()) {
    $action = input('action');

    if ($action === 'request') {
        $when = strtotime(input('preferred_date') . ' ' . input('preferred_time'));
        $v = (new Validator($_POST))
            ->required('recipient_user_id', 'Teacher or coordinator')
            ->required('subject', 'Subject')->max('subject', 150, 'Subject')
            ->max('reason', 1000, 'Reason')
            ->required('preferred_date', 'Preferred date')->date('preferred_date', 'Preferred date')
            ->required('preferred_time', 'Preferred time')->time('preferred_time', 'Preferred time')
            ->required('meeting_mode', 'Meeting type')->in('meeting_mode', array_keys($modes), 'Meeting type')
            ->check($when === false || $when > time(), 'preferred_date', 'Please choose a date and time in the future.');

        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            try {
                MeetingRepository::create($conn, $parentId, $activeChildId, [
                    'recipient_user_id' => input_int('recipient_user_id'),
                    'subject'           => input('subject'),
                    'reason'            => input('reason'),
                    'preferred_date'    => input('preferred_date'),
                    'preferred_time'    => input('preferred_time'),
                    'meeting_mode'      => input('meeting_mode'),
                ]);
                Flash::success('Meeting request sent. You will be notified when the teacher responds.');
                redirect('parent/meetings.php');
            } catch (RuntimeException $e) {
                $errors['form'] = Db::userMessage($e);
            }
        }
    } else {
        try {
            if ($action === 'cancel') {
                MeetingRepository::cancelByParent($conn, $parentId, input_int('meeting_request_id'));
                Flash::success('Meeting request cancelled.');
            } elseif ($action === 'accept') {
                MeetingRepository::acceptReschedule($conn, $parentId, input_int('meeting_request_id'));
                Flash::success('New time accepted. The meeting is confirmed.');
            } else {
                Flash::error('Unknown action.');
            }
        } catch (RuntimeException $e) {
            Flash::error(Db::userMessage($e));
        }
        redirect('parent/meetings.php?filter=' . urlencode(input('filter', 'open')));
    }
}

/* Staff the parent may ask, one entry per person with all shared courses. */
$staff = [];
foreach (ParentRepository::staffForChild($conn, $activeChildId) as $s) {
    $id = (int) $s['user_id'];
    $staff[$id] = $staff[$id] ?? ['name' => $s['fullname'], 'role' => $s['staff_role'], 'courses' => []];
    if (!in_array($s['course_name'], $staff[$id]['courses'], true)) {
        $staff[$id]['courses'][] = $s['course_name'];
    }
}

$all = MeetingRepository::forParent($conn, $parentId, $activeChildId);
$open = array_filter($all, static fn ($m) => in_array($m['meeting_status'], MeetingRepository::OPEN_STATUSES, true));
$filter = in_array(input('filter'), ['open', 'past', 'all'], true) ? input('filter') : 'open';
$meetings = [
    'open' => $open,
    'past' => array_diff_key($all, $open),
    'all'  => $all,
][$filter];
$proposed = count(array_filter($all, static fn ($m) => $m['meeting_status'] === 'rescheduled'));

$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$hasError = static fn (string $k) => isset($errors[$k]) ? ' has-error' : '';
$isLink = static fn (?string $v) => (bool) preg_match('#^https?://#i', (string) $v);

require '../includes/layout_top.php';
?>
<?php if ($proposed): ?>
    <div class="alert alert-warning">
        <i class="fa-solid fa-clock-rotate-left"></i>
        <span><strong><?= $proposed ?> meeting<?= $proposed === 1 ? '' : 's' ?></strong> need<?= $proposed === 1 ? 's' : '' ?> your answer: the teacher proposed a new time.</span>
    </div>
<?php endif; ?>

<div class="split-layout">
    <section class="card">
        <div class="card-header">
            <div class="tabs mb-0">
                <a class="tab<?= $filter === 'open' ? ' active' : '' ?>" href="?filter=open">Open <span class="count"><?= count($open) ?></span></a>
                <a class="tab<?= $filter === 'past' ? ' active' : '' ?>" href="?filter=past">Past <span class="count"><?= count($all) - count($open) ?></span></a>
                <a class="tab<?= $filter === 'all' ? ' active' : '' ?>" href="?filter=all">All</a>
            </div>
        </div>

        <?php if (!$meetings): ?>
            <div class="empty-state">
                <i class="fa-solid fa-handshake"></i>
                <h3><?= $filter === 'past' ? 'No past meetings' : 'No meeting requests' ?></h3>
                <p>Use the form to request a meeting with one of <?= e($activeChild['fullname']) ?>'s teachers.</p>
            </div>
        <?php else: ?>
            <div class="list">
            <?php foreach ($meetings as $m): ?>
                <?php
                $id = (int) $m['meeting_request_id'];
                $status = $m['meeting_status'];
                $requested = $m['preferred_date'] . ' ' . $m['preferred_time'];
                ?>
                <div class="list-item meeting-item">
                    <div class="flex-1">
                        <div class="meeting-head">
                            <h4><?= e($m['subject']) ?></h4>
                            <?= ($status === 'rescheduled' ? status_badge('proposed', 'New time proposed') : status_badge($status)) ?>
                        </div>
                        <p><i class="fa-solid fa-user-tie"></i> <?= e($m['recipient_name']) ?> · <?= e(role_label($m['recipient_role'])) ?></p>
                        <p>
                            <i class="fa-regular fa-calendar"></i>
                            <?php if (in_array($status, ['confirmed', 'completed'], true) && $m['confirmed_datetime']): ?>
                                <?= $status === 'completed' ? 'Held on' : 'Confirmed for' ?> <strong><?= e(format_datetime($m['confirmed_datetime'])) ?></strong>
                            <?php else: ?>
                                Requested for <strong><?= e(format_datetime($requested)) ?></strong>
                            <?php endif; ?>
                            · <i class="fa-solid <?= $m['meeting_mode'] === 'online' ? 'fa-video' : 'fa-building' ?>"></i> <?= e($modes[$m['meeting_mode']] ?? $m['meeting_mode']) ?>
                        </p>
                        <?php if ($m['location_or_link'] && $status !== 'rescheduled' && !($m['meeting_mode'] === 'online' && $status === 'confirmed' && $isLink($m['location_or_link']))): ?>
                            <p><i class="fa-solid fa-location-dot"></i> <?= e($m['location_or_link']) ?></p>
                        <?php endif; ?>
                        <?php if ($m['reason']): ?><p class="meeting-reason">“<?= e($m['reason']) ?>”</p><?php endif; ?>

                        <?php if ($status === 'rescheduled'): ?>
                            <div class="proposal mt-2">
                                <p class="proposal-title"><i class="fa-solid fa-clock-rotate-left"></i> <?= e($m['recipient_name']) ?> proposed a new time</p>
                                <p class="proposal-time"><?= e(format_datetime($m['confirmed_datetime'])) ?></p>
                                <?php if ($m['location_or_link']): ?><p><i class="fa-solid fa-location-dot"></i> <?= e($m['location_or_link']) ?></p><?php endif; ?>
                                <?php if ($m['response_note']): ?><p><i class="fa-solid fa-reply"></i> <?= e($m['response_note']) ?></p><?php endif; ?>
                            </div>
                        <?php elseif ($m['response_note']): ?>
                            <p class="text-muted"><i class="fa-solid fa-reply"></i> <?= e($m['response_note']) ?></p>
                        <?php endif; ?>

                        <?php if (in_array($status, MeetingRepository::OPEN_STATUSES, true)): ?>
                            <div class="table-actions mt-2">
                                <?php if ($status === 'rescheduled'): ?>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="accept">
                                        <input type="hidden" name="meeting_request_id" value="<?= $id ?>">
                                        <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                        <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-check"></i> Accept new time</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($status === 'confirmed' && $m['meeting_mode'] === 'online' && $isLink($m['location_or_link'])): ?>
                                    <a href="<?= e($m['location_or_link']) ?>" class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-video"></i> Join meeting</a>
                                <?php endif; ?>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="meeting_request_id" value="<?= $id ?>">
                                    <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                    <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Cancel this meeting request? The teacher will be notified."><i class="fa-solid fa-xmark"></i> Cancel request</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                    <small class="text-muted nowrap"><?= e(time_ago($m['requested_at'])) ?></small>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-calendar-plus"></i> Request a meeting</h2></div>
        <div class="card-body">
            <?php if (!$staff): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-user-slash"></i>
                    <h3>No teachers available</h3>
                    <p>Teachers and coordinators appear here once <?= e($activeChild['fullname']) ?> is enrolled in a course with assigned staff.</p>
                </div>
            <?php else: ?>
                <?php if (isset($errors['form'])): ?>
                    <div class="alert alert-danger mb-3"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
                <?php endif; ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="request">
                    <div class="form-field span-2<?= $hasError('recipient_user_id') ?>">
                        <label for="recipient_user_id">Teacher or coordinator <span class="req">*</span></label>
                        <select id="recipient_user_id" name="recipient_user_id" class="form-control" required>
                            <option value="">Choose a staff member</option>
                            <?php foreach ($staff as $sid => $s): ?>
                                <option value="<?= $sid ?>" <?= (int) ($_POST['recipient_user_id'] ?? 0) === $sid ? 'selected' : '' ?>>
                                    <?= e($s['name']) ?> (<?= e($s['role']) ?> · <?= e(implode(', ', $s['courses'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('recipient_user_id') ?>
                    </div>
                    <div class="form-field span-2<?= $hasError('subject') ?>">
                        <label for="subject">Subject <span class="req">*</span></label>
                        <input type="text" id="subject" name="subject" class="form-control" maxlength="150" value="<?= old('subject') ?>" placeholder="e.g. Progress in mathematics" required>
                        <?= $fieldError('subject') ?>
                    </div>
                    <div class="form-field span-2<?= $hasError('reason') ?>">
                        <label for="reason">Reason</label>
                        <textarea id="reason" name="reason" class="form-control" rows="4" maxlength="1000" placeholder="What would you like to discuss?"><?= old('reason') ?></textarea>
                        <?= $fieldError('reason') ?>
                    </div>
                    <div class="form-field<?= $hasError('preferred_date') ?>">
                        <label for="preferred_date">Preferred date <span class="req">*</span></label>
                        <input type="date" id="preferred_date" name="preferred_date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= old('preferred_date') ?>" required>
                        <?= $fieldError('preferred_date') ?>
                    </div>
                    <div class="form-field<?= $hasError('preferred_time') ?>">
                        <label for="preferred_time">Preferred time <span class="req">*</span></label>
                        <input type="time" id="preferred_time" name="preferred_time" class="form-control" value="<?= old('preferred_time') ?>" required>
                        <?= $fieldError('preferred_time') ?>
                    </div>
                    <div class="form-field span-2<?= $hasError('meeting_mode') ?>">
                        <span class="form-label">Meeting type</span>
                        <div class="choice-row">
                            <?php foreach ($modes as $value => $label): ?>
                                <label class="check-row">
                                    <input type="radio" name="meeting_mode" value="<?= e($value) ?>" <?= ($_POST['meeting_mode'] ?? 'in_person') === $value ? 'checked' : '' ?>>
                                    <span><i class="fa-solid <?= $value === 'online' ? 'fa-video' : 'fa-building' ?>"></i> <?= e($label) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?= $fieldError('meeting_mode') ?>
                    </div>
                    <p class="field-hint span-2"><i class="fa-solid fa-circle-info"></i> Choose a time at least one hour from now. The teacher confirms it or proposes another time.</p>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Send request</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
