<?php
/**
 * Delete one of the student's own discussion posts (POST only).
 * Replies are removed by ON DELETE CASCADE.
 */
require __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    abort(405, 'Posts can only be deleted from the discussion page.');
}

$userId = (int) Auth::id();
$postId = input_int('post_id');

$forumId = (int) Db::value($conn, "
    SELECT dp.forum_id
      FROM discussion_posts dp
      JOIN discussion_forums df ON df.forum_id = dp.forum_id
      JOIN enrollments e ON e.batch_id = df.batch_id AND e.student_id = ?
     WHERE dp.post_id = ? AND dp.user_id = ?
       AND df.status = 'open'
       AND e.enrollment_status = 'Active'
     LIMIT 1", [$userId, $postId, $userId]);

if ($forumId <= 0) {
    Flash::error('That post cannot be deleted.');
    redirect('student/discussions.php');
}

try {
    $deleted = Db::exec($conn, 'DELETE FROM discussion_posts WHERE post_id = ? AND user_id = ?', [$postId, $userId]) === 1;
    $deleted ? Flash::success('Discussion post deleted.') : Flash::error('The discussion post could not be deleted.');
} catch (Throwable $ex) {
    Flash::error(Db::friendlyError($ex, 'Unable to delete the discussion post.'));
}

redirect(url('student/discussion_details.php', ['id' => $forumId]));
