<?php
/**
 * Learning outcomes (coordinator).
 *
 * Course learning outcomes (CLOs) state what a student can do after the
 * course; each is tagged with a Bloom's taxonomy level.
 * Rules: only courses in the coordinator's scope; outcome codes are unique
 * per course (uq_outcome_code), e.g. LO1, LO2 ...
 */
require __DIR__ . '/includes/bootstrap.php';

const BLOOM_LEVELS = ['remember', 'understand', 'apply', 'analyze', 'evaluate', 'create'];

$errors = [];
$editId = -1;
$courseFilter = input_int('course_id');

if (is_post()) {
    $action = input('action');
    $outcomeId = input_int('outcome_id');
    $back = 'coordinator/learning_outcomes.php' . ($courseFilter ? '?course_id=' . $courseFilter : '');

    try {
        if ($action !== 'create') {
            $courseOfOutcome = (int) Db::value($conn, 'SELECT course_id FROM learning_outcomes WHERE outcome_id = ?', [$outcomeId]);
            if (!CoordinatorRepository::ownsCourse($conn, $coordinatorId, $courseOfOutcome)) {
                throw new RuntimeException('You can only change outcomes of your own courses.');
            }
        }

        if ($action === 'delete') {
            Db::exec($conn, 'DELETE FROM learning_outcomes WHERE outcome_id = ?', [$outcomeId]);
            AuditLog::record($conn, 'learning_outcome_deleted', 'learning_outcome', $outcomeId);
            Flash::success('Learning outcome deleted.');
            redirect($back);
        }

        if ($action === 'create' || $action === 'update') {
            $targetCourse = $action === 'create' ? input_int('outcome_course_id') : $courseOfOutcome;
            $code = strtoupper(input('outcome_code'));
            $v = (new Validator($_POST))
                ->required('outcome_code', 'Code')->max('outcome_code', 20, 'Code')
                ->required('description', 'Description')->max('description', 2000, 'Description')
                ->required('bloom_level', "Bloom's level")->in('bloom_level', BLOOM_LEVELS, "Bloom's level");
            $v->check(CoordinatorRepository::ownsCourse($conn, $coordinatorId, $targetCourse), 'outcome_course_id', 'Choose one of your courses.');
            $v->check((bool) preg_match('/^[A-Z0-9.\-]*$/', $code), 'outcome_code', 'Use letters, digits, dots or dashes only (e.g. LO1).');
            $taken = Db::value($conn, 'SELECT COUNT(*) FROM learning_outcomes WHERE course_id = ? AND outcome_code = ? AND outcome_id <> ?', [$targetCourse, $code, $outcomeId]);
            $v->check(!$taken, 'outcome_code', 'This code is already used in the course.');

            if ($v->fails()) {
                $errors = $v->errors();
                $editId = $action === 'create' ? 0 : $outcomeId;
            } else {
                if ($action === 'create') {
                    $id = Db::insert($conn, 'INSERT INTO learning_outcomes (course_id, outcome_code, description, bloom_level, created_by_coordinator_id) VALUES (?, ?, ?, ?, ?)', [$targetCourse, $code, input('description'), input('bloom_level'), $coordinatorId]);
                    AuditLog::record($conn, 'learning_outcome_created', 'learning_outcome', $id, $code);
                    Flash::success('Learning outcome added.');
                } else {
                    Db::exec($conn, 'UPDATE learning_outcomes SET outcome_code = ?, description = ?, bloom_level = ? WHERE outcome_id = ?', [$code, input('description'), input('bloom_level'), $outcomeId]);
                    AuditLog::record($conn, 'learning_outcome_updated', 'learning_outcome', $outcomeId, $code);
                    Flash::success('Learning outcome updated.');
                }
                redirect($back);
            }
        }
    } catch (RuntimeException $e) {
        // mysqli_sql_exception is a RuntimeException too: translate database errors, show business-rule messages as they are.
        Flash::error($e instanceof mysqli_sql_exception ? Db::friendlyError($e) : $e->getMessage());
        redirect($back);
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e));
        redirect($back);
    }
}

$courses = CoordinatorRepository::courses($conn, $coordinatorId);
$where = 'lo.course_id IN (' . CoordinatorRepository::in($myCourseIds) . ')';
$params = $myCourseIds;
if ($courseFilter) {
    $where .= ' AND lo.course_id = ?';
    $params[] = $courseFilter;
}
$outcomes = Db::all(
    $conn,
    "SELECT lo.*, c.course_code, c.course_name, u.fullname AS author
       FROM learning_outcomes lo
       JOIN courses c ON c.course_id = lo.course_id
       LEFT JOIN user_accounts u ON u.user_id = lo.created_by_coordinator_id
      WHERE $where
      ORDER BY c.course_name, lo.outcome_code",
    $params
);
$grouped = [];
foreach ($outcomes as $o) {
    $grouped[$o['course_code'] . ' · ' . $o['course_name']][] = $o;
}
$coursesWithout = array_filter($courses, static fn ($c) => !in_array($c['course_id'], array_column($outcomes, 'course_id')));

$pageTitle = 'Learning Outcomes';
$pageSubtitle = 'What students should be able to do after each course';
require '../includes/layout_top.php';

$outcomeFields = static function (?array $o, array $errors, bool $useOld) {
    $val = static fn (string $key, string $default = '') => $useOld ? old($key, $default) : e($o[$key] ?? $default);
    $level = $useOld ? ($_POST['bloom_level'] ?? 'understand') : ($o['bloom_level'] ?? 'understand');
    ?>
    <div class="form-field<?= isset($errors['outcome_code']) ? ' has-error' : '' ?>">
        <label>Code <span class="req">*</span></label>
        <input type="text" name="outcome_code" class="form-control" maxlength="20" required value="<?= $val('outcome_code') ?>" placeholder="LO1">
        <?php if (isset($errors['outcome_code'])): ?><div class="field-error"><?= e($errors['outcome_code']) ?></div><?php endif; ?>
    </div>
    <div class="form-field<?= isset($errors['bloom_level']) ? ' has-error' : '' ?>">
        <label>Bloom's level</label>
        <select name="bloom_level" class="form-control">
            <?php foreach (BLOOM_LEVELS as $l): ?>
                <option value="<?= e($l) ?>" <?= $level === $l ? 'selected' : '' ?>><?= e(ucfirst($l)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-field span-2<?= isset($errors['description']) ? ' has-error' : '' ?>">
        <label>Description <span class="req">*</span></label>
        <textarea name="description" class="form-control" rows="3" maxlength="2000" required placeholder="Students will be able to ..."><?= $val('description') ?></textarea>
        <?php if (isset($errors['description'])): ?><div class="field-error"><?= e($errors['description']) ?></div><?php endif; ?>
    </div>
    <?php
};
?>
<div class="grid-2 layout-main-side">
    <section class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-bullseye"></i> Outcomes <span class="badge badge-neutral badge-plain"><?= count($outcomes) ?></span></h2>
            <form method="get" class="filter-form" data-auto-submit>
                <select name="course_id" class="form-control form-control-sm" aria-label="Course">
                    <option value="">All my courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $courseFilter === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <?php if (!$outcomes): ?>
            <div class="empty-state"><i class="fa-solid fa-bullseye"></i><h3>No learning outcomes</h3><p>Add the first outcome with the form.</p></div>
        <?php else: ?>
            <?php foreach ($grouped as $courseLabel => $items): ?>
                <h3 class="list-group-title"><?= e($courseLabel) ?></h3>
                <div class="list">
                    <?php foreach ($items as $o): ?>
                        <?php $id = (int) $o['outcome_id']; ?>
                        <div class="list-item">
                            <div class="flex-1">
                                <div class="meeting-head">
                                    <h4><?= e($o['outcome_code']) ?></h4>
                                    <span class="badge badge-primary badge-plain"><?= e(ucfirst($o['bloom_level'])) ?></span>
                                </div>
                                <p><?= e($o['description']) ?></p>
                                <p class="text-xs">Added by <?= e($o['author'] ?? 'unknown') ?> · <?= e(format_date($o['created_at'])) ?></p>
                                <details class="disclosure mt-2"<?= $editId === $id ? ' open' : '' ?>>
                                    <summary><i class="fa-solid fa-pen"></i> Edit</summary>
                                    <div class="disclosure-body">
                                        <form method="post" class="form-grid" novalidate>
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="outcome_id" value="<?= $id ?>">
                                            <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                            <?php $outcomeFields($o, $editId === $id ? $errors : [], $editId === $id); ?>
                                            <div class="form-actions span-2">
                                                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </details>
                            </div>
                            <form method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="outcome_id" value="<?= $id ?>">
                                <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                                <button type="submit" class="btn btn-danger-soft btn-sm" aria-label="Delete" data-confirm="Delete outcome <?= e($o['outcome_code']) ?> of <?= e($o['course_code']) ?>?"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <div>
        <section class="card">
            <div class="card-header"><h2><i class="fa-solid fa-plus"></i> Add outcome</h2></div>
            <div class="card-body">
                <form method="post" class="form-grid" novalidate>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="course_id" value="<?= $courseFilter ?: '' ?>">
                    <div class="form-field span-2<?= isset($errors['outcome_course_id']) && $editId === 0 ? ' has-error' : '' ?>">
                        <label>Course <span class="req">*</span></label>
                        <select name="outcome_course_id" class="form-control" required>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int) $c['course_id'] ?>" <?= (int) ($_POST['outcome_course_id'] ?? $courseFilter) === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' · ' . $c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['outcome_course_id']) && $editId === 0): ?><div class="field-error"><?= e($errors['outcome_course_id']) ?></div><?php endif; ?>
                    </div>
                    <?php $outcomeFields(null, $editId === 0 ? $errors : [], $editId === 0); ?>
                    <div class="form-actions span-2">
                        <button type="submit" class="btn btn-primary" <?= $courses ? '' : 'disabled' ?>><i class="fa-solid fa-plus"></i> Add outcome</button>
                    </div>
                </form>
            </div>
        </section>

        <?php if ($coursesWithout && !$courseFilter): ?>
            <div class="alert alert-warning mt-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Courses without outcomes: <?= e(implode(', ', array_column($coursesWithout, 'course_code'))) ?></span>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require '../includes/layout_bottom.php'; ?>
