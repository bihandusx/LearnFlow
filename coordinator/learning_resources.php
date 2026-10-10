<?php
require __DIR__ . '/includes/bootstrap.php';

// CREATE - Add new learning resource__________________________
if (isset($_POST['add_resource'])) {

    $title = $_POST['title'];
    $resourceType = $_POST['resource_type'];
    $description = $_POST['description'];
    $fileURL = $_POST['file_url'];
    $uploadDate = date('Y-m-d');
    $approvalStatus = 'pending';

    // The database enforces that learning resources may only be attributed
    // to a Teacher or an Admin account (see trg_resource_uploader_before_insert).
    // A Coordinator submits the resource into the system on behalf of Admin;
    // the Coordinator's own review/approval is recorded separately via
    // approval_status / approved_by_coordinator_id below.
    $uploadedBy = null;
    $adminLookup = $conn->query("SELECT user_id FROM user_accounts WHERE role = 'Admin' ORDER BY user_id ASC LIMIT 1");
    if ($adminLookup && $adminRow = $adminLookup->fetch_assoc()) {
        $uploadedBy = (int) $adminRow['user_id'];
    }

    $stmt = $conn->prepare(
        "INSERT INTO learning_resources
        (title, resource_type, description, file_url, upload_date, approval_status, uploaded_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "ssssssi",
        $title,
        $resourceType,
        $description,
        $fileURL,
        $uploadDate,
        $approvalStatus,
        $uploadedBy
    );

    $stmt->execute();
    $stmt->close();

    header("Location: learning_resources.php");
    exit();
}

//create end____________________________________________________

// DELETE - Delete learning resource
if (isset($_GET['delete'])) {
    $deleteID = (int) $_GET['delete'];

    $stmt = $conn->prepare(
        "DELETE FROM learning_resources WHERE resource_id = ?"
    );
    $stmt->bind_param("i", $deleteID);
    $stmt->execute();
    $stmt->close();

    header("Location: learning_resources.php");
    exit();
}

//delete end____________________________________________________

// UPDATE - Edit learning resource
if (isset($_POST['update_resource'])) {

    $resourceID = $_POST['resource_id'];
    $title = $_POST['title'];
    $resourceType = $_POST['resource_type'];
    $description = $_POST['description'];
    $fileURL = $_POST['file_url'];
    $approvalStatus = $_POST['approval_status'];
    $approvedBy = $approvalStatus === 'approved' ? (int) $_SESSION['user_id'] : null;

    $stmt = $conn->prepare(
        "UPDATE learning_resources
         SET title = ?,
             resource_type = ?,
             description = ?,
             file_url = ?,
             approval_status = ?,
             approved_by_coordinator_id = ?
         WHERE resource_id = ?"
    );

    $stmt->bind_param(
        "sssssii",
        $title,
        $resourceType,
        $description,
        $fileURL,
        $approvalStatus,
        $approvedBy,
        $resourceID
    );

    $stmt->execute();
    $stmt->close();

    header("Location: learning_resources.php");
    exit();
}
// end____________________________________________________
$editResource = null;

if (isset($_GET['edit'])) {

    $editID = (int) $_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT * FROM learning_resources
         WHERE resource_id = ?"
    );

    $stmt->bind_param("i", $editID);
    $stmt->execute();

    $editResult = $stmt->get_result();
    $editResource = $editResult->fetch_assoc();

    $stmt->close();
}
//end update____________________________________________________

// Get all learning resources
$sql = "SELECT * FROM learning_resources ORDER BY resource_id DESC";
$result = mysqli_query($conn, $sql);

// Count resources by approval status
$pendingResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total
     FROM learning_resources
     WHERE approval_status = 'pending'"
);
$pendingCount = mysqli_fetch_assoc($pendingResult)['total'];

$approvedResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total
     FROM learning_resources
     WHERE approval_status = 'approved'"
);
$approvedCount = mysqli_fetch_assoc($approvedResult)['total'];

$rejectedResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total
     FROM learning_resources
     WHERE approval_status = 'rejected'"
);
$rejectedCount = mysqli_fetch_assoc($rejectedResult)['total'];
$pageTitle = 'Learning Resources';
$activeNav = 'learning_resources.php';
require '../includes/layout_top.php';
?>


    <section class="page-intro-card">

        <div>
            <p class="card-label">Content Quality Management</p>

            <h2>Learning Resources</h2>

            <p>
                Review and approve learning materials before publication.
            </p>
        </div>

        <div class="page-intro-icon">
            <i class="fas fa-file-alt"></i>
        </div>

    </section>


    <section class="course-summary-grid">

        <article class="mini-stat-card">

            <div class="mini-stat-icon">
                <i class="fas fa-clock"></i>
            </div>

            <div>
                <p>Pending Review</p>
                <h3><?php echo $pendingCount; ?></h3>
            </div>

        </article>


        <article class="mini-stat-card">

            <div class="mini-stat-icon">
                <i class="fas fa-circle-check"></i>
            </div>

            <div>
                <p>Approved</p>
                <h3><?php echo $approvedCount; ?></h3>
            </div>

        </article>


        <article class="mini-stat-card">

            <div class="mini-stat-icon">
                <i class="fas fa-ban"></i>
            </div>

            <div>
                <p>Rejected</p>
                <h3><?php echo $rejectedCount; ?></h3>
            </div>

        </article>

    </section>


    <section class="course-table-card">

        <div class="course-table-heading">

            <div>
                <h2>Resource Management</h2>

                <p>
                    Add, review, update, approve, reject, or delete learning resources.
                </p>
            </div>

        </div>

        <?php if ($editResource): ?>

        <h3>Edit Resource</h3>

<form method="POST" class="resource-form">

    <input type="hidden"
           name="resource_id"
           value="<?php echo $editResource['resource_id']; ?>">

    <div class="form-group">
        <label>title</label>

        <input type="text"
               name="title"
               value="<?php echo htmlspecialchars($editResource['title']); ?>"
               required>
    </div>


    <div class="form-group">
        <label>Resource Type</label>

        <select name="resource_type" required>

            <option value="Recording"
                <?php if ($editResource['resource_type'] == 'Recording') echo 'selected'; ?>>
                Recording
            </option>

            <option value="Note"
                <?php if ($editResource['resource_type'] == 'Note') echo 'selected'; ?>>
                Note
            </option>

            <option value="Tute"
                <?php if ($editResource['resource_type'] == 'Tute') echo 'selected'; ?>>
                Tute
            </option>

            <option value="Reference"
                <?php if ($editResource['resource_type'] == 'Reference') echo 'selected'; ?>>
                Reference
            </option>

        </select>
    </div>


    <div class="form-group">
        <label>description</label>

        <textarea name="description"><?php
            echo htmlspecialchars($editResource['description'] ?? '');
        ?></textarea>
    </div>


    <div class="form-group">
        <label>File URL</label>

        <input type="text"
               name="file_url"
               value="<?php echo htmlspecialchars($editResource['file_url'] ?? ''); ?>">
    </div>


    <div class="form-group">
        <label>Approval Status</label>

        <select name="approval_status" required>

            <option value="Pending"
                <?php if ($editResource['approval_status'] == 'pending') echo 'selected'; ?>>
                Pending
            </option>

            <option value="Approved"
                <?php if ($editResource['approval_status'] == 'approved') echo 'selected'; ?>>
                Approved
            </option>

            <option value="Rejected"
                <?php if ($editResource['approval_status'] == 'rejected') echo 'selected'; ?>>
                Rejected
            </option>

        </select>
    </div>


    <button type="submit"
            name="update_resource"
            class="btn-submit">

        <i class="fas fa-save"></i>
        Update Resource

    </button>

</form>

<?php endif; ?>

        <h3>Add New Resource</h3>

        <form method="POST" class="resource-form">

    <div class="form-group">
        <label>title</label>

        <input type="text"
               name="title"
               placeholder="Resource title"
               required>
    </div>


    <div class="form-group">
        <label>Resource Type</label>

        <select name="resource_type" required>

            <option value="">Select Type</option>
            <option value="Recording">Recording</option>
            <option value="Note">Note</option>
            <option value="Tute">Tute</option>
            <option value="Reference">Reference</option>

        </select>
    </div>


    <div class="form-group">
        <label>description</label>

        <textarea name="description"
                  placeholder="Resource description"></textarea>
    </div>


    <div class="form-group">
        <label>File URL</label>

        <input type="text"
               name="file_url"
               placeholder="Resource file URL">
    </div>


    <button type="submit"
            name="add_resource"
            class="btn-submit">

        <i class="fas fa-plus"></i>
        Add Resource

    </button>

</form>


        <div class="table-responsive">

            <table class="coordinator-table">

                <thead>
                    <tr>
                        <th>Resource ID</th>
                        <th>title</th>
                        <th>Type</th>
                        <th>Upload Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

<?php

if (mysqli_num_rows($result) > 0) {

    while ($resource = mysqli_fetch_assoc($result)) {
?>

        <tr>

            <td>
                <?php echo $resource['resource_id']; ?>
            </td>

            <td>
                <?php echo htmlspecialchars($resource['title'] ?? ''); ?>
            </td>

            <td>
                <?php echo htmlspecialchars($resource['resource_type'] ?? ''); ?>
            </td>

            <td>
                <?php echo htmlspecialchars($resource['upload_date'] ?? ''); ?>
            </td>

            <td>
                <?php echo htmlspecialchars($resource['approval_status'] ?? ''); ?>
            </td>

            <td>
    <div class="resource-actions">

        <a href="learning_resources.php?edit=<?php echo $resource['resource_id']; ?>"
           class="action-btn edit-btn">
            <i class="fas fa-pen"></i>
            Edit
        </a>

        <a href="learning_resources.php?delete=<?php echo $resource['resource_id']; ?>"
           class="action-btn delete-btn"
           onclick="return confirm('Are you sure you want to delete this resource?');">
            <i class="fas fa-trash"></i>
            Delete
        </a>

    </div>
</td>

        </tr>

<?php
    }

} else {
?>

        <tr>

            <td colspan="6" class="empty-state">

                <i class="fas fa-folder-open"></i>

                <p>No learning resources available.</p>

            </td>

        </tr>

<?php
}
?>

</tbody>

            </table>

        </div>

    </section>
<?php require '../includes/layout_bottom.php'; ?>
