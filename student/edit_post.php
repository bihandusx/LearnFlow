<?php
/**
 * Edit one of the student's own discussion posts (open forum, Active enrolment).
 */
require __DIR__ . '/includes/bootstrap.php';

$userId = (int) Auth::id();
$postId = input_int('id');

$post = Db::one($conn, "
    SELECT dp.post_id, dp.forum_id, dp.title, dp.content,
           df.title AS forum_title, df.status AS forum_status, b.batch_name, c.course_name
      FROM discussion_posts dp
      JOIN discussion_forums df ON df.forum_id = dp.forum_id
      JOIN batches b ON b.batch_id = df.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
     WHERE dp.post_id = ? AND dp.user_id = ? AND e.enrollment_status = 'Active'
     LIMIT 1", [$userId, $postId, $userId]);

if (!$post) {
    Flash::error('That post cannot be edited.');
    redirect('student/discussions.php');
}

$forumUrl = url('student/discussion_details.php', ['id' => (int) $post['forum_id']]);
if ($post['forum_status'] !== 'open') {
    Flash::warning('This forum is closed; posts can no longer be edited.');
    redirect($forumUrl);
}

$errors = [];
if (is_post()) {
    $v = (new Validator($_POST))
        ->required('post_title', 'Post title')->max('post_title', 180, 'Post title')
        ->required('post_content', 'Message');
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        try {
            Db::exec($conn, "
                UPDATE discussion_posts dp
                  JOIN discussion_forums df ON df.forum_id = dp.forum_id
                  JOIN enrollments e ON e.batch_id = df.batch_id AND e.student_id = ?
                   SET dp.title = ?, dp.content = ?
                 WHERE dp.post_id = ? AND dp.user_id = ?
                   AND df.status = 'open' AND e.enrollment_status = 'Active'",
                [$userId, input('post_title'), input('post_content'), $postId, $userId]);
            Flash::success('Discussion post updated.');
            redirect($forumUrl . '#post-' . $postId);
        } catch (Throwable $ex) {
            $errors['form'] = Db::friendlyError($ex, 'Unable to update the discussion post.');
        }
    }
}

$pageTitle = 'Edit Post';
$pageSubtitle = $post['forum_title'] . ' · ' . $post['course_name'];
require '../includes/layout_top.php';
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-pen"></i> Your post</h2>
        <span class="text-muted text-sm"><?= e($post['batch_name']) ?></span>
    </div>
    <div class="card-body">
        <form method="post" class="form-grid cols-1" novalidate>
            <?= Csrf::field() ?>
            <div class="form-field<?= isset($errors['post_title']) ? ' has-error' : '' ?>">
                <label for="post_title">Title</label>
                <input type="text" id="post_title" name="post_title" class="form-control" maxlength="180" value="<?= old('post_title', $post['title']) ?>" required>
                <?php if (isset($errors['post_title'])): ?><div class="field-error"><?= e($errors['post_title']) ?></div><?php endif; ?>
            </div>
            <div class="form-field<?= isset($errors['post_content']) ? ' has-error' : '' ?>">
                <label for="post_content">Message</label>
                <textarea id="post_content" name="post_content" class="form-control" rows="8" required><?= old('post_content', $post['content']) ?></textarea>
                <?php if (isset($errors['post_content'])): ?><div class="field-error"><?= e($errors['post_content']) ?></div><?php endif; ?>
            </div>
            <div class="form-actions">
                <a href="<?= e($forumUrl) ?>" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
            </div>
        </form>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
