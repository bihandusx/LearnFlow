<?php
/**
 * My courses (student).
 *   GET                       enrolments (with fee status) and open batches
 *   POST enroll_batch         create a Pending enrolment, then go to checkout
 *   POST withdraw_enrollment  withdraw a Pending / Active enrolment
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

if (is_post() && isset($_POST['enroll_batch'])) {
    $batchId = input_int('batch_id');
    try {
        $enrolment = Db::transaction($conn, function () use ($conn, $studentId, $batchId) {
            $batch = Db::one($conn, "
                SELECT b.batch_id, b.course_id, b.batch_name, b.status AS batch_status,
                       c.course_name, c.course_fee, c.status AS course_status, at.status AS term_status
                  FROM batches b
                  JOIN courses c ON c.course_id = b.course_id
                  JOIN academic_terms at ON at.term_id = b.term_id
                 WHERE b.batch_id = ?", [$batchId]);
            if (!$batch) {
                throw new RuntimeException('The selected batch does not exist.');
            }
            if ($batch['course_status'] !== 'active') {
                throw new RuntimeException('This course is not open for enrolment.');
            }
            if (!in_array($batch['batch_status'], ['planned', 'active'], true)) {
                throw new RuntimeException('This batch is not open for enrolment.');
            }
            if (!in_array($batch['term_status'], ['planned', 'active'], true)) {
                throw new RuntimeException('The academic term is not open for enrolment.');
            }
            $inCourse = Db::value($conn, "
                SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                 WHERE e.student_id = ? AND b.course_id = ? AND e.enrollment_status IN ('Pending','Active','Completed') LIMIT 1",
                [$studentId, (int) $batch['course_id']]);
            if ($inCourse) {
                throw new RuntimeException('You are already enrolled in this course.');
            }

            // A free course is active straight away; a paid one waits for the first payment.
            $status = (float) $batch['course_fee'] > 0 ? 'Pending' : 'Active';
            $existing = Db::one($conn, 'SELECT enrollment_id, enrollment_status FROM enrollments WHERE student_id = ? AND batch_id = ?', [$studentId, $batchId]);
            if ($existing) {
                if (!in_array($existing['enrollment_status'], ['Withdrawn', 'Cancelled'], true)) {
                    throw new RuntimeException('You are already enrolled in this batch.');
                }
                Db::exec($conn, 'UPDATE enrollments SET enrollment_status = ?, enrollment_date = CURRENT_DATE WHERE enrollment_id = ? AND student_id = ?',
                    [$status, (int) $existing['enrollment_id'], $studentId]);
                $id = (int) $existing['enrollment_id'];
            } else {
                $id = Db::insert($conn, 'INSERT INTO enrollments (student_id, batch_id, enrollment_status) VALUES (?, ?, ?)', [$studentId, $batchId, $status]);
            }
            return ['id' => $id, 'status' => $status, 'label' => $batch['course_name'] . ' - ' . $batch['batch_name']];
        });

        if ($enrolment['status'] === 'Active') {
            Flash::success('You are now enrolled in ' . $enrolment['label'] . '.');
            redirect('student/courses.php');
        }
        Flash::info('Enrolment created for ' . $enrolment['label'] . '. Complete the course fee payment to activate it.');
        redirect(url('payments/checkout.php', ['type' => 'course', 'id' => $enrolment['id']]));
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e, 'The enrolment could not be completed. Please try again.'));
    }
    redirect('student/courses.php');
}

if (is_post() && isset($_POST['withdraw_enrollment'])) {
    $enrollment = Db::one($conn, "
        SELECT e.enrollment_id, e.enrollment_status, c.course_name, b.batch_name
          FROM enrollments e
          JOIN batches b ON b.batch_id = e.batch_id
          JOIN courses c ON c.course_id = b.course_id
         WHERE e.enrollment_id = ? AND e.student_id = ?", [input_int('enrollment_id'), $studentId]);
    if (!$enrollment) {
        Flash::error('Enrolment not found.');
    } elseif (!in_array($enrollment['enrollment_status'], ['Pending', 'Active'], true)) {
        Flash::error('This enrolment can no longer be withdrawn.');
    } else {
        try {
            Db::exec($conn, "UPDATE enrollments SET enrollment_status = 'Withdrawn' WHERE enrollment_id = ? AND student_id = ?", [(int) $enrollment['enrollment_id'], $studentId]);
            Flash::success('You have withdrawn from ' . $enrollment['course_name'] . ' - ' . $enrollment['batch_name'] . '.');
        } catch (Throwable $e) {
            Flash::error(Db::friendlyError($e, 'The enrolment could not be withdrawn.'));
        }
    }
    redirect('student/courses.php');
}

$enrolledCourses = Db::all($conn, "
    SELECT e.enrollment_id, e.enrollment_date, e.enrollment_status,
           b.batch_id, b.batch_name, b.status AS batch_status, b.start_date, b.end_date,
           c.course_id, c.course_code, c.course_name, c.course_fee, at.term_name,
           GROUP_CONCAT(DISTINCT ua.fullname ORDER BY ua.fullname SEPARATOR ', ') AS teacher_names
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN academic_terms at ON at.term_id = b.term_id
      LEFT JOIN teacher_courses tc ON tc.course_id = c.course_id
      LEFT JOIN user_accounts ua ON ua.user_id = tc.teacher_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Pending','Active','Completed')
     GROUP BY e.enrollment_id, e.enrollment_date, e.enrollment_status, b.batch_id, b.batch_name, b.status, b.start_date, b.end_date,
              c.course_id, c.course_code, c.course_name, c.course_fee, at.term_name
     ORDER BY FIELD(e.enrollment_status, 'Active', 'Pending', 'Completed'), c.course_name, b.batch_name", [$studentId]);

$availableBatches = Db::all($conn, "
    SELECT b.batch_id, b.batch_name, b.status AS batch_status, b.start_date, b.end_date,
           c.course_id, c.course_code, c.course_name, c.description, c.course_fee, c.duration_weeks,
           s.subject_name, at.term_name,
           GROUP_CONCAT(DISTINCT ua.fullname ORDER BY ua.fullname SEPARATOR ', ') AS teacher_names
      FROM batches b
      JOIN courses c ON c.course_id = b.course_id
      JOIN academic_terms at ON at.term_id = b.term_id
      LEFT JOIN subjects s ON s.subject_id = c.subject_id
      LEFT JOIN teacher_courses tc ON tc.course_id = c.course_id
      LEFT JOIN user_accounts ua ON ua.user_id = tc.teacher_id
     WHERE c.status = 'active' AND b.status IN ('planned','active') AND at.status IN ('planned','active')
       AND NOT EXISTS (
            SELECT 1 FROM enrollments e2 JOIN batches b2 ON b2.batch_id = e2.batch_id
             WHERE e2.student_id = ? AND b2.course_id = c.course_id AND e2.enrollment_status IN ('Pending','Active','Completed'))
     GROUP BY b.batch_id, b.batch_name, b.status, b.start_date, b.end_date, c.course_id, c.course_code, c.course_name,
              c.description, c.course_fee, c.duration_weeks, s.subject_name, at.term_name
     ORDER BY c.course_name, b.start_date, b.batch_name", [$studentId]);

$outstanding = [];
foreach (PaymentRepository::outstandingForStudent($conn, $studentId) as $row) {
    $outstanding[(int) $row['enrollment_id']] = (float) $row['outstanding_amount'];
}

$counts = ['Active' => 0, 'Pending' => 0, 'Completed' => 0];
foreach ($enrolledCourses as $course) {
    $counts[$course['enrollment_status']]++;
}

$pageTitle = 'My Courses';
$pageSubtitle = 'Your enrolments and batches open for enrolment';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-book-open"></i></span>
        <div class="stat-body"><div class="stat-label">Active</div><div class="stat-value"><?= $counts['Active'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Awaiting payment</div><div class="stat-value"><?= $counts['Pending'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-graduation-cap"></i></span>
        <div class="stat-body"><div class="stat-label">Completed</div><div class="stat-value"><?= $counts['Completed'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-wallet"></i></span>
        <div class="stat-body"><div class="stat-label">Outstanding fees</div><div class="stat-value"><?= money_html(array_sum($outstanding)) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-book-open"></i> My enrolments</h2>
        <a href="<?= e(url('student/payments.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-wallet"></i> Payments</a>
    </div>
    <?php if (!$enrolledCourses): ?>
        <div class="empty-state">
            <i class="fa-solid fa-book-open"></i>
            <h3>No enrolments yet</h3>
            <p>Choose a batch below to enrol in your first course.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Course</th><th>Batch</th><th>Dates</th><th>Fee due</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($enrolledCourses as $course): ?>
                    <?php $enrollmentId = (int) $course['enrollment_id']; $due = $outstanding[$enrollmentId] ?? 0.0; ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($course['course_name']) ?></span>
                            <span class="cell-sub"><?= e($course['course_code'] ?: '') ?><?= $course['teacher_names'] ? ' · ' . e($course['teacher_names']) : '' ?></span>
                        </td>
                        <td>
                            <?= e($course['batch_name']) ?>
                            <span class="cell-sub"><?= e($course['term_name']) ?></span>
                        </td>
                        <td class="text-sm nowrap">
                            <?= e(format_date($course['start_date'])) ?>
                            <span class="cell-sub">to <?= $course['end_date'] ? e(format_date($course['end_date'])) : 'open' ?></span>
                        </td>
                        <td class="nowrap"><?= $due > 0 ? e(money($due)) : '<span class="text-muted">Paid</span>' ?></td>
                        <td><?= status_badge($course['enrollment_status']) ?></td>
                        <td class="actions">
                            <div class="table-actions">
                                <?php if ($due > 0): ?>
                                    <a class="btn btn-primary btn-sm" href="<?= e(url('payments/checkout.php', ['type' => 'course', 'id' => $enrollmentId])) ?>"><i class="fa-solid fa-credit-card"></i> Pay</a>
                                <?php endif; ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('student/course_details.php', ['id' => (int) $course['course_id'], 'batch_id' => (int) $course['batch_id']])) ?>"><i class="fa-solid fa-eye"></i> Details</a>
                                <?php if (in_array($course['enrollment_status'], ['Pending', 'Active'], true)): ?>
                                    <form method="post" action="<?= e(url('student/courses.php')) ?>" data-confirm="Withdraw from <?= e($course['course_name']) ?> (<?= e($course['batch_name']) ?>)? Fees already paid are not refunded automatically.">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
                                        <button type="submit" name="withdraw_enrollment" value="1" class="btn btn-danger-soft btn-sm"><i class="fa-solid fa-right-from-bracket"></i> Withdraw</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-door-open"></i> Open for enrolment</h2>
        <span class="text-muted text-sm"><?= count($availableBatches) ?> batch(es)</span>
    </div>
    <?php if (!$availableBatches): ?>
        <div class="empty-state">
            <i class="fa-solid fa-door-closed"></i>
            <h3>No batches open</h3>
            <p>There are no other batches open for enrolment right now.</p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($availableBatches as $batch): ?>
                <article class="list-item course-offer">
                    <div class="list-item-main">
                        <span class="stat-icon tone-info"><i class="fa-solid fa-book"></i></span>
                        <div class="flex-1">
                            <h4><?= e($batch['course_name']) ?> <span class="badge badge-plain"><?= e($batch['course_code'] ?: '') ?></span></h4>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-users"></i> <?= e($batch['batch_name']) ?></span>
                                <span><i class="fa-solid fa-calendar"></i> <?= e(format_date($batch['start_date'])) ?><?= $batch['end_date'] ? ' – ' . e(format_date($batch['end_date'])) : '' ?></span>
                                <span><i class="fa-solid fa-layer-group"></i> <?= e($batch['term_name']) ?></span>
                                <?php if ($batch['duration_weeks']): ?><span><i class="fa-solid fa-clock"></i> <?= (int) $batch['duration_weeks'] ?> weeks</span><?php endif; ?>
                                <?php if ($batch['teacher_names']): ?><span><i class="fa-solid fa-chalkboard-user"></i> <?= e($batch['teacher_names']) ?></span><?php endif; ?>
                            </div>
                            <?php if ($batch['description']): ?><p class="mt-1"><?= e($batch['description']) ?></p><?php endif; ?>
                        </div>
                    </div>
                    <div class="course-offer-side">
                        <strong class="course-offer-fee"><?= (float) $batch['course_fee'] > 0 ? e(money($batch['course_fee'])) : 'Free' ?></strong>
                        <?= status_badge($batch['batch_status'], $batch['batch_status'] === 'active' ? 'In progress' : 'Starting soon') ?>
                        <div class="table-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= e(url('student/course_details.php', ['id' => (int) $batch['course_id'], 'batch_id' => (int) $batch['batch_id']])) ?>">Details</a>
                            <form method="post" action="<?= e(url('student/courses.php')) ?>" data-confirm="Enrol in <?= e($batch['course_name']) ?> (<?= e($batch['batch_name']) ?>)?<?= (float) $batch['course_fee'] > 0 ? ' You will be taken to the payment page for the ' . e(money($batch['course_fee'])) . ' course fee.' : '' ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="batch_id" value="<?= (int) $batch['batch_id'] ?>">
                                <button type="submit" name="enroll_batch" value="1" class="btn btn-primary btn-sm"><i class="fa-solid fa-user-plus"></i> Enrol</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
