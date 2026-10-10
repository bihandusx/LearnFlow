<?php
/**
 * Business rules used by the admin portal (admin/*.php).
 *
 *  Accounts   - staff-created accounts get a random temporary password that is
 *               shown once and must be changed at first sign-in
 *               (must_change_password = 1).
 *               Admin / Coordinator accounts go through sp_create_privileged_user
 *               (the user_accounts trigger blocks any other way). Teachers created
 *               by an admin are active immediately: the trigger would otherwise
 *               force them to "pending" like self-registered applicants.
 *  Status     - only active <-> suspended/inactive; pending teachers are handled
 *               in the Approvals queue; you cannot change your own account and the
 *               last active super admin cannot be suspended.
 *  Enrolment  - a batch must be planned/active and not full; enrolments with a fee
 *               start as "Pending" and become "Active" with the first payment.
 *  Payments   - offline (cash / bank transfer) payments are recorded or verified
 *               by finance staff; a receipt LF-R-#### is issued in the same
 *               transaction and the enrolment / tute purchase moves to its next phase.
 */
final class AdminRepository
{
    public const ADMIN_LEVELS = [
        'super_admin'     => 'Super Admin',
        'registrar'       => 'Registrar',
        'finance_officer' => 'Finance Officer',
    ];

    public const GENDERS = [
        'male'              => 'Male',
        'female'            => 'Female',
        'other'             => 'Other',
        'prefer_not_to_say' => 'Prefer not to say',
    ];

    public const EMPLOYMENT_TYPES = [
        'full_time' => 'Full time',
        'part_time' => 'Part time',
        'visiting'  => 'Visiting',
    ];

    public const PAYMENT_METHODS = [
        'cash'          => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'card'          => 'Card',
        'other'         => 'Other',
    ];

    /* ------------------------------------------------------------------
     * Accounts
     * ------------------------------------------------------------------ */

    /**
     * Random temporary password that always satisfies the password policy
     * (upper, lower, digit). Look-alike characters (0/O, 1/l/I) are left out
     * because the password is read out or copied by hand.
     */
    public static function temporaryPassword(int $length = 12): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789'];
        $all = implode('', $sets);
        $chars = [];
        foreach ($sets as $set) {
            $chars[] = $set[random_int(0, strlen($set) - 1)];
        }
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    public static function emailTaken(mysqli $conn, string $email, int $exceptUserId = 0): bool
    {
        return (bool) Db::value(
            $conn,
            'SELECT COUNT(*) FROM user_accounts WHERE email = ? AND user_id <> ?',
            [strtolower(trim($email)), $exceptUserId]
        );
    }

    /**
     * Create an Admin or AcademicCoordinator through the stored procedure.
     * Must run inside a transaction (the caller adds the subtype details).
     *
     * @return array{user_id:int, password:string}
     */
    public static function createPrivilegedUser(mysqli $conn, string $fullname, string $email, string $role, ?string $phone): array
    {
        $password = self::temporaryPassword();
        $email = strtolower(trim($email));
        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $stmt = $conn->prepare('CALL sp_create_privileged_user(?, ?, ?, ?)');
            $stmt->bind_param('ssss', $fullname, $email, $hash, $role);
            $stmt->execute();
            $stmt->close();
            while ($conn->more_results() && $conn->next_result()) {
                // flush procedure result sets
            }
        } finally {
            // The procedure only resets the flag on success; never leave it on.
            $conn->query('SET @learnflow_allow_privileged_user_create = 0');
        }

        $userId = (int) Db::value($conn, 'SELECT user_id FROM user_accounts WHERE email = ?', [$email]);
        Db::exec(
            $conn,
            'UPDATE user_accounts SET must_change_password = 1, phone = ? WHERE user_id = ?',
            [$phone ?: null, $userId]
        );

        return ['user_id' => $userId, 'password' => $password];
    }

    /** Validation rules shared by the add and edit teacher forms. */
    public static function validateTeacher(mysqli $conn, array $data, int $exceptUserId = 0): Validator
    {
        $departmentIds = array_map('strval', array_column(self::departments($conn, false), 'department_id'));
        $v = (new Validator($data))
            ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
            ->required('email', 'Email address')->email('email')
            ->phone('phone')
            ->max('address', 255, 'Address')
            ->required('qualification', 'Highest qualification')->max('qualification', 255, 'Qualification')
            ->max('specialization', 255, 'Specialization')
            ->in('department_id', $departmentIds, 'Department')
            ->required('employment_type', 'Employment type')->in('employment_type', array_keys(self::EMPLOYMENT_TYPES), 'Employment type')
            ->numeric('experience_years', 'Years of experience', 0, 60);
        $email = $v->value('email');
        if ($email !== '' && self::emailTaken($conn, $email, $exceptUserId)) {
            $v->check(false, 'email', 'An account with this email already exists.');
        }
        return $v;
    }

    /**
     * Create an active teacher account (admin-created, so no approval step).
     *
     * @return array{user_id:int, password:string}
     */
    public static function createTeacher(mysqli $conn, array $d): array
    {
        return Db::transaction($conn, function () use ($conn, $d) {
            $password = self::temporaryPassword();

            // The BEFORE INSERT trigger keeps new teachers "pending" unless this
            // session flag is set by an authorised administrator.
            $conn->query('SET @learnflow_allow_privileged_user_create = 1');
            try {
                $id = Db::insert(
                    $conn,
                    "INSERT INTO user_accounts (fullname, email, password, must_change_password, phone, address, status, role)
                     VALUES (?, ?, ?, 1, ?, ?, 'active', 'Teacher')",
                    [$d['fullname'], strtolower($d['email']), password_hash($password, PASSWORD_DEFAULT), $d['phone'] ?: null, $d['address'] ?: null]
                );
            } finally {
                $conn->query('SET @learnflow_allow_privileged_user_create = 0');
            }

            Db::exec(
                $conn,
                'UPDATE teachers SET qualification = ?, specialization = ?, department_id = ?, experience_years = ?, employment_type = ? WHERE teacher_id = ?',
                [
                    $d['qualification'] ?: null,
                    $d['specialization'] ?: null,
                    $d['department_id'] ?: null,
                    $d['experience_years'] !== '' ? (int) $d['experience_years'] : null,
                    $d['employment_type'],
                    $id,
                ]
            );

            AuditLog::record($conn, 'teacher_created', 'teacher', $id, 'Teacher account created by admin for ' . $d['email']);
            return ['user_id' => $id, 'password' => $password];
        });
    }

    /**
     * Create a student account: the AFTER INSERT trigger adds the students row,
     * then the LF-STU-#### number and personal details are filled in.
     * Optionally enrols the student into a batch in the same transaction.
     *
     * @return array{user_id:int, password:string, registration_no:string, enrollment_id:?int}
     */
    public static function createStudent(mysqli $conn, array $d): array
    {
        return Db::transaction($conn, function () use ($conn, $d) {
            $password = self::temporaryPassword();
            $id = Db::insert(
                $conn,
                "INSERT INTO user_accounts (fullname, email, password, must_change_password, phone, address, status, role)
                 VALUES (?, ?, ?, 1, ?, ?, 'active', 'Student')",
                [$d['fullname'], strtolower($d['email']), password_hash($password, PASSWORD_DEFAULT), $d['phone'] ?: null, $d['address'] ?: null]
            );

            $regNo = RegistrationService::nextRegistrationNo($conn);
            $nic = strtoupper(trim($d['nic'] ?? ''));
            Db::exec(
                $conn,
                'UPDATE students
                    SET registration_no = ?, nic = ?, nic_hash = ?, date_of_birth = ?, gender = ?,
                        guardian_name = ?, guardian_phone = ?
                  WHERE student_id = ?',
                [
                    $regNo,
                    $nic !== '' ? Crypto::encrypt($nic) : null,
                    $nic !== '' ? Crypto::blindIndex($nic) : null,
                    $d['date_of_birth'],
                    $d['gender'] ?: null,
                    $d['guardian_name'] ?: null,
                    $d['guardian_phone'] ?: null,
                    $id,
                ]
            );

            $enrollmentId = !empty($d['batch_id']) ? self::enrol($conn, $id, (int) $d['batch_id']) : null;

            AuditLog::record($conn, 'student_created', 'student', $id, "Student account created by admin ($regNo)");
            return ['user_id' => $id, 'password' => $password, 'registration_no' => $regNo, 'enrollment_id' => $enrollmentId];
        });
    }

    /**
     * Suspend or re-activate an account of the given role.
     *
     * @return array the user row (fullname, email, ...)
     */
    public static function setStatus(mysqli $conn, int $userId, string $role, string $status): array
    {
        if (!in_array($status, ['active', 'suspended'], true)) {
            throw new RuntimeException('Invalid status.');
        }
        $user = Db::one($conn, 'SELECT user_id, fullname, email, status, role FROM user_accounts WHERE user_id = ? AND role = ?', [$userId, $role]);
        if (!$user) {
            throw new RuntimeException('Account not found.');
        }
        if ($userId === Auth::id()) {
            throw new RuntimeException('You cannot change the status of your own account.');
        }
        if ($user['status'] === 'pending') {
            throw new RuntimeException('This account is awaiting approval. Please use the Approval Queue.');
        }
        if ($user['status'] === $status) {
            throw new RuntimeException($user['fullname'] . ' is already ' . $status . '.');
        }
        if ($role === 'Admin' && $status === 'suspended') {
            $level = Db::value($conn, 'SELECT admin_level FROM system_administrators WHERE admin_id = ?', [$userId]);
            $activeSupers = (int) Db::value(
                $conn,
                "SELECT COUNT(*) FROM system_administrators sa JOIN user_accounts u ON u.user_id = sa.admin_id
                  WHERE sa.admin_level = 'super_admin' AND u.status = 'active'"
            );
            if ($level === 'super_admin' && $activeSupers <= 1) {
                throw new RuntimeException('At least one active super admin must remain.');
            }
        }

        Db::exec($conn, 'UPDATE user_accounts SET status = ? WHERE user_id = ?', [$status, $userId]);
        AuditLog::record(
            $conn,
            $status === 'suspended' ? 'user_suspended' : 'user_activated',
            strtolower($role),
            $userId,
            role_label($role) . ' ' . $user['email'] . ' ' . ($status === 'suspended' ? 'suspended' : 're-activated')
        );
        if ($status === 'active') {
            Notifier::send($conn, $userId, 'Account re-activated', 'Your LearnFlow account is active again. Welcome back!');
        }
        return $user;
    }

    /** Issue a new temporary password (shown once to the admin). */
    public static function resetPassword(mysqli $conn, int $userId, string $role): string
    {
        $user = Db::one($conn, 'SELECT email FROM user_accounts WHERE user_id = ? AND role = ?', [$userId, $role]);
        if (!$user) {
            throw new RuntimeException('Account not found.');
        }
        $password = self::temporaryPassword();
        Db::exec(
            $conn,
            'UPDATE user_accounts SET password = ?, must_change_password = 1 WHERE user_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $userId]
        );
        AuditLog::record($conn, 'password_reset_by_admin', strtolower($role), $userId, 'Temporary password issued for ' . $user['email']);
        return $password;
    }

    /* ------------------------------------------------------------------
     * Enrolment
     * ------------------------------------------------------------------ */

    /** Batches that can still take enrolments, with seats used. */
    public static function openBatches(mysqli $conn): array
    {
        return Db::all(
            $conn,
            "SELECT b.batch_id, b.batch_name, b.max_students, b.status, c.course_code, c.course_name, c.course_fee,
                    (SELECT COUNT(*) FROM enrollments e
                      WHERE e.batch_id = b.batch_id AND e.enrollment_status IN ('Pending', 'Active')) AS seats_used
               FROM batches b
               JOIN courses c ON c.course_id = b.course_id
              WHERE b.status IN ('planned', 'active') AND c.status = 'active'
              ORDER BY c.course_name, b.batch_name"
        );
    }

    /** Enrol a student; returns the new enrollment_id. */
    public static function enrol(mysqli $conn, int $studentId, int $batchId): int
    {
        $batch = Db::one(
            $conn,
            "SELECT b.batch_id, b.batch_name, b.max_students, b.status, c.course_fee, c.course_name
               FROM batches b JOIN courses c ON c.course_id = b.course_id
              WHERE b.batch_id = ? FOR UPDATE",
            [$batchId]
        );
        if (!$batch || !in_array($batch['status'], ['planned', 'active'], true)) {
            throw new RuntimeException('That batch is not open for enrolment.');
        }
        if (Db::value($conn, 'SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND batch_id = ?', [$studentId, $batchId])) {
            throw new RuntimeException('The student is already enrolled in ' . $batch['batch_name'] . '.');
        }
        $used = (int) Db::value($conn, "SELECT COUNT(*) FROM enrollments WHERE batch_id = ? AND enrollment_status IN ('Pending', 'Active')", [$batchId]);
        if ($batch['max_students'] !== null && $used >= (int) $batch['max_students']) {
            throw new RuntimeException($batch['batch_name'] . ' is full (' . (int) $batch['max_students'] . ' students).');
        }

        // Free courses are active at once; paid courses wait for the first payment.
        $status = (float) $batch['course_fee'] > 0 ? 'Pending' : 'Active';
        $id = Db::insert($conn, 'INSERT INTO enrollments (student_id, batch_id, enrollment_status) VALUES (?, ?, ?)', [$studentId, $batchId, $status]);
        AuditLog::record($conn, 'enrolled_by_admin', 'enrollment', $id, 'Student #' . $studentId . ' enrolled in ' . $batch['batch_name']);
        Notifier::send(
            $conn,
            $studentId,
            'Enrolled in ' . $batch['course_name'],
            'You were enrolled in batch ' . $batch['batch_name'] . '.' . ($status === 'Pending' ? ' The enrolment becomes active once the course fee is paid.' : ''),
            'student/courses.php'
        );
        return $id;
    }

    /* ------------------------------------------------------------------
     * Payments (finance officer)
     * ------------------------------------------------------------------ */

    /** Student plus every linked parent, for fee notifications. */
    public static function studentAndParents(mysqli $conn, int $studentId): array
    {
        $ids = [$studentId];
        foreach (Db::all($conn, 'SELECT parent_id FROM parent_student WHERE student_id = ?', [$studentId]) as $row) {
            $ids[] = (int) $row['parent_id'];
        }
        return $ids;
    }

    /**
     * Record a cash / bank-transfer course payment received at the office.
     * Returns the new payment_id.
     */
    public static function recordOfflinePayment(mysqli $conn, int $enrollmentId, float $amount, string $method, ?string $reference, int $adminId): int
    {
        if (!in_array($method, ['cash', 'bank_transfer'], true)) {
            throw new RuntimeException('Offline payments must be cash or bank transfer.');
        }

        $paymentId = Db::transaction($conn, function () use ($conn, $enrollmentId, $amount, $method, $reference, $adminId) {
            // Lock the enrolment so two clerks cannot over-pay the same fee.
            $enrolment = Db::one($conn, 'SELECT enrollment_id, student_id, enrollment_status FROM enrollments WHERE enrollment_id = ? FOR UPDATE', [$enrollmentId]);
            if (!$enrolment || !in_array($enrolment['enrollment_status'], ['Pending', 'Active'], true)) {
                throw new RuntimeException('Payments can only be recorded for pending or active enrolments.');
            }
            $outstanding = (float) Db::value($conn, 'SELECT outstanding_amount FROM vw_outstanding_course_fees WHERE enrollment_id = ?', [$enrollmentId]);
            if ($amount <= 0 || $amount > $outstanding + 0.001) {
                throw new RuntimeException('Amount must be between ' . money(0.01) . ' and the outstanding ' . money($outstanding) . '.');
            }

            $paymentId = Db::insert(
                $conn,
                "INSERT INTO payments (student_id, amount, payment_method, payment_status, receipt_no, reference_no,
                                       verified_by_admin_id, paid_at, payment_type)
                 VALUES (?, ?, ?, 'paid', ?, ?, ?, NOW(), 'course')",
                [(int) $enrolment['student_id'], $amount, $method, PaymentRepository::nextReceiptNo($conn), $reference ?: null, $adminId]
            );
            Db::exec($conn, 'INSERT INTO course_payments (payment_id, enrollment_id) VALUES (?, ?)', [$paymentId, $enrollmentId]);
            Db::exec($conn, "UPDATE enrollments SET enrollment_status = 'Active' WHERE enrollment_id = ? AND enrollment_status = 'Pending'", [$enrollmentId]);
            return $paymentId;
        });

        self::announcePayment($conn, $paymentId, 'payment_recorded', 'Offline payment recorded');
        return $paymentId;
    }

    /** Confirm a pending cash / bank-transfer payment after checking the slip. */
    public static function verifyPayment(mysqli $conn, int $paymentId, int $adminId): void
    {
        Db::transaction($conn, function () use ($conn, $paymentId, $adminId) {
            $payment = Db::one($conn, "SELECT payment_id, payment_type, payment_status FROM payments WHERE payment_id = ? FOR UPDATE", [$paymentId]);
            if (!$payment || $payment['payment_status'] !== 'pending') {
                throw new RuntimeException('Only pending payments can be verified.');
            }

            Db::exec(
                $conn,
                "UPDATE payments SET payment_status = 'paid', paid_at = NOW(), receipt_no = ?, verified_by_admin_id = ? WHERE payment_id = ?",
                [PaymentRepository::nextReceiptNo($conn), $adminId, $paymentId]
            );

            // Advance the workflow exactly like an online payment.
            if ($payment['payment_type'] === 'course') {
                Db::exec(
                    $conn,
                    "UPDATE enrollments e JOIN course_payments cp ON cp.enrollment_id = e.enrollment_id
                        SET e.enrollment_status = 'Active'
                      WHERE cp.payment_id = ? AND e.enrollment_status = 'Pending'",
                    [$paymentId]
                );
            } else {
                Db::exec(
                    $conn,
                    "UPDATE tute_purchases tp JOIN tute_payments t ON t.purchase_id = tp.purchase_id
                        SET tp.purchase_status = 'completed'
                      WHERE t.payment_id = ? AND tp.purchase_status = 'pending'",
                    [$paymentId]
                );
            }
        });

        self::announcePayment($conn, $paymentId, 'payment_verified', 'Payment verified');
    }

    /** Reject a pending payment (e.g. the bank transfer never arrived). */
    public static function failPayment(mysqli $conn, int $paymentId, int $adminId, string $reason): void
    {
        $payment = Db::one($conn, 'SELECT payment_id, student_id, amount, payment_status FROM payments WHERE payment_id = ?', [$paymentId]);
        if (!$payment || $payment['payment_status'] !== 'pending') {
            throw new RuntimeException('Only pending payments can be marked as failed.');
        }
        Db::exec($conn, "UPDATE payments SET payment_status = 'failed', verified_by_admin_id = ? WHERE payment_id = ?", [$adminId, $paymentId]);

        AuditLog::record($conn, 'payment_failed', 'payment', $paymentId, 'Payment of ' . money($payment['amount']) . ' marked as failed' . ($reason !== '' ? ": $reason" : ''));
        foreach (self::studentAndParents($conn, (int) $payment['student_id']) as $userId) {
            Notifier::send(
                $conn,
                $userId,
                'Payment could not be confirmed',
                'A payment of ' . money($payment['amount']) . ' could not be confirmed by the finance office.' . ($reason !== '' ? " Reason: $reason" : '') . ' Please contact the office or pay again.'
            );
        }
    }

    /** Audit + notify the student and parents once a payment is paid. */
    private static function announcePayment(mysqli $conn, int $paymentId, string $action, string $label): void
    {
        $receipt = PaymentRepository::receipt($conn, $paymentId);
        if (!$receipt) {
            return;
        }
        AuditLog::record($conn, $action, 'payment', $paymentId, "$label: " . money($receipt['amount']) . ' (' . $receipt['receipt_no'] . ') for ' . $receipt['registration_no']);
        foreach (self::studentAndParents($conn, (int) $receipt['student_id']) as $userId) {
            Notifier::send(
                $conn,
                $userId,
                'Payment received',
                'The finance office confirmed ' . money($receipt['amount']) . ' for ' . ($receipt['item_name'] ?? 'your fees') . '. Receipt ' . $receipt['receipt_no'] . '.',
                'payments/receipt.php?payment_id=' . $paymentId
            );
        }
    }

    /* ------------------------------------------------------------------
     * Lists
     * ------------------------------------------------------------------ */

    /**
     * Page numbers for a list: ['page', 'pages', 'offset', 'perPage', 'total'].
     * The requested page is clamped to the valid range.
     */
    public static function paginate(int $total, int $page, int $perPage = 20): array
    {
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'perPage' => $perPage, 'total' => $total];
    }

    /** A Y-m-d date from a filter field, or '' when missing/invalid. */
    public static function dateFilter(string $value): string
    {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : '';
    }

    public const COURSE_STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'inactive' => 'Inactive', 'completed' => 'Completed'];

    /** Validation rules shared by the add and edit course forms. */
    public static function validateCourse(mysqli $conn, array $data, int $exceptCourseId = 0): Validator
    {
        $v = new Validator($data);
        $code = strtoupper($v->value('course_code'));
        $v->required('course_code', 'Course code')
          ->check($code === '' || (bool) preg_match('/^[A-Z0-9-]{2,30}$/', $code), 'course_code', 'Course code may only contain letters, numbers and dashes (2–30 characters).')
          ->required('course_name', 'Course name')->max('course_name', 150, 'Course name')
          ->max('description', 5000, 'Description')
          ->in('department_id', array_map('strval', array_column(self::departments($conn, false), 'department_id')), 'Department')
          ->in('subject_id', array_map('strval', array_column(Db::all($conn, 'SELECT subject_id FROM subjects'), 'subject_id')), 'Subject')
          ->required('course_fee', 'Course fee')->numeric('course_fee', 'Course fee', 0, 9999999.99)
          ->numeric('duration_weeks', 'Duration', 1, 520)
          ->required('status', 'Status')->in('status', array_keys(self::COURSE_STATUSES), 'Status');
        if ($code !== '' && Db::value($conn, 'SELECT COUNT(*) FROM courses WHERE course_code = ? AND course_id <> ?', [$code, $exceptCourseId])) {
            $v->check(false, 'course_code', 'Another course already uses this code.');
        }
        return $v;
    }

    /** Course column values from a validated POST (same order for INSERT and UPDATE). */
    public static function courseParams(): array
    {
        return [
            strtoupper(input('course_code')),
            input('course_name'),
            input('description') ?: null,
            input_int('department_id') ?: null,
            input_int('subject_id') ?: null,
            round((float) input('course_fee'), 2),
            input('duration_weeks') !== '' ? input_int('duration_weeks') : null,
            input('status'),
        ];
    }

    public static function departments(mysqli $conn, bool $activeOnly = true): array
    {
        return Db::all(
            $conn,
            'SELECT department_id, department_code, department_name FROM departments'
            . ($activeOnly ? " WHERE status = 'active'" : '') . ' ORDER BY department_name'
        );
    }
}
