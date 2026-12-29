<?php
/**
 * LearnFlow end-to-end workflow test.
 *
 * Drives the real forms over HTTP (with CSRF tokens, like a browser) and
 * checks the results in the database:
 *   registration -> enrolment -> demo payment -> receipt,
 *   teacher application -> registrar approval -> teacher login,
 *   parent registration with child link -> approval,
 *   meeting request -> teacher confirmation, emergency contact (encrypted),
 *   messaging, account lockout, CSRF and logout.
 *
 * Every run creates its own accounts (unique e-mail addresses), so it can
 * be repeated. Reset the demo database afterwards if you want a clean copy
 * (XAMPP: re-import the two database files; Docker: docker compose down -v && docker compose up -d).
 *
 * Usage (argument = the URL the site runs at):
 *   XAMPP:   php tests/smoke/workflows.php http://localhost/LearnFlow
 *   Docker:  docker exec learnflow-web php /var/www/html/tests/smoke/workflows.php
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$base = smoke_base_url($argv);
$db = smoke_db();
$run = date('His') . random_int(10, 99);
$pw = SMOKE_PASSWORD;

echo "LearnFlow workflow test against $base (run $run)\n";

// ---------------------------------------------------------------------
echo "\n[Student registration]\n";
// ---------------------------------------------------------------------
$studentEmail = "wf.student.$run@example.test";
$studentNic = '2000' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
$student = new_jar();
$studentForm = [
    'account_type' => 'student', 'fullname' => 'Workflow Student', 'email' => $studentEmail,
    'phone' => '0771234567', 'address' => 'Colombo', 'date_of_birth' => '2000-01-01', 'gender' => 'female',
    'nic' => $studentNic, 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1',
];

$res = submit($base, 'auth/registration.php', $student, array_merge($studentForm, ['nic' => '']));
check($res['status'] === 200 && str_contains($res['body'], 'NIC number is required for students aged 16'), 'NIC required for a 26-year-old student');
check(str_contains($res['body'], 'data-start-step="2"'), 'wizard reopens step 2 (personal details) where the error is');
$res = submit($base, 'auth/registration.php', $student, array_merge($studentForm, ['date_of_birth' => date('Y-m-d', strtotime('-15 years')), 'nic' => '']));
check(str_contains($res['body'], 'Guardian name is required'), 'guardian details required for a student under 18');

$res = submit($base, 'auth/registration.php', $student, array_merge($studentForm, ['password' => 'weak', 'password_confirmation' => 'weak']));
check($res['status'] === 200 && str_contains($res['body'], 'Password must be at least 8 characters'), 'weak password rejected');

$res = submit($base, 'auth/registration.php', $student, $studentForm);
check($res['status'] === 302 && str_contains($res['location'], 'student/dashboard.php'), 'student registers and is signed in');
$studentId = (int) db_value($db, 'SELECT user_id FROM user_accounts WHERE email = ? AND role = ?', [$studentEmail, 'Student']);
$regNo = (string) db_value($db, 'SELECT registration_no FROM students WHERE student_id = ?', [$studentId]);
check((bool) preg_match('/^LF-STU-\d{4,}$/', $regNo), "registration number issued ($regNo)");
check(str_starts_with((string) db_value($db, 'SELECT password FROM user_accounts WHERE user_id = ?', [$studentId]), '$2y$'), 'password stored as bcrypt hash');

$res = submit($base, 'auth/registration.php', new_jar(), $studentForm);
check(str_contains($res['body'], 'already exists'), 'duplicate e-mail rejected');

// ---------------------------------------------------------------------
echo "\n[Enrolment and demo payment]\n";
// ---------------------------------------------------------------------
$res = submit($base, 'student/courses.php', $student, ['enroll_batch' => '1', 'batch_id' => '4']);
check($res['status'] === 302 && str_contains($res['location'], 'payments/checkout.php'), 'paid course enrolment goes to checkout');
$enrolmentId = (int) db_value($db, 'SELECT enrollment_id FROM enrollments WHERE student_id = ? AND batch_id = 4', [$studentId]);
check(db_value($db, 'SELECT enrollment_status FROM enrollments WHERE enrollment_id = ?', [$enrolmentId]) === 'Pending', 'enrolment is Pending before payment');

$checkout = "payments/checkout.php?type=course&id=$enrolmentId";
$card = ['type' => 'course', 'id' => (string) $enrolmentId, 'pay_option' => 'custom', 'amount' => '5000',
         'card_name' => 'Workflow Student', 'card_number' => '4242 4242 4242 4242', 'card_expiry' => '12/' . date('y', strtotime('+2 years')), 'card_cvc' => '123'];

$res = submit($base, $checkout, $student, array_merge($card, ['card_number' => '4242 4242 4242 4241']));
check($res['status'] === 200 && db_value($db, 'SELECT enrollment_status FROM enrollments WHERE enrollment_id = ?', [$enrolmentId]) === 'Pending', 'invalid card number (Luhn) rejected');

$res = submit($base, $checkout, $student, array_merge($card, ['amount' => '500']));
check($res['status'] === 200 && str_contains($res['body'], 'Amount must be between'), 'instalment below the minimum rejected');

$res = submit($base, $checkout, $student, $card);
check($res['status'] === 302 && str_contains($res['location'], 'payments/receipt.php'), 'demo payment accepted, receipt shown');
check(db_value($db, 'SELECT enrollment_status FROM enrollments WHERE enrollment_id = ?', [$enrolmentId]) === 'Active', 'enrolment activated after payment');
$paymentId = (int) db_value($db, 'SELECT MAX(cp.payment_id) FROM course_payments cp WHERE cp.enrollment_id = ?', [$enrolmentId]);
check(db_value($db, 'SELECT card_last4 FROM payments WHERE payment_id = ?', [$paymentId]) === '4242', 'only the last 4 card digits stored');
check((float) db_value($db, 'SELECT amount FROM payments WHERE payment_id = ?', [$paymentId]) === 5000.0, 'instalment amount recorded');
$receipt = http('GET', "$base/payments/receipt.php?payment_id=$paymentId", $student);
check($receipt['status'] === 200 && (bool) preg_match('/LF-R-\d+/', $receipt['body']), 'receipt has an LF-R number');

$other = new_jar();
login($base, 'kavindi.jay@learnflow.demo', $pw, $other);
$res = http('GET', "$base/payments/receipt.php?payment_id=$paymentId", $other);
check($res['status'] !== 200, "another student cannot open the receipt (HTTP {$res['status']})");
$res = http('GET', "$base/$checkout", $other);
check($res['status'] !== 200, "another student cannot pay someone else's enrolment (HTTP {$res['status']})");

// ---------------------------------------------------------------------
echo "\n[Teacher application and approval]\n";
// ---------------------------------------------------------------------
$teacherEmail = "wf.teacher.$run@example.test";
$res = submit($base, 'auth/registration.php', new_jar(), [
    'account_type' => 'teacher', 'fullname' => 'Workflow Teacher', 'email' => $teacherEmail, 'phone' => '0711234567',
    'highest_qualification' => 'BSc in Computer Science', 'specialization' => 'Databases', 'experience_years' => '3',
    'employment_type' => 'part_time', 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1',
]);
check($res['status'] === 200 && str_contains($res['body'], 'Application submitted'), 'teacher application submitted');
$teacherId = (int) db_value($db, 'SELECT user_id FROM user_accounts WHERE email = ?', [$teacherEmail]);
check(db_value($db, 'SELECT status FROM user_accounts WHERE user_id = ?', [$teacherId]) === 'pending', 'teacher account is pending');
check(!login($base, $teacherEmail, $pw, new_jar()), 'pending teacher cannot sign in');

$finance = new_jar();
login($base, 'finance@learnflow.demo', $pw, $finance);
$res = http('GET', "$base/admin/approvals.php", $finance);
check($res['status'] === 403, 'finance officer cannot open the approval queue');

$registrar = new_jar();
login($base, 'registrar@learnflow.demo', $pw, $registrar);
$res = submit($base, 'admin/approvals.php', $registrar, ['kind' => 'teacher', 'teacher_id' => (string) $teacherId, 'decision' => 'rejected', 'note' => '']);
check(db_value($db, 'SELECT status FROM user_accounts WHERE user_id = ?', [$teacherId]) === 'pending', 'rejection without a note is refused');
submit($base, 'admin/approvals.php', $registrar, ['kind' => 'teacher', 'teacher_id' => (string) $teacherId, 'decision' => 'approved', 'note' => 'Verified certificates']);
check(db_value($db, 'SELECT status FROM user_accounts WHERE user_id = ?', [$teacherId]) === 'active', 'registrar approves the teacher');
check(login($base, $teacherEmail, $pw, new_jar()), 'approved teacher can sign in');

// ---------------------------------------------------------------------
echo "\n[Parent registration and child link]\n";
// ---------------------------------------------------------------------
$parentEmail = "wf.parent.$run@example.test";
$parent = new_jar();
$res = submit($base, 'auth/registration.php', $parent, [
    'account_type' => 'parent', 'fullname' => 'Workflow Parent', 'email' => $parentEmail, 'phone' => '0761234567',
    'child_registration_no' => $regNo, 'child_dob' => '2000-01-01', 'relationship_type' => 'Mother',
    'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1',
]);
check($res['status'] === 302 && str_contains($res['location'], 'parent/dashboard.php'), 'parent registers and is signed in');
$parentId = (int) db_value($db, 'SELECT user_id FROM user_accounts WHERE email = ?', [$parentEmail]);
$requestId = (int) db_value($db, "SELECT request_id FROM parent_link_requests WHERE parent_id = ? AND status = 'pending'", [$parentId]);
check($requestId > 0 && (int) db_value($db, 'SELECT dob_matches FROM parent_link_requests WHERE request_id = ?', [$requestId]) === 1, 'link request created with matching DOB');
check((int) db_value($db, 'SELECT COUNT(*) FROM parent_student WHERE parent_id = ?', [$parentId]) === 0, 'child not visible before approval');
submit($base, 'admin/approvals.php?tab=links', $registrar, ['kind' => 'link', 'request_id' => (string) $requestId, 'decision' => 'approved', 'note' => '']);
check((int) db_value($db, 'SELECT COUNT(*) FROM parent_student WHERE parent_id = ? AND student_id = ?', [$parentId, $studentId]) === 1, 'registrar approves the link');

// ---------------------------------------------------------------------
echo "\n[Meeting request]\n";
// ---------------------------------------------------------------------
$kamal = new_jar();
login($base, 'kamal.perera@learnflow.demo', $pw, $kamal);
$meeting = ['action' => 'request', 'recipient_user_id' => '4', 'subject' => "Progress review $run", 'reason' => 'Discuss term results',
            'preferred_date' => date('Y-m-d', strtotime('+3 days')), 'preferred_time' => '15:30', 'meeting_mode' => 'online'];
submit($base, 'parent/meetings.php', $kamal, array_merge($meeting, ['preferred_date' => date('Y-m-d', strtotime('-1 day'))]));
check((int) db_value($db, 'SELECT COUNT(*) FROM meeting_requests WHERE subject = ?', [$meeting['subject']]) === 0, 'meeting in the past rejected');
submit($base, 'parent/meetings.php', $kamal, array_merge($meeting, ['recipient_user_id' => (string) $teacherId]));
check((int) db_value($db, 'SELECT COUNT(*) FROM meeting_requests WHERE subject = ?', [$meeting['subject']]) === 0, "cannot request a teacher who does not teach the child");
submit($base, 'parent/meetings.php', $kamal, $meeting);
$meetingId = (int) db_value($db, "SELECT meeting_request_id FROM meeting_requests WHERE subject = ? AND recipient_user_id = 4 AND meeting_status = 'pending'", [$meeting['subject']]);
check($meetingId > 0, 'parent requests a meeting with the child\'s teacher');

$saman = new_jar();
login($base, 'saman.perera@learnflow.demo', $pw, $saman);
submit($base, 'teacher/meetings.php', $saman, ['action' => 'confirm', 'meeting_request_id' => (string) $meetingId,
    'confirmed_date' => $meeting['preferred_date'], 'confirmed_time' => '15:30', 'location_or_link' => 'https://meet.example.test/abc', 'response_note' => 'See you then']);
check(db_value($db, 'SELECT meeting_status FROM meeting_requests WHERE meeting_request_id = ?', [$meetingId]) === 'confirmed', 'teacher confirms the meeting');
check((int) db_value($db, "SELECT COUNT(*) FROM notifications WHERE user_id = 6 AND title LIKE '%eeting%' AND created_at >= NOW() - INTERVAL 5 MINUTE") > 0, 'parent is notified');

$outsider = new_jar();
login($base, $teacherEmail, $pw, $outsider);
submit($base, 'teacher/meetings.php', $outsider, ['action' => 'complete', 'meeting_request_id' => (string) $meetingId]);
check(db_value($db, 'SELECT meeting_status FROM meeting_requests WHERE meeting_request_id = ?', [$meetingId]) === 'confirmed', 'another teacher cannot change the meeting');

// ---------------------------------------------------------------------
echo "\n[Emergency contact]\n";
// ---------------------------------------------------------------------
$allergy = "Peanuts $run";
submit($base, 'parent/emergency-contact.php', $parent, [
    'primary_name' => 'Workflow Parent', 'primary_relationship' => 'Mother', 'primary_phone' => '0761234567',
    'blood_group' => 'O+', 'allergies' => $allergy, 'medical_conditions' => 'None', 'family_doctor_contact' => 'Dr. Silva, 0112345678',
]);
$stored = (string) db_value($db, 'SELECT allergies FROM student_emergency_contacts WHERE student_id = ?', [$studentId]);
check(str_starts_with($stored, 'enc:v1:') && !str_contains($stored, 'Peanuts'), 'medical details encrypted in the database');
$res = submit($base, 'parent/emergency-contact.php', $parent, ['primary_name' => '', 'primary_relationship' => 'Mother', 'primary_phone' => 'abc']);
check($res['status'] === 200 && str_contains($res['body'], 'Contact name is required'), 'missing contact name rejected');

// ---------------------------------------------------------------------
echo "\n[Messages]\n";
// ---------------------------------------------------------------------
$subject = "Homework question $run";
submit($base, 'parent/contact.php', $kamal, ['receiver_user_id' => '4', 'subject' => $subject, 'content' => 'Could you share the reading list?'], 'parent/contact.php?box=compose');
check((int) db_value($db, 'SELECT COUNT(*) FROM messages WHERE subject = ? AND sender_user_id = 6 AND receiver_user_id = 4', [$subject]) === 1, 'parent sends a message to the teacher');
$inbox = http('GET', "$base/teacher/messages.php?box=inbox", $saman);
check(str_contains($inbox['body'], e_($subject)), 'teacher sees it in the inbox');

// ---------------------------------------------------------------------
echo "\n[Security]\n";
// ---------------------------------------------------------------------
$res = http('POST', "$base/student/courses.php", $student, ['enroll_batch' => '1', 'batch_id' => '5']);
check($res['status'] === 403, 'POST without CSRF token rejected (403)');
check((int) db_value($db, 'SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND batch_id = 5', [$studentId]) === 0, '... and nothing was saved');

$res = http('GET', "$base/auth/logout.php", $student);
check(http('GET', "$base/student/dashboard.php", $student)['status'] === 200, 'GET logout only shows a confirmation');
submit($base, 'auth/logout.php', $student, []);
$res = http('GET', "$base/student/dashboard.php", $student);
check($res['status'] === 302 && str_contains($res['location'], 'auth/login.php'), 'POST logout ends the session');

for ($i = 0; $i < 5; $i++) {
    login($base, $studentEmail, 'Wrong-password1', new_jar());
}
check(!login($base, $studentEmail, $pw, new_jar()), 'account locked after 5 failed attempts (even with the right password)');
$db->query("DELETE FROM login_attempts WHERE email = '" . $db->real_escape_string($studentEmail) . "'");

// ---------------------------------------------------------------------
echo "\n[Password reset and temporary passwords]\n";
// ---------------------------------------------------------------------
$guest = new_jar();
$res = submit($base, 'auth/forgot_password.php', $guest, ['email' => $studentEmail]);
$token = preg_match('/reset_password\.php\?token=([a-f0-9]{64})/', $res['body'], $m) ? $m[1] : '';
check($token !== '', 'forgot password issues a reset link (shown on screen in demo mode)');
check((int) db_value($db, 'SELECT COUNT(*) FROM password_reset_tokens WHERE token_hash = ?', [hash('sha256', $token)]) === 1, 'only the SHA-256 hash of the token is stored');

$newPw = 'NewPassw0rd!';
submit($base, "auth/reset_password.php?token=$token", $guest, ['token' => $token, 'password' => $newPw, 'password_confirmation' => $newPw]);
check(login($base, $studentEmail, $newPw, new_jar()), 'student signs in with the new password');
check(!login($base, $studentEmail, $pw, new_jar()), 'old password no longer works');
submit($base, "auth/reset_password.php?token=$token", $guest, ['token' => $token, 'password' => 'Another1Pass', 'password_confirmation' => 'Another1Pass']);
check(!login($base, $studentEmail, 'Another1Pass', new_jar()), 'a reset link works only once');

submit($base, "admin/edit_student.php?id=$studentId", $registrar, ['action' => 'password']);
$page = http('GET', "$base/admin/edit_student.php?id=$studentId", $registrar);
$temp = preg_match('/New temporary password for [^:]+: (\S+) /', html_entity_decode($page['body'], ENT_QUOTES), $m) ? $m[1] : '';
check($temp !== '', 'registrar issues a temporary password (shown once)');
$tempJar = new_jar();
$res = submit($base, 'auth/login.php', $tempJar, ['email' => $studentEmail, 'password' => $temp]);
check(str_contains($res['location'], 'change_password.php'), 'temporary password sends the student to Change Password');
$res = http('GET', "$base/student/grades.php", $tempJar);
check(str_contains($res['location'], 'change_password.php'), 'other pages are blocked until the password is changed');
submit($base, 'student/change_password.php', $tempJar, ['current_password' => $temp, 'new_password' => $pw, 'new_password_confirmation' => $pw]);
check(http('GET', "$base/student/grades.php", $tempJar)['status'] === 200, 'after changing it the portal opens normally');

// ---------------------------------------------------------------------
echo "\n[Session timeouts]\n";
// ---------------------------------------------------------------------
// The test runs inside the web container, so it can open the same session
// files as Apache and move the timestamps back in time.
foreach (['_last_activity' => 'idle timeout (30 min) signs the user out', '_login_at' => 'absolute timeout (8 h) signs the user out'] as $key => $label) {
    $jar = new_jar();
    login($base, 'alice.perera@learnflow.demo', $pw, $jar);
    $sessionId = preg_match('/LEARNFLOW_SESSID\s+(\S+)/', (string) file_get_contents($jar), $m) ? $m[1] : '';
    age_session($sessionId, $key, $key === '_login_at' ? 9 * 3600 : 31 * 60);
    $res = http('GET', "$base/student/dashboard.php", $jar);
    check($sessionId !== '' && $res['status'] === 302 && str_contains($res['location'], 'auth/login.php'), $label);
}

smoke_summary();

/** Move one session timestamp back by $seconds (session file shared with Apache). */
function age_session(string $sessionId, string $key, int $seconds): void
{
    if (!preg_match('/^[A-Za-z0-9,-]+$/', $sessionId)) {
        return;
    }
    // Separate process: this script has already printed output, so it cannot start a session itself.
    $code = sprintf(
        'session_id(%s); session_start(); $_SESSION[%s] = (int) ($_SESSION[%s] ?? time()) - %d; $_SESSION["_regenerated"] = time(); session_write_close();',
        var_export($sessionId, true), var_export($key, true), var_export($key, true), $seconds
    );
    shell_exec('php -r ' . escapeshellarg($code));
}

function e_(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
