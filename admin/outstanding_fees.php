<?php
/**
 * Outstanding fees (Finance Officer / Super Admin).
 *
 * Course fees still owed on pending or active enrolments, from the
 * vw_outstanding_course_fees view (course fee minus paid payments).
 * Finance staff can send a reminder notification to the student and every
 * linked parent (one enrolment, or all enrolments matching the filter), or
 * jump to the Payments page to record an offline payment.
 */
require __DIR__ . '/includes/bootstrap.php';
Auth::requireAdminLevel(['finance_officer']);

/** WHERE clause + params for the current filter (shared by the list and "remind all"). */
$buildFilter = static function (): array {
    $where = ["o.outstanding_amount > 0", "e.enrollment_status IN ('Pending', 'Active')"];
    $params = [];
    if (input_int('course_id')) {
        $where[] = 'o.course_id = ?';
        $params[] = input_int('course_id');
    }
    if (in_array(input('enrolment'), ['Pending', 'Active'], true)) {
        $where[] = 'e.enrollment_status = ?';
        $params[] = input('enrolment');
    }
    $q = mb_substr(input('q'), 0, 100);
    if ($q !== '') {
        $where[] = '(u.fullname LIKE ? OR s.registration_no LIKE ?)';
        array_push($params, "%$q%", "%$q%");
    }
    return [implode(' AND ', $where), $params];
};

$baseFrom = 'FROM vw_outstanding_course_fees o
              JOIN enrollments e ON e.enrollment_id = o.enrollment_id
              JOIN batches b ON b.batch_id = e.batch_id
              JOIN courses c ON c.course_id = o.course_id
              JOIN students s ON s.student_id = o.student_id
              JOIN user_accounts u ON u.user_id = o.student_id';

/** Notify the student and linked parents about one outstanding enrolment. */
$sendReminder = static function (array $row) use ($conn): void {
    $message = 'Reminder: ' . money($row['outstanding_amount']) . ' is outstanding for ' . $row['course_name'] . ' (' . $row['batch_name'] . ').'
        . ($row['enrollment_status'] === 'Pending' ? ' The enrolment becomes active once a payment is received.' : '')
        . ' Pay online or at the institute office.';
    foreach (AdminRepository::studentAndParents($conn, (int) $row['student_id']) as $userId) {
        $link = $userId === (int) $row['student_id'] ? 'student/payments.php' : 'parent/payments.php';
        Notifier::send($conn, $userId, 'Course fee reminder', $message, $link);
    }
};

if (is_post()) {
    try {
        if (input('action') === 'remind') {
            $row = Db::one($conn, "SELECT o.*, e.enrollment_status, b.batch_name, u.fullname $baseFrom WHERE o.enrollment_id = ? AND o.outstanding_amount > 0 AND e.enrollment_status IN ('Pending', 'Active')", [input_int('enrollment_id')]);
            if (!$row) {
                throw new RuntimeException('Nothing is outstanding for this enrolment.');
            }
            $sendReminder($row);
            AuditLog::record($conn, 'fee_reminder', 'enrollment', (int) $row['enrollment_id'], 'Fee reminder sent to ' . $row['fullname'] . ' (' . money($row['outstanding_amount']) . ')');
            Flash::success('Reminder sent to ' . $row['fullname'] . ' and linked parents.');
        } elseif (input('action') === 'remind_all') {
            [$whereSql, $params] = $buildFilter();
            $rows = Db::all($conn, "SELECT o.*, e.enrollment_status, b.batch_name $baseFrom WHERE $whereSql", $params);
            foreach ($rows as $row) {
                $sendReminder($row);
            }
            AuditLog::record($conn, 'fee_reminder_bulk', 'enrollment', null, count($rows) . ' fee reminder(s) sent');
            Flash::success(count($rows) . ' reminder(s) sent to students and their parents.');
        }
    } catch (mysqli_sql_exception $e) {
        Flash::error(Db::friendlyError($e));
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    }
    back('admin/outstanding_fees.php');
}

[$whereSql, $params] = $buildFilter();
$rows = Db::all(
    $conn,
    "SELECT o.enrollment_id, o.student_id, o.course_name, o.course_fee, o.amount_paid, o.outstanding_amount,
            e.enrollment_status, e.enrollment_date, b.batch_name, c.course_code,
            u.fullname, u.email, u.phone, s.registration_no,
            (SELECT COUNT(*) FROM parent_student ps WHERE ps.student_id = o.student_id) AS parents
       $baseFrom
      WHERE $whereSql
      ORDER BY o.outstanding_amount DESC, u.fullname",
    $params
);
$totalOutstanding = array_sum(array_map(static fn ($r) => (float) $r['outstanding_amount'], $rows));
$studentCount = count(array_unique(array_column($rows, 'student_id')));
$courses = Db::all($conn, 'SELECT course_id, course_code, course_name FROM courses ORDER BY course_code');
$courseId = input_int('course_id');
$enrolment = in_array(input('enrolment'), ['Pending', 'Active'], true) ? input('enrolment') : '';
$q = mb_substr(input('q'), 0, 100);

$pageTitle = 'Outstanding Fees';
$pageSubtitle = 'Course fees still owed on pending and active enrolments';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon tone-danger"><i class="fa-solid fa-file-invoice-dollar"></i></span>
        <div class="stat-body"><div class="stat-label">Total outstanding</div><div class="stat-value stat-value-money"><?= money_html($totalOutstanding) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-user-graduate"></i></span>
        <div class="stat-body"><div class="stat-label">Students owing</div><div class="stat-value"><?= $studentCount ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Enrolments awaiting first payment</div><div class="stat-value"><?= count(array_filter($rows, static fn ($r) => $r['enrollment_status'] === 'Pending')) ?></div></div>
    </div>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-invoice-dollar"></i> Outstanding enrolments</h2>
        <?php if ($rows): ?>
            <form method="post">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="remind_all">
                <input type="hidden" name="course_id" value="<?= $courseId ?: '' ?>">
                <input type="hidden" name="enrolment" value="<?= e($enrolment) ?>">
                <input type="hidden" name="q" value="<?= e($q) ?>">
                <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Send a fee reminder for all <?= count($rows) ?> listed enrolment(s) to the students and their parents?"><i class="fa-solid fa-bell"></i> Remind all listed</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="toolbar">
            <form method="get" class="filter-form">
                <div class="search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Student or reg. no" aria-label="Search students">
                </div>
                <select name="course_id" aria-label="Course">
                    <option value="">All courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['course_id'] ?>" <?= $courseId === (int) $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_code'] . ' — ' . $c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="enrolment" aria-label="Enrolment status">
                    <option value="">Pending &amp; active</option>
                    <option value="Pending" <?= $enrolment === 'Pending' ? 'selected' : '' ?>>Pending (not paid yet)</option>
                    <option value="Active" <?= $enrolment === 'Active' ? 'selected' : '' ?>>Active (instalments)</option>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <?php if ($courseId || $enrolment !== '' || $q !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/outstanding_fees.php')) ?>">Clear</a><?php endif; ?>
            </form>
        </div>

        <?php if (!$rows): ?>
            <div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>Nothing outstanding</h3><p>All matching enrolments are fully paid.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Student</th><th>Course / batch</th><th>Fee</th><th>Paid</th><th>Outstanding</th><th>Enrolment</th><th class="actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><?= e($r['fullname']) ?></div>
                                <div class="cell-sub"><?= e($r['registration_no']) ?><?= $r['phone'] ? ' · ' . e($r['phone']) : '' ?> · <?= (int) $r['parents'] ?> parent(s) linked</div>
                            </td>
                            <td><div class="cell-main"><?= e($r['course_code']) ?></div><div class="cell-sub"><?= e($r['batch_name']) ?> · since <?= e(format_date($r['enrollment_date'])) ?></div></td>
                            <td class="nowrap"><?= e(money($r['course_fee'])) ?></td>
                            <td class="nowrap"><?= e(money($r['amount_paid'])) ?></td>
                            <td class="nowrap fw-600 text-danger"><?= e(money($r['outstanding_amount'])) ?></td>
                            <td><?= status_badge(strtolower($r['enrollment_status']), $r['enrollment_status']) ?></td>
                            <td class="actions">
                                <div class="action-group">
                                    <form method="post">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="remind">
                                        <input type="hidden" name="enrollment_id" value="<?= (int) $r['enrollment_id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm"><i class="fa-solid fa-bell"></i> Remind</button>
                                    </form>
                                    <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/payments.php', ['enrollment_id' => (int) $r['enrollment_id']])) ?>#record"><i class="fa-solid fa-cash-register"></i> Record payment</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require '../includes/layout_bottom.php'; ?>
