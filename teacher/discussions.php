<?php
/**
 * Discussions (teacher).
 *
 * Discussion forums belong to a batch (discussion_forums.batch_id). For the
 * batches they teach, teachers can open a forum, read every post and reply,
 * start a post, reply to students, close / reopen a forum and moderate by
 * deleting inappropriate posts or replies (the author is notified and the
 * action is written to the audit log). Posting into a closed forum is
 * rejected by the database triggers.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$errors = [];

$forum = null;
if (input_int('forum')) {
    $forum = TeacherRepository::forum($conn, $me, input_int('forum'));
    if (!$forum) {
        abort(404, 'This forum does not exist or belongs to a batch you do not teach.');
    }
}

if (is_post()) {
    $action = input('action');
    $back = $forum ? 'teacher/discussions.php?forum=' . (int) $forum['forum_id'] : 'teacher/discussions.php';

    try {
        switch ($action) {
            case 'create_forum':
                $v = (new Validator($_POST))
                    ->required('batch_id', 'Batch')
                    ->required('title', 'Title')->max('title', 180, 'Title')
                    ->max('description', 2000, 'Description');
                $v->check(input('batch_id') === '' || TeacherRepository::ownsBatch($conn, $me, input_int('batch_id')), 'batch_id', 'Choose one of your batches.');
                if ($v->fails()) {
                    $errors = $v->errors();
                    break;
                }
                $id = Db::insert($conn, "INSERT INTO discussion_forums (batch_id, title, description, status) VALUES (?, ?, ?, 'open')", [input_int('batch_id'), input('title'), input('description') ?: null]);
                TeacherRepository::notifyBatch($conn, input_int('batch_id'), 'New discussion forum', Auth::name() . ' opened "' . input('title') . '".', 'student/discussion_details.php?id=' . $id);
                AuditLog::record($conn, 'forum_created', 'discussion_forum', $id, 'Opened forum "' . input('title') . '"');
                Flash::success('Forum created.');
                redirect('teacher/discussions.php?forum=' . $id);

            case 'toggle_forum':
                if (!$forum) {
                    throw new RuntimeException('Forum not found.');
                }
                $newStatus = $forum['status'] === 'open' ? 'closed' : 'open';
                Db::exec($conn, 'UPDATE discussion_forums SET status = ? WHERE forum_id = ?', [$newStatus, (int) $forum['forum_id']]);
                AuditLog::record($conn, 'forum_' . $newStatus, 'discussion_forum', (int) $forum['forum_id'], ucfirst($newStatus) . ' forum "' . $forum['title'] . '"');
                Flash::success($newStatus === 'open' ? 'Forum reopened.' : 'Forum closed. Students can still read it but cannot post.');
                redirect($back);

            case 'new_post':
                if (!$forum) {
                    throw new RuntimeException('Forum not found.');
                }
                $v = (new Validator($_POST))
                    ->required('title', 'Title')->max('title', 180, 'Title')
                    ->required('content', 'Message')->max('content', 10000, 'Message');
                if ($v->fails()) {
                    $errors = $v->errors();
                    break;
                }
                $id = Db::insert($conn, 'INSERT INTO discussion_posts (forum_id, user_id, title, content) VALUES (?, ?, ?, ?)', [(int) $forum['forum_id'], $me, input('title'), input('content')]);
                Flash::success('Post published.');
                redirect($back . '#post-' . $id);

            case 'reply':
                $post = TeacherRepository::post($conn, $me, input_int('post_id'));
                if (!$post) {
                    throw new RuntimeException('Post not found.');
                }
                $content = input('content');
                if ($content === '' || mb_strlen($content) > 5000) {
                    throw new RuntimeException('Write a reply of up to 5000 characters.');
                }
                Db::insert($conn, 'INSERT INTO discussion_replies (post_id, user_id, content) VALUES (?, ?, ?)', [(int) $post['post_id'], $me, $content]);
                if ((int) $post['user_id'] !== $me) {
                    Notifier::send($conn, (int) $post['user_id'], 'Your teacher replied', Auth::name() . ' replied to "' . $post['title'] . '".', 'student/discussion_details.php?id=' . (int) $post['forum_id']);
                }
                Flash::success('Reply posted.');
                redirect($back . '#post-' . (int) $post['post_id']);

            case 'delete_post':
                $post = TeacherRepository::post($conn, $me, input_int('post_id'));
                if (!$post) {
                    throw new RuntimeException('Post not found.');
                }
                Db::exec($conn, 'DELETE FROM discussion_posts WHERE post_id = ?', [(int) $post['post_id']]);
                if ((int) $post['user_id'] !== $me) {
                    Notifier::send($conn, (int) $post['user_id'], 'Post removed', 'Your post "' . $post['title'] . '" was removed by ' . Auth::name() . ' because it did not follow the discussion guidelines.');
                }
                AuditLog::record($conn, 'discussion_post_deleted', 'discussion_post', (int) $post['post_id'], 'Removed post "' . $post['title'] . '" by user #' . $post['user_id']);
                Flash::success('Post deleted together with its replies.');
                redirect($back);

            case 'delete_reply':
                $reply = TeacherRepository::reply($conn, $me, input_int('reply_id'));
                if (!$reply) {
                    throw new RuntimeException('Reply not found.');
                }
                Db::exec($conn, 'DELETE FROM discussion_replies WHERE reply_id = ?', [(int) $reply['reply_id']]);
                if ((int) $reply['user_id'] !== $me) {
                    Notifier::send($conn, (int) $reply['user_id'], 'Reply removed', 'One of your replies was removed by ' . Auth::name() . ' because it did not follow the discussion guidelines.');
                }
                AuditLog::record($conn, 'discussion_reply_deleted', 'discussion_reply', (int) $reply['reply_id'], 'Removed reply by user #' . $reply['user_id']);
                Flash::success('Reply deleted.');
                redirect($back . '#post-' . (int) $reply['post_id']);

            default:
                redirect($back);
        }
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
        redirect($back);
    } catch (Throwable $e) {
        $errors['form'] = Db::friendlyError($e);
    }
}

$batches = TeacherRepository::batches($conn, $me, false);
$posts = $repliesByPost = [];
if ($forum) {
    $posts = Db::all(
        $conn,
        'SELECT p.*, u.fullname, u.role FROM discussion_posts p JOIN user_accounts u ON u.user_id = p.user_id
          WHERE p.forum_id = ? ORDER BY p.created_at DESC',
        [(int) $forum['forum_id']]
    );
    foreach (Db::all(
        $conn,
        'SELECT r.*, u.fullname, u.role FROM discussion_replies r
           JOIN discussion_posts p ON p.post_id = r.post_id
           JOIN user_accounts u ON u.user_id = r.user_id
          WHERE p.forum_id = ? ORDER BY r.created_at',
        [(int) $forum['forum_id']]
    ) as $r) {
        $repliesByPost[(int) $r['post_id']][] = $r;
    }
} else {
    $forums = Db::all(
        $conn,
        'SELECT f.*, b.batch_name, c.course_code, c.course_name,
                (SELECT COUNT(*) FROM discussion_posts p WHERE p.forum_id = f.forum_id) AS post_count,
                (SELECT COUNT(*) FROM discussion_replies r JOIN discussion_posts p ON p.post_id = r.post_id WHERE p.forum_id = f.forum_id) AS reply_count,
                GREATEST(f.created_at,
                    COALESCE((SELECT MAX(p.created_at) FROM discussion_posts p WHERE p.forum_id = f.forum_id), f.created_at),
                    COALESCE((SELECT MAX(r.created_at) FROM discussion_replies r JOIN discussion_posts p ON p.post_id = r.post_id WHERE p.forum_id = f.forum_id), f.created_at)) AS last_activity
           FROM discussion_forums f
           JOIN batch_teachers bt ON bt.batch_id = f.batch_id AND bt.teacher_id = ?
           JOIN batches b ON b.batch_id = f.batch_id
           JOIN courses c ON c.course_id = b.course_id
          ORDER BY last_activity DESC',
        [$me]
    );
}
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$roleBadge = static fn (string $role) => $role === 'Student' ? '' : status_badge('info', role_label($role));

$pageTitle = $forum ? $forum['title'] : 'Discussions';
$pageSubtitle = $forum ? $forum['course_code'] . ' · ' . $forum['batch_name'] : 'Discussion forums of your batches';
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<?php if ($forum): ?>
    <div class="toolbar">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/discussions.php')) ?>"><i class="fa-solid fa-arrow-left"></i> All forums</a>
        <form method="post" class="action-group">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="toggle_forum">
            <?= status_badge($forum['status']) ?>
            <button type="submit" class="btn btn-ghost btn-sm" <?= $forum['status'] === 'open' ? 'data-confirm="Close this forum? Students will no longer be able to post."' : '' ?>>
                <i class="fa-solid <?= $forum['status'] === 'open' ? 'fa-lock' : 'fa-lock-open' ?>"></i> <?= $forum['status'] === 'open' ? 'Close forum' : 'Reopen forum' ?>
            </button>
        </form>
    </div>
    <?php if ($forum['description']): ?><p class="text-muted mb-2"><?= e($forum['description']) ?></p><?php endif; ?>

    <?php if ($forum['status'] === 'open'): ?>
        <details class="disclosure card mb-3"<?= $errors ? ' open' : '' ?>>
            <summary><i class="fa-solid fa-pen-to-square"></i> Start a new post</summary>
            <div class="disclosure-body">
                <form method="post" class="form-grid cols-1" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="new_post">
                    <div class="form-field<?= isset($errors['title']) ? ' has-error' : '' ?>">
                        <label for="title">Title</label>
                        <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= old('title') ?>" required>
                        <?= $fieldError('title') ?>
                    </div>
                    <div class="form-field<?= isset($errors['content']) ? ' has-error' : '' ?>">
                        <label for="content">Message</label>
                        <textarea id="content" name="content" class="form-control" rows="4" maxlength="10000" required><?= old('content') ?></textarea>
                        <?= $fieldError('content') ?>
                    </div>
                    <div class="form-actions"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Post</button></div>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <?php if (!$posts): ?>
        <section class="card"><div class="empty-state"><i class="fa-solid fa-comments"></i><h3>No posts yet</h3><p>Start the conversation with a question or tip for your students.</p></div></section>
    <?php endif; ?>
    <?php foreach ($posts as $p): ?>
        <?php $pid = (int) $p['post_id']; ?>
        <article class="card mb-2 discussion-post" id="post-<?= $pid ?>">
            <div class="card-body">
                <div class="discussion-head">
                    <span class="avatar avatar-sm"><?= e(initials($p['fullname'])) ?></span>
                    <div class="flex-1">
                        <h3><?= e($p['title']) ?></h3>
                        <p class="text-xs text-muted"><?= e((int) $p['user_id'] === $me ? 'You' : $p['fullname']) ?> <?= $roleBadge($p['role']) ?> · <?= e(time_ago($p['created_at'])) ?></p>
                    </div>
                    <form method="post">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="delete_post">
                        <input type="hidden" name="post_id" value="<?= $pid ?>">
                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete this post and all its replies? The author will be notified." title="Delete post"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </div>
                <div class="discussion-content"><?= nl2br(e($p['content'])) ?></div>

                <?php if (!empty($repliesByPost[$pid])): ?>
                    <div class="discussion-replies">
                        <?php foreach ($repliesByPost[$pid] as $r): ?>
                            <div class="discussion-reply">
                                <span class="avatar avatar-sm"><?= e(initials($r['fullname'])) ?></span>
                                <div class="flex-1">
                                    <p class="text-xs text-muted"><strong><?= e((int) $r['user_id'] === $me ? 'You' : $r['fullname']) ?></strong> <?= $roleBadge($r['role']) ?> · <?= e(time_ago($r['created_at'])) ?></p>
                                    <div><?= nl2br(e($r['content'])) ?></div>
                                </div>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="delete_reply">
                                    <input type="hidden" name="reply_id" value="<?= (int) $r['reply_id'] ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Delete this reply? The author will be notified." title="Delete reply"><i class="fa-solid fa-xmark"></i></button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($forum['status'] === 'open'): ?>
                    <form method="post" class="discussion-reply-form">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="reply">
                        <input type="hidden" name="post_id" value="<?= $pid ?>">
                        <input type="text" name="content" class="form-control" maxlength="5000" placeholder="Write a reply…" aria-label="Reply" required>
                        <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-reply"></i> Reply</button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>

<?php else: ?>
    <div class="grid-2 teacher-split">
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-comments"></i> Forums</h2></div>
            <?php if (!$forums): ?>
                <div class="empty-state"><i class="fa-solid fa-comments"></i><h3>No forums yet</h3><p>Open a forum so students of your batch can ask questions.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($forums as $fm): ?>
                        <a class="list-item list-link" href="<?= e(url('teacher/discussions.php', ['forum' => (int) $fm['forum_id']])) ?>">
                            <div class="list-item-main">
                                <span class="stat-icon tone-info"><i class="fa-solid fa-comments"></i></span>
                                <div>
                                    <h4><?= e($fm['title']) ?></h4>
                                    <p><?= e($fm['course_code'] . ' · ' . $fm['batch_name']) ?> · <?= (int) $fm['post_count'] ?> posts · <?= (int) $fm['reply_count'] ?> replies</p>
                                </div>
                            </div>
                            <div class="text-right">
                                <?= status_badge($fm['status']) ?>
                                <div class="text-xs text-muted"><?= e(time_ago($fm['last_activity'])) ?></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-plus"></i> Open a forum</h2></div>
            <div class="card-body">
                <?php if (!$batches): ?>
                    <p class="text-muted">You need to be assigned to a batch to open a forum.</p>
                <?php else: ?>
                    <form method="post" class="form-grid cols-1" novalidate>
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="create_forum">
                        <div class="form-field<?= isset($errors['batch_id']) ? ' has-error' : '' ?>">
                            <label for="batch_id">Batch</label>
                            <select id="batch_id" name="batch_id" class="form-control" required>
                                <option value="">Choose a batch</option>
                                <?php foreach ($batches as $b): ?>
                                    <option value="<?= (int) $b['batch_id'] ?>" <?= (int) ($_POST['batch_id'] ?? 0) === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $fieldError('batch_id') ?>
                        </div>
                        <div class="form-field<?= isset($errors['title']) ? ' has-error' : '' ?>">
                            <label for="title">Title</label>
                            <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= old('title') ?>" placeholder="e.g. Week 4 questions" required>
                            <?= $fieldError('title') ?>
                        </div>
                        <div class="form-field<?= isset($errors['description']) ? ' has-error' : '' ?>">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" class="form-control" rows="3" maxlength="2000"><?= old('description') ?></textarea>
                            <?= $fieldError('description') ?>
                        </div>
                        <div class="form-actions"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Open forum</button></div>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </div>
<?php endif; ?>
<?php require '../includes/layout_bottom.php'; ?>
