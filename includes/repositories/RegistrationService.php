<?php
/**
 * Self-registration and the approval workflow that follows it.
 *
 *  Student  -> account is active immediately; gets the next LF-STU-#### number.
 *  Parent   -> account is active; may ask to be linked to a child. The link is
 *              only created after the Registrar approves it (the request
 *              records whether the child's date of birth matched).
 *  Teacher  -> account is forced to "pending" by the database trigger and an
 *              application is stored; an administrator approves or rejects it
 *              through sp_review_teacher_registration.
 *
 * Admin / Coordinator accounts can never be self-registered (the trigger
 * blocks them); staff create those from the admin portal.
 */
final class RegistrationService
{
    public const RELATIONSHIPS = ['Mother', 'Father', 'Guardian', 'Other'];

    /** Create the user_accounts row; the AFTER INSERT trigger adds the role subtype row. */
    private static function createUser(mysqli $conn, array $d, string $role): int
    {
        return Db::insert(
            $conn,
            'INSERT INTO user_accounts (fullname, email, password, phone, address, status, role) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $d['fullname'],
                strtolower($d['email']),
                password_hash($d['password'], PASSWORD_DEFAULT),
                $d['phone'] ?: null,
                $d['address'] ?: null,
                $role === 'Teacher' ? 'pending' : 'active',
                $role,
            ]
        );
    }

    public static function emailTaken(mysqli $conn, string $email): bool
    {
        return (bool) Db::value($conn, 'SELECT COUNT(*) FROM user_accounts WHERE email = ?', [strtolower(trim($email))]);
    }

    public static function nicTaken(mysqli $conn, string $nic): bool
    {
        return (bool) Db::value($conn, 'SELECT COUNT(*) FROM students WHERE nic_hash = ?', [Crypto::blindIndex(strtoupper($nic))]);
    }

    /** Next registration number, e.g. LF-STU-0011 (locks the rows to avoid duplicates). */
    public static function nextRegistrationNo(mysqli $conn): string
    {
        $next = (int) Db::value(
            $conn,
            "SELECT COALESCE(MAX(CAST(SUBSTRING(registration_no, 8) AS UNSIGNED)), 0) + 1
               FROM students WHERE registration_no LIKE 'LF-STU-%' FOR UPDATE"
        );
        return sprintf('LF-STU-%04d', $next);
    }

    public static function registerStudent(mysqli $conn, array $d): array
    {
        return Db::transaction($conn, function () use ($conn, $d) {
            $id = self::createUser($conn, $d, 'Student');
            $regNo = self::nextRegistrationNo($conn);
            $nic = strtoupper(trim($d['nic'] ?? ''));

            Db::exec(
                $conn,
                'UPDATE students
                    SET registration_no = ?, nic = ?, nic_hash = ?, date_of_birth = ?, gender = ?,
                        preferred_course_id = ?, guardian_name = ?, guardian_phone = ?
                  WHERE student_id = ?',
                [
                    $regNo,
                    $nic !== '' ? Crypto::encrypt($nic) : null,
                    $nic !== '' ? Crypto::blindIndex($nic) : null,
                    $d['date_of_birth'],
                    $d['gender'] ?: null,
                    $d['preferred_course_id'] ? (int) $d['preferred_course_id'] : null,
                    $d['guardian_name'] ?: null,
                    $d['guardian_phone'] ?: null,
                    $id,
                ]
            );

            AuditLog::record($conn, 'register', 'student', $id, "Student self-registered ($regNo)", $id);
            Notifier::sendToRole($conn, 'Admin', 'New student registration', $d['fullname'] . " registered as a student ($regNo).", 'admin/students.php');

            return ['user_id' => $id, 'registration_no' => $regNo];
        });
    }

    public static function registerParent(mysqli $conn, array $d): array
    {
        return Db::transaction($conn, function () use ($conn, $d) {
            $id = self::createUser($conn, $d, 'Parent');
            AuditLog::record($conn, 'register', 'parent', $id, 'Parent self-registered', $id);

            $link = null;
            if (!empty($d['child_registration_no'])) {
                $link = self::requestParentLink($conn, $id, $d['child_registration_no'], $d['child_dob'], $d['relationship_type']);
            }
            return ['user_id' => $id, 'link' => $link];
        });
    }

    public static function registerTeacher(mysqli $conn, array $d): array
    {
        return Db::transaction($conn, function () use ($conn, $d) {
            $id = self::createUser($conn, $d, 'Teacher');

            Db::exec(
                $conn,
                'UPDATE teachers SET qualification = ?, specialization = ?, department_id = ?, experience_years = ?, employment_type = ? WHERE teacher_id = ?',
                [
                    $d['highest_qualification'],
                    $d['specialization'] ?: null,
                    $d['preferred_department_id'] ? (int) $d['preferred_department_id'] : null,
                    $d['experience_years'] !== '' ? (int) $d['experience_years'] : null,
                    $d['employment_type'] ?: 'full_time',
                    $id,
                ]
            );
            Db::exec(
                $conn,
                'INSERT INTO teacher_applications (teacher_id, preferred_department_id, highest_qualification, experience_summary, cv_link) VALUES (?, ?, ?, ?, ?)',
                [
                    $id,
                    $d['preferred_department_id'] ? (int) $d['preferred_department_id'] : null,
                    $d['highest_qualification'],
                    $d['experience_summary'] ?: null,
                    $d['cv_link'] ?: null,
                ]
            );

            AuditLog::record($conn, 'register', 'teacher', $id, 'Teacher application submitted', $id);
            Notifier::sendToRole($conn, 'Admin', 'New teacher application', $d['fullname'] . ' applied to join as a teacher.', 'admin/approvals.php');

            return ['user_id' => $id];
        });
    }

    /**
     * Parent asks to be linked to a child (registration number + date of birth).
     * Returns ['ok' => bool, 'message' => string].
     */
    public static function requestParentLink(mysqli $conn, int $parentId, string $regNo, string $dob, string $relationship): array
    {
        $regNo = strtoupper(trim($regNo));
        $student = Db::one($conn, 'SELECT student_id, date_of_birth FROM students WHERE registration_no = ?', [$regNo]);

        if ($student && ParentRepository::isLinked($conn, $parentId, (int) $student['student_id'])) {
            return ['ok' => false, 'message' => 'This student is already linked to your account.'];
        }

        $pending = Db::value(
            $conn,
            "SELECT COUNT(*) FROM parent_link_requests WHERE parent_id = ? AND registration_no = ? AND status = 'pending'",
            [$parentId, $regNo]
        );
        if ($pending) {
            return ['ok' => false, 'message' => 'You already have a pending request for this student.'];
        }

        $dobMatches = $student && $student['date_of_birth'] === $dob;
        $requestId = Db::insert(
            $conn,
            'INSERT INTO parent_link_requests (parent_id, student_id, registration_no, student_dob, relationship_type, dob_matches) VALUES (?, ?, ?, ?, ?, ?)',
            [$parentId, $student ? (int) $student['student_id'] : null, $regNo, $dob, $relationship, $dobMatches ? 1 : 0]
        );

        AuditLog::record($conn, 'link_requested', 'parent_link_request', $requestId, "Parent requested link to $regNo", $parentId);
        Notifier::sendToRole($conn, 'Admin', 'Parent link request', "A parent asked to be linked to student $regNo.", 'admin/approvals.php');

        return ['ok' => true, 'message' => 'Your request to link student ' . $regNo . ' was sent to the institute office for verification.'];
    }

    /** Admin decision on a teacher application (uses the stored procedure). */
    public static function reviewTeacher(mysqli $conn, int $adminId, int $teacherId, string $decision, string $remarks): void
    {
        $stmt = $conn->prepare('CALL sp_review_teacher_registration(?, ?, ?, ?)');
        $stmt->bind_param('iiss', $adminId, $teacherId, $decision, $remarks);
        $stmt->execute();
        $stmt->close();
        while ($conn->more_results() && $conn->next_result()) {
            // flush procedure result sets
        }

        AuditLog::record($conn, 'teacher_' . $decision, 'teacher', $teacherId, 'Teacher application ' . $decision . ($remarks !== '' ? ": $remarks" : ''));
        Notifier::send(
            $conn,
            $teacherId,
            $decision === 'approved' ? 'Application approved' : 'Application not approved',
            $decision === 'approved'
                ? 'Welcome to LearnFlow! Your teacher account is now active. A coordinator will assign you to batches.'
                : 'Your teacher application was not approved.' . ($remarks !== '' ? " Reason: $remarks" : '')
        );
    }

    /** Admin decision on a parent-child link request. */
    public static function reviewLinkRequest(mysqli $conn, int $adminId, int $requestId, string $decision, string $note): void
    {
        $request = Db::one($conn, "SELECT * FROM parent_link_requests WHERE request_id = ? AND status = 'pending'", [$requestId]);
        if (!$request) {
            throw new RuntimeException('This request has already been reviewed.');
        }
        if ($decision === 'approved' && !$request['student_id']) {
            throw new RuntimeException('No student has this registration number, so the request cannot be approved.');
        }

        Db::transaction($conn, function () use ($conn, $adminId, $request, $decision, $note) {
            if ($decision === 'approved') {
                Db::exec(
                    $conn,
                    'INSERT IGNORE INTO parent_student (parent_id, student_id, relationship_type) VALUES (?, ?, ?)',
                    [(int) $request['parent_id'], (int) $request['student_id'], $request['relationship_type']]
                );
            }
            Db::exec(
                $conn,
                'UPDATE parent_link_requests SET status = ?, review_note = ?, reviewed_by_admin_id = ?, reviewed_at = NOW() WHERE request_id = ?',
                [$decision, $note !== '' ? $note : null, $adminId, (int) $request['request_id']]
            );
        });

        AuditLog::record($conn, 'link_' . $decision, 'parent_link_request', (int) $request['request_id'], 'Parent link ' . $decision . ' for ' . $request['registration_no']);
        Notifier::send(
            $conn,
            (int) $request['parent_id'],
            $decision === 'approved' ? 'Child linked to your account' : 'Link request not approved',
            $decision === 'approved'
                ? 'You can now follow student ' . $request['registration_no'] . ' in your parent portal.'
                : 'Your request to link ' . $request['registration_no'] . ' was not approved.' . ($note !== '' ? " Reason: $note" : ''),
            $decision === 'approved' ? 'parent/dashboard.php' : 'parent/children.php'
        );
    }
}
