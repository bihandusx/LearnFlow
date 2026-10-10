<?php
/**
 * Teacher scope and ownership rules.
 *
 * A teacher works only with the batches they are assigned to in
 * batch_teachers (as lead or assistant). Everything else is derived from
 * those batches:
 *
 *   batches      → batch_teachers.teacher_id = me
 *   courses      → courses of my batches (modules, resources, question banks)
 *   students     → students enrolled in my batches
 *   assessments  → assessments (assignments, quizzes) of my batches
 *   forums       → discussion forums of my batches
 *
 * Every teacher page calls these helpers before reading or changing a record
 * so a teacher can never see or modify another teacher's batches. The checks
 * are joins (never IN-lists), so they also work for a teacher with no batches.
 *
 * Note: the schema's triggers additionally require the teacher to be listed in
 * teacher_courses for the course when creating assessments, class sessions,
 * learning resources and forum posts; those trigger messages are shown to the
 * user through Db::friendlyError().
 */
final class TeacherRepository
{
    /** Enrolment statuses that count as "in the batch" for teaching purposes. */
    public const ENROLLED = ['Active', 'Completed'];

    /** timetable_slots.day_of_week: 1 = Monday ... 7 = Sunday (same as PHP date('N')). */
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** SQL fragment: course $col is taught by teacher ? through one of their batches. */
    private const TEACHES_COURSE_SQL = 'EXISTS (SELECT 1 FROM batch_teachers btc JOIN batches bc ON bc.batch_id = btc.batch_id
                                                 WHERE btc.teacher_id = ? AND bc.course_id = %s)';

    private static function teachesCourseSql(string $column): string
    {
        return sprintf(self::TEACHES_COURSE_SQL, $column);
    }

    /** Marks without trailing zeros: 88.00 → "88", 7.50 → "7.5". */
    public static function marks($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /* ------------------------------------------------------------------
     * Batches and courses
     * ------------------------------------------------------------------ */

    /** My batches with course, term, my role, enrolled count and next scheduled session. */
    public static function batches(mysqli $conn, int $teacherId, bool $includeCancelled = true): array
    {
        return Db::all(
            $conn,
            "SELECT b.batch_id, b.batch_name, b.course_id, b.term_id, b.max_students, b.start_date, b.end_date, b.status,
                    c.course_code, c.course_name, t.term_name, bt.teaching_role,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = b.batch_id AND e.enrollment_status = 'Active') AS enrolled,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id = b.batch_id AND e.enrollment_status = 'Pending') AS pending,
                    (SELECT MIN(TIMESTAMP(cs.class_date, cs.start_time)) FROM class_sessions cs
                      WHERE cs.batch_id = b.batch_id AND cs.status = 'scheduled'
                        AND TIMESTAMP(cs.class_date, cs.end_time) >= NOW()) AS next_session
               FROM batch_teachers bt
               JOIN batches b ON b.batch_id = bt.batch_id
               JOIN courses c ON c.course_id = b.course_id
               JOIN academic_terms t ON t.term_id = b.term_id
              WHERE bt.teacher_id = ?" . ($includeCancelled ? '' : " AND b.status <> 'cancelled'") . "
              ORDER BY FIELD(b.status, 'active', 'planned', 'completed', 'cancelled'), c.course_name, b.batch_name",
            [$teacherId]
        );
    }

    /** @return int[] */
    public static function batchIds(mysqli $conn, int $teacherId): array
    {
        $rows = Db::all($conn, 'SELECT batch_id FROM batch_teachers WHERE teacher_id = ?', [$teacherId]);
        return array_map('intval', array_column($rows, 'batch_id'));
    }

    public static function ownsBatch(mysqli $conn, int $teacherId, int $batchId): bool
    {
        return $batchId > 0 && (bool) Db::value(
            $conn,
            'SELECT COUNT(*) FROM batch_teachers WHERE teacher_id = ? AND batch_id = ?',
            [$teacherId, $batchId]
        );
    }

    /** One of my batches (with course + my role) or null. */
    public static function batch(mysqli $conn, int $teacherId, int $batchId): ?array
    {
        return Db::one(
            $conn,
            'SELECT b.*, c.course_code, c.course_name, t.term_name, bt.teaching_role
               FROM batch_teachers bt
               JOIN batches b ON b.batch_id = bt.batch_id
               JOIN courses c ON c.course_id = b.course_id
               JOIN academic_terms t ON t.term_id = b.term_id
              WHERE bt.teacher_id = ? AND bt.batch_id = ?',
            [$teacherId, $batchId]
        );
    }

    /** Distinct courses of my batches: course_id, course_code, course_name. */
    public static function courses(mysqli $conn, int $teacherId): array
    {
        return Db::all(
            $conn,
            'SELECT DISTINCT c.course_id, c.course_code, c.course_name
               FROM batch_teachers bt
               JOIN batches b ON b.batch_id = bt.batch_id
               JOIN courses c ON c.course_id = b.course_id
              WHERE bt.teacher_id = ?
              ORDER BY c.course_name',
            [$teacherId]
        );
    }

    /** @return int[] */
    public static function courseIds(mysqli $conn, int $teacherId): array
    {
        return array_map('intval', array_column(self::courses($conn, $teacherId), 'course_id'));
    }

    public static function teachesCourse(mysqli $conn, int $teacherId, int $courseId): bool
    {
        return $courseId > 0 && (bool) Db::value(
            $conn,
            'SELECT COUNT(*) FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id WHERE bt.teacher_id = ? AND b.course_id = ?',
            [$teacherId, $courseId]
        );
    }

    /* ------------------------------------------------------------------
     * Students
     * ------------------------------------------------------------------ */

    /** Is the student enrolled (Active, Pending or Completed) in one of my batches? */
    public static function teachesStudent(mysqli $conn, int $teacherId, int $studentId): bool
    {
        return $studentId > 0 && (bool) Db::value(
            $conn,
            "SELECT COUNT(*)
               FROM enrollments e
               JOIN batch_teachers bt ON bt.batch_id = e.batch_id
              WHERE bt.teacher_id = ? AND e.student_id = ?
                AND e.enrollment_status IN ('Active','Pending','Completed')",
            [$teacherId, $studentId]
        );
    }

    /**
     * Enrolments in my batches (one row per student + batch), optionally
     * filtered by batch and a name / registration no / email search.
     * Includes the attendance rate of the student in that batch.
     */
    public static function students(mysqli $conn, int $teacherId, int $batchId = 0, string $search = ''): array
    {
        $sql = "SELECT e.enrollment_id, e.enrollment_status, e.enrollment_date, e.batch_id,
                       u.user_id AS student_id, u.fullname, u.email, u.phone, s.registration_no,
                       b.batch_name, c.course_code, c.course_name,
                       (SELECT COUNT(*) FROM attendance a JOIN class_sessions cs ON cs.session_id = a.session_id
                         WHERE cs.batch_id = e.batch_id AND a.student_id = e.student_id) AS sessions_marked,
                       (SELECT COUNT(*) FROM attendance a JOIN class_sessions cs ON cs.session_id = a.session_id
                         WHERE cs.batch_id = e.batch_id AND a.student_id = e.student_id
                           AND a.attendance_status IN ('present','late')) AS sessions_attended
                  FROM enrollments e
                  JOIN batch_teachers bt ON bt.batch_id = e.batch_id AND bt.teacher_id = ?
                  JOIN batches b ON b.batch_id = e.batch_id
                  JOIN courses c ON c.course_id = b.course_id
                  JOIN students s ON s.student_id = e.student_id
                  JOIN user_accounts u ON u.user_id = e.student_id
                 WHERE e.enrollment_status IN ('Active','Pending','Completed')";
        $params = [$teacherId];
        if ($batchId > 0) {
            $sql .= ' AND e.batch_id = ?';
            $params[] = $batchId;
        }
        if ($search !== '') {
            $sql .= ' AND (u.fullname LIKE ? OR s.registration_no LIKE ? OR u.email LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }
        $sql .= ' ORDER BY u.fullname, c.course_name, b.batch_name';
        return Db::all($conn, $sql, $params);
    }

    /** Students who can be marked in a batch (Active / Completed enrolments). */
    public static function batchRoster(mysqli $conn, int $batchId): array
    {
        return Db::all(
            $conn,
            "SELECT u.user_id AS student_id, u.fullname, s.registration_no, e.enrollment_status
               FROM enrollments e
               JOIN students s ON s.student_id = e.student_id
               JOIN user_accounts u ON u.user_id = e.student_id
              WHERE e.batch_id = ? AND e.enrollment_status IN ('Active','Completed')
              ORDER BY u.fullname",
            [$batchId]
        );
    }

    /** User ids of students actively enrolled in a batch (for notifications). */
    public static function activeStudentIds(mysqli $conn, int $batchId): array
    {
        $rows = Db::all($conn, "SELECT student_id FROM enrollments WHERE batch_id = ? AND enrollment_status = 'Active'", [$batchId]);
        return array_map('intval', array_column($rows, 'student_id'));
    }

    /** Send the same in-app notification to every active student of a batch. */
    public static function notifyBatch(mysqli $conn, int $batchId, string $title, string $message, ?string $link = null): int
    {
        $ids = self::activeStudentIds($conn, $batchId);
        foreach ($ids as $studentId) {
            Notifier::send($conn, $studentId, $title, $message, $link);
        }
        return count($ids);
    }

    /** Notify the coordinators of a course (e.g. a resource is waiting for approval). */
    public static function notifyCoordinators(mysqli $conn, int $courseId, string $title, string $message, ?string $link = null): void
    {
        $rows = Db::all(
            $conn,
            "SELECT cca.coordinator_id FROM course_coordinator_assignments cca
               JOIN user_accounts u ON u.user_id = cca.coordinator_id AND u.status = 'active'
              WHERE cca.course_id = ?",
            [$courseId]
        );
        foreach ($rows as $row) {
            Notifier::send($conn, (int) $row['coordinator_id'], $title, $message, $link);
        }
    }

    /* ------------------------------------------------------------------
     * Modules and learning resources (course level)
     * ------------------------------------------------------------------ */

    /** Modules of my courses (optionally one course) with resource counts. */
    public static function modules(mysqli $conn, int $teacherId, int $courseId = 0): array
    {
        $sql = "SELECT m.*, c.course_code, c.course_name,
                       (SELECT COUNT(*) FROM learning_resources lr WHERE lr.module_id = m.module_id) AS resource_count,
                       (SELECT COUNT(*) FROM learning_resources lr WHERE lr.module_id = m.module_id AND lr.approval_status = 'approved') AS approved_count
                  FROM modules m
                  JOIN courses c ON c.course_id = m.course_id
                 WHERE " . self::teachesCourseSql('m.course_id');
        $params = [$teacherId];
        if ($courseId > 0) {
            $sql .= ' AND m.course_id = ?';
            $params[] = $courseId;
        }
        $sql .= ' ORDER BY c.course_name, m.module_order';
        return Db::all($conn, $sql, $params);
    }

    /** Module row (with course) if it belongs to one of my courses, otherwise null. */
    public static function module(mysqli $conn, int $teacherId, int $moduleId): ?array
    {
        return Db::one(
            $conn,
            'SELECT m.*, c.course_code, c.course_name
               FROM modules m JOIN courses c ON c.course_id = m.course_id
              WHERE m.module_id = ? AND ' . self::teachesCourseSql('m.course_id'),
            [$moduleId, $teacherId]
        );
    }

    public static function ownsModule(mysqli $conn, int $teacherId, int $moduleId): bool
    {
        return self::module($conn, $teacherId, $moduleId) !== null;
    }

    /**
     * Validate module input for add / edit. Module names and order numbers are
     * unique per course (uq_module_name, uq_module_order), so duplicates are
     * reported as field errors instead of a database error.
     */
    public static function validateModule(mysqli $conn, array $data, int $courseId, int $excludeModuleId = 0): array
    {
        $v = (new Validator($data))
            ->required('module_name', 'Module name')->max('module_name', 150, 'Module name')
            ->required('module_order', 'Order')->numeric('module_order', 'Order', 1, 999)
            ->max('description', 5000, 'Description');
        $v->check(ctype_digit($v->value('module_order')) || $v->value('module_order') === '', 'module_order', 'Order must be a whole number.');

        if (!$v->fails()) {
            if (Db::value($conn, 'SELECT COUNT(*) FROM modules WHERE course_id = ? AND module_name = ? AND module_id <> ?', [$courseId, $v->value('module_name'), $excludeModuleId])) {
                $v->check(false, 'module_name', 'This course already has a module with that name.');
            }
            if (Db::value($conn, 'SELECT COUNT(*) FROM modules WHERE course_id = ? AND module_order = ? AND module_id <> ?', [$courseId, (int) $v->value('module_order'), $excludeModuleId])) {
                $v->check(false, 'module_order', 'Another module of this course already uses that position.');
            }
        }
        return $v->errors();
    }

    /** Learning resource (any uploader) of one of my courses, or null. */
    public static function resource(mysqli $conn, int $teacherId, int $resourceId): ?array
    {
        return Db::one(
            $conn,
            'SELECT lr.*, m.course_id, m.module_name
               FROM learning_resources lr JOIN modules m ON m.module_id = lr.module_id
              WHERE lr.resource_id = ? AND ' . self::teachesCourseSql('m.course_id'),
            [$resourceId, $teacherId]
        );
    }

    /* ------------------------------------------------------------------
     * Class sessions
     * ------------------------------------------------------------------ */

    /** Class session of one of my batches, or null. */
    public static function session(mysqli $conn, int $teacherId, int $sessionId): ?array
    {
        return Db::one(
            $conn,
            'SELECT cs.*, cr.room_name, u.fullname AS teacher_name
               FROM class_sessions cs
               JOIN batch_teachers bt ON bt.batch_id = cs.batch_id AND bt.teacher_id = ?
               LEFT JOIN classrooms cr ON cr.classroom_id = cs.classroom_id
               LEFT JOIN user_accounts u ON u.user_id = cs.teacher_id
              WHERE cs.session_id = ?',
            [$teacherId, $sessionId]
        );
    }

    /**
     * Weekly timetable slots of my batches that are in effect on $date
     * (default today). $day limits to one weekday (1 = Monday ... 7 = Sunday).
     */
    public static function timetable(mysqli $conn, int $teacherId, ?int $day = null, ?string $date = null): array
    {
        $date = $date ?? date('Y-m-d');
        $sql = "SELECT ts.*, b.batch_name, c.course_code, c.course_name, cr.room_code, cr.room_name,
                       u.fullname AS teacher_name, bt.teaching_role
                  FROM timetable_slots ts
                  JOIN batch_teachers bt ON bt.batch_id = ts.batch_id AND bt.teacher_id = ?
                  JOIN batches b ON b.batch_id = ts.batch_id
                  JOIN courses c ON c.course_id = b.course_id
                  LEFT JOIN classrooms cr ON cr.classroom_id = ts.classroom_id
                  LEFT JOIN user_accounts u ON u.user_id = ts.teacher_id
                 WHERE ts.status = 'active' AND b.status IN ('planned','active')
                   AND (ts.effective_from IS NULL OR ts.effective_from <= ?)
                   AND (ts.effective_to IS NULL OR ts.effective_to >= ?)";
        $params = [$teacherId, $date, $date];
        if ($day !== null) {
            $sql .= ' AND ts.day_of_week = ?';
            $params[] = $day;
        }
        $sql .= ' ORDER BY ts.day_of_week, ts.start_time';
        return Db::all($conn, $sql, $params);
    }

    /* ------------------------------------------------------------------
     * Assessments
     * ------------------------------------------------------------------ */

    /** Assessment of one of my batches (optionally of a given type), or null. */
    public static function assessment(mysqli $conn, int $teacherId, int $assessmentId, ?string $type = null): ?array
    {
        $sql = 'SELECT a.*, b.batch_name, b.course_id, c.course_code, c.course_name
                  FROM assessments a
                  JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
                  JOIN batches b ON b.batch_id = a.batch_id
                  JOIN courses c ON c.course_id = b.course_id
                 WHERE a.assessment_id = ?';
        $params = [$teacherId, $assessmentId];
        if ($type !== null) {
            $sql .= ' AND a.assessment_type = ?';
            $params[] = $type;
        }
        return Db::one($conn, $sql, $params);
    }

    /** Assignment (assessment + assignments subtype) of one of my batches, or null. */
    public static function assignment(mysqli $conn, int $teacherId, int $assignmentId): ?array
    {
        $row = self::assessment($conn, $teacherId, $assignmentId, 'assignment');
        if (!$row) {
            return null;
        }
        $sub = Db::one($conn, 'SELECT * FROM assignments WHERE assignment_id = ?', [$assignmentId]);
        return $sub ? array_merge($row, $sub) : null;
    }

    public static function ownsAssignment(mysqli $conn, int $teacherId, int $assignmentId): bool
    {
        return self::assignment($conn, $teacherId, $assignmentId) !== null;
    }

    /** Assignment submission whose assignment belongs to one of my batches, or null. */
    public static function submission(mysqli $conn, int $teacherId, int $submissionId): ?array
    {
        return Db::one(
            $conn,
            'SELECT sub.*, a.title AS assignment_title, a.total_marks, a.batch_id, u.fullname AS student_name
               FROM assignment_submissions sub
               JOIN assessments a ON a.assessment_id = sub.assignment_id
               JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
               JOIN user_accounts u ON u.user_id = sub.student_id
              WHERE sub.submission_id = ?',
            [$teacherId, $submissionId]
        );
    }

    /** Number of submissions in my batches still waiting for marks. */
    public static function ungradedCount(mysqli $conn, int $teacherId): int
    {
        return (int) Db::value(
            $conn,
            "SELECT COUNT(*)
               FROM assignment_submissions sub
               JOIN assessments a ON a.assessment_id = sub.assignment_id
               JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
              WHERE sub.submission_status IN ('Submitted','Late')",
            [$teacherId]
        );
    }

    /* ------------------------------------------------------------------
     * Discussions and announcements
     * ------------------------------------------------------------------ */

    /** Discussion forum of one of my batches, or null. */
    public static function forum(mysqli $conn, int $teacherId, int $forumId): ?array
    {
        return Db::one(
            $conn,
            'SELECT f.*, b.batch_name, c.course_code, c.course_name
               FROM discussion_forums f
               JOIN batch_teachers bt ON bt.batch_id = f.batch_id AND bt.teacher_id = ?
               JOIN batches b ON b.batch_id = f.batch_id
               JOIN courses c ON c.course_id = b.course_id
              WHERE f.forum_id = ?',
            [$teacherId, $forumId]
        );
    }

    /** Discussion post in a forum of one of my batches, or null. */
    public static function post(mysqli $conn, int $teacherId, int $postId): ?array
    {
        return Db::one(
            $conn,
            'SELECT p.*, f.batch_id, f.status AS forum_status
               FROM discussion_posts p
               JOIN discussion_forums f ON f.forum_id = p.forum_id
               JOIN batch_teachers bt ON bt.batch_id = f.batch_id AND bt.teacher_id = ?
              WHERE p.post_id = ?',
            [$teacherId, $postId]
        );
    }

    /** Reply to a post in a forum of one of my batches, or null. */
    public static function reply(mysqli $conn, int $teacherId, int $replyId): ?array
    {
        return Db::one(
            $conn,
            'SELECT r.*, p.forum_id
               FROM discussion_replies r
               JOIN discussion_posts p ON p.post_id = r.post_id
               JOIN discussion_forums f ON f.forum_id = p.forum_id
               JOIN batch_teachers bt ON bt.batch_id = f.batch_id AND bt.teacher_id = ?
              WHERE r.reply_id = ?',
            [$teacherId, $replyId]
        );
    }

    /** Announcement written by me for one of my batches, or null. */
    public static function announcement(mysqli $conn, int $teacherId, int $announcementId): ?array
    {
        return Db::one(
            $conn,
            'SELECT an.*
               FROM announcements an
               JOIN batch_teachers bt ON bt.batch_id = an.batch_id AND bt.teacher_id = ?
              WHERE an.announcement_id = ? AND an.author_user_id = ?',
            [$teacherId, $announcementId, $teacherId]
        );
    }

    /* ------------------------------------------------------------------
     * Files in uploads/ (not web-accessible)
     * ------------------------------------------------------------------ */

    /**
     * Resolve a stored file_url ("uploads/..." or "../uploads/...") to an
     * absolute path that is guaranteed to stay inside the uploads folder.
     * Returns null for remote URLs, missing files and path-traversal attempts.
     */
    public static function uploadedFilePath(string $fileUrl): ?string
    {
        $fileUrl = str_replace('\\', '/', trim($fileUrl));
        if ($fileUrl === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $fileUrl)) {
            return null;
        }
        $relative = preg_replace('~^(\./|\.\./|/)+~', '', $fileUrl);
        $root = realpath(BASE_PATH . '/uploads');
        $path = realpath(BASE_PATH . '/' . $relative);
        if ($root === false || $path === false || !is_file($path)) {
            return null;
        }
        return str_starts_with($path, $root . DIRECTORY_SEPARATOR) ? $path : null;
    }

    /** Stream a file from uploads/ to the browser and stop. */
    public static function streamFile(string $path, string $downloadName, bool $inline): void
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $downloadName) ?: 'file';
        $inline = $inline && inline_safe_mime($mime);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit();
    }
}
