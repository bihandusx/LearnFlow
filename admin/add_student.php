<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Add Student';
$activeNav = 'students.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($fullname === '' || $email === '' || $password === '') {
        $error = "Please fill in every field.";
    } elseif (strlen($password) < 6) {
        $error = "Password should be at least 6 characters.";
    } else {
        $check = $conn->prepare("SELECT user_id FROM user_accounts WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error = "That email is already registered.";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO user_accounts (fullname, email, password, role) VALUES (?, ?, ?, 'Student')");
            $stmt->bind_param("sss", $fullname, $email, $hashed);
            if ($stmt->execute()) {
                header("Location: students.php");
                exit();
            } else {
                $error = "Couldn't create that account: " . $conn->error;
            }
            $stmt->close();
        }
        $check->close();
    }
}

require '../includes/layout_top.php';
?>
<section class="page-header">
    <div>
        <p class="card-label">Student accounts</p>
        <h2>Add a new student.</h2>
    </div>
</section>

<section class="panel">
    <?php if ($error !== ""): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form class="form-grid" method="POST" action="add_student.php">
        <div class="form-field">
            <label for="fullname">Full name</label>
            <input id="fullname" name="fullname" type="text" value="<?php echo htmlspecialchars($_POST['fullname'] ?? ''); ?>" required>
        </div>
        <div class="form-field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
        </div>
        <div class="form-field full-width">
            <label for="password">Temporary password</label>
            <input id="password" name="password" type="text" placeholder="At least 6 characters" required>
        </div>
        <div class="form-field full-width">
            <button class="btn btn-primary" type="submit"><i class="fas fa-plus"></i> Create student account</button>
            <a href="students.php" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</section>
<?php require '../includes/layout_bottom.php'; ?>
