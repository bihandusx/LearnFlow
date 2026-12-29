<?php
/**
 * Include at the very top of every coordinator page, before any output.
 *
 * Loads the shared core (session, database $conn, CSRF, auth), allows only
 * signed-in users with the AcademicCoordinator role, and prepares the layout variables
 * ($portalLabel, $navGroups, $userName, ...).
 *
 * Also defines the coordinator's authority scope used by every page:
 *   $coordinatorId - the signed-in coordinator (user_id)
 *   $myCourseIds   - ids of the courses they are responsible for
 *                    (see CoordinatorRepository for the rule)
 */
require_once __DIR__ . '/../../includes/core/bootstrap.php';

Auth::requireRole('AcademicCoordinator');

extract(Portal::context('AcademicCoordinator'));

$coordinatorId = (int) Auth::id();
$myCourseIds = CoordinatorRepository::courseIds($conn, $coordinatorId);
