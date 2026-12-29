<?php
/**
 * Grading (teacher).
 *
 * Submissions to assignments of my batches. The teacher enters marks
 * (0 .. the assignment's total marks — also enforced by a trigger) and
 * feedback; the submission becomes "Graded" with the grader and time
 * recorded, and the student is notified. Grades can be corrected later.
 * Submitted files live in uploads/ and are opened through submission_file.php.
 */
require __DIR__ . '/includes/bootstrap.php';

$me = (int) Auth::id();
$filter = in_array(input('filter'), ['ungraded', 'graded', 'all'], true) ? input('filter') : 'ungraded';
$assignmentId = input_int('assignment_id');
$errors = [];

if (is_post() && input('action') === 'grade') {
    $sub = TeacherRepository::submission($conn, $me, input_int('submission_id'));
    $back = 'teacher/grading.php?' . http_build_query(['filter' => $filter, 'assignment_id' => $assignmentId ?: null]);
    if (!$sub) {
        Flash::error('Submission not found.');
        redirect($back);
    }
    $total = (float) $sub['total_marks'];
    $v = (new Validator($_POST))
        ->required('marks', 'Marks')->numeric('marks', 'Marks', 0, $total)
        ->max('feedback', 2000, 'Feedback');
    if ($v->fails()) {
        $errors[(int) $sub['submission_id']] = $v->first();
    } else {
        $marks = round((float) input('marks'), 2);
        $regrade = $sub['submission_status'] === 'Graded';
        try {
            Db::exec(
                $conn,
                "UPDATE assignment_submissions
                    SET marks = ?, feedback = ?, submission_status = 'Graded', graded_by_teacher_id = ?, graded_at = NOW()
                  WHERE submission_id = ?",
                [$marks, input('feedback') !== '' ? input('feedback') : null, $me, (int) $sub['submission_id']]
            );
            Notifier::send(
                $conn,
                (int) $sub['student_id'],
                $regrade ? 'Grade updated' : 'Assignment graded',
                'Your submission for "' . $sub['assignment_title'] . '" ' . ($regrade ? 'was re-graded' : 'was graded') . ': '
                    . TeacherRepository::marks($marks) . ' / ' . TeacherRepository::marks($total) . '.',
                'student/assignment_details.php?id=' . (int) $sub['assignment_id']
            );
            AuditLog::record($conn, $regrade ? 'submission_regraded' : 'submission_graded', 'assignment_submission', (int) $sub['submission_id'],
                $sub['student_name'] . ' — ' . $sub['assignment_title'] . ': ' . TeacherRepository::marks($marks) . '/' . TeacherRepository::marks($total));
            Flash::success('Grade saved for ' . $sub['student_name'] . '. The student has been notified.');
            redirect($back);
        } catch (Throwable $e) {
            $errors[(int) $sub['submission_id']] = Db::friendlyError($e);
        }
    }
}

$assignments = Db::all(
    $conn,
    "SELECT a.assessment_id, a.title, b.batch_name,
            (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.assessment_id AND s.submission_status IN ('Submitted','Late')) AS waiting
       FROM assessments a
       JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
       JOIN batches b ON b.batch_id = a.batch_id
      WHERE a.assessment_type = 'assignment'
      ORDER BY a.created_at DESC",
    [$me]
);
if ($assignmentId && !TeacherRepository::ownsAssignment($conn, $me, $assignmentId)) {
    abort(404, 'This assignment does not exist or belongs to a batch you do not teach.');
}

$sql = "SELECT sub.*, a.title AS assignment_title, a.total_marks, asg.due_date, asg.submission_type, b.batch_name, c.course_code,
               u.fullname AS student_name, s.registration_no, g.fullname AS grader_name
          FROM assignment_submissions sub
          JOIN assessments a ON a.assessment_id = sub.assignment_id
          JOIN assignments asg ON asg.assignment_id = a.assessment_id
          JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
          JOIN batches b ON b.batch_id = a.batch_id
          JOIN courses c ON c.course_id = b.course_id
          JOIN user_accounts u ON u.user_id = sub.student_id
          JOIN students s ON s.student_id = sub.student_id
          LEFT JOIN user_accounts g ON g.user_id = sub.graded_by_teacher_id
         WHERE 1 = 1";
$params = [$me];
if ($assignmentId) {
    $sql .= ' AND sub.assignment_id = ?';
    $params[] = $assignmentId;
}
$all = Db::all($conn, $sql . ' ORDER BY sub.submission_date', $params);
$counts = ['ungraded' => 0, 'graded' => 0, 'all' => count($all)];
foreach ($all as $row) {
    $counts[$row['submission_status'] === 'Graded' ? 'graded' : 'ungraded']++;
}
$submissions = array_values(array_filter($all, static fn ($r) => $filter === 'all'
    || ($filter === 'graded') === ($r['submission_status'] === 'Graded')));
if ($filter === 'graded') {
    usort($submissions, static fn ($x, $y) => strcmp((string) $y['graded_at'], (string) $x['graded_at']));
}

$pageTitle = 'Grading';
$pageSubtitle = 'Mark assignment submissions from your batches';
require '../includes/layout_top.php';
?>
<section class="card">
    <div class="card-header">
        <div class="tabs">
            <?php foreach (['ungraded' => 'To grade', 'graded' => 'Graded', 'all' => 'All'] as $key => $label): ?>
                <a class="tab<?= $filter === $key ? ' active' : '' ?>" href="?<?= e(http_build_query(['filter' => $key, 'assignment_id' => $assignmentId ?: null])) ?>"><?= e($label) ?> <span class="count"><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </div>
        <form method="get" class="filter-form" data-auto-submit>
            <input type="hidden" name="filter" value="<?= e($filter) ?>">
            <select name="assignment_id" class="form-control form-control-sm" aria-label="Assignment">
                <option value="0">All assignments</option>
                <?php foreach ($assignments as $a): ?>
                    <option value="<?= (int) $a['assessment_id'] ?>" <?= $assignmentId === (int) $a['assessment_id'] ? 'selected' : '' ?>><?= e($a['title'] . ' · ' . $a['batch_name']) ?><?= (int) $a['waiting'] ? ' (' . (int) $a['waiting'] . ' to grade)' : '' ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if (!$submissions): ?>
        <div class="empty-state">
            <i class="fa-solid <?= $filter === 'ungraded' ? 'fa-circle-check' : 'fa-inbox' ?>"></i>
            <h3><?= $filter === 'ungraded' ? 'Nothing to grade' : 'No submissions' ?></h3>
            <p><?= $filter === 'ungraded' ? 'All submissions here have been graded.' : 'Submissions from your batches will appear here.' ?></p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($submissions as $s): ?>
                <?php $sid = (int) $s['submission_id']; $isGraded = $s['submission_status'] === 'Graded'; ?>
                <div class="list-item grading-item" id="submission-<?= $sid ?>">
                    <div class="flex-1">
                        <div class="meeting-head">
                            <span class="avatar avatar-sm"><?= e(initials($s['student_name'])) ?></span>
                            <h4><a href="<?= e(url('teacher/student_details.php', ['id' => (int) $s['student_id']])) ?>"><?= e($s['student_name']) ?></a> <small class="text-muted"><?= e($s['registration_no']) ?></small></h4>
                            <?= status_badge($isGraded ? 'graded' : ($s['submission_status'] === 'Late' ? 'late' : 'pending'), $s['submission_status']) ?>
                        </div>
                        <p><i class="fa-solid fa-file-lines"></i> <?= e($s['assignment_title']) ?> · <?= e($s['course_code'] . ' · ' . $s['batch_name']) ?></p>
                        <p><i class="fa-solid fa-clock"></i> Submitted <?= e(format_datetime($s['submission_date'])) ?> · due <?= e(format_datetime($s['due_date'])) ?></p>
                        <?php if ($s['file_url']): ?>
                            <p><a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/submission_file.php', ['id' => $sid])) ?>"><i class="fa-solid fa-download"></i> Download <?= e(basename((string) $s['file_url'])) ?></a></p>
                        <?php endif; ?>
                        <?php if ($s['text_answer'] !== null && $s['text_answer'] !== ''): ?>
                            <details class="disclosure mt-1">
                                <summary>Text answer</summary>
                                <div class="disclosure-body"><div class="message-body"><?= nl2br(e($s['text_answer'])) ?></div></div>
                            </details>
                        <?php endif; ?>
                        <?php if ($isGraded): ?>
                            <p class="text-sm mt-1"><i class="fa-solid fa-user-check"></i> Graded <?= e(format_datetime($s['graded_at'])) ?><?= $s['grader_name'] ? ' by ' . e((int) $s['graded_by_teacher_id'] === $me ? 'you' : $s['grader_name']) : '' ?></p>
                        <?php endif; ?>
                    </div>
                    <form method="post" class="grade-form" novalidate>
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="grade">
                        <input type="hidden" name="submission_id" value="<?= $sid ?>">
                        <input type="hidden" name="filter" value="<?= e($filter) ?>">
                        <input type="hidden" name="assignment_id" value="<?= (int) $assignmentId ?>">
                        <div class="form-field<?= isset($errors[$sid]) ? ' has-error' : '' ?>">
                            <label for="marks-<?= $sid ?>">Marks (out of <?= e(TeacherRepository::marks($s['total_marks'])) ?>)</label>
                            <input type="number" id="marks-<?= $sid ?>" name="marks" class="form-control" min="0" max="<?= e(TeacherRepository::marks($s['total_marks'])) ?>" step="0.25"
                                   value="<?= isset($errors[$sid]) ? old('marks') : ($s['marks'] !== null ? e(TeacherRepository::marks($s['marks'])) : '') ?>" required>
                        </div>
                        <div class="form-field">
                            <label for="feedback-<?= $sid ?>">Feedback</label>
                            <textarea id="feedback-<?= $sid ?>" name="feedback" class="form-control" rows="3" maxlength="2000"><?= isset($errors[$sid]) ? old('feedback') : e($s['feedback'] ?? '') ?></textarea>
                        </div>
                        <?php if (isset($errors[$sid])): ?><div class="field-error"><?= e($errors[$sid]) ?></div><?php endif; ?>
                        <button type="submit" class="btn <?= $isGraded ? 'btn-secondary' : 'btn-primary' ?> btn-sm"><i class="fa-solid fa-check"></i> <?= $isGraded ? 'Update grade' : 'Save grade' ?></button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
