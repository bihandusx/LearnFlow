<?php
/**
 * Include at the very top of every student page, before any output.
 *
 * Loads the shared core (session, database $conn, CSRF, auth), allows only
 * signed-in users with the Student role, and prepares the layout variables
 * ($portalLabel, $navGroups, $userName, ...).
 */
require_once __DIR__ . '/../../includes/core/bootstrap.php';

Auth::requireRole('Student');

extract(Portal::context('Student'));
