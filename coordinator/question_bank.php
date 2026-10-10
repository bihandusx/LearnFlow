<?php
/**
 * Question bank (coordinator).
 *
 * Each course can have question banks (question_banks) with reusable
 * questions (questions) that teachers pick for quizzes and exams.
 * Question types:
 *  - mcq          : 2-6 options (question_options), exactly one correct;
 *  - true_false   : options "True" and "False" are created automatically;
 *  - short_answer / essay : no options, graded manually.
 * Rules: only courses in the coordinator's scope; a question already used in
 * a quiz or exam cannot be deleted (foreign key RESTRICT, shown as a message).
 */
require __DIR__ . '/includes/bootstrap.php';

const QUESTION_TYPES = ['mcq' => 'Multiple choice', 'true_false' => 'True / False', 'short_answer' => 'Short answer', 'essay' => 'Essay'];

$errors = [];
$bankId = input_int('bank_id');

/** Course id of a bank, or 0 when it does not exist. */
function bankCourse(mysqli $conn, int $bankId): int
{
    return (int) Db::value($conn, 'SELECT course_id FROM question_banks WHERE question_bank_id = ?', [$bankId]);
}

if (is_post()) {
    $action = input('action');
    $back = 'coordinator/question_bank.php' . ($bankId ? '?bank_id=' . $bankId : '');

    try {
        if ($action === 'create_bank') {
            $v = (new Validator($_POST))
                ->required('bank_name', 'Bank name')->max('bank_name', 150, 'Bank name')
                ->max('bank_description', 2000, 'Description');
            $v->check(CoordinatorRepository::ownsCourse($conn, $coordinatorId, input_int('bank_course_id')), 'bank_course_id', 'Choose one of your courses.');
            if ($v->fails()) {
                throw new RuntimeException($v->first());
            }
            $newId = Db::insert($conn, 'INSERT INTO question_banks (course_id, coordinator_id, bank_name, description) VALUES (?, ?, ?, ?)', [input_int('bank_course_id'), $coordinatorId, input('bank_name'), input('bank_description') ?: null]);
            AuditLog::record($conn, 'question_bank_created', 'question_bank', $newId, input('bank_name'));
            Flash::success('Question bank created.');
            redirect('coordinator/question_bank.php?bank_id=' . $newId);
        }

        // All other actions work inside an existing bank of my course.
        if (!CoordinatorRepository::ownsCourse($conn, $coordinatorId, bankCourse($conn, $bankId))) {
            throw new RuntimeException('You can only manage question banks of your own courses.');
        }

        if ($action === 'delete_bank') {
            $used = Db::value($conn, 'SELECT COUNT(*) FROM questions q WHERE q.question_bank_id = ? AND (EXISTS (SELECT 1 FROM exam_questions eq WHERE eq.question_id = q.question_id) OR EXISTS (SELECT 1 FROM quiz_questions qq WHERE qq.question_id = q.question_id))', [$bankId]);
            if ($used) {
                throw new RuntimeException('Questions of this bank are used in exams or quizzes, so the bank cannot be deleted.');
            }
            Db::exec($conn, 'DELETE FROM question_banks WHERE question_bank_id = ?', [$bankId]);
            AuditLog::record($conn, 'question_bank_deleted', 'question_bank', $bankId);
            Flash::success('Question bank deleted.');
            redirect('coordinator/question_bank.php');
        }

        if ($action === 'delete_question') {
            $questionId = input_int('question_id');
            $used = Db::value($conn, 'SELECT (SELECT COUNT(*) FROM exam_questions WHERE question_id = ?) + (SELECT COUNT(*) FROM quiz_questions WHERE question_id = ?)', [$questionId, $questionId]);
            if ($used) {
                throw new RuntimeException('This question is used in an exam or quiz and cannot be deleted.');
            }
            Db::exec($conn, 'DELETE FROM questions WHERE question_id = ? AND question_bank_id = ?', [$questionId, $bankId]);
            AuditLog::record($conn, 'question_deleted', 'question', $questionId);
            Flash::success('Question deleted.');
            redirect($back);
        }

        if ($action === 'add_question') {
            $type = input('question_type');
            $correct = input_int('correct_option', -1);
            // Keep the posted index of every non-empty option so the "correct" radio still matches.
            $options = [];
            foreach (array_slice((array) ($_POST['options'] ?? []), 0, 6) as $index => $text) {
                $text = is_string($text) ? trim($text) : '';
                if ($text !== '') {
                    $options[(int) $index] = mb_substr($text, 0, 1000);
                }
            }

            $v = (new Validator($_POST))
                ->required('question_text', 'Question')->max('question_text', 5000, 'Question')
                ->required('question_type', 'Type')->in('question_type', array_keys(QUESTION_TYPES), 'Type')
                ->required('default_marks', 'Marks')->numeric('default_marks', 'Marks', 0.5, 100);
            if ($type === 'mcq') {
                $v->check(count($options) >= 2, 'options', 'A multiple-choice question needs 2 to 6 options.');
                $v->check(isset($options[$correct]), 'correct_option', 'Mark which (filled-in) option is correct.');
            }
            if ($type === 'true_false') {
                $v->in('true_false_answer', ['true', 'false'], 'Correct answer')->required('true_false_answer', 'Correct answer');
            }

            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                if ($type === 'mcq') {
                    $optionRows = [];
                    foreach ($options as $index => $text) {
                        $optionRows[] = [$text, $index === $correct ? 1 : 0];
                    }
                } elseif ($type === 'true_false') {
                    $optionRows = [['True', input('true_false_answer') === 'true' ? 1 : 0], ['False', input('true_false_answer') === 'false' ? 1 : 0]];
                } else {
                    $optionRows = [];
                }

                $questionId = Db::transaction($conn, static function (mysqli $conn) use ($bankId, $type, $optionRows): int {
                    $id = Db::insert($conn, 'INSERT INTO questions (question_bank_id, question_text, question_type, default_marks) VALUES (?, ?, ?, ?)', [$bankId, input('question_text'), $type, (float) input('default_marks')]);
                    foreach ($optionRows as [$text, $isCorrect]) {
                        Db::insert($conn, 'INSERT INTO question_options (question_id, option_text, is_correct) VALUES (?, ?, ?)', [$id, $text, $isCorrect]);
                    }
                    return $id;
                });
                AuditLog::record($conn, 'question_created', 'question', $questionId, QUESTION_TYPES[$type]);
                Flash::success('Question added to the bank.');
                redirect($back);
            }
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect($back);
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e, 'The change could not be saved. The question may already be used in a quiz or exam.'));
        redirect($back);
    }
}

// ---- GET ----
$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$banks = Db::all(
    $conn,
    'SELECT qb.question_bank_id, qb.bank_name, qb.description, qb.course_id, c.course_code, c.course_name, u.fullname AS owner,
            (SELECT COUNT(*) FROM questions q WHERE q.question_bank_id = qb.question_bank_id) AS question_count
       FROM question_banks qb
       JOIN courses c ON c.course_id = qb.course_id
       JOIN user_accounts u ON u.user_id = qb.coordinator_id
      WHERE qb.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')
      ORDER BY c.course_name, qb.bank_name',
    $myCourseIds
);

$bank = null;
foreach ($banks as $b) {
    if ((int) $b['question_bank_id'] === $bankId) {
        $bank = $b;
    }
}
if (!$bank && $banks && !$bankId) {
    $bank = $banks[0];
}

$questions = [];
$optionsByQuestion = [];
$typeCounts = [];
if ($bank) {
    $questions = Db::all(
        $conn,
        'SELECT q.*,
                (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.question_id = q.question_id)
              + (SELECT COUNT(*) FROM exam_questions eq WHERE eq.question_id = q.question_id) AS usage_count
           FROM questions q WHERE q.question_bank_id = ? ORDER BY q.question_id',
        [(int) $bank['question_bank_id']]
    );
    $ids = array_map('intval', array_column($questions, 'question_id'));
    foreach (Db::all($conn, 'SELECT * FROM question_options WHERE question_id IN (' . CoordinatorRepository::in($ids) . ') ORDER BY option_id', $ids) as $opt) {
        $optionsByQuestion[(int) $opt['question_id']][] = $opt;
    }
    $typeCounts = array_count_values(array_column($questions, 'question_type'));
}

$pageTitle = 'Question Bank';
$pageSubtitle = 'Reusable quiz and exam questions for your courses';
require '../includes/layout_top.php';
$postedType = $_POST['question_type'] ?? 'mcq';
$postedOptions = is_array($_POST['options'] ?? null) ? $_POST['options'] : [];
?>
<div class="grid-2 layout-side-main">
    <div>
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-box-archive"></i> Banks</h2></div>
            <?php if (!$banks): ?>
                <div class="empty-state"><i class="fa-solid fa-box-open"></i><p>No question banks yet.</p></div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($banks as $b): ?>
                        <a class="list-item list-link<?= $bank && (int) $bank['question_bank_id'] === (int) $b['question_bank_id'] ? ' is-selected' : '' ?>" href="?bank_id=<?= (int) $b['question_bank_id'] ?>">
                            <div class="flex-1">
                                <h4><?= e($b['bank_name']) ?></h4>
                                <p><?= e($b['course_code']) ?> · <?= (int) $b['question_count'] ?> question(s)</p>
                            </div>
                            <i class="fa-solid fa-chevron-right text-muted"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card mt-2">
            <div class="card-header"><h2><i class="fa-solid fa-plus"></i> New bank</h2></div>
            <div class="card-body">
                <form method="post" class="form-grid cols-1">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create_bank">
                    <div class="form-field">
                        <label>Course</label>
                        <select name="bank_course_id" class="form-control" required>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int) $c['course_id'] ?>"><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Bank name</label>
                        <input type="text" name="bank_name" class="form-control" maxlength="150" required placeholder="e.g. Mid-term question pool">
                    </div>
                    <div class="form-field">
                        <label>Description</label>
                        <input type="text" name="bank_description" class="form-control" maxlength="2000">
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-secondary" <?= $courses ? '' : 'disabled' ?>><i class="fa-solid fa-plus"></i> Create bank</button>
                    </div>
                </form>
            </div>
        </section>
    </div>

    <div>
        <?php if (!$bank): ?>
            <section class="card">
                <div class="empty-state"><i class="fa-solid fa-circle-question"></i><h3>Select or create a question bank</h3><p>Questions are grouped in banks per course.</p></div>
            </section>
        <?php else: ?>
            <section class="card">
                <div class="card-header">
                    <div>
                        <h2><i class="fa-solid fa-circle-question"></i> <?= e($bank['bank_name']) ?></h2>
                        <p><?= e($bank['course_code'] . ' · ' . $bank['course_name']) ?> · created by <?= e($bank['owner']) ?></p>
                    </div>
                    <form method="post">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="delete_bank">
                        <input type="hidden" name="bank_id" value="<?= (int) $bank['question_bank_id'] ?>">
                        <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Delete the bank &quot;<?= e($bank['bank_name']) ?>&quot; and all its questions?"><i class="fa-solid fa-trash"></i> Delete bank</button>
                    </form>
                </div>
                <div class="card-body">
                    <?php if ($bank['description']): ?><p class="text-sm mb-2"><?= e($bank['description']) ?></p><?php endif; ?>
                    <div class="chip-row">
                        <?php foreach (QUESTION_TYPES as $key => $label): ?>
                            <span class="chip"><?= e($label) ?>: <?= (int) ($typeCounts[$key] ?? 0) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php if (!$questions): ?>
                    <div class="empty-state"><i class="fa-solid fa-list-ol"></i><p>No questions in this bank yet.</p></div>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($questions as $i => $q): ?>
                            <div class="list-item">
                                <div class="flex-1">
                                    <div class="meeting-head">
                                        <h4>Q<?= $i + 1 ?>.</h4>
                                        <span class="badge badge-info badge-plain"><?= e(QUESTION_TYPES[$q['question_type']] ?? $q['question_type']) ?></span>
                                        <span class="badge badge-neutral badge-plain"><?= e((float) $q['default_marks']) ?> marks</span>
                                        <?php if ((int) $q['usage_count']): ?><span class="badge badge-primary badge-plain">Used <?= (int) $q['usage_count'] ?>×</span><?php endif; ?>
                                    </div>
                                    <p class="question-text"><?= nl2br(e($q['question_text'])) ?></p>
                                    <?php if (!empty($optionsByQuestion[(int) $q['question_id']])): ?>
                                        <ul class="option-list">
                                            <?php foreach ($optionsByQuestion[(int) $q['question_id']] as $opt): ?>
                                                <li class="<?= $opt['is_correct'] ? 'is-correct' : '' ?>">
                                                    <i class="fa-solid <?= $opt['is_correct'] ? 'fa-circle-check' : 'fa-circle' ?>"></i> <?= e($opt['option_text']) ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                                <?php if (!(int) $q['usage_count']): ?>
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete_question">
                                        <input type="hidden" name="bank_id" value="<?= (int) $bank['question_bank_id'] ?>">
                                        <input type="hidden" name="question_id" value="<?= (int) $q['question_id'] ?>">
                                        <button type="submit" class="btn btn-danger-soft btn-sm" aria-label="Delete question" data-confirm="Delete question Q<?= $i + 1 ?>?"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card mt-4">
                <div class="card-header"><h2><i class="fa-solid fa-plus"></i> Add question</h2></div>
                <div class="card-body">
                    <form method="post" class="form-grid" novalidate>
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="add_question">
                        <input type="hidden" name="bank_id" value="<?= (int) $bank['question_bank_id'] ?>">
                        <div class="form-field span-2<?= isset($errors['question_text']) ? ' has-error' : '' ?>">
                            <label>Question <span class="req">*</span></label>
                            <textarea name="question_text" class="form-control" rows="3" maxlength="5000" required><?= old('question_text') ?></textarea>
                            <?php if (isset($errors['question_text'])): ?><div class="field-error"><?= e($errors['question_text']) ?></div><?php endif; ?>
                        </div>
                        <div class="form-field<?= isset($errors['question_type']) ? ' has-error' : '' ?>">
                            <label>Type</label>
                            <select name="question_type" class="form-control">
                                <?php foreach (QUESTION_TYPES as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= $postedType === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field<?= isset($errors['default_marks']) ? ' has-error' : '' ?>">
                            <label>Marks <span class="req">*</span></label>
                            <input type="number" name="default_marks" class="form-control" min="0.5" max="100" step="0.5" value="<?= old('default_marks', '5') ?>">
                            <?php if (isset($errors['default_marks'])): ?><div class="field-error"><?= e($errors['default_marks']) ?></div><?php endif; ?>
                        </div>

                        <fieldset class="form-field span-2 option-fieldset<?= isset($errors['options']) || isset($errors['correct_option']) ? ' has-error' : '' ?>">
                            <legend>Options for multiple choice <span class="field-hint">(fill 2–6, select the correct one)</span></legend>
                            <?php for ($i = 0; $i < 6; $i++): ?>
                                <label class="option-row">
                                    <input type="radio" name="correct_option" value="<?= $i ?>" <?= (int) ($_POST['correct_option'] ?? -1) === $i ? 'checked' : '' ?> aria-label="Option <?= $i + 1 ?> is correct">
                                    <input type="text" name="options[]" class="form-control" maxlength="1000" value="<?= e($postedOptions[$i] ?? '') ?>" placeholder="Option <?= $i + 1 ?>">
                                </label>
                            <?php endfor; ?>
                            <?php foreach (['options', 'correct_option'] as $k): ?>
                                <?php if (isset($errors[$k])): ?><div class="field-error"><?= e($errors[$k]) ?></div><?php endif; ?>
                            <?php endforeach; ?>
                        </fieldset>

                        <div class="form-field span-2<?= isset($errors['true_false_answer']) ? ' has-error' : '' ?>">
                            <label>Correct answer for true / false</label>
                            <div class="choice-row">
                                <label class="check-row"><input type="radio" name="true_false_answer" value="true" <?= ($_POST['true_false_answer'] ?? '') === 'true' ? 'checked' : '' ?>> True</label>
                                <label class="check-row"><input type="radio" name="true_false_answer" value="false" <?= ($_POST['true_false_answer'] ?? '') === 'false' ? 'checked' : '' ?>> False</label>
                            </div>
                            <?php if (isset($errors['true_false_answer'])): ?><div class="field-error"><?= e($errors['true_false_answer']) ?></div><?php endif; ?>
                            <span class="field-hint">Short-answer and essay questions have no options; teachers grade them manually.</span>
                        </div>

                        <div class="form-actions span-2">
                            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add question</button>
                        </div>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
<?php require '../includes/layout_bottom.php'; ?>
