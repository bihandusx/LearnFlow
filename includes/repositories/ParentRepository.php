<?php
/**
 * Parent <-> child data access.
 *
 * A parent can have several linked children (parent_student). The child the
 * parent is currently viewing is kept in $_SESSION['active_child_id'] and can
 * be changed with the switcher in the top bar (parent/switch_child.php).
 * Every parent page reads data ONLY for that verified child.
 */
final class ParentRepository
{
    public static function ensureParentRow(mysqli $conn, int $parentId): void
    {
        Db::exec($conn, 'INSERT IGNORE INTO parents (parent_id) VALUES (?)', [$parentId]);
    }

    /** All children linked to the parent, oldest link first. */
    public static function children(mysqli $conn, int $parentId): array
    {
        return Db::all(
            $conn,
            "SELECT s.student_id, s.registration_no, s.date_of_birth, s.gender,
                    u.fullname, u.email, u.phone, u.status, ps.relationship_type
             FROM parent_student ps
             INNER JOIN students s ON s.student_id = ps.student_id
             INNER JOIN user_accounts u ON u.user_id = s.student_id
             WHERE ps.parent_id = ?
             ORDER BY u.fullname",
            [$parentId]
        );
    }

    public static function isLinked(mysqli $conn, int $parentId, int $studentId): bool
    {
        return (bool) Db::value(
            $conn,
            'SELECT COUNT(*) FROM parent_student WHERE parent_id = ? AND student_id = ?',
            [$parentId, $studentId]
        );
    }

    /**
     * The child currently selected by the parent (validated against
     * parent_student every request), or null when no child is linked yet.
     */
    public static function activeChild(mysqli $conn, int $parentId, array $children): ?array
    {
        if (!$children) {
            unset($_SESSION['active_child_id']);
            return null;
        }
        $selected = (int) ($_SESSION['active_child_id'] ?? 0);
        foreach ($children as $child) {
            if ((int) $child['student_id'] === $selected) {
                return $child;
            }
        }
        $_SESSION['active_child_id'] = (int) $children[0]['student_id'];
        return $children[0];
    }

    public static function linkRequests(mysqli $conn, int $parentId): array
    {
        return Db::all(
            $conn,
            "SELECT r.*, u.fullname AS student_name
             FROM parent_link_requests r
             LEFT JOIN user_accounts u ON u.user_id = r.student_id
             WHERE r.parent_id = ?
             ORDER BY r.requested_at DESC",
            [$parentId]
        );
    }

    /** Teachers who teach the child's active batches + course coordinators. */
    public static function staffForChild(mysqli $conn, int $studentId): array
    {
        return Db::all(
            $conn,
            "SELECT DISTINCT u.user_id, u.fullname, u.role, c.course_name,
                    CASE WHEN u.role = 'Teacher' THEN 'Teacher' ELSE 'Course Coordinator' END AS staff_role
             FROM enrollments e
             INNER JOIN batches b ON b.batch_id = e.batch_id
             INNER JOIN courses c ON c.course_id = b.course_id
             INNER JOIN (
                    SELECT bt.batch_id, bt.teacher_id AS user_id FROM batch_teachers bt
                    UNION
                    SELECT b2.batch_id, cca.coordinator_id FROM batches b2
                    INNER JOIN course_coordinator_assignments cca ON cca.course_id = b2.course_id
             ) staff ON staff.batch_id = b.batch_id
             INNER JOIN user_accounts u ON u.user_id = staff.user_id AND u.status = 'active'
             WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Pending','Completed')
             ORDER BY staff_role DESC, u.fullname",
            [$studentId]
        );
    }
}
