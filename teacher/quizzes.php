<?php
/**
 * Quizzes (teacher).
 *
 * A quiz is an assessment (assessment_type = 'quiz') with a `quizzes` subtype
 * row (duration, attempt limit, pass mark, shuffling). Questions are taken
 * from the coordinators' question banks of the batch's course (quiz_questions;
 * a trigger rejects questions from another course).
 *
 * Business rules:
 *  - quizzes are created for my batches only and need an open and close time;
 *  - total marks = sum of the attached questions' marks (kept in sync);
 *  - a quiz can be published only when it has at least one question, and the
 *    pass mark cannot exceed the total marks;
 *  - once students have attempted a quiz its questions are locked and it
 *    cannot be deleted (close it instead);
 *  - students of the batch are notified when a quiz is published.
 */
require __DIR__ . '/includes/bootstrap.php';

const QUIZ_STATUSES = ['draft' => 'Draft (hidden)', 'published' => 'Published', 'closed' => 'Closed'];

$me = (int) Auth::id();
$errors = [];

function quiz_datetime(string $value): ?string
{
    $d = DateTime::createFromFormat('Y-m-d\TH:i', $value) ?: DateTime::createFromFormat('Y-m-d\TH:i:s', $value);
    return $d ? $d->format('Y-m-d H:i:s') : null;
}

/** Questions from the banks of a course (optionally excluding those already in a quiz). */
function bank_questions(mysqli $conn, int $courseId, int $excludeQuizId = 0): array
{
    return Db::all(
        $conn,
        'SELECT q.question_id, q.question_text, q.question_type, q.default_marks, qb.bank_name
           FROM questions q JOIN question_banks qb ON qb.question_bank_id = q.question_bank_id
          WHERE qb.course_id = ?
            AND NOT EXISTS (SELECT 1 FROM quiz_questions qq WHERE qq.quiz_id = ? AND qq.question_id = q.question_id)
          ORDER BY qb.bank_name, q.question_id',
        [$courseId, $excludeQuizId]
    );
}

/** Attach questions (already validated to belong to the course) and refresh the quiz total. */
function attach_questions(mysqli $conn, int $quizId, array $questionIds): void
{
    $order = (int) Db::value($conn, 'SELECT COALESCE(MAX(question_order), 0) FROM quiz_questions WHERE quiz_id = ?', [$quizId]);
    foreach ($questionIds as $qid) {
        Db::exec(
            $conn,
            'INSERT INTO quiz_questions (quiz_id, question_id, question_order, marks) SELECT ?, question_id, ?, default_marks FROM questions WHERE question_id = ?',
            [$quizId, ++$order, $qid]
        );
    }
    sync_total($conn, $quizId);
}

function sync_total(mysqli $conn, int $quizId): void
{
    Db::exec($conn, 'UPDATE assessments SET total_marks = (SELECT COALESCE(SUM(marks), 0) FROM quiz_questions WHERE quiz_id = ?) WHERE assessment_id = ?', [$quizId, $quizId]);
}

/** Validate the settings fields shared by "create" and "settings". */
function validate_quiz_settings(array $data, bool $hasQuestions, float $total): Validator
{
    $open = quiz_datetime((string) ($data['open_date'] ?? ''));
    $close = quiz_datetime((string) ($data['close_date'] ?? ''));
    $v = (new Validator($data))
        ->required('title', 'Title')->max('title', 180, 'Title')
        ->max('description', 5000, 'Description')
        ->required('open_date', 'Opens')->required('close_date', 'Closes')
        ->required('duration_minutes', 'Duration')->numeric('duration_minutes', 'Duration', 1, 300)
        ->required('attempt_limit', 'Attempt limit')->numeric('attempt_limit', 'Attempt limit', 1, 10)
        ->numeric('passing_marks', 'Pass mark', 0, 1000)
        ->required('status', 'Status')->in('status', array_keys(QUIZ_STATUSES), 'Status');
    $v->check(($data['open_date'] ?? '') === '' || $open !== null, 'open_date', 'Opening time is not valid.')
      ->check(($data['close_date'] ?? '') === '' || $close !== null, 'close_date', 'Closing time is not valid.')
      ->check(!$open || !$close || $close > $open, 'close_date', 'The quiz must close after it opens.')
      ->check(($data['status'] ?? '') !== 'published' || $hasQuestions, 'status', 'Add at least one question before publishing.')
      ->check((float) ($data['passing_marks'] ?? 0) <= $total || !$hasQuestions, 'passing_marks', 'The pass mark cannot be higher than the total marks (' . TeacherRepository::marks($total) . ').');
    return $v;
}

$quiz = null;
if (input_int('id')) {
    $quiz = TeacherRepository::assessment($conn, $me, input_int('id'), 'quiz');
    if (!$quiz) {
        abort(404, 'This quiz does not exist or belongs to a batch you do not teach.');
    }
    $quiz = array_merge($quiz, Db::one($conn, 'SELECT * FROM quizzes WHERE quiz_id = ?', [(int) $quiz['assessment_id']]) ?? []);
    $quiz['attempt_count'] = (int) Db::value($conn, 'SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id = ?', [(int) $quiz['assessment_id']]);
}

if (is_post()) {
    $action = input('action');

    if ($action === 'create') {
        $batch = TeacherRepository::batch($conn, $me, input_int('batch_id'));
        $selected = array_values(array_unique(array_map('intval', (array) ($_POST['questions'] ?? []))));
        $valid = $batch ? array_map('intval', array_column(bank_questions($conn, (int) $batch['course_id']), 'question_id')) : [];
        $selected = array_values(array_intersect($selected, $valid));
        $total = $selected ? (float) Db::value($conn, 'SELECT SUM(default_marks) FROM questions WHERE question_id IN (' . implode(',', $selected) . ')') : 0.0;

        $v = validate_quiz_settings($_POST, (bool) $selected, $total);
        $v->check($batch !== null, 'batch_id', 'Choose one of your batches.');
        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            try {
                $quizId = Db::transaction($conn, function (mysqli $conn) use ($batch, $me, $selected): int {
                    $id = Db::insert(
                        $conn,
                        "INSERT INTO assessments (batch_id, teacher_id, title, description, open_date, close_date, total_marks, assessment_type, status)
                         VALUES (?, ?, ?, ?, ?, ?, 0, 'quiz', ?)",
                        [(int) $batch['batch_id'], $me, input('title'), input('description') ?: null, quiz_datetime(input('open_date')), quiz_datetime(input('close_date')), input('status')]
                    );
                    Db::exec(
                        $conn,
                        'INSERT INTO quizzes (quiz_id, duration_minutes, attempt_limit, passing_marks, randomize_questions) VALUES (?, ?, ?, ?, ?)',
                        [$id, (int) input('duration_minutes'), (int) input('attempt_limit'), round((float) input('passing_marks'), 2), input('randomize') === '1' ? 1 : 0]
                    );
                    attach_questions($conn, $id, $selected);
                    return $id;
                });
                if (input('status') === 'published') {
                    TeacherRepository::notifyBatch($conn, (int) $batch['batch_id'], 'New quiz', '"' . input('title') . '" opens ' . format_datetime(quiz_datetime(input('open_date'))) . '.', 'student/quizzes.php');
                }
                AuditLog::record($conn, 'quiz_created', 'assessment', $quizId, 'Created quiz "' . input('title') . '" with ' . count($selected) . ' question(s)');
                Flash::success('Quiz created' . (input('status') === 'published' ? ' and published.' : ' as a draft.'));
                redirect('teacher/quizzes.php?id=' . $quizId);
            } catch (Throwable $e) {
                $errors['form'] = Db::friendlyError($e);
            }
        }
    } elseif (in_array($action, ['settings', 'add_questions', 'remove_question', 'delete'], true)) {
        if (!$quiz) {
            $quiz = TeacherRepository::assessment($conn, $me, input_int('quiz_id'), 'quiz');
            if ($quiz) {
                $quiz['attempt_count'] = (int) Db::value($conn, 'SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id = ?', [(int) $quiz['assessment_id']]);
            }
        }
        if (!$quiz) {
            Flash::error('Quiz not found.');
            redirect('teacher/quizzes.php');
        }
        $quizId = (int) $quiz['assessment_id'];
        $back = 'teacher/quizzes.php?id=' . $quizId;

        try {
            if ($action === 'delete') {
                if ($quiz['attempt_count'] > 0) {
                    throw new RuntimeException('Students have already attempted this quiz. Close it instead of deleting it.');
                }
                Db::exec($conn, 'DELETE FROM assessments WHERE assessment_id = ?', [$quizId]);
                AuditLog::record($conn, 'quiz_deleted', 'assessment', $quizId, 'Deleted quiz "' . $quiz['title'] . '"');
                Flash::success('Quiz deleted.');
                redirect('teacher/quizzes.php');
            }

            if ($action === 'settings') {
                $count = (int) Db::value($conn, 'SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ?', [$quizId]);
                $v = validate_quiz_settings($_POST, $count > 0, (float) $quiz['total_marks']);
                if ($v->fails()) {
                    $errors = $v->errors();
                } else {
                    Db::transaction($conn, function (mysqli $conn) use ($quizId): void {
                        Db::exec(
                            $conn,
                            'UPDATE assessments SET title = ?, description = ?, open_date = ?, close_date = ?, status = ? WHERE assessment_id = ?',
                            [input('title'), input('description') ?: null, quiz_datetime(input('open_date')), quiz_datetime(input('close_date')), input('status'), $quizId]
                        );
                        Db::exec(
                            $conn,
                            'UPDATE quizzes SET duration_minutes = ?, attempt_limit = ?, passing_marks = ?, randomize_questions = ? WHERE quiz_id = ?',
                            [(int) input('duration_minutes'), (int) input('attempt_limit'), round((float) input('passing_marks'), 2), input('randomize') === '1' ? 1 : 0, $quizId]
                        );
                    });
                    if (input('status') === 'published' && $quiz['status'] !== 'published') {
                        TeacherRepository::notifyBatch($conn, (int) $quiz['batch_id'], 'New quiz', '"' . input('title') . '" opens ' . format_datetime(quiz_datetime(input('open_date'))) . '.', 'student/quizzes.php');
                    }
                    AuditLog::record($conn, 'quiz_updated', 'assessment', $quizId, 'Updated quiz "' . input('title') . '" (' . input('status') . ')');
                    Flash::success('Quiz settings saved.');
                    redirect($back);
                }
            } elseif ($action === 'add_questions' || $action === 'remove_question') {
                if ($quiz['attempt_count'] > 0) {
                    throw new RuntimeException('Questions are locked because students have already attempted this quiz.');
                }
                if ($action === 'add_questions') {
                    $valid = array_map('intval', array_column(bank_questions($conn, (int) $quiz['course_id'], $quizId), 'question_id'));
                    $selected = array_values(array_intersect(array_map('intval', (array) ($_POST['questions'] ?? [])), $valid));
                    if (!$selected) {
                        throw new RuntimeException('Select at least one question from the course question bank.');
                    }
                    Db::transaction($conn, fn (mysqli $conn) => attach_questions($conn, $quizId, $selected));
                    Flash::success(count($selected) . ' question' . (count($selected) === 1 ? '' : 's') . ' added.');
                } else {
                    $remaining = (int) Db::value($conn, 'SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ?', [$quizId]);
                    if ($quiz['status'] === 'published' && $remaining <= 1) {
                        throw new RuntimeException('A published quiz needs at least one question. Set it to draft first.');
                    }
                    Db::transaction($conn, function (mysqli $conn) use ($quizId): void {
                        Db::exec($conn, 'DELETE FROM quiz_questions WHERE quiz_id = ? AND question_id = ?', [$quizId, input_int('question_id')]);
                        sync_total($conn, $quizId);
                    });
                    Flash::success('Question removed.');
                }
                AuditLog::record($conn, 'quiz_questions_changed', 'assessment', $quizId, ucfirst(str_replace('_', ' ', $action)) . ' on quiz "' . $quiz['title'] . '"');
                redirect($back);
            }
        } catch (RuntimeException $e) {
            Flash::error(Db::userMessage($e));
            redirect($back);
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e));
            redirect($back);
        }
    }
}

$batches = TeacherRepository::batches($conn, $me, false);
$toLocal = static fn (?string $dt) => $dt ? date('Y-m-d\TH:i', strtotime($dt)) : '';
$fieldError = static fn (string $k) => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';

if ($quiz) {
    $questions = Db::all(
        $conn,
        'SELECT qq.question_order, qq.marks, q.question_id, q.question_text, q.question_type
           FROM quiz_questions qq JOIN questions q ON q.question_id = qq.question_id
          WHERE qq.quiz_id = ? ORDER BY qq.question_order',
        [(int) $quiz['assessment_id']]
    );
    $available = $quiz['attempt_count'] ? [] : bank_questions($conn, (int) $quiz['course_id'], (int) $quiz['assessment_id']);
    $form = is_post() ? $_POST : [
        'title' => $quiz['title'], 'description' => $quiz['description'] ?? '', 'open_date' => $toLocal($quiz['open_date']), 'close_date' => $toLocal($quiz['close_date']),
        'duration_minutes' => $quiz['duration_minutes'] ?? 30, 'attempt_limit' => $quiz['attempt_limit'] ?? 1,
        'passing_marks' => TeacherRepository::marks($quiz['passing_marks'] ?? 0), 'randomize' => !empty($quiz['randomize_questions']) ? '1' : '', 'status' => $quiz['status'],
    ];
} else {
    $quizzes = Db::all(
        $conn,
        "SELECT a.*, qz.duration_minutes, qz.attempt_limit, qz.passing_marks, b.batch_name, c.course_code,
                (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = a.assessment_id) AS question_count,
                (SELECT COUNT(*) FROM assessment_attempts at WHERE at.assessment_id = a.assessment_id) AS attempt_count,
                (SELECT COUNT(DISTINCT at.student_id) FROM assessment_attempts at WHERE at.assessment_id = a.assessment_id) AS student_count
           FROM assessments a
           JOIN quizzes qz ON qz.quiz_id = a.assessment_id
           JOIN batch_teachers bt ON bt.batch_id = a.batch_id AND bt.teacher_id = ?
           JOIN batches b ON b.batch_id = a.batch_id
           JOIN courses c ON c.course_id = b.course_id
          ORDER BY COALESCE(a.open_date, a.created_at) DESC",
        [$me]
    );
    $bank = Db::all(
        $conn,
        'SELECT q.question_id, q.question_text, q.question_type, q.default_marks, qb.bank_name, qb.course_id, c.course_name
           FROM questions q
           JOIN question_banks qb ON qb.question_bank_id = q.question_bank_id
           JOIN courses c ON c.course_id = qb.course_id
          WHERE EXISTS (SELECT 1 FROM batch_teachers bt JOIN batches b ON b.batch_id = bt.batch_id WHERE bt.teacher_id = ? AND b.course_id = qb.course_id)
          ORDER BY c.course_name, qb.bank_name, q.question_id',
        [$me]
    );
    $form = is_post() ? $_POST : [
        'open_date' => date('Y-m-d\TH:i', strtotime('tomorrow 08:00')), 'close_date' => date('Y-m-d\TH:i', strtotime('+8 days 20:00')),
        'duration_minutes' => 30, 'attempt_limit' => 1, 'passing_marks' => 0, 'status' => 'draft',
    ];
}
$f = static fn (string $k) => e((string) ($form[$k] ?? ''));

$pageTitle = $quiz ? $quiz['title'] : 'Quizzes';
$pageSubtitle = $quiz ? 'Quiz · ' . $quiz['course_code'] . ' · ' . $quiz['batch_name'] : 'Timed quizzes built from your course question banks';
require '../includes/layout_top.php';

/** Settings fields shared by the create form and the quiz settings form. */
$settingsFields = static function () use ($f, $form, $fieldError, $errors): void { ?>
    <div class="form-field span-2<?= isset($errors['title']) ? ' has-error' : '' ?>">
        <label for="title">Title <span class="req">*</span></label>
        <input type="text" id="title" name="title" class="form-control" maxlength="180" value="<?= $f('title') ?>" required>
        <?= $fieldError('title') ?>
    </div>
    <div class="form-field span-2<?= isset($errors['description']) ? ' has-error' : '' ?>">
        <label for="description">Description</label>
        <textarea id="description" name="description" class="form-control" rows="2" maxlength="5000"><?= $f('description') ?></textarea>
        <?= $fieldError('description') ?>
    </div>
    <div class="form-field<?= isset($errors['open_date']) ? ' has-error' : '' ?>">
        <label for="open_date">Opens <span class="req">*</span></label>
        <input type="datetime-local" id="open_date" name="open_date" class="form-control" value="<?= $f('open_date') ?>" required>
        <?= $fieldError('open_date') ?>
    </div>
    <div class="form-field<?= isset($errors['close_date']) ? ' has-error' : '' ?>">
        <label for="close_date">Closes <span class="req">*</span></label>
        <input type="datetime-local" id="close_date" name="close_date" class="form-control" value="<?= $f('close_date') ?>" required>
        <?= $fieldError('close_date') ?>
    </div>
    <div class="form-field<?= isset($errors['duration_minutes']) ? ' has-error' : '' ?>">
        <label for="duration_minutes">Time limit (minutes) <span class="req">*</span></label>
        <input type="number" id="duration_minutes" name="duration_minutes" class="form-control" min="1" max="300" value="<?= $f('duration_minutes') ?>" required>
        <?= $fieldError('duration_minutes') ?>
    </div>
    <div class="form-field<?= isset($errors['attempt_limit']) ? ' has-error' : '' ?>">
        <label for="attempt_limit">Attempts allowed <span class="req">*</span></label>
        <input type="number" id="attempt_limit" name="attempt_limit" class="form-control" min="1" max="10" value="<?= $f('attempt_limit') ?>" required>
        <?= $fieldError('attempt_limit') ?>
    </div>
    <div class="form-field<?= isset($errors['passing_marks']) ? ' has-error' : '' ?>">
        <label for="passing_marks">Pass mark</label>
        <input type="number" id="passing_marks" name="passing_marks" class="form-control" min="0" step="0.5" value="<?= $f('passing_marks') ?>">
        <?= $fieldError('passing_marks') ?>
    </div>
    <div class="form-field<?= isset($errors['status']) ? ' has-error' : '' ?>">
        <label for="status">Status</label>
        <select id="status" name="status" class="form-control">
            <?php foreach (QUIZ_STATUSES as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= ($form['status'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $fieldError('status') ?>
    </div>
    <div class="form-field span-2">
        <label class="check-row"><input type="checkbox" name="randomize" value="1" <?= ($form['randomize'] ?? '') === '1' ? 'checked' : '' ?>> <span>Shuffle question order for each attempt</span></label>
    </div>
<?php };
?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<?php if ($quiz): ?>
    <div class="toolbar">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/quizzes.php')) ?>"><i class="fa-solid fa-arrow-left"></i> All quizzes</a>
        <?php if (!$quiz['attempt_count']): ?>
            <form method="post">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="quiz_id" value="<?= (int) $quiz['assessment_id'] ?>">
                <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the quiz <?= e($quiz['title']) ?>?"><i class="fa-solid fa-trash"></i> Delete quiz</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="stat-grid">
        <div class="stat-card"><span class="stat-icon tone-info"><i class="fa-solid fa-list-ol"></i></span><div class="stat-body"><div class="stat-label">Questions</div><div class="stat-value"><?= count($questions) ?></div></div></div>
        <div class="stat-card"><span class="stat-icon tone-success"><i class="fa-solid fa-star"></i></span><div class="stat-body"><div class="stat-label">Total marks</div><div class="stat-value"><?= e(TeacherRepository::marks($quiz['total_marks'])) ?></div></div></div>
        <div class="stat-card"><span class="stat-icon tone-warning"><i class="fa-solid fa-user-pen"></i></span><div class="stat-body"><div class="stat-label">Attempts</div><div class="stat-value"><?= (int) $quiz['attempt_count'] ?></div></div></div>
        <div class="stat-card"><span class="stat-icon tone-neutral"><i class="fa-solid fa-flag"></i></span><div class="stat-body"><div class="stat-label">Status</div><div class="stat-value"><?= status_badge($quiz['status']) ?></div></div></div>
    </div>

    <div class="grid-2 mt-4 teacher-split">
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-list-ol"></i> Questions</h2></div>
            <?php if ($quiz['attempt_count']): ?>
                <div class="alert alert-info"><i class="fa-solid fa-lock"></i><span>Questions are locked because students have already attempted this quiz.</span></div>
            <?php endif; ?>
            <?php if (!$questions): ?>
                <div class="empty-state"><i class="fa-solid fa-circle-question"></i><h3>No questions yet</h3><p>Add questions from the course question bank below.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($questions as $q): ?>
                        <div class="list-item">
                            <div class="flex-1">
                                <h4><?= (int) $q['question_order'] ?>. <?= e(mb_strimwidth($q['question_text'], 0, 160, '…')) ?></h4>
                                <p><?= e(strtoupper(str_replace('_', ' ', $q['question_type']))) ?> · <?= e(TeacherRepository::marks($q['marks'])) ?> marks</p>
                            </div>
                            <?php if (!$quiz['attempt_count']): ?>
                                <form method="post">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="action" value="remove_question">
                                    <input type="hidden" name="quiz_id" value="<?= (int) $quiz['assessment_id'] ?>">
                                    <input type="hidden" name="question_id" value="<?= (int) $q['question_id'] ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm="Remove this question from the quiz?" title="Remove"><i class="fa-solid fa-xmark"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!$quiz['attempt_count']): ?>
                <div class="card-body">
                    <?php if (!$available): ?>
                        <p class="text-muted text-sm"><i class="fa-solid fa-circle-info"></i> No more questions in the question bank of <?= e($quiz['course_name']) ?>. Coordinators maintain the question bank.</p>
                    <?php else: ?>
                        <form method="post">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="add_questions">
                            <input type="hidden" name="quiz_id" value="<?= (int) $quiz['assessment_id'] ?>">
                            <h3 class="dash-subhead">Add from the question bank</h3>
                            <div class="question-pick">
                                <?php foreach ($available as $q): ?>
                                    <label class="check-row"><input type="checkbox" name="questions[]" value="<?= (int) $q['question_id'] ?>"> <span><?= e(mb_strimwidth($q['question_text'], 0, 120, '…')) ?> <small class="text-muted">(<?= e(str_replace('_', ' ', $q['question_type'])) ?>, <?= e(TeacherRepository::marks($q['default_marks'])) ?> marks)</small></span></label>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-plus"></i> Add selected</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-sliders"></i> Settings</h2></div>
            <div class="card-body">
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="settings">
                    <input type="hidden" name="quiz_id" value="<?= (int) $quiz['assessment_id'] ?>">
                    <?php $settingsFields(); ?>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
                    </div>
                </form>
            </div>
        </section>
    </div>

<?php else: ?>
    <details class="disclosure card mb-3"<?= $errors ? ' open' : '' ?>>
        <summary><i class="fa-solid fa-plus"></i> New quiz</summary>
        <div class="disclosure-body">
            <?php if (!$batches): ?>
                <p class="text-muted">You need to be assigned to a batch to create quizzes.</p>
            <?php else: ?>
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="form-field span-2<?= isset($errors['batch_id']) ? ' has-error' : '' ?>">
                        <label for="batch_id">Batch <span class="req">*</span></label>
                        <select id="batch_id" name="batch_id" class="form-control" required>
                            <option value="">Choose a batch</option>
                            <?php foreach ($batches as $b): ?>
                                <option value="<?= (int) $b['batch_id'] ?>" <?= (int) ($form['batch_id'] ?? 0) === (int) $b['batch_id'] ? 'selected' : '' ?>><?= e($b['course_code'] . ' · ' . $b['batch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $fieldError('batch_id') ?>
                    </div>
                    <?php $settingsFields(); ?>
                    <div class="form-field span-2">
                        <label>Questions <small class="text-muted">(only questions of the selected batch's course are added)</small></label>
                        <?php if (!$bank): ?>
                            <p class="text-muted text-sm">There are no question banks for your courses yet. You can save the quiz as a draft and add questions later.</p>
                        <?php else: ?>
                            <div class="question-pick">
                                <?php $currentCourse = null; foreach ($bank as $q): ?>
                                    <?php if ($q['course_id'] !== $currentCourse): $currentCourse = $q['course_id']; ?>
                                        <div class="form-section-title"><?= e($q['course_name']) ?></div>
                                    <?php endif; ?>
                                    <label class="check-row"><input type="checkbox" name="questions[]" value="<?= (int) $q['question_id'] ?>" <?= in_array((string) $q['question_id'], (array) ($form['questions'] ?? []), true) ? 'checked' : '' ?>> <span><?= e(mb_strimwidth($q['question_text'], 0, 120, '…')) ?> <small class="text-muted">(<?= e(str_replace('_', ' ', $q['question_type'])) ?>, <?= e(TeacherRepository::marks($q['default_marks'])) ?> marks)</small></span></label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create quiz</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </details>

    <section class="card">
        <div class="card-header"><h2><i class="fa-solid fa-square-check"></i> Quizzes</h2></div>
        <?php if (!$quizzes): ?>
            <div class="empty-state"><i class="fa-solid fa-square-check"></i><h3>No quizzes yet</h3><p>Create a quiz for one of your batches using "New quiz" above.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Quiz</th><th>Window</th><th>Settings</th><th>Questions</th><th>Attempts</th><th>Status</th><th class="actions"></th></tr></thead>
                    <tbody>
                    <?php foreach ($quizzes as $q): ?>
                        <tr>
                            <td><div class="cell-main"><?= e($q['title']) ?></div><span class="cell-sub"><?= e($q['course_code'] . ' · ' . $q['batch_name']) ?></span></td>
                            <td><div><?= e(format_datetime($q['open_date'])) ?></div><span class="cell-sub">to <?= e(format_datetime($q['close_date'])) ?></span></td>
                            <td><?= (int) $q['duration_minutes'] ?> min<span class="cell-sub"><?= (int) $q['attempt_limit'] ?> attempt<?= (int) $q['attempt_limit'] === 1 ? '' : 's' ?> · pass <?= e(TeacherRepository::marks($q['passing_marks'])) ?></span></td>
                            <td><?= (int) $q['question_count'] ?><span class="cell-sub"><?= e(TeacherRepository::marks($q['total_marks'])) ?> marks</span></td>
                            <td><?= (int) $q['attempt_count'] ?><span class="cell-sub"><?= (int) $q['student_count'] ?> student<?= (int) $q['student_count'] === 1 ? '' : 's' ?></span></td>
                            <td><?= status_badge($q['status']) ?></td>
                            <td class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/quizzes.php', ['id' => (int) $q['assessment_id']])) ?>"><i class="fa-solid fa-sliders"></i> Manage</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require '../includes/layout_bottom.php'; ?>
