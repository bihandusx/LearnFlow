<?php
/**
 * Entry point: signed-in users go to their own dashboard, everyone else to
 * the login page. The role always comes from the authenticated session.
 */
require_once __DIR__ . '/includes/core/bootstrap.php';

redirect(Auth::check() ? Auth::homeFor(Auth::role()) : 'auth/login.php');
