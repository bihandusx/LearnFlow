<?php
/**
 * ONE-TIME USE SCRIPT — creates a single Admin account directly in the
 * database. Run it once in your browser, confirm you can log in with
 * admin-login.php, then DELETE THIS FILE. Leaving it on a real server
 * would let anyone create an admin account for themselves.
 */

include "config/db.php";

// ---- EDIT THESE THREE VALUES BEFORE RUNNING ----
$fullname = "Admin User";
$email    = "admin@altuition.lk";
$password = "ChangeThisPassword123!";
// -------------------------------------------------

$message = "";
$done = false;

if (isset($_POST['create'])) {

    // Check the email isn't already taken
    $check = $conn->prepare("SELECT user_id FROM user_accounts WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $message = "That email is already registered. Change \$email at the top of this file, or delete the existing row in phpMyAdmin first.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO user_accounts (fullname, email, password, role) VALUES (?, ?, ?, 'Admin')");
        $stmt->bind_param("sss", $fullname, $email, $hashed);

        if ($stmt->execute()) {
            $done = true;
            $message = "Admin account created. You can now log in at auth/login.php with the email and password set above.";
        } else {
            $message = "Something went wrong: " . $conn->error;
        }
        $stmt->close();
    }
    $check->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Create Admin (one-time use)</title>
<style>
  body { font-family: system-ui, sans-serif; max-width: 560px; margin: 60px auto; padding: 0 20px; color: #111; }
  .box { border: 1px solid #ddd; border-radius: 10px; padding: 20px; }
  .warn { background: #FFFBEB; border: 1px solid #FDE68A; padding: 12px 14px; border-radius: 8px; font-size: 14px; margin-bottom: 20px; }
  .ok { background: #ECFDF5; border-color: #A7F3D0; }
  .err { background: #FEF2F2; border-color: #FECACA; }
  code { background: #f4f4f4; padding: 2px 6px; border-radius: 4px; }
  button { background: #2563EB; color: #fff; border: 0; padding: 10px 18px; border-radius: 8px; font-size: 15px; cursor: pointer; }
</style>
</head>
<body>
  <h2>Create Admin Account</h2>

  <div class="warn">
    This creates an account using the values hard-coded at the top of
    <code>create_admin.php</code>. Edit that file first if you want a
    different name / email / password. <strong>Delete this file once you're done.</strong>
  </div>

  <?php if ($message !== ""): ?>
    <div class="warn <?php echo $done ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message); ?></div>
  <?php endif; ?>

  <?php if (!$done): ?>
    <div class="box">
      <p>Will create:</p>
      <ul>
        <li>Name: <code><?php echo htmlspecialchars($fullname); ?></code></li>
        <li>Email: <code><?php echo htmlspecialchars($email); ?></code></li>
        <li>Role: <code>Admin</code></li>
      </ul>
      <form method="POST">
        <button type="submit" name="create">Create this admin account</button>
      </form>
    </div>
  <?php else: ?>
    <p><a href="auth/login.php">Go to admin login →</a></p>
  <?php endif; ?>

</body>
</html>
