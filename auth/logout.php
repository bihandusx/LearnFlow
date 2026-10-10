<?php
/**
 * Sign out (all roles).
 *
 * Logging out changes state, so it only happens on a POST that carries the
 * CSRF token (checked automatically in the bootstrap). This stops other
 * websites from logging users out with a hidden link. A plain GET shows a
 * small confirmation form instead.
 */
require_once __DIR__ . '/../includes/core/bootstrap.php';

if (is_post()) {
    Auth::logout($conn);
    Session::start();
    Flash::success('You have been signed out.');
    redirect('auth/login.php');
}

if (!Auth::check()) {
    redirect('auth/login.php');
}

$pageTitle = 'Sign out';
require __DIR__ . '/../includes/partials/auth_layout_top.php';
?>
<div class="auth-header">
    <h1>Sign out?</h1>
    <p>You are signed in as <strong><?= e(Auth::name()) ?></strong> (<?= e(role_label(Auth::role())) ?>).</p>
</div>

<form method="post" class="auth-form">
    <?= Csrf::field() ?>
    <button type="submit" class="btn btn-primary btn-lg btn-block">
        <i class="fa-solid fa-right-from-bracket"></i> Sign out
    </button>
    <a class="btn btn-secondary btn-lg btn-block" href="<?= e(url(Auth::homeFor(Auth::role()))) ?>">Back to dashboard</a>
</form>
<?php require __DIR__ . '/../includes/partials/auth_layout_bottom.php'; ?>
