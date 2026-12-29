<?php
/**
 * Discussion forum (student).
 *   GET  ?id={forum_id}  posts and replies of one forum of the student's batch
 *   POST create_post / create_reply (only while the forum is open and the
 *        enrolment is Active; the DB triggers enforce the same rule).
 * Students may edit/delete only their own posts and replies.
 */
require __DIR__ . '/includes/bootstrap.php';

$userId = (int) Auth::id();
$forumId = input_int('id');

$forum = Db::one($conn, "
    SELECT df.forum_id, df.title, df.description, df.created_at, df.status,
           b.batch_id, b.batch_name, c.course_id, c.course_name, e.enrollment_status
      FROM discussion_forums df
      JOIN batches b ON b.batch_id = df.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id
     WHERE df.forum_id = ? AND e.student_id = ?
       AND e.enrollment_status IN ('Active','Completed')
     LIMIT 1", [$forumId, $userId]);

if (!$forum) {
    Flash::error('That forum is not available.');
    redirect('student/discussions.php');
}

$selfUrl = url('student/discussion_details.php', ['id' => $forumId]);
$canParticipate = $forum['status'] === 'open' && $forum['enrollment_status'] === 'Active';
$errors = [];

if (is_post()) {
    if (!$canParticipate) {
        Flash::error('This forum is read-only. New posts and replies are not allowed.');
        redirect($selfUrl);
    }

    try {
        if (isset($_POST['create_post'])) {
            $v = (new Validator($_POST))
                ->required('post_title', 'Post title')->max('post_title', 180, 'Post title')
                ->required('post_content', 'Message');
            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                Db::insert($conn, 'INSERT INTO discussion_posts (forum_id, user_id, title, content) VALUES (?, ?, ?, ?)',
                    [$forumId, $userId, input('post_title'), input('post_content')]);
                Flash::success('Discussion post added.');
                redirect($selfUrl);
            }
        } elseif (isset($_POST['create_reply'])) {
            $postId = input_int('post_id');
            $content = input('reply_content');
            $validPost = (bool) Db::value($conn, 'SELECT COUNT(*) FROM discussion_posts WHERE post_id = ? AND forum_id = ?', [$postId, $forumId]);
            if (!$validPost) {
                Flash::error('The selected discussion post is invalid.');
            } elseif ($content === '') {
                Flash::error('Please enter a reply.');
            } else {
                Db::insert($conn, 'INSERT INTO discussion_replies (post_id, user_id, content) VALUES (?, ?, ?)', [$postId, $userId, $content]);
                Flash::success('Reply added.');
            }
            redirect($selfUrl . '#post-' . $postId);
        }
    } catch (Throwable $ex) {
        Flash::error(Db::friendlyError($ex, 'The discussion operation could not be completed. Please try again.'));
        redirect($selfUrl);
    }
}

$posts = Db::all($conn, "
    SELECT dp.post_id, dp.title, dp.content, dp.created_at, dp.updated_at, dp.user_id,
           ua.fullname AS author_name, ua.role AS author_role
      FROM discussion_posts dp
      JOIN user_accounts ua ON ua.user_id = dp.user_id
     WHERE dp.forum_id = ?
     ORDER BY dp.created_at DESC", [$forumId]);

$allReplies = Db::all($conn, "
    SELECT dr.reply_id, dr.post_id, dr.content, dr.created_at, dr.updated_at, dr.user_id,
           ua.fullname AS author_name, ua.role AS author_role
      FROM discussion_replies dr
      JOIN discussion_posts dp ON dp.post_id = dr.post_id
      JOIN user_accounts ua ON ua.user_id = dr.user_id
     WHERE dp.forum_id = ?
     ORDER BY dr.created_at ASC", [$forumId]);

$repliesByPost = [];
foreach ($allReplies as $reply) {
    $repliesByPost[(int) $reply['post_id']][] = $reply;
}

$edited = static fn (array $row): bool => $row['updated_at'] && strtotime($row['updated_at']) > strtotime($row['created_at']) + 1;

$pageTitle = $forum['title'];
$pageSubtitle = $forum['course_name'] . ' · ' . $forum['batch_name'];
require '../includes/layout_top.php';
?>
<div class="page-actions">
    <a href="<?= e(url('student/discussions.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> All forums</a>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-comments"></i> About this forum</h2>
        <?= status_badge($forum['status']) ?>
    </div>
    <div class="card-body">
        <p><?= nl2br(e($forum['description'] ?: 'No description has been added for this forum.')) ?></p>
        <div class="meta-row mt-1">
            <span><i class="fa-solid fa-message"></i> <?= count($posts) ?> posts</span>
            <span><i class="fa-solid fa-reply"></i> <?= count($allReplies) ?> replies</span>
            <span><i class="fa-solid fa-calendar"></i> Created <?= e(format_date($forum['created_at'])) ?></span>
        </div>
        <?php if (!$canParticipate): ?>
            <div class="alert alert-info mt-2">
                <i class="fa-solid fa-lock"></i>
                <span>This forum is read-only<?= $forum['status'] !== 'open' ? ' because it is ' . e($forum['status']) : ' because your enrolment is not active' ?>.</span>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($canParticipate): ?>
<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-pen-to-square"></i> Start a new post</h2></div>
    <div class="card-body">
        <form method="post" class="form-grid cols-1" novalidate>
            <?= Csrf::field() ?>
            <div class="form-field<?= isset($errors['post_title']) ? ' has-error' : '' ?>">
                <label for="post_title">Title</label>
                <input type="text" id="post_title" name="post_title" class="form-control" maxlength="180" value="<?= old('post_title') ?>" required>
                <?php if (isset($errors['post_title'])): ?><div class="field-error"><?= e($errors['post_title']) ?></div><?php endif; ?>
            </div>
            <div class="form-field<?= isset($errors['post_content']) ? ' has-error' : '' ?>">
                <label for="post_content">Message</label>
                <textarea id="post_content" name="post_content" class="form-control" rows="4" required><?= old('post_content') ?></textarea>
                <?php if (isset($errors['post_content'])): ?><div class="field-error"><?= e($errors['post_content']) ?></div><?php endif; ?>
            </div>
            <div class="form-actions">
                <button type="submit" name="create_post" value="1" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Publish post</button>
            </div>
        </form>
    </div>
</section>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-list"></i> Posts</h2></div>
    <?php if (!$posts): ?>
        <div class="empty-state">
            <i class="fa-solid fa-message"></i>
            <h3>No posts yet</h3>
            <p><?= $canParticipate ? 'Be the first to start a discussion.' : 'Nothing has been posted in this forum.' ?></p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($posts as $post): ?>
                <?php $isMine = (int) $post['user_id'] === $userId; $replies = $repliesByPost[(int) $post['post_id']] ?? []; ?>
                <article class="list-item discussion-post" id="post-<?= (int) $post['post_id'] ?>">
                    <div class="flex-1">
                        <div class="discussion-head">
                            <div class="list-item-main">
                                <span class="avatar"><?= e(initials($post['author_name'])) ?></span>
                                <div>
                                    <h4><?= e($post['title']) ?></h4>
                                    <p class="text-xs">
                                        <?= e($post['author_name']) ?> · <?= e(role_label($post['author_role'])) ?> · <?= e(time_ago($post['created_at'])) ?>
                                        <?= $edited($post) ? ' · edited' : '' ?>
                                    </p>
                                </div>
                            </div>
                            <?php if ($isMine && $canParticipate): ?>
                                <div class="table-actions">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('student/edit_post.php', ['id' => (int) $post['post_id']])) ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                                    <form method="post" action="<?= e(url('student/delete_post.php')) ?>" data-confirm="Delete this post and all its replies?">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="post_id" value="<?= (int) $post['post_id'] ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm"><i class="fa-solid fa-trash"></i> Delete</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="discussion-body"><?= nl2br(e($post['content'])) ?></div>

                        <div class="discussion-replies">
                            <?php foreach ($replies as $reply): ?>
                                <?php $replyMine = (int) $reply['user_id'] === $userId; ?>
                                <div class="discussion-reply">
                                    <span class="avatar avatar-sm"><?= e(initials($reply['author_name'])) ?></span>
                                    <div class="flex-1">
                                        <div class="discussion-head">
                                            <p class="text-xs">
                                                <strong><?= e($reply['author_name']) ?></strong> · <?= e(role_label($reply['author_role'])) ?> · <?= e(time_ago($reply['created_at'])) ?>
                                                <?= $edited($reply) ? ' · edited' : '' ?>
                                            </p>
                                            <?php if ($replyMine && $canParticipate): ?>
                                                <div class="table-actions">
                                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('student/edit_reply.php', ['id' => (int) $reply['reply_id']])) ?>" title="Edit reply"><i class="fa-solid fa-pen"></i></a>
                                                    <form method="post" action="<?= e(url('student/delete_reply.php')) ?>" data-confirm="Delete this reply?">
                                                        <?= Csrf::field() ?>
                                                        <input type="hidden" name="reply_id" value="<?= (int) $reply['reply_id'] ?>">
                                                        <button type="submit" class="btn btn-danger-soft btn-sm" title="Delete reply"><i class="fa-solid fa-trash"></i></button>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-sm"><?= nl2br(e($reply['content'])) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <?php if ($canParticipate): ?>
                                <form method="post" class="reply-form">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="post_id" value="<?= (int) $post['post_id'] ?>">
                                    <label class="sr-only" for="reply-<?= (int) $post['post_id'] ?>">Reply</label>
                                    <textarea id="reply-<?= (int) $post['post_id'] ?>" name="reply_content" class="form-control" rows="2" placeholder="Write a reply…" required></textarea>
                                    <button type="submit" name="create_reply" value="1" class="btn btn-secondary btn-sm"><i class="fa-solid fa-reply"></i> Reply</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
