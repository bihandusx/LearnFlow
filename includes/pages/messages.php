<?php
/**
 * Shared "Messages" page (inbox, sent, compose, read) used by the admin,
 * coordinator, teacher and parent portals. Recipients are limited by
 * MessageRepository::allowedRecipients() for the signed-in role.
 */

$me = (int) Auth::id();
$role = (string) Auth::role();
$self = Portal::currentPath();
$errors = [];

if (is_post()) {
    $v = (new Validator($_POST))
        ->required('receiver_user_id', 'Recipient')
        ->max('subject', 180, 'Subject')
        ->required('content', 'Message')->max('content', 5000, 'Message');
    $receiver = input_int('receiver_user_id');
    if ($receiver && !MessageRepository::canMessage($conn, $me, $role, $receiver)) {
        $v->check(false, 'receiver_user_id', 'You cannot message this person.');
    }

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        MessageRepository::send($conn, $me, $receiver, input('subject'), input('content'));
        Flash::success('Message sent.');
        redirect($self . '?box=sent');
    }
}

$box = in_array(input('box'), ['inbox', 'sent', 'compose'], true) ? input('box') : 'inbox';
if ($errors) {
    $box = 'compose';
}
$open = input_int('id') ? MessageRepository::open($conn, $me, input_int('id')) : null;
$messages = in_array($box, ['inbox', 'sent'], true) && !$open ? MessageRepository::box($conn, $me, $box) : [];
$unread = MessageRepository::unreadCount($conn, $me);
$recipients = $box === 'compose' ? MessageRepository::allowedRecipients($conn, $me, $role) : [];
$replyTo = input_int('to');

$pageTitle = 'Messages';
$pageSubtitle = $unread ? "$unread unread message" . ($unread === 1 ? '' : 's') : 'Private messages';
require BASE_PATH . '/includes/partials/layout_top.php';
?>
<section class="card">
    <div class="card-header">
        <div class="tabs">
            <a class="tab<?= $box === 'inbox' && !$open ? ' active' : '' ?>" href="?box=inbox">Inbox <span class="count"><?= $unread ?></span></a>
            <a class="tab<?= $box === 'sent' && !$open ? ' active' : '' ?>" href="?box=sent">Sent</a>
        </div>
        <a class="btn btn-primary btn-sm" href="?box=compose"><i class="fa-solid fa-pen-to-square"></i> New message</a>
    </div>

    <?php if ($open): ?>
        <?php $incoming = (int) $open['receiver_user_id'] === $me; ?>
        <div class="card-body">
            <a href="?box=<?= $incoming ? 'inbox' : 'sent' ?>" class="btn btn-ghost btn-sm mb-2"><i class="fa-solid fa-arrow-left"></i> Back</a>
            <h3><?= e($open['subject'] ?: '(no subject)') ?></h3>
            <p class="text-muted mb-2">
                <?= $incoming ? 'From' : 'To' ?>
                <strong><?= e($incoming ? $open['sender_name'] : $open['receiver_name']) ?></strong>
                (<?= e(role_label($incoming ? $open['sender_role'] : $open['receiver_role'])) ?>) · <?= e(format_datetime($open['sent_at'])) ?>
            </p>
            <div class="message-body"><?= nl2br(e($open['content'])) ?></div>
            <?php if ($incoming && MessageRepository::canMessage($conn, $me, $role, (int) $open['sender_user_id'])): ?>
                <a class="btn btn-secondary btn-sm mt-2" href="?box=compose&to=<?= (int) $open['sender_user_id'] ?>&subject=<?= urlencode('Re: ' . ($open['subject'] ?? '')) ?>"><i class="fa-solid fa-reply"></i> Reply</a>
            <?php endif; ?>
        </div>

    <?php elseif ($box === 'compose'): ?>
        <div class="card-body">
            <?php if (!$recipients): ?>
                <div class="empty-state"><i class="fa-solid fa-user-slash"></i><h3>No one to message yet</h3><p>Recipients appear once you are linked to courses or students.</p></div>
            <?php else: ?>
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <div class="form-field<?= isset($errors['receiver_user_id']) ? ' has-error' : '' ?>">
                        <label for="receiver_user_id">To</label>
                        <select id="receiver_user_id" name="receiver_user_id" class="form-control" required>
                            <option value="">Choose a recipient</option>
                            <?php $currentRole = null; foreach ($recipients as $r): ?>
                                <?php if ($r['role'] !== $currentRole): ?>
                                    <?php if ($currentRole !== null): ?></optgroup><?php endif; ?>
                                    <optgroup label="<?= e(role_label($r['role'])) ?>s">
                                    <?php $currentRole = $r['role']; ?>
                                <?php endif; ?>
                                <option value="<?= (int) $r['user_id'] ?>" <?= ((int) ($_POST['receiver_user_id'] ?? $replyTo)) === (int) $r['user_id'] ? 'selected' : '' ?>><?= e($r['fullname']) ?></option>
                            <?php endforeach; ?>
                            </optgroup>
                        </select>
                        <?php if (isset($errors['receiver_user_id'])): ?><div class="field-error"><?= e($errors['receiver_user_id']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field<?= isset($errors['subject']) ? ' has-error' : '' ?>">
                        <label for="subject">Subject</label>
                        <input type="text" id="subject" name="subject" class="form-control" maxlength="180" value="<?= e($_POST['subject'] ?? input('subject')) ?>">
                    </div>
                    <div class="form-field<?= isset($errors['content']) ? ' has-error' : '' ?>">
                        <label for="content">Message</label>
                        <textarea id="content" name="content" class="form-control" rows="6" maxlength="5000" required><?= old('content') ?></textarea>
                        <?php if (isset($errors['content'])): ?><div class="field-error"><?= e($errors['content']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-actions">
                        <a href="?box=inbox" class="btn btn-ghost">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Send</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>

    <?php elseif (!$messages): ?>
        <div class="empty-state"><i class="fa-solid fa-envelope-open"></i><h3><?= $box === 'sent' ? 'No sent messages' : 'Your inbox is empty' ?></h3></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($messages as $m): ?>
                <a class="list-item list-link<?= $box === 'inbox' && !$m['is_read'] ? ' unread' : '' ?>" href="?id=<?= (int) $m['message_id'] ?>">
                    <div class="list-item-main">
                        <span class="avatar sm"><?= e(initials($m['other_name'])) ?></span>
                        <div class="flex-1">
                            <h4><?= e($m['subject'] ?: '(no subject)') ?></h4>
                            <p><?= $box === 'sent' ? 'To' : 'From' ?> <?= e($m['other_name']) ?> · <?= e(role_label($m['other_role'])) ?> — <?= e(mb_strimwidth($m['content'], 0, 90, '…')) ?></p>
                        </div>
                    </div>
                    <small class="text-muted"><?= e(time_ago($m['sent_at'])) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require BASE_PATH . '/includes/partials/layout_bottom.php'; ?>
