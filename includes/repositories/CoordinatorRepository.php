<?php
/**
 * Authority scope of an Academic Coordinator.
 *
 * A coordinator is responsible for a course when
 *   1. they are assigned to it in course_coordinator_assignments, OR
 *   2. they head the course's department (departments.head_coordinator_id).
 *
 * The same rule is enforced by the database triggers for resource approval
 * and academic reports. Every coordinator page uses this class to
 *   - limit lists to "my" courses (courseIds() + in()),
 *   - check ownership of every record a POST wants to change
 *     (ownsCourse(), ownsBatch(), ownsModule(), ...).
 *
 * Typical use in a page:
 *   $ids = CoordinatorRepository::courseIds($conn, $coordinatorId);
 *   $rows = Db::all($conn, 'SELECT ... WHERE b.course_id IN (' . CoordinatorRepository::in($ids) . ')', $ids);
 */
final class CoordinatorRepository
{
    /** @var array<int, int[]> course ids per coordinator, cached for the request */
    private static array $cache = [];

    /** Ids of all courses the coordinator is responsible for. */
    public static function courseIds(mysqli $conn, int $coordinatorId): array
    {
        if (!isset(self::$cache[$coordinatorId])) {
            $rows = Db::all(
                $conn,
                'SELECT course_id FROM course_coordinator_assignments WHERE coordinator_id = ?
                 UNION
                 SELECT c.course_id FROM courses c
                   JOIN departments d ON d.department_id = c.department_id
                  WHERE d.head_coordinator_id = ?',
                [$coordinatorId, $coordinatorId]
            );
            self::$cache[$coordinatorId] = array_map('intval', array_column($rows, 'course_id'));
            sort(self::$cache[$coordinatorId]);
        }
        return self::$cache[$coordinatorId];
    }

    /**
     * Placeholder list for an IN (...) clause: "?,?,?".
     * An empty scope returns "NULL" so `IN (NULL)` simply matches nothing.
     */
    public static function in(array $ids): string
    {
        return $ids ? implode(',', array_fill(0, count($ids), '?')) : 'NULL';
    }

    public static function ownsCourse(mysqli $conn, int $coordinatorId, int $courseId): bool
    {
        return $courseId > 0 && in_array($courseId, self::courseIds($conn, $coordinatorId), true);
    }

    public static function ownsBatch(mysqli $conn, int $coordinatorId, int $batchId): bool
    {
        $courseId = (int) Db::value($conn, 'SELECT course_id FROM batches WHERE batch_id = ?', [$batchId]);
        return self::ownsCourse($conn, $coordinatorId, $courseId);
    }

    public static function ownsModule(mysqli $conn, int $coordinatorId, int $moduleId): bool
    {
        $courseId = (int) Db::value($conn, 'SELECT course_id FROM modules WHERE module_id = ?', [$moduleId]);
        return self::ownsCourse($conn, $coordinatorId, $courseId);
    }

    /** Assessment (assignment / quiz / exam) -> batch -> course. */
    public static function ownsAssessment(mysqli $conn, int $coordinatorId, int $assessmentId): bool
    {
        $courseId = (int) Db::value(
            $conn,
            'SELECT b.course_id FROM assessments a JOIN batches b ON b.batch_id = a.batch_id WHERE a.assessment_id = ?',
            [$assessmentId]
        );
        return self::ownsCourse($conn, $coordinatorId, $courseId);
    }

    /** Learning resource (material, tute, recording) -> module -> course. */
    public static function ownsResource(mysqli $conn, int $coordinatorId, int $resourceId): bool
    {
        $courseId = (int) Db::value(
            $conn,
            'SELECT m.course_id FROM learning_resources lr JOIN modules m ON m.module_id = lr.module_id WHERE lr.resource_id = ?',
            [$resourceId]
        );
        return self::ownsCourse($conn, $coordinatorId, $courseId);
    }

    /** Courses in scope with department name (for lists and select boxes). */
    public static function courses(mysqli $conn, int $coordinatorId): array
    {
        $ids = self::courseIds($conn, $coordinatorId);
        return Db::all(
            $conn,
            'SELECT c.course_id, c.course_code, c.course_name, c.status, c.duration_weeks, c.course_fee,
                    c.department_id, d.department_name
               FROM courses c
               LEFT JOIN departments d ON d.department_id = c.department_id
              WHERE c.course_id IN (' . self::in($ids) . ')
              ORDER BY d.department_name, c.course_name',
            $ids
        );
    }

    /** Batches of the courses in scope (optionally of one course), newest first. */
    public static function batches(mysqli $conn, int $coordinatorId, int $courseId = 0): array
    {
        $ids = self::courseIds($conn, $coordinatorId);
        $params = $ids;
        $extra = '';
        if ($courseId > 0) {
            $extra = ' AND b.course_id = ?';
            $params[] = $courseId;
        }
        return Db::all(
            $conn,
            'SELECT b.batch_id, b.batch_name, b.course_id, b.term_id, b.max_students, b.start_date, b.end_date, b.status,
                    c.course_code, c.course_name, t.term_name
               FROM batches b
               JOIN courses c ON c.course_id = b.course_id
               JOIN academic_terms t ON t.term_id = b.term_id
              WHERE b.course_id IN (' . self::in($ids) . ')' . $extra . '
              ORDER BY FIELD(b.status, \'active\', \'planned\', \'completed\', \'cancelled\'), c.course_name, b.batch_name',
            $params
        );
    }

    /** Teachers assigned to a batch (lead first). */
    public static function batchTeachers(mysqli $conn, int $batchId): array
    {
        return Db::all(
            $conn,
            "SELECT bt.teacher_id, bt.teaching_role, bt.assigned_at, u.fullname, u.email, u.status
               FROM batch_teachers bt
               JOIN user_accounts u ON u.user_id = bt.teacher_id
              WHERE bt.batch_id = ?
              ORDER BY FIELD(bt.teaching_role, 'lead', 'assistant'), u.fullname",
            [$batchId]
        );
    }

    /** Is the teacher assigned (lead or assistant) to the batch? */
    public static function teachesBatch(mysqli $conn, int $teacherId, int $batchId): bool
    {
        return (bool) Db::value($conn, 'SELECT COUNT(*) FROM batch_teachers WHERE batch_id = ? AND teacher_id = ?', [$batchId, $teacherId]);
    }

    /** Active teacher accounts (only these can be given new teaching work). */
    public static function activeTeachers(mysqli $conn): array
    {
        return Db::all(
            $conn,
            "SELECT u.user_id, u.fullname, t.specialization, d.department_name
               FROM teachers t
               JOIN user_accounts u ON u.user_id = t.teacher_id
               LEFT JOIN departments d ON d.department_id = t.department_id
              WHERE u.status = 'active'
              ORDER BY u.fullname"
        );
    }

    /** Academic terms that can still receive batches (not cancelled). */
    public static function terms(mysqli $conn, bool $includeClosed = false): array
    {
        $where = $includeClosed ? '' : "WHERE status IN ('planned', 'active')";
        return Db::all($conn, "SELECT term_id, term_name, start_date, end_date, status FROM academic_terms $where ORDER BY start_date DESC");
    }

    /** Departments the coordinator heads. */
    public static function headedDepartments(mysqli $conn, int $coordinatorId): array
    {
        return Db::all(
            $conn,
            'SELECT department_id, department_code, department_name, status FROM departments WHERE head_coordinator_id = ? ORDER BY department_name',
            [$coordinatorId]
        );
    }

    /** Courses the coordinator is directly assigned to (with the lead flag). */
    public static function assignedCourses(mysqli $conn, int $coordinatorId): array
    {
        return Db::all(
            $conn,
            'SELECT c.course_id, c.course_code, c.course_name, cca.is_lead, cca.assigned_at
               FROM course_coordinator_assignments cca
               JOIN courses c ON c.course_id = cca.course_id
              WHERE cca.coordinator_id = ?
              ORDER BY c.course_name',
            [$coordinatorId]
        );
    }

    /**
     * Assign a teacher to a batch (or change their role).
     *
     * Business rules:
     *  - only active teacher accounts may be assigned;
     *  - a batch has at most one lead teacher: assigning a new lead turns the
     *    current lead into an assistant;
     *  - the teacher is also linked to the course in teacher_courses, because
     *    the class-session, assessment and resource triggers check that table.
     */
    public static function assignTeacher(mysqli $conn, int $coordinatorId, int $batchId, int $teacherId, string $role): void
    {
        if (!in_array($role, ['lead', 'assistant'], true)) {
            throw new RuntimeException('Choose lead or assistant as the teaching role.');
        }
        $isActive = Db::value(
            $conn,
            "SELECT COUNT(*) FROM teachers t JOIN user_accounts u ON u.user_id = t.teacher_id WHERE t.teacher_id = ? AND u.status = 'active'",
            [$teacherId]
        );
        if (!$isActive) {
            throw new RuntimeException('Only active teachers can be assigned to a batch.');
        }
        $courseId = (int) Db::value($conn, 'SELECT course_id FROM batches WHERE batch_id = ?', [$batchId]);

        Db::transaction($conn, static function (mysqli $conn) use ($coordinatorId, $batchId, $teacherId, $role, $courseId): void {
            if ($role === 'lead') {
                Db::exec($conn, "UPDATE batch_teachers SET teaching_role = 'assistant' WHERE batch_id = ? AND teaching_role = 'lead' AND teacher_id <> ?", [$batchId, $teacherId]);
            }
            Db::exec(
                $conn,
                'INSERT INTO batch_teachers (batch_id, teacher_id, teaching_role, assigned_by_coordinator_id)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE teaching_role = VALUES(teaching_role), assigned_by_coordinator_id = VALUES(assigned_by_coordinator_id)',
                [$batchId, $teacherId, $role, $coordinatorId]
            );
            Db::exec(
                $conn,
                'INSERT IGNORE INTO teacher_courses (teacher_id, course_id, assigned_by_coordinator_id) VALUES (?, ?, ?)',
                [$teacherId, $courseId, $coordinatorId]
            );
        });
    }

    /**
     * Approve or reject a pending learning resource (material, tute or recording).
     *
     *  - only resources of the coordinator's own courses can be reviewed;
     *  - a reason is required when rejecting (it is sent to the uploader);
     *  - approved_by_coordinator_id records the reviewer for both decisions;
     *    trg_resource_uploader_before_update re-checks the coordinator's
     *    responsibility for the course in the database.
     */
    public static function reviewResource(mysqli $conn, int $coordinatorId, int $resourceId, string $decision, string $note): array
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Invalid decision.');
        }
        if (!self::ownsResource($conn, $coordinatorId, $resourceId)) {
            throw new RuntimeException('You can only review resources of courses you coordinate.');
        }
        if ($decision === 'rejected' && $note === '') {
            throw new RuntimeException('Please give a reason when rejecting, so the teacher knows what to change.');
        }

        $resource = Db::one(
            $conn,
            'SELECT lr.resource_id, lr.title, lr.resource_type, lr.uploaded_by_user_id, lr.approval_status, c.course_name
               FROM learning_resources lr
               JOIN modules m ON m.module_id = lr.module_id
               JOIN courses c ON c.course_id = m.course_id
              WHERE lr.resource_id = ?',
            [$resourceId]
        );
        if (!$resource || $resource['approval_status'] !== 'pending') {
            throw new RuntimeException('This resource has already been reviewed.');
        }

        Db::exec(
            $conn,
            "UPDATE learning_resources SET approval_status = ?, approved_by_coordinator_id = ? WHERE resource_id = ? AND approval_status = 'pending'",
            [$decision, $coordinatorId, $resourceId]
        );

        $kind = $resource['resource_type'] === 'recording' ? 'Recording' : 'Resource';
        $message = sprintf('"%s" (%s) was %s by your coordinator.', $resource['title'], $resource['course_name'], $decision);
        if ($note !== '') {
            $message .= ' Note: ' . $note;
        }
        Notifier::send(
            $conn,
            (int) $resource['uploaded_by_user_id'],
            $kind . ' ' . $decision,
            $message,
            $resource['resource_type'] === 'recording' ? 'teacher/recordings.php' : 'teacher/resources.php'
        );
        AuditLog::record($conn, 'resource_' . $decision, 'learning_resource', $resourceId, $kind . ' "' . $resource['title'] . '" ' . $decision . ($note !== '' ? ': ' . $note : ''));

        return $resource;
    }
}
