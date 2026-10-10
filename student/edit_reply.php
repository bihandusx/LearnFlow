<?php
/**
 * Edit one of the student's own discussion replies (open forum, Active enrolment).
 */
require __DIR__ . '/includes/bootstrap.php';

$userId = (int) Auth::id();
$replyId = input_int('id');

$reply = Db::one($conn, "
    SELECT dr.reply_id, dr.post_id, dr.content, dp.title AS post_title, dp.forum_id,
           df.title AS forum_title, df.status AS forum_status, b.batch_name, c.course_name
      FROM discussion_replies dr
      JOIN discussion_posts dp ON dp.post_id = dr.post_id
      JOIN discussion_forums df ON df.forum_id = dp.forum_id
      JOIN batches b ON b.batch_id = df.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
     WHERE dr.reply_id = ? AND dr.user_id = ? AND e.enrollment_status = 'Active'
     LIMIT 1", [$userId, $replyId, $userId]);

if (!$reply) {
    Flash::error('That reply cannot be edited.');
    redirect('student/discussions.php');
}

$forumUrl = url('student/discussion_details.php', ['id' => (int) $reply['forum_id']]);
if ($reply['forum_status'] !== 'open') {
    Flash::warning('This forum is closed; replies can no longer be edited.');
    redirect($forumUrl);
}

$errors = [];
if (is_post()) {
    $v = (new Validator($_POST))->required('reply_content', 'Reply');
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            Db::exec($conn, "
                UPDATE discussion_replies dr
                  JOIN discussion_posts dp ON dp.post_id = dr.post_id
                  JOIN discussion_forums df ON df.forum_id = dp.forum_id
                  JOIN enrollments e ON e.batch_id = df.batch_id AND e.student_id = ?
                   SET dr.content = ?
                 WHERE dr.reply_id = ? AND dr.user_id = ?
                   AND df.status = 'open' AND e.enrollment_status = 'Active'",
                [$userId, input('reply_content'), $replyId, $userId]);
            Flash::success('Reply updated.');
            redirect($forumUrl . '#post-' . (int) $reply['post_id']);
        } catch (Throwable $ex) {
            $errors['form'] = Db::friendlyError($ex, 'Unable to update your reply.');
        }
    }
}

$pageTitle = 'Edit Reply';
$pageSubtitle = $reply['forum_title'] . ' · ' . $reply['course_name'];
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-reply"></i> Your reply</h2>
        <span class="text-muted text-sm">On: <?= e($reply['post_title']) ?></span>
    </div>
    <div class="card-body">
        <form method="post" class="form-grid cols-1" novalidate>
            <?= Csrf::field() ?>
            <div class="form-field<?= isset($errors['reply_content']) ? ' has-error' : '' ?>">
                <label for="reply_content">Reply</label>
                <textarea id="reply_content" name="reply_content" class="form-control" rows="6" required><?= old('reply_content', $reply['content']) ?></textarea>
                <?php if (isset($errors['reply_content'])): ?><div class="field-error"><?= e($errors['reply_content']) ?></div><?php endif; ?>
            </div>
            <div class="form-actions">
                <a href="<?= e($forumUrl) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save reply</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
