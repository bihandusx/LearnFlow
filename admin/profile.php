<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Profile';
$activeNav = 'profile.php';

$notice = "";
$noticeType = "success";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');

    if ($fullname === '') {
        $notice = "Name can't be empty.";
        $noticeType = "error";
    } else {
        $stmt = $conn->prepare("UPDATE user_accounts SET fullname = ? WHERE user_id = ?");
        $stmt->bind_param("si", $fullname, $_SESSION['user_id']);
        if ($stmt->execute()) {
            $_SESSION['name'] = $fullname;
            $adminName = $fullname;
            $notice = "Profile updated.";
        } else {
            $notice = "Couldn't update that: " . $conn->error;
            $noticeType = "error";
        }
        $stmt->close();
    }
}

$stmt = $conn->prepare("SELECT fullname, email FROM user_accounts WHERE user_id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$stmt->close();

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Your account</p>
        <h2>Profile</h2>
    </div>
</section>

<?php if ($notice !== ""): ?>
    <div class="alert <?php echo $noticeType === 'error' ? 'alert-error' : 'alert-success'; ?>"><?php echo htmlspecialchars($notice); ?></div>
<?php endif; ?>

<section class="panel">
    <form class="form-grid" method="POST" action="profile.php">
        <div class="form-field">
            <label for="fullname">Full name</label>
            <input id="fullname" name="fullname" type="text" value="<?php echo htmlspecialchars($me['fullname']); ?>" required>
        </div>
        <div class="form-field">
            <label for="email">Email</label>
            <input id="email" type="email" value="<?php echo htmlspecialchars($me['email']); ?>" disabled>
        </div>
        <div class="form-field full-width">
            <button class="btn btn-primary" type="submit"><i class="fas fa-check"></i> Save changes</button>
        </div>
    </form>
</section>
<?php require '../includes/layout_bottom.php'; ?>
