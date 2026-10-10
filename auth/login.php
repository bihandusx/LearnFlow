<?php
/**
 * Sign in (all roles).
 *
 * Users only enter their email and password. The role is read from the
 * database (Auth::attempt) and the user is sent to their own portal, so a
 * student can never "choose" to open the admin area.
 */
require_once __DIR__ . '/../includes/core/bootstrap.php';

if (Auth::check()) {
    redirect(Auth::homeFor(Auth::role()));
}

$email = '';
$error = '';

if (is_post()) {
    $email = strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email address and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $result = Auth::attempt($conn, $email, $password);
        if ($result['ok']) {
            $role = $result['user']['role'];
            if (!empty($_SESSION['must_change_password'])) {
                redirect(Auth::changePasswordPathFor($role));
            }
            Flash::success('Welcome back, ' . $result['user']['fullname'] . '!');
            redirect(Auth::intendedUrl($role));
        }
        $error = $result['error'];
    }
}

$showDemo = config('env') !== 'production';
$demoAccounts = [
    ['Super Admin', 'admin@learnflow.demo'],
    ['Registrar', 'registrar@learnflow.demo'],
    ['Finance Officer', 'finance@learnflow.demo'],
    ['Coordinator', 'coordinator@learnflow.demo'],
    ['Teacher', 'saman.perera@learnflow.demo'],
    ['Student', 'alice.perera@learnflow.demo'],
    ['Parent', 'kamal.perera@learnflow.demo'],
];

$pageTitle = 'Sign in';
require __DIR__ . '/../includes/partials/auth_layout_top.php';
?>
<div class="auth-header">
    <h1>Welcome back</h1>
    <p>Sign in with your institute email. You will be taken to your own portal automatically.</p>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="fa-solid fa-circle-exclamation"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<form method="post" class="auth-form" novalidate>
    <?= Csrf::field() ?>

    <div class="form-field">
        <label for="email">Email address</label>
        <div class="input-icon">
            <i class="fa-solid fa-envelope"></i>
            <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>"
                   placeholder="you@learnflow.demo" autocomplete="username" required autofocus>
        </div>
    </div>

    <div class="form-field">
        <label for="password">Password</label>
        <div class="input-icon password-field">
            <i class="fa-solid fa-lock"></i>
            <input type="password" id="password" name="password" class="form-control"
                   placeholder="Enter your password" autocomplete="current-password" required>
            <button type="button" class="password-toggle" data-password-toggle aria-label="Show password">
                <i class="fa-solid fa-eye"></i>
            </button>
        </div>
    </div>

    <div class="auth-row">
        <span class="text-muted">Sessions end after 30 minutes of inactivity.</span>
        <a href="<?= e(url('auth/forgot_password.php')) ?>">Forgot password?</a>
    </div>

    <button type="submit" class="btn btn-primary btn-lg btn-block">
        <i class="fa-solid fa-right-to-bracket"></i> Sign in
    </button>
</form>

<p class="auth-footer">
    New to LearnFlow? <a href="<?= e(url('auth/registration.php')) ?>">Create an account</a>
</p>

<?php if ($showDemo): ?>
    <details class="demo-accounts">
        <summary><i class="fa-solid fa-flask"></i> Demo accounts (password: Password@123)</summary>
        <div class="demo-accounts-list">
            <?php foreach ($demoAccounts as [$label, $demoEmail]): ?>
                <button type="button" class="demo-account" data-demo-email="<?= e($demoEmail) ?>">
                    <span><?= e($label) ?></span><span><?= e($demoEmail) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </details>
    <script>
        document.querySelectorAll('[data-demo-email]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.getElementById('email').value = btn.getAttribute('data-demo-email');
                document.getElementById('password').value = 'Password@123';
                document.getElementById('password').focus();
            });
        });
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/partials/auth_layout_bottom.php'; ?>
