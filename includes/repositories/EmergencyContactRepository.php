<?php
/**
 * Student emergency contacts and medical notes.
 *
 * Parents maintain the record for each linked child. Sensitive medical
 * fields (allergies, medical conditions, family doctor) are encrypted with
 * AES-256-GCM (Crypto) before they reach the database and decrypted only
 * for authorised viewers: the linked parent, the student, and teachers /
 * coordinators of the student's courses (read-only, for emergencies).
 */
final class EmergencyContactRepository
{
    public const ENCRYPTED = ['allergies', 'medical_conditions', 'family_doctor_contact'];
    public const FIELDS = [
        'primary_name', 'primary_relationship', 'primary_phone', 'primary_alt_phone',
        'secondary_name', 'secondary_relationship', 'secondary_phone',
        'blood_group', 'family_doctor_contact', 'allergies', 'medical_conditions',
    ];
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** Decrypted record or null. */
    public static function find(mysqli $conn, int $studentId): ?array
    {
        $row = Db::one(
            $conn,
            'SELECT c.*, u.fullname AS updated_by_name
               FROM student_emergency_contacts c
               LEFT JOIN user_accounts u ON u.user_id = c.updated_by_user_id
              WHERE c.student_id = ?',
            [$studentId]
        );
        if ($row) {
            foreach (self::ENCRYPTED as $field) {
                $row[$field] = $row[$field] !== null ? Crypto::decrypt($row[$field]) : null;
            }
        }
        return $row;
    }

    /** Insert or update the record (sensitive fields encrypted). */
    public static function save(mysqli $conn, int $studentId, array $data, int $userId): void
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $v = trim((string) ($data[$field] ?? ''));
            if ($v === '') {
                $values[$field] = null;
            } else {
                $values[$field] = in_array($field, self::ENCRYPTED, true) ? Crypto::encrypt($v) : $v;
            }
        }

        $columns = implode(', ', self::FIELDS);
        $placeholders = implode(', ', array_fill(0, count(self::FIELDS), '?'));
        $updates = implode(', ', array_map(static fn ($f) => "$f = VALUES($f)", self::FIELDS));

        Db::exec(
            $conn,
            "INSERT INTO student_emergency_contacts (student_id, $columns, updated_by_user_id)
             VALUES (?, $placeholders, ?)
             ON DUPLICATE KEY UPDATE $updates, updated_by_user_id = VALUES(updated_by_user_id)",
            array_merge([$studentId], array_values($values), [$userId])
        );

        AuditLog::record($conn, 'emergency_contact_updated', 'student', $studentId, 'Emergency contact details updated');
    }

    /** Teachers and coordinators may view the record of students in their batches/courses. */
    public static function staffCanView(mysqli $conn, int $staffId, int $studentId): bool
    {
        return (bool) Db::value(
            $conn,
            "SELECT COUNT(*)
               FROM enrollments e
               JOIN batches b ON b.batch_id = e.batch_id
              WHERE e.student_id = ?
                AND e.enrollment_status IN ('Active','Pending','Completed')
                AND (
                     EXISTS (SELECT 1 FROM batch_teachers bt WHERE bt.batch_id = b.batch_id AND bt.teacher_id = ?)
                  OR EXISTS (SELECT 1 FROM course_coordinator_assignments cca WHERE cca.course_id = b.course_id AND cca.coordinator_id = ?)
                  OR EXISTS (SELECT 1 FROM courses c JOIN departments d ON d.department_id = c.department_id
                              WHERE c.course_id = b.course_id AND d.head_coordinator_id = ?)
                )",
            [$studentId, $staffId, $staffId, $staffId]
        );
    }
}
