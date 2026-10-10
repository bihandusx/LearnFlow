<?php
/**
 * Student details (teacher) — GET ?id=student_id.
 *
 * Only for students enrolled in one of my batches (otherwise 404). Shows the
 * profile basics, enrolments in my batches, attendance summary, assignment and
 * quiz / exam results in my batches.
 *
 * Emergency contact and medical notes are sensitive: they are decrypted and
 * shown only when the teacher explicitly asks for them (?contact=1), only if
 * EmergencyContactRepository::staffCanView() allows it, and every view is
 * written to the audit log as "emergency_contact_viewed". The record is
 * read-only here; parents maintain it.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$studentId = input_int('id');
if (!TeacherRepository::teachesStudent($conn, $me, $studentId)) {
    abort(404, 'This student is not enrolled in any of your batches.');
}

$student = Db::one(
    $conn,
    'SELECT u.user_id, u.fullname, u.email, u.phone, u.address, u.status, u.created_at,
            s.registration_no, s.gender, s.date_of_birth, s.guardian_name, s.guardian_phone
       FROM user_accounts u JOIN students s ON s.student_id = u.user_id
      WHERE u.user_id = ?',
    [$studentId]
);
if (!$student) {
    abort(404);
}

$enrolments = Db::all(
    $conn,
    "SELECT e.enrollment_id, e.enrollment_status, e.enrollment_date, b.batch_id, b.batch_name, c.course_name, c.course_code,
            t.term_name, bt.teaching_role,
            SUM(a.attendance_status = 'present') AS present_count,
            SUM(a.attendance_status = 'late') AS late_count,
            SUM(a.attendance_status = 'absent') AS absent_count,
            SUM(a.attendance_status = 'excused') AS excused_count,
            COUNT(a.attendance_id) AS marked_count
       FROM enrollments e
       JOIN batch_teachers bt ON bt.batch_id = e.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = e.batch_id
       JOIN courses c ON c.course_id = b.course_id
       JOIN academic_terms t ON t.term_id = b.term_id
       LEFT JOIN class_sessions cs ON cs.batch_id = e.batch_id
       LEFT JOIN attendance a ON a.session_id = cs.session_id AND a.student_id = e.student_id
      WHERE e.student_id = ?
      GROUP BY e.enrollment_id, e.enrollment_status, e.enrollment_date, b.batch_id, b.batch_name, c.course_name, c.course_code, t.term_name, bt.teaching_role
      ORDER BY e.enrollment_date DESC",
    [$me, $studentId]
);

// Assessments of my batches in which the student is enrolled, with the student's result.
$results = Db::all(
    $conn,
    "SELECT a.assessment_id, a.title, a.assessment_type, a.total_marks, a.status, b.batch_name,
            asg.due_date, sub.submission_id, sub.submission_status, sub.marks, sub.feedback, sub.submission_date,
            (SELECT MAX(at.score) FROM assessment_attempts at
              WHERE at.assessment_id = a.assessment_id AND at.student_id = e.student_id AND at.score IS NOT NULL) AS best_score,
            (SELECT COUNT(*) FROM assessment_attempts at WHERE at.assessment_id = a.assessment_id AND at.student_id = e.student_id) AS attempts
       FROM enrollments e
       JOIN batch_teachers bt ON bt.batch_id = e.batch_id AND bt.teacher_id = ?
       JOIN assessments a ON a.batch_id = e.batch_id AND a.status <> 'draft'
       JOIN batches b ON b.batch_id = a.batch_id
       LEFT JOIN assignments asg ON asg.assignment_id = a.assessment_id
       LEFT JOIN assignment_submissions sub ON sub.assignment_id = a.assessment_id AND sub.student_id = e.student_id
      WHERE e.student_id = ?
      ORDER BY COALESCE(asg.due_date, a.close_date, a.created_at) DESC",
    [$me, $studentId]
);

$recentAttendance = Db::all(
    $conn,
    'SELECT cs.class_date, cs.start_time, cs.topic, b.batch_name, a.attendance_status
       FROM attendance a
       JOIN class_sessions cs ON cs.session_id = a.session_id
       JOIN batch_teachers bt ON bt.batch_id = cs.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = cs.batch_id
      WHERE a.student_id = ?
      ORDER BY cs.class_date DESC, cs.start_time DESC
      LIMIT 8',
    [$me, $studentId]
);

$showContact = input('contact') === '1';
$contactAllowed = EmergencyContactRepository::staffCanView($conn, $me, $studentId);
$contact = null;
if ($showContact && $contactAllowed) {
    $contact = EmergencyContactRepository::find($conn, $studentId);
    AuditLog::record($conn, 'emergency_contact_viewed', 'student', $studentId, 'Teacher viewed the emergency contact of ' . $student['fullname'] . ($contact ? '' : ' (no record on file)'));
}

$pageTitle = $student['fullname'];
$pageSubtitle = $student['registration_no'] . ' · Student profile';
require '../includes/layout_top.php';
?>
<div class="toolbar">
    <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/students.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to students</a>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('teacher/messages.php', ['box' => 'compose', 'to' => $studentId])) ?>"><i class="fa-solid fa-envelope"></i> Send message</a>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-id-card"></i> Profile</h2><?= status_badge($student['status']) ?></div>
        <div class="card-body">
            <div class="person-cell mb-2">
                <span class="avatar avatar-lg"><?= e(initials($student['fullname'])) ?></span>
                <div>
                    <h3><?= e($student['fullname']) ?></h3>
                    <p class="text-muted"><?= e($student['registration_no']) ?></p>
                </div>
            </div>
            <dl class="kv-list">
                <dt>Email</dt><dd><?= e($student['email']) ?></dd>
                <dt>Phone</dt><dd><?= e($student['phone'] ?? '—') ?></dd>
                <dt>Gender</dt><dd><?= e($student['gender'] ? ucwords(str_replace('_', ' ', $student['gender'])) : '—') ?></dd>
                <dt>Date of birth</dt><dd><?= e(format_date($student['date_of_birth'])) ?></dd>
                <dt>Guardian</dt><dd><?= e($student['guardian_name'] ?? '—') ?><?= $student['guardian_phone'] ? ' · ' . e($student['guardian_phone']) : '' ?></dd>
                <dt>Member since</dt><dd><?= e(format_date($student['created_at'])) ?></dd>
            </dl>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-phone-volume"></i> Emergency contact</h2><span class="badge badge-neutral badge-plain"><i class="fa-solid fa-lock"></i> Confidential</span></div>
        <div class="card-body">
            <?php if (!$contactAllowed): ?>
                <p class="text-muted">You are not allowed to view this student's emergency contact.</p>
            <?php elseif (!$showContact): ?>
                <p class="mb-2">Emergency contact details and medical notes are confidential. Open them only when you need them, for example in an emergency or for a class trip.</p>
                <p class="field-hint mb-2"><i class="fa-solid fa-shield-halved"></i> Each view is recorded in the audit log.</p>
                <a class="btn btn-secondary" href="<?= e(url('teacher/student_details.php', ['id' => $studentId, 'contact' => 1])) ?>#emergency"><i class="fa-solid fa-eye"></i> Show emergency contact</a>
            <?php elseif (!$contact): ?>
                <div class="empty-state" id="emergency"><i class="fa-solid fa-address-book"></i><h3>No emergency contact on file</h3><p>The student's parent has not added emergency details yet.</p></div>
            <?php else: ?>
                <dl class="kv-list" id="emergency">
                    <dt>Primary contact</dt>
                    <dd><?= e($contact['primary_name'] ?? '—') ?><?= $contact['primary_relationship'] ? ' (' . e($contact['primary_relationship']) . ')' : '' ?></dd>
                    <dt>Phone</dt>
                    <dd><?= e($contact['primary_phone'] ?? '—') ?><?= $contact['primary_alt_phone'] ? ' · ' . e($contact['primary_alt_phone']) : '' ?></dd>
                    <dt>Secondary contact</dt>
                    <dd><?= e($contact['secondary_name'] ?? '—') ?><?= $contact['secondary_relationship'] ? ' (' . e($contact['secondary_relationship']) . ')' : '' ?><?= $contact['secondary_phone'] ? ' · ' . e($contact['secondary_phone']) : '' ?></dd>
                    <dt>Blood group</dt><dd><?= e($contact['blood_group'] ?? '—') ?></dd>
                    <dt>Allergies</dt><dd><?= $contact['allergies'] ? nl2br(e($contact['allergies'])) : '—' ?></dd>
                    <dt>Medical conditions</dt><dd><?= $contact['medical_conditions'] ? nl2br(e($contact['medical_conditions'])) : '—' ?></dd>
                    <dt>Family doctor</dt><dd><?= e($contact['family_doctor_contact'] ?? '—') ?></dd>
                    <dt>Last updated</dt><dd><?= e(format_datetime($contact['updated_at'])) ?><?= $contact['updated_by_name'] ? ' by ' . e($contact['updated_by_name']) : '' ?></dd>
                </dl>
                <p class="field-hint mt-2"><i class="fa-solid fa-shield-halved"></i> This view was recorded in the audit log.</p>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header"><h2><i class="fa-solid fa-people-group"></i> Enrolments in my batches</h2></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Batch</th><th>Term</th><th>Enrolment</th><th>Present</th><th>Late</th><th>Absent</th><th>Excused</th><th>Attendance</th></tr></thead>
            <tbody>
            <?php foreach ($enrolments as $en): ?>
                <?php $rate = $en['marked_count'] ? (int) round(100 * ($en['present_count'] + $en['late_count']) / $en['marked_count']) : null; ?>
                <tr>
                    <td><div class="cell-main"><?= e($en['batch_name']) ?></div><span class="cell-sub"><?= e($en['course_code'] . ' — ' . $en['course_name']) ?></span></td>
                    <td><?= e($en['term_name']) ?></td>
                    <td><?= status_badge(strtolower($en['enrollment_status']), $en['enrollment_status']) ?><span class="cell-sub"><?= e(format_date($en['enrollment_date'])) ?></span></td>
                    <td><?= (int) $en['present_count'] ?></td>
                    <td><?= (int) $en['late_count'] ?></td>
                    <td><?= (int) $en['absent_count'] ?></td>
                    <td><?= (int) $en['excused_count'] ?></td>
                    <td class="attendance-rate">
                        <?php if ($rate === null): ?>
                            <span class="text-muted">No records</span>
                        <?php else: ?>
                            <div class="progress tone-<?= $rate >= 80 ? 'success' : ($rate >= 60 ? 'warning' : 'danger') ?>"><span style="width: <?= $rate ?>%"></span></div>
                            <span class="cell-sub"><?= $rate ?>%</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="grid-2 mt-4">
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-chart-simple"></i> Results</h2></div>
        <?php if (!$results): ?>
            <div class="empty-state"><i class="fa-solid fa-clipboard"></i><p>No published assessments in your batches yet.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Assessment</th><th>Status</th><th>Result</th></tr></thead>
                    <tbody>
                    <?php foreach ($results as $r): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><?= e($r['title']) ?></div>
                                <span class="cell-sub"><?= e(ucfirst($r['assessment_type'])) ?> · <?= e($r['batch_name']) ?><?= $r['due_date'] ? ' · due ' . e(format_date($r['due_date'])) : '' ?></span>
                            </td>
                            <td>
                                <?php if ($r['assessment_type'] === 'assignment'): ?>
                                    <?= $r['submission_id'] ? status_badge(strtolower($r['submission_status']), $r['submission_status']) : status_badge('neutral', 'Not submitted') ?>
                                <?php else: ?>
                                    <?= (int) $r['attempts'] ? status_badge('submitted', (int) $r['attempts'] . ' attempt' . ((int) $r['attempts'] === 1 ? '' : 's')) : status_badge('neutral', 'Not attempted') ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php $score = $r['assessment_type'] === 'assignment' ? $r['marks'] : $r['best_score']; ?>
                                <?php if ($score === null): ?>
                                    <span class="text-muted">—</span>
                                <?php else: ?>
                                    <span class="cell-main"><?= e(TeacherRepository::marks($score)) ?> / <?= e(TeacherRepository::marks($r['total_marks'])) ?></span>
                                    <?php if ($r['assessment_type'] === 'assignment' && $r['submission_id']): ?>
                                        <a class="cell-sub" href="<?= e(url('teacher/grading.php', ['assignment_id' => (int) $r['assessment_id'], 'filter' => 'all'])) ?>">Open in grading</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-calendar-check"></i> Recent attendance</h2></div>
        <?php if (!$recentAttendance): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar"></i><p>No attendance recorded yet.</p></div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($recentAttendance as $a): ?>
                    <div class="list-item">
                        <div>
                            <h4><?= e(format_date($a['class_date'], 'D, d M Y')) ?> · <?= e(substr($a['start_time'], 0, 5)) ?></h4>
                            <p><?= e($a['batch_name']) ?><?= $a['topic'] ? ' · ' . e($a['topic']) : '' ?></p>
                        </div>
                        <?= status_badge($a['attendance_status']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require '../includes/layout_bottom.php'; ?>
