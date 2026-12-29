<?php
/**
 * Delete one of the student's own discussion replies (POST only).
 */
require __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    abort(405, 'Replies can only be deleted from the discussion page.');
}

$userId = (int) Auth::id();
$replyId = input_int('reply_id');

$row = Db::one($conn, "
    SELECT dp.forum_id, dp.post_id
      FROM discussion_replies dr
      JOIN discussion_posts dp ON dp.post_id = dr.post_id
      JOIN discussion_forums df ON df.forum_id = dp.forum_id
      JOIN enrollments e ON e.batch_id = df.batch_id AND e.student_id = ?
     WHERE dr.reply_id = ? AND dr.user_id = ?
       AND df.status = 'open'
       AND e.enrollment_status = 'Active'
     LIMIT 1", [$userId, $replyId, $userId]);

if (!$row) {
    Flash::error('That reply cannot be deleted.');
    redirect('student/discussions.php');
}

try {
    $deleted = Db::exec($conn, 'DELETE FROM discussion_replies WHERE reply_id = ? AND user_id = ?', [$replyId, $userId]) === 1;
    $deleted ? Flash::success('Reply deleted.') : Flash::error('The reply could not be deleted.');
} catch (Throwable $ex) {
    Flash::error(Db::friendlyError($ex, 'Unable to delete the reply.'));
}

redirect(url('student/discussion_details.php', ['id' => (int) $row['forum_id']]) . '#post-' . (int) $row['post_id']);
