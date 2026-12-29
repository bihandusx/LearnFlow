<?php
/**
 * Quiz attempt (student).
 *   GET  ?id={quiz_id}  quiz info, active attempt (timed) and attempt history
 *   POST start_quiz     start a new attempt (within the window and attempt limit)
 *   POST submit_quiz    submit answers; MCQ / true-false are auto-graded,
 *                       written answers wait for the teacher.
 * An attempt whose timer ran out is closed as 'abandoned' (Time Expired).
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$quizId = input_int('id');
$selfUrl = url('student/quiz_attempt.php', ['id' => $quizId]);
$graceSeconds = 5;

$quiz = Db::one($conn, "
    SELECT a.assessment_id AS quiz_id, a.title, a.description, a.open_date, a.close_date, a.total_marks,
           a.status AS assessment_status, q.duration_minutes, q.attempt_limit, q.passing_marks, q.randomize_questions,
           b.batch_name, c.course_name, e.enrollment_status, ua.fullname AS teacher_name,
           (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = a.assessment_id) AS question_count
      FROM assessments a
      JOIN quizzes q ON q.quiz_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = a.batch_id AND e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
      LEFT JOIN user_accounts ua ON ua.user_id = a.teacher_id
     WHERE a.assessment_id = ? AND a.assessment_type = 'quiz' AND a.status IN ('published','closed')
     LIMIT 1", [$studentId, $quizId]);

if (!$quiz) {
    Flash::error('That quiz is not available.');
    redirect('student/quizzes.php');
}

$now = time();
$closeTs = $quiz['close_date'] ? strtotime($quiz['close_date']) : null;
$isBeforeOpen = $quiz['open_date'] && $now < strtotime($quiz['open_date']);
$isAfterClose = $closeTs !== null && $now > $closeTs;
$isOpenForAttempts = $quiz['assessment_status'] === 'published' && !$isBeforeOpen && !$isAfterClose && $quiz['enrollment_status'] === 'Active';

/** Attempt deadline: started_at + duration, but never after the quiz closes. */
$expiryOf = static function (array $attempt) use ($quiz, $closeTs): int {
    $expiry = strtotime($attempt['started_at']) + (int) $quiz['duration_minutes'] * 60;
    return $closeTs !== null ? min($expiry, $closeTs) : $expiry;
};
$expire = static function (int $attemptId) use ($conn, $studentId, $quizId): void {
    Db::exec($conn, "UPDATE assessment_attempts SET attempt_status = 'abandoned', submitted_at = NOW(), grade = 'Time Expired'
                      WHERE attempt_id = ? AND student_id = ? AND assessment_id = ? AND attempt_status = 'in_progress'",
        [$attemptId, $studentId, $quizId]);
};
$findActive = static fn () => Db::one($conn, "
    SELECT attempt_id, attempt_number, started_at FROM assessment_attempts
     WHERE assessment_id = ? AND student_id = ? AND attempt_status = 'in_progress'
     ORDER BY attempt_number DESC LIMIT 1", [$quizId, $studentId]);

// An expired in-progress attempt is consumed, so reopening the page never gives extra time.
$activeAttempt = $findActive();
if ($activeAttempt && !isset($_POST['submit_quiz']) && $now > $expiryOf($activeAttempt) + $graceSeconds) {
    $expire((int) $activeAttempt['attempt_id']);
    $activeAttempt = null;
    Flash::warning('Your previous quiz attempt expired and has been closed.');
}

$attemptsUsed = (int) Db::value($conn, 'SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id = ? AND student_id = ?', [$quizId, $studentId]);
$remainingAttempts = max(0, (int) $quiz['attempt_limit'] - $attemptsUsed);

if (is_post() && isset($_POST['start_quiz'])) {
    if ($activeAttempt) {
        redirect($selfUrl);
    }
    if (!$isOpenForAttempts) {
        Flash::error('This quiz is not currently available for a new attempt.');
    } elseif ($remainingAttempts <= 0) {
        Flash::error('You have used all allowed attempts for this quiz.');
    } elseif ((int) $quiz['question_count'] <= 0) {
        Flash::error('This quiz has no questions yet.');
    } else {
        try {
            Db::transaction($conn, function () use ($conn, $quizId, $studentId, $quiz) {
                $next = (int) Db::value($conn, 'SELECT COALESCE(MAX(attempt_number), 0) + 1 FROM assessment_attempts WHERE assessment_id = ? AND student_id = ? FOR UPDATE', [$quizId, $studentId]);
                if ($next > (int) $quiz['attempt_limit']) {
                    throw new RuntimeException('You have used all allowed attempts for this quiz.');
                }
                Db::insert($conn, "INSERT INTO assessment_attempts (assessment_id, student_id, attempt_number, attempt_status) VALUES (?, ?, ?, 'in_progress')", [$quizId, $studentId, $next]);
            });
        } catch (RuntimeException $e) {
            Flash::error(Db::userMessage($e));
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e, 'The quiz attempt could not be started.'));
        }
    }
    redirect($selfUrl);
}

if (is_post() && isset($_POST['submit_quiz'])) {
    if (!$activeAttempt) {
        Flash::error('There is no active quiz attempt to submit.');
    } elseif ($quiz['assessment_status'] !== 'published') {
        Flash::error('This quiz is no longer open for submission.');
    } elseif ($quiz['enrollment_status'] !== 'Active') {
        Flash::error('Your enrolment is no longer active.');
    } elseif (time() > $expiryOf($activeAttempt) + $graceSeconds) {
        $expire((int) $activeAttempt['attempt_id']);
        Flash::error('The quiz time limit has expired. This attempt can no longer be submitted.');
    } else {
        $attemptId = (int) $activeAttempt['attempt_id'];
        try {
            $manual = Db::transaction($conn, function () use ($conn, $quizId, $studentId, $attemptId, $quiz) {
                $questions = Db::all($conn, 'SELECT q.question_id, q.question_type, qq.marks FROM quiz_questions qq JOIN questions q ON q.question_id = qq.question_id WHERE qq.quiz_id = ? ORDER BY qq.question_order', [$quizId]);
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
                        $optionId = (int) $raw;
                        $awarded = 0.0;
                        if ($optionId > 0) {
                            $option = Db::one($conn, 'SELECT is_correct FROM question_options WHERE option_id = ? AND question_id = ?', [$optionId, $qid]);
                            if (!$option) {
                                throw new RuntimeException('An invalid answer option was submitted.');
                            }
                            $awarded = (int) $option['is_correct'] === 1 ? (float) $question['marks'] : 0.0;
                        }
                        $score += $awarded;
                        Db::exec($conn, $upsert, [$attemptId, $qid, $optionId > 0 ? $optionId : null, null, $awarded]);
                    } else {
                        $text = is_string($raw) ? trim($raw) : '';
                        if ($text === '') {
                            Db::exec($conn, $upsert, [$attemptId, $qid, null, null, 0.0]);
                        } else {
                            $manual = true;
                            Db::exec($conn, $upsert, [$attemptId, $qid, null, $text, null]);
                        }
                    }
                }

                $grade = $manual ? 'Pending' : ($score >= (float) $quiz['passing_marks'] ? 'Pass' : 'Fail');
                $updated = Db::exec($conn, "UPDATE assessment_attempts SET submitted_at = NOW(), score = ?, grade = ?, attempt_status = ?
                                             WHERE attempt_id = ? AND student_id = ? AND assessment_id = ? AND attempt_status = 'in_progress'",
                    [$score, $grade, $manual ? 'submitted' : 'graded', $attemptId, $studentId, $quizId]);
                if ($updated !== 1) {
                    throw new RuntimeException('This attempt was already submitted or is no longer active.');
                }
                return $manual;
            });
            Flash::success($manual ? 'Quiz submitted. Written answers are waiting for teacher grading.' : 'Quiz submitted and automatically graded.');
        } catch (RuntimeException $e) {
            Flash::error(Db::userMessage($e));
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e, 'The quiz could not be submitted. Please try again.'));
        }
    }
    redirect($selfUrl);
}

$questions = [];
$existingAnswers = [];
$secondsLeft = 0;
if ($activeAttempt) {
    $attemptId = (int) $activeAttempt['attempt_id'];
    $questions = Db::all($conn, 'SELECT q.question_id, q.question_text, q.question_type, qq.question_order, qq.marks
                                   FROM quiz_questions qq JOIN questions q ON q.question_id = qq.question_id
                                  WHERE qq.quiz_id = ? ORDER BY qq.question_order, q.question_id', [$quizId]);
    if ((bool) $quiz['randomize_questions']) {
        // Stable shuffle per attempt so a page reload keeps the same order.
        usort($questions, static fn ($a, $b) => sprintf('%u', crc32($attemptId . ':' . $a['question_id'])) <=> sprintf('%u', crc32($attemptId . ':' . $b['question_id'])));
    }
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
                                    FROM assessment_attempts WHERE assessment_id = ? AND student_id = ? ORDER BY attempt_number DESC', [$quizId, $studentId]);
$attemptsUsed = count($attemptHistory);
$remainingAttempts = max(0, (int) $quiz['attempt_limit'] - $attemptsUsed);

$pageTitle = $quiz['title'];
$pageSubtitle = $quiz['course_name'] . ' · ' . $quiz['batch_name'];
require '../includes/layout_top.php';
?>
<div class="page-actions">
    <a href="<?= e(url('student/quizzes.php')) ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> All quizzes</a>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-list-ol"></i></span>
        <div class="stat-body"><div class="stat-label">Questions</div><div class="stat-value"><?= (int) $quiz['question_count'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-stopwatch"></i></span>
        <div class="stat-body"><div class="stat-label">Duration</div><div class="stat-value"><?= (int) $quiz['duration_minutes'] ?> min</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-rotate"></i></span>
        <div class="stat-body"><div class="stat-label">Attempts left</div><div class="stat-value"><?= $remainingAttempts ?></div><div class="stat-meta"><?= $attemptsUsed ?> of <?= (int) $quiz['attempt_limit'] ?> used</div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-flag-checkered"></i></span>
        <div class="stat-body"><div class="stat-label">Pass mark</div><div class="stat-value"><?= e(amount($quiz['passing_marks'])) ?></div><div class="stat-meta">of <?= e(amount($quiz['total_marks'])) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-circle-info"></i> About this quiz</h2>
        <?= status_badge($quiz['assessment_status']) ?>
    </div>
    <div class="card-body">
        <p><?= nl2br(e($quiz['description'] ?: 'No description provided.')) ?></p>
        <dl class="kv-list mt-2">
            <dt>Teacher</dt><dd><?= e($quiz['teacher_name'] ?: 'Not assigned') ?></dd>
            <dt>Opens</dt><dd><?= $quiz['open_date'] ? e(format_datetime($quiz['open_date'])) : 'Immediately' ?></dd>
            <dt>Closes</dt><dd><?= $quiz['close_date'] ? e(format_datetime($quiz['close_date'])) : 'No close date' ?></dd>
        </dl>
    </div>
</section>

<?php if ($activeAttempt): ?>
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-pen-to-square"></i> Attempt <?= (int) $activeAttempt['attempt_number'] ?></h2>
            <span class="badge badge-warning timer-badge" id="quizTimer" data-seconds-left="<?= (int) $secondsLeft ?>"><i class="fa-solid fa-stopwatch"></i> Time left: --:--</span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e($selfUrl) ?>" id="quizForm">
                <?= Csrf::field() ?>
                <input type="hidden" name="submit_quiz" value="1">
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
                            <?php elseif ($question['question_type'] === 'short_answer'): ?>
                                <label class="sr-only" for="q_<?= $qid ?>">Your answer</label>
                                <input type="text" id="q_<?= $qid ?>" name="q_<?= $qid ?>" class="form-control" value="<?= e($saved['answer_text'] ?? '') ?>" placeholder="Your answer">
                            <?php else: ?>
                                <label class="sr-only" for="q_<?= $qid ?>">Your answer</label>
                                <textarea id="q_<?= $qid ?>" name="q_<?= $qid ?>" class="form-control" rows="6" placeholder="Write your answer here"><?= e($saved['answer_text'] ?? '') ?></textarea>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" data-confirm="Submit this quiz attempt? You cannot change your answers afterwards."><i class="fa-solid fa-paper-plane"></i> Submit quiz</button>
                </div>
            </form>
        </div>
    </section>
<?php else: ?>
    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-play"></i> Start quiz</h2></div>
        <div class="card-body">
            <?php if ($isOpenForAttempts && $remainingAttempts > 0 && (int) $quiz['question_count'] > 0): ?>
                <p>Once started, the <strong><?= (int) $quiz['duration_minutes'] ?> minute</strong> timer begins immediately and the attempt is submitted automatically when it runs out.</p>
                <form method="post" action="<?= e($selfUrl) ?>" class="mt-2" data-confirm="Start this timed quiz attempt now?">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="start_quiz" value="1">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-play"></i> Start quiz</button>
                </form>
            <?php else: ?>
                <div class="alert alert-info">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>
                        <?php if ($isBeforeOpen): ?>This quiz opens on <?= e(format_datetime($quiz['open_date'])) ?>.
                        <?php elseif ($isAfterClose || $quiz['assessment_status'] === 'closed'): ?>This quiz is closed.
                        <?php elseif ($quiz['enrollment_status'] !== 'Active'): ?>Your enrolment is not active, so a new attempt cannot be started.
                        <?php elseif ($remainingAttempts <= 0): ?>You have used all allowed attempts.
                        <?php else: ?>The teacher has not added questions to this quiz yet.
                        <?php endif; ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2><i class="fa-solid fa-clock-rotate-left"></i> My attempts</h2></div>
    <?php if (!$attemptHistory): ?>
        <div class="empty-state"><i class="fa-solid fa-clock-rotate-left"></i><p>You have not attempted this quiz yet.</p></div>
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
                        <td class="nowrap"><?= $attempt['score'] !== null ? e(amount($attempt['score'])) . ' / ' . e(amount($quiz['total_marks'])) : 'Pending' ?></td>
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
    var timer = document.getElementById('quizTimer');
    var form = document.getElementById('quizForm');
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
