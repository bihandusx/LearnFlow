<?php
/**
 * Include at the very top of every parent page, before any output.
 *
 * Loads the shared core, allows only signed-in Parents, prepares the layout
 * variables and resolves the children linked to this parent:
 *   $parentId       - the logged-in parent's user id
 *   $children       - all linked children (for the top-bar switcher)
 *   $activeChild    - the child currently being viewed (or null)
 *   $activeChildId  - its student_id (or 0 when no child is linked yet)
 */
require_once __DIR__ . '/../../includes/core/bootstrap.php';

Auth::requireRole('Parent');

extract(Portal::context('Parent'));

$parentId = (int) Auth::id();
ParentRepository::ensureParentRow($conn, $parentId);

$children      = ParentRepository::children($conn, $parentId);
$activeChild   = ParentRepository::activeChild($conn, $parentId, $children);
$activeChildId = $activeChild ? (int) $activeChild['student_id'] : 0;
