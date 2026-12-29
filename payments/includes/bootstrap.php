<?php
/**
 * Bootstrap for the shared payment pages (checkout, receipt).
 *
 * Students pay their own fees; parents pay for the child they are viewing.
 * Admins may open receipts. The layout context of the signed-in role is
 * loaded so the page appears inside that user's own portal.
 *
 * Defines $payStudentId - whose fees are being paid / viewed.
 */
require_once __DIR__ . '/../../includes/core/bootstrap.php';

Auth::requireRole(['Student', 'Parent', 'Admin']);
extract(Portal::context(Auth::role()));

$payStudentId = 0;

if (Auth::role() === 'Student') {
    $payStudentId = (int) Auth::id();
} elseif (Auth::role() === 'Parent') {
    $parentId = (int) Auth::id();
    $children = ParentRepository::children($conn, $parentId);
    $activeChild = ParentRepository::activeChild($conn, $parentId, $children);
    $activeChildId = $activeChild ? (int) $activeChild['student_id'] : 0;
    $payStudentId = $activeChildId;
}
