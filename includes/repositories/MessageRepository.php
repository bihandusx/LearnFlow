<?php
/**
 * Private messages between users.
 *
 * Each role may only write to people it has a real reason to contact:
 *   Admin        -> any active user
 *   Coordinator  -> admins, other coordinators, teachers of their courses
 *   Teacher      -> admins, coordinators of their courses, students in their
 *                   batches and the parents of those students
 *   Parent       -> admins, teachers / coordinators of their children
 *   Student      -> admins, teachers / coordinators of their courses
 */
final class MessageRepository
{
    /** @return array<int, array{user_id:int, fullname:string, role:string}> */
    public static function allowedRecipients(mysqli $conn, int $userId, string $role): array
    {
        $admins = "SELECT user_id FROM user_accounts WHERE role = 'Admin'";

        switch ($role) {
            case 'Admin':
                $sql = 'SELECT user_id FROM user_accounts';
                $params = [];
                break;

            case 'AcademicCoordinator':
                $sql = "$admins
                        UNION SELECT user_id FROM user_accounts WHERE role = 'AcademicCoordinator'
                        UNION SELECT bt.teacher_id FROM batch_teachers bt
                              JOIN batches b ON b.batch_id = bt.batch_id
                              JOIN course_coordinator_assignments cca ON cca.course_id = b.course_id
                             WHERE cca.coordinator_id = ?";
                $params = [$userId];
                break;

            case 'Teacher':
                $sql = "$admins
                        UNION SELECT cca.coordinator_id FROM course_coordinator_assignments cca
                              JOIN batches b ON b.course_id = cca.course_id
                              JOIN batch_teachers bt ON bt.batch_id = b.batch_id
                             WHERE bt.teacher_id = ?
                        UNION SELECT e.student_id FROM enrollments e
                              JOIN batch_teachers bt ON bt.batch_id = e.batch_id
                             WHERE bt.teacher_id = ? AND e.enrollment_status IN ('Active','Pending')
                        UNION SELECT ps.parent_id FROM parent_student ps
                              JOIN enrollments e ON e.student_id = ps.student_id
                              JOIN batch_teachers bt ON bt.batch_id = e.batch_id
                             WHERE bt.teacher_id = ? AND e.enrollment_status IN ('Active','Pending')";
                $params = [$userId, $userId, $userId];
                break;

            case 'Parent':
            case 'Student':
                $studentFilter = $role === 'Parent'
                    ? 'e.student_id IN (SELECT student_id FROM parent_student WHERE parent_id = ?)'
                    : 'e.student_id = ?';
                $sql = "$admins
                        UNION SELECT bt.teacher_id FROM batch_teachers bt
                              JOIN enrollments e ON e.batch_id = bt.batch_id
                             WHERE $studentFilter AND e.enrollment_status IN ('Active','Pending','Completed')
                        UNION SELECT cca.coordinator_id FROM course_coordinator_assignments cca
                              JOIN batches b ON b.course_id = cca.course_id
                              JOIN enrollments e ON e.batch_id = b.batch_id
                             WHERE $studentFilter AND e.enrollment_status IN ('Active','Pending','Completed')";
                $params = [$userId, $userId];
                break;

            default:
                return [];
        }

        return Db::all(
            $conn,
            "SELECT u.user_id, u.fullname, u.role
               FROM user_accounts u
              WHERE u.status = 'active' AND u.user_id <> ? AND u.user_id IN ($sql)
              ORDER BY FIELD(u.role, 'Admin', 'AcademicCoordinator', 'Teacher', 'Parent', 'Student'), u.fullname",
            array_merge([$userId], $params)
        );
    }

    public static function canMessage(mysqli $conn, int $userId, string $role, int $recipientId): bool
    {
        return in_array($recipientId, array_map('intval', array_column(self::allowedRecipients($conn, $userId, $role), 'user_id')), true);
    }

    public static function send(mysqli $conn, int $senderId, int $receiverId, string $subject, string $content): int
    {
        $id = Db::insert(
            $conn,
            'INSERT INTO messages (sender_user_id, receiver_user_id, subject, content) VALUES (?, ?, ?, ?)',
            [$senderId, $receiverId, $subject !== '' ? $subject : null, $content]
        );
        $folder = [
            'Admin' => 'admin/messages.php', 'AcademicCoordinator' => 'coordinator/messages.php',
            'Teacher' => 'teacher/messages.php', 'Parent' => 'parent/contact.php', 'Student' => 'student/notifications.php',
        ][(string) Db::value($conn, 'SELECT role FROM user_accounts WHERE user_id = ?', [$receiverId])] ?? null;
        Notifier::send($conn, $receiverId, 'New message from ' . Auth::name(), $subject !== '' ? $subject : mb_substr($content, 0, 80), $folder);
        return $id;
    }

    /** $box: inbox | sent */
    public static function box(mysqli $conn, int $userId, string $box): array
    {
        $mine = $box === 'sent' ? 'm.sender_user_id' : 'm.receiver_user_id';
        $other = $box === 'sent' ? 'm.receiver_user_id' : 'm.sender_user_id';
        return Db::all(
            $conn,
            "SELECT m.*, u.fullname AS other_name, u.role AS other_role
               FROM messages m
               JOIN user_accounts u ON u.user_id = $other
              WHERE $mine = ?
              ORDER BY m.sent_at DESC
              LIMIT 200",
            [$userId]
        );
    }

    public static function unreadCount(mysqli $conn, int $userId): int
    {
        return (int) Db::value($conn, 'SELECT COUNT(*) FROM messages WHERE receiver_user_id = ? AND is_read = 0', [$userId]);
    }

    /** A message the user sent or received (marks it read for the receiver). */
    public static function open(mysqli $conn, int $userId, int $messageId): ?array
    {
        $m = Db::one(
            $conn,
            'SELECT m.*, s.fullname AS sender_name, s.role AS sender_role, r.fullname AS receiver_name, r.role AS receiver_role
               FROM messages m
               JOIN user_accounts s ON s.user_id = m.sender_user_id
               JOIN user_accounts r ON r.user_id = m.receiver_user_id
              WHERE m.message_id = ? AND (m.sender_user_id = ? OR m.receiver_user_id = ?)',
            [$messageId, $userId, $userId]
        );
        if ($m && (int) $m['receiver_user_id'] === $userId && !$m['is_read']) {
            Db::exec($conn, 'UPDATE messages SET is_read = 1 WHERE message_id = ?', [$messageId]);
        }
        return $m;
    }
}
