<?php
/**
 * Exam attempt (student).
 *   GET  ?id={exam_id}  exam info, active attempt (timed) and attempt history
 *   POST start_exam     start an attempt inside the examination window
 *   POST submit_exam    submit answers; MCQ / true-false are auto-graded,
 *                       written answers wait for the teacher.
 * An attempt never runs past the official exam end time; an expired attempt
 * is closed as 'abandoned' (Time Expired).
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$examId = input_int('id');
$selfUrl = url('student/exam_attempt.php', ['id' => $examId]);
$graceSeconds = 5;

$exam = Db::one($conn, "
    SELECT a.assessment_id AS exam_id, a.title, a.description, a.open_date, a.close_date, a.total_marks,
           a.status AS assessment_status, ex.exam_date, ex.start_time, ex.end_time, ex.venue,
           ex.duration_minutes, ex.attempt_limit, ex.passing_marks,
           b.batch_name, c.course_name, e.enrollment_status, ua.fullname AS teacher_name,
           (SELECT COUNT(*) FROM exam_questions eq WHERE eq.exam_id = a.assessment_id) AS question_count
      FROM assessments a
      JOIN exams ex ON ex.exam_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = a.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
      LEFT JOIN user_accounts ua ON ua.user_id = a.teacher_id
     WHERE a.assessment_id = ? AND a.assessment_type = 'exam' AND a.status IN ('published','closed')
     LIMIT 1", [$studentId, $examId]);

if (!$exam) {
    Flash::error('That exam is not available.');
    redirect('student/exams.php');
}

// Effective window: the scheduled exam time, narrowed by the assessment open/close dates.
$windowStart = strtotime($exam['exam_date'] . ' ' . $exam['start_time']);
$windowEnd = strtotime($exam['exam_date'] . ' ' . $exam['end_time']);
if ($exam['open_date'] && ($open = strtotime($exam['open_date'])) > $windowStart) {
    $windowStart = $open;
}
if ($exam['close_date'] && ($close = strtotime($exam['close_date'])) < $windowEnd) {
    $windowEnd = $close;
}

$now = time();
$beforeExam = $now < $windowStart;
$afterExam = $now > $windowEnd;
$isPublished = $exam['assessment_status'] === 'published';
$isEnrollmentActive = $exam['enrollment_status'] === 'Active';

$expiryOf = static function (array $attempt) use ($exam, $windowEnd): int {
    $minutes = (int) $exam['duration_minutes'];
    return $minutes > 0 ? min($windowEnd, strtotime($attempt['started_at']) + $minutes * 60) : $windowEnd;
};
$expire = static function (int $attemptId) use ($conn, $studentId, $examId): void {
    Db::exec($conn, "UPDATE assessment_attempts SET attempt_status = 'abandoned', submitted_at = NOW(), grade = 'Time Expired'
                      WHERE attempt_id = ? AND student_id = ? AND assessment_id = ? AND attempt_status = 'in_progress'",
        [$attemptId, $studentId, $examId]);
};

$activeAttempt = Db::one($conn, "
    SELECT attempt_id, attempt_number, started_at FROM assessment_attempts
     WHERE assessment_id = ? AND student_id = ? AND attempt_status = 'in_progress'
     ORDER BY attempt_number DESC LIMIT 1", [$examId, $studentId]);

if ($activeAttempt && !isset($_POST['submit_exam']) && $now > $expiryOf($activeAttempt) + $graceSeconds) {
    $expire((int) $activeAttempt['attempt_id']);
    $activeAttempt = null;
    Flash::warning('Your previous exam attempt reached its time limit and was closed.');
}

$attemptsUsed = (int) Db::value($conn, 'SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id = ? AND student_id = ?', [$examId, $studentId]);
$remainingAttempts = max(0, (int) $exam['attempt_limit'] - $attemptsUsed);

if (is_post() && isset($_POST['start_exam'])) {
    if ($activeAttempt) {
        redirect($selfUrl);
    }
    if (!$isPublished) {
        Flash::error('This exam is not currently published.');
    } elseif (!$isEnrollmentActive) {
        Flash::error('Only actively enrolled students can start this exam.');
    } elseif ($beforeExam) {
        Flash::error('This exam has not started yet.');
    } elseif ($afterExam) {
        Flash::error('The examination window has already closed.');
    } elseif ($remainingAttempts <= 0) {
        Flash::error('You have used all allowed attempts for this exam.');
    } elseif ((int) $exam['question_count'] <= 0) {
        Flash::error('This exam does not contain any questions yet.');
    } else {
        try {
            Db::transaction($conn, function () use ($conn, $examId, $studentId, $exam) {
                $next = (int) Db::value($conn, 'SELECT COALESCE(MAX(attempt_number), 0) + 1 FROM assessment_attempts WHERE assessment_id = ? AND student_id = ? FOR UPDATE', [$examId, $studentId]);
                if ($next > (int) $exam['attempt_limit']) {
                    throw new RuntimeException('You have used all allowed attempts for this exam.');
                }
                Db::insert($conn, "INSERT INTO assessment_attempts (assessment_id, student_id, attempt_number, attempt_status) VALUES (?, ?, ?, 'in_progress')", [$examId, $studentId, $next]);
            });
        } catch (RuntimeException $e) {
            Flash::error(Db::userMessage($e));
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e, 'The exam attempt could not be started.'));
        }
    }
    redirect($selfUrl);
}

if (is_post() && isset($_POST['submit_exam'])) {
    if (!$activeAttempt) {
        Flash::error('There is no active exam attempt to submit.');
    } elseif (!$isPublished) {
        Flash::error('This exam is no longer open for submission.');
    } elseif (!$isEnrollmentActive) {
        Flash::error('Your enrolment is no longer active.');
    } elseif (time() > $expiryOf($activeAttempt) + $graceSeconds) {
        $expire((int) $activeAttempt['attempt_id']);
        Flash::error('The examination time limit has expired. This attempt can no longer be submitted.');
    } else {
        $attemptId = (int) $activeAttempt['attempt_id'];
        try {
            $manual = Db::transaction($conn, function () use ($conn, $examId, $studentId, $attemptId, $exam) {
                $questions = Db::all($conn, 'SELECT q.question_id, q.question_type, eq.marks FROM exam_questions eq JOIN questions q ON q.question_id = eq.question_id WHERE eq.exam_id = ? ORDER BY eq.question_order', [$examId]);
                $score = 0.0;
                $manual = false;
                $upsert = "INSERT INTO attempt_answers (attempt_id, question_id, selected_option_id, answer_text, awarded_marks)
                           VALUES (?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE selected_option_id = VALUES(selected_option_id), answer_text = VALUES(answer_text),
                                                   awarded_marks = VALUES(awarded_marks), feedback = NULL";

                foreach ($questions as $question) {
                    $qid = (int) $question['question_id'];
                    $raw = $_POST['q_' . $qid] ?? '';
                    if (in_array($question['question_type'], ['mcq', 'true_false'], true)) {
                        $optionId = null;
                        $awarded = 0.0;
                        if ((int) $raw > 0) {
                            $option = Db::one($conn, 'SELECT option_id, is_correct FROM question_options WHERE option_id = ? AND question_id = ?', [(int) $raw, $qid]);
                            if ($option) {
                                $optionId = (int) $option['option_id'];
                                $awarded = (int) $option['is_correct'] === 1 ? (float) $question['marks'] : 0.0;
                            }
                        }
                        $score += $awarded;
                        Db::exec($conn, $upsert, [$attemptId, $qid, $optionId, null, $awarded]);
                    } else {
                        $manual = true;
                        $text = is_string($raw) ? trim($raw) : '';
                        Db::exec($conn, $upsert, [$attemptId, $qid, null, $text !== '' ? $text : null, null]);
                    }
                }

                $grade = $manual ? 'Pending' : ($score >= (float) $exam['passing_marks'] ? 'Pass' : 'Fail');
                $updated = Db::exec($conn, "UPDATE assessment_attempts SET submitted_at = NOW(), score = ?, grade = ?, attempt_status = ?
                                             WHERE attempt_id = ? AND student_id = ? AND assessment_id = ? AND attempt_status = 'in_progress'",
                    [$score, $grade, $manual ? 'submitted' : 'graded', $attemptId, $studentId, $examId]);
                if ($updated !== 1) {
                    throw new RuntimeException('This exam attempt is no longer active.');
                }
                return $manual;
            });
            Flash::success($manual ? 'Exam submitted. Written answers are awaiting teacher grading.' : 'Exam submitted and graded.');
        } catch (RuntimeException $e) {
            Flash::error(Db::userMessage($e));
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e, 'The exam could not be submitted. Please try again.'));
        }
    }
    redirect($selfUrl);
}

$questions = [];
$existingAnswers = [];
$secondsLeft = 0;
if ($activeAttempt) {
    $attemptId = (int) $activeAttempt['attempt_id'];
    $questions = Db::all($conn, 'SELECT q.question_id, q.question_text, q.question_type, eq.question_order, eq.marks
                                   FROM exam_questions eq JOIN questions q ON q.question_id = eq.question_id
                                  WHERE eq.exam_id = ? ORDER BY eq.question_order, q.question_id', [$examId]);
    foreach ($questions as &$question) {
        $question['options'] = in_array($question['question_type'], ['mcq', 'true_false'], true)
            ? Db::all($conn, 'SELECT option_id, option_text FROM question_options WHERE question_id = ? ORDER BY option_id', [(int) $question['question_id']])
            : [];
    }
    unset($question);
    foreach (Db::all($conn, 'SELECT question_id, selected_option_id, answer_text FROM attempt_answers WHERE attempt_id = ?', [$attemptId]) as $answer) {
        $existingAnswers[(int) $answer['question_id']] = $answer;
    }
    $secondsLeft = max(0, $expiryOf($activeAttempt) - time());
}

$attemptHistory = Db::all($conn, 'SELECT attempt_id, attempt_number, started_at, submitted_at, score, grade, attempt_status
                                    FROM assessment_attempts WHERE assessment_id = ? AND student_id = ? ORDER BY attempt_number DESC', [$examId, $studentId]);
$attemptsUsed = count($attemptHistory);
$remainingAttempts = max(0, (int) $exam['attempt_limit'] - $attemptsUsed);
$canStart = $isPublished && $isEnrollmentActive && !$beforeExam && !$afterExam && $remainingAttempts > 0 && (int) $exam['question_count'] > 0;

$pageTitle = $exam['title'];
$pageSubtitle = $exam['course_name'] . ' · ' . $exam['batch_name'];
require '../includes/layout_top.php';
?>
<div class="page-actions">
    <a href="<?= e(url('student/exams.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> All exams</a>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-list-ol"></i></span>
        <div class="stat-body"><div class="stat-label">Questions</div><div class="stat-value"><?= (int) $exam['question_count'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-stopwatch"></i></span>
        <div class="stat-body"><div class="stat-label">Duration</div><div class="stat-value"><?= (int) $exam['duration_minutes'] ?> min</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-rotate"></i></span>
        <div class="stat-body"><div class="stat-label">Attempts left</div><div class="stat-value"><?= $remainingAttempts ?></div><div class="stat-meta"><?= $attemptsUsed ?> of <?= (int) $exam['attempt_limit'] ?> used</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-flag-checkered"></i></span>
        <div class="stat-body"><div class="stat-label">Pass mark</div><div class="stat-value"><?= e(amount($exam['passing_marks'])) ?></div><div class="stat-meta">of <?= e(amount($exam['total_marks'])) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-circle-info"></i> About this exam</h2>
        <?= status_badge($exam['assessment_status']) ?>
    </div>
    <div class="card-body">
        <p><?= nl2br(e($exam['description'] ?: 'No additional description has been provided.')) ?></p>
        <dl class="kv-list mt-2">
            <dt>Teacher</dt><dd><?= e($exam['teacher_name'] ?: 'Not assigned') ?></dd>
            <dt>Date</dt><dd><?= e(format_date($exam['exam_date'])) ?></dd>
            <dt>Scheduled time</dt><dd><?= e(date('h:i A', strtotime($exam['start_time']))) ?> – <?= e(date('h:i A', strtotime($exam['end_time']))) ?></dd>
            <dt>Venue</dt><dd><?= e($exam['venue'] ?: 'Online') ?></dd>
        </dl>
    </div>
</section>

<?php if ($activeAttempt): ?>
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-pen-to-square"></i> Attempt <?= (int) $activeAttempt['attempt_number'] ?></h2>
            <span class="badge badge-warning timer-badge" id="examTimer" data-seconds-left="<?= (int) $secondsLeft ?>"><i class="fa-solid fa-stopwatch"></i> Time left: --:--</span>
        </div>
        <div class="card-body">
            <p class="text-muted text-sm mb-2">Submit before the timer reaches zero. The examination also closes at the official end time.</p>
            <form method="post" action="<?= e($selfUrl) ?>" id="examForm">
                <?= Csrf::field() ?>
                <input type="hidden" name="submit_exam" value="1">
                <ol class="question-list">
                    <?php foreach ($questions as $question): ?>
                        <?php $qid = (int) $question['question_id']; $saved = $existingAnswers[$qid] ?? null; ?>
                        <li class="question-item">
                            <div class="question-head">
                                <strong><?= nl2br(e($question['question_text'])) ?></strong>
                                <span class="chip"><?= e(amount($question['marks'])) ?> mark(s)</span>
                            </div>
                            <?php if ($question['options']): ?>
                                <div class="option-list">
                                    <?php foreach ($question['options'] as $option): ?>
                                        <label class="option-item">
                                            <input type="radio" name="q_<?= $qid ?>" value="<?= (int) $option['option_id'] ?>" <?= $saved && (int) $saved['selected_option_id'] === (int) $option['option_id'] ? 'checked' : '' ?>>
                                            <span><?= e($option['option_text']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <label class="sr-only" for="q_<?= $qid ?>">Your answer</label>
                                <textarea id="q_<?= $qid ?>" name="q_<?= $qid ?>" class="form-control" rows="<?= $question['question_type'] === 'short_answer' ? 3 : 8 ?>" placeholder="Write your answer here"><?= e($saved['answer_text'] ?? '') ?></textarea>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" data-confirm="Submit this exam? You cannot change your answers afterwards."><i class="fa-solid fa-paper-plane"></i> Submit exam</button>
                </div>
            </form>
        </div>
    </section>
<?php else: ?>
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-play"></i> Start exam</h2></div>
        <div class="card-body">
            <?php if ($canStart): ?>
                <p>The timer starts as soon as you begin. Your answers are submitted automatically when time runs out.</p>
                <form method="post" action="<?= e($selfUrl) ?>" class="mt-2" data-confirm="Start this exam now? The timer begins immediately.">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="start_exam" value="1">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-play"></i> Start exam</button>
                </form>
            <?php else: ?>
                <div class="alert alert-info">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>
                        <?php if (!$isEnrollmentActive): ?>Your enrolment is not active, so a new examination attempt cannot be started.
                        <?php elseif ($beforeExam): ?>This exam becomes available at <?= e(format_datetime(date('Y-m-d H:i:s', $windowStart))) ?>.
                        <?php elseif ($afterExam || !$isPublished): ?>The scheduled examination period has ended.
                        <?php elseif ($remainingAttempts <= 0): ?>You have already used the allowed number of attempts.
                        <?php else: ?>The exam does not contain questions yet.
                        <?php endif; ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i> Attempt history</h2></div>
    <?php if (!$attemptHistory): ?>
        <div class="empty-state"><i class="fa-solid fa-clock-rotate-left"></i><p>Your attempt history will appear here after you start the exam.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>#</th><th>Started</th><th>Submitted</th><th>Score</th><th>Result</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($attemptHistory as $attempt): ?>
                    <tr>
                        <td><?= (int) $attempt['attempt_number'] ?></td>
                        <td><?= e(format_datetime($attempt['started_at'])) ?></td>
                        <td><?= e(format_datetime($attempt['submitted_at'])) ?></td>
                        <td class="nowrap"><?= $attempt['score'] !== null ? e(amount($attempt['score'])) . ' / ' . e(amount($exam['total_marks'])) : 'Pending' ?></td>
                        <td><?= e($attempt['grade'] ?: 'Pending') ?></td>
                        <td><?= status_badge($attempt['attempt_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    var timer = document.getElementById('examTimer');
    var form = document.getElementById('examForm');
    if (!timer || !form) { return; }
    var seconds = parseInt(timer.getAttribute('data-seconds-left') || '0', 10);
    function render() {
        var m = Math.floor(seconds / 60), s = seconds % 60;
        timer.innerHTML = '<i class="fa-solid fa-stopwatch"></i> Time left: ' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        if (seconds <= 60) { timer.className = 'badge badge-danger timer-badge'; }
    }
    render();
    if (seconds <= 0) { form.submit(); return; }
    var interval = setInterval(function () {
        seconds--;
        render();
        if (seconds <= 0) { clearInterval(interval); form.submit(); }
    }, 1000);
})();
</script>
<?php require '../includes/layout_bottom.php'; ?>
