<?php
require __DIR__ . '/includes/bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'Student') {
    header("Location: ../auth/login.php"); exit();
}
$userId = (int)$_SESSION['user_id'];
$replyId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($replyId <= 0) { header("Location: discussions.php"); exit(); }
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$errorMessage = '';

$stmt = $conn->prepare("
    SELECT
        dr.reply_id, dr.post_id, dr.content,
        dp.title AS post_title, dp.forum_id,
        df.title AS forum_title, df.status AS forum_status,
        b.batch_name, c.course_name,
        e.enrollment_status
    FROM discussion_replies dr
    INNER JOIN discussion_posts dp ON dp.post_id = dr.post_id
    INNER JOIN discussion_forums df ON df.forum_id = dp.forum_id
    INNER JOIN batches b ON b.batch_id = df.batch_id
    INNER JOIN courses c ON c.course_id = b.course_id
    INNER JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
    WHERE dr.reply_id = ? AND dr.user_id = ?
      AND e.enrollment_status = 'Active'
    LIMIT 1
");
$stmt->bind_param("iii", $userId, $replyId, $userId);
$stmt->execute();
$reply = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$reply) { header("Location: discussions.php"); exit(); }
$forumId = (int)$reply['forum_id'];
if ($reply['forum_status'] !== 'open') { header("Location: discussion_details.php?id=".$forumId); exit(); }
$replyContent = $reply['content'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_reply'])) {
    $token = $_POST['csrf_token'] ?? '';
    $newContent = trim($_POST['reply_content'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errorMessage = 'Invalid request. Please refresh and try again.';
    } elseif ($newContent === '') {
        $errorMessage = 'Reply content cannot be empty.';
    } else {
        try {
            $stmt = $conn->prepare("
                UPDATE discussion_replies dr
                INNER JOIN discussion_posts dp ON dp.post_id = dr.post_id
                INNER JOIN discussion_forums df ON df.forum_id = dp.forum_id
                INNER JOIN batches b ON b.batch_id = df.batch_id
                INNER JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
                SET dr.content = ?
                WHERE dr.reply_id = ? AND dr.user_id = ?
                  AND df.status = 'open'
                  AND e.enrollment_status = 'Active'
            ");
            $stmt->bind_param("isii", $userId, $newContent, $replyId, $userId);
            $stmt->execute();
            $stmt->close();
            header("Location: discussion_details.php?id=".$forumId."&reply_updated=1");
            exit();
        } catch (Throwable $ex) {
            $errorMessage = 'Unable to update your reply.';
        }
    }
    $replyContent = $newContent;
}
$pageTitle = 'Edit Reply';
$activeNav = 'edit_reply.php';
require '../includes/layout_top.php';
?>

            <?php if ($errorMessage !== ''): ?><div style="margin-bottom:20px;padding:14px 16px;border-radius:12px;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;"><i class="fas fa-circle-exclamation"></i> <?php echo e($errorMessage); ?></div><?php endif; ?>
            <section class="overview-cards">
                <article class="summary-card"><div><p class="card-label">Edit Reply</p><h2><?php echo e($reply['forum_title']); ?></h2></div><div class="summary-icon"><i class="fas fa-reply"></i></div></article>
                <article class="stat-card"><div><p class="card-label">Course</p><h3 class="edit-post-stat"><?php echo e($reply['course_name']); ?></h3></div><span class="stat-badge"><?php echo e($reply['batch_name']); ?></span></article>
            </section>
            <section class="discussion-detail-section">
                <div class="discussion-detail-header"><div><p class="card-label">Your Reply</p><h2>Edit Reply</h2><p>Update your own reply while this forum remains open.</p></div><a href="discussion_details.php?id=<?php echo $forumId; ?>" class="secondary-btn"><i class="fas fa-arrow-left"></i> Cancel</a></div>
                <div class="edit-reply-post-reference"><div class="edit-reply-reference-icon"><i class="fas fa-message"></i></div><div><span>Replying under post</span><strong><?php echo e($reply['post_title']); ?></strong></div></div>
                <form method="POST" action="edit_reply.php?id=<?php echo $replyId; ?>" style="margin-top:20px;">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <div class="form-group"><label for="replyContent">Reply</label><textarea class="discussion-textarea" id="replyContent" name="reply_content" required><?php echo e($replyContent); ?></textarea></div>
                    <div class="form-actions"><a href="discussion_details.php?id=<?php echo $forumId; ?>" class="secondary-btn">Cancel</a><button type="submit" name="update_reply" class="primary-btn"><i class="fas fa-floppy-disk"></i> Save Reply</button></div>
                </form>
            </section>
<script src="../assets/js/student.js"></script>
<?php require '../includes/layout_bottom.php'; ?>
