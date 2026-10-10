<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Announcements';
$activeNav = 'announcements.php';

$notice = "";
$noticeType = "success";

if (isset($_POST['create_announcement'])) {
    $title = trim($_POST['title'] ?? '');
    $body  = trim($_POST['body'] ?? '');
    $batchId = trim($_POST['batch_id'] ?? '');
    $status = $_POST['status'] ?? 'published';

    if (!in_array($status, array('draft', 'published'), true)) {
        $status = 'published';
    }
    $batchIdParam = ($batchId === '') ? null : (int) $batchId;

    if ($title === '' || $body === '') {
        $notice = "Title and content can't be empty.";
        $noticeType = "error";
    } else {
        $stmt = $conn->prepare("INSERT INTO announcements (title, content, author_user_id, batch_id, status) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiis", $title, $body, $_SESSION['user_id'], $batchIdParam, $status);
        $notice = $stmt->execute() ? "Announcement posted." : ("Couldn't save that: " . $conn->error);
        if ($notice !== "Announcement posted.") $noticeType = "error";
        $stmt->close();
    }
}

if (isset($_POST['update_announcement'])) {
    $id    = (int) ($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $body  = trim($_POST['body'] ?? '');
    $batchId = trim($_POST['batch_id'] ?? '');
    $status = $_POST['status'] ?? 'published';

    if (!in_array($status, array('draft', 'published'), true)) {
        $status = 'published';
    }
    $batchIdParam = ($batchId === '') ? null : (int) $batchId;

    if ($title === '' || $body === '') {
        $notice = "Title and content can't be empty.";
        $noticeType = "error";
    } else {
        $stmt = $conn->prepare("UPDATE announcements SET title = ?, content = ?, batch_id = ?, status = ? WHERE announcement_id = ?");
        $stmt->bind_param("ssisi", $title, $body, $batchIdParam, $status, $id);
        $notice = $stmt->execute() ? "Announcement updated." : ("Couldn't update that: " . $conn->error);
        if ($notice !== "Announcement updated.") $noticeType = "error";
        $stmt->close();
    }
}

if (isset($_POST['delete_announcement'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM announcements WHERE announcement_id = ?");
    $stmt->bind_param("i", $id);
    $notice = $stmt->execute() ? "Announcement deleted." : ("Couldn't delete that: " . $conn->error);
    if ($notice !== "Announcement deleted.") $noticeType = "error";
    $stmt->close();
}

$editing = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM announcements WHERE announcement_id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows === 1) {
        $editing = $res->fetch_assoc();
    }
    $stmt->close();
}

$batches = array();
$batchRes = $conn->query("SELECT b.batch_id, b.batch_name, c.course_name FROM batches b INNER JOIN courses c ON c.course_id = b.course_id ORDER BY b.batch_name");
if ($batchRes) {
    while ($row = $batchRes->fetch_assoc()) {
        $batches[] = $row;
    }
}

$announcements = array();
$res = $conn->query("
    SELECT a.*, b.batch_name
    FROM announcements a
    LEFT JOIN batches b ON b.batch_id = a.batch_id
    ORDER BY a.posted_at DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $announcements[] = $row;
    }
}

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Site announcements</p>
        <h2>Post updates for students and teachers.</h2>
    </div>
</section>

<?php if ($notice !== ""): ?>
    <div class="alert <?php echo $noticeType === 'error' ? 'alert-error' : 'alert-success'; ?>"><?php echo htmlspecialchars($notice); ?></div>
<?php endif; ?>

<section class="panel">
    <?php if ($editing): ?>
        <div class="panel-header"><p class="card-label">Editing</p><h3>Update announcement</h3></div>
        <form class="form-grid" method="POST" action="announcements.php">
            <input type="hidden" name="id" value="<?php echo (int) $editing['announcement_id']; ?>">
            <div class="form-field full-width">
                <label for="title">Title</label>
                <input id="title" name="title" type="text" value="<?php echo htmlspecialchars($editing['title']); ?>" required>
            </div>
            <div class="form-field full-width">
                <label for="body">Content</label>
                <textarea id="body" name="body" rows="4" required><?php echo htmlspecialchars($editing['content']); ?></textarea>
            </div>
            <div class="form-field">
                <label for="batch_id">Batch</label>
                <select id="batch_id" name="batch_id">
                    <option value="">All batches</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?php echo (int) $b['batch_id']; ?>" <?php echo ((int) $editing['batch_id'] === (int) $b['batch_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($b['batch_name'] . ' (' . $b['course_name'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="published" <?php echo $editing['status'] === 'published' ? 'selected' : ''; ?>>Published</option>
                    <option value="draft" <?php echo $editing['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
                </select>
            </div>
            <div class="form-field full-width">
                <button class="btn btn-primary" type="submit" name="update_announcement"><i class="fas fa-check"></i> Save changes</button>
                <a href="announcements.php" class="btn btn-ghost">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <div class="panel-header"><p class="card-label">New</p><h3>Post an announcement</h3></div>
        <form class="form-grid" method="POST" action="announcements.php">
            <div class="form-field full-width">
                <label for="title">Title</label>
                <input id="title" name="title" type="text" placeholder="e.g. Mock exam schedule released" required>
            </div>
            <div class="form-field full-width">
                <label for="body">Content</label>
                <textarea id="body" name="body" rows="4" placeholder="Write the announcement..." required></textarea>
            </div>
            <div class="form-field">
                <label for="batch_id">Batch</label>
                <select id="batch_id" name="batch_id">
                    <option value="">All batches</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?php echo (int) $b['batch_id']; ?>">
                            <?php echo htmlspecialchars($b['batch_name'] . ' (' . $b['course_name'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="published">Published</option>
                    <option value="draft">Draft</option>
                </select>
            </div>
            <div class="form-field full-width">
                <button class="btn btn-primary" type="submit" name="create_announcement"><i class="fas fa-plus"></i> Post announcement</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="panel-list">
    <div class="panel-header"><p class="card-label">All announcements</p><h3><?php echo count($announcements); ?> total</h3></div>

    <?php if (empty($announcements)): ?>
        <p class="empty-state">No announcements yet — post your first one above.</p>
    <?php else: ?>
        <?php foreach ($announcements as $a): ?>
            <article class="resource-item">
                <div>
                    <h3><?php echo htmlspecialchars($a['title']); ?></h3>
                    <p><?php echo nl2br(htmlspecialchars($a['content'])); ?></p>
                    <p>
                        <strong>Posted:</strong> <?php echo htmlspecialchars($a['posted_at']); ?>
                        &middot; <strong>Batch:</strong> <?php echo htmlspecialchars($a['batch_name'] ?? 'All batches'); ?>
                        &middot; <strong>Status:</strong> <?php echo htmlspecialchars(ucfirst($a['status'])); ?>
                    </p>
                </div>
                <div class="action-group">
                    <a href="announcements.php?edit=<?php echo (int) $a['announcement_id']; ?>" class="btn btn-ghost">Edit</a>
                    <form method="POST" action="announcements.php" onsubmit="return confirm('Delete this announcement?');">
                        <input type="hidden" name="id" value="<?php echo (int) $a['announcement_id']; ?>">
                        <button class="btn btn-secondary" type="submit" name="delete_announcement">Delete</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>