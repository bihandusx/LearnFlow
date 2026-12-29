<?php
/**
 * Tute store (student).
 *   GET                  tutes of the student's courses with purchase status
 *   POST purchase_tute   free tute: completed immediately;
 *                        paid tute: pending purchase, then checkout
 * Owned tutes are downloaded through resource_access.php.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();

if (is_post() && isset($_POST['purchase_tute'])) {
    $resourceId = input_int('resource_id');
    try {
        $tute = Db::one($conn, "
            SELECT lr.resource_id, lr.title, t.price
              FROM learning_resources lr
              JOIN tutes t ON t.resource_id = lr.resource_id
              JOIN modules m ON m.module_id = lr.module_id
             WHERE lr.resource_id = ? AND lr.resource_type = 'tute' AND lr.approval_status = 'approved' AND t.availability_status = 'available'
               AND EXISTS (SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                            WHERE e.student_id = ? AND b.course_id = m.course_id AND e.enrollment_status IN ('Active','Completed'))",
            [$resourceId, $studentId]);
        if (!$tute) {
            throw new RuntimeException('This tute is not available for your enrolled courses.');
        }
        $existing = Db::one($conn, 'SELECT purchase_id, purchase_status FROM tute_purchases WHERE student_id = ? AND tute_resource_id = ?', [$studentId, $resourceId]);
        if ($existing && $existing['purchase_status'] === 'completed') {
            throw new RuntimeException('You already own this tute.');
        }
        if ($existing && $existing['purchase_status'] === 'pending') {
            redirect(url('payments/checkout.php', ['type' => 'tute', 'id' => (int) $existing['purchase_id']]));
        }

        $isFree = (float) $tute['price'] <= 0;
        $status = $isFree ? 'completed' : 'pending';
        if ($existing) {
            // A cancelled / refunded purchase is reopened instead of adding a duplicate row.
            Db::exec($conn, 'UPDATE tute_purchases SET purchase_status = ?, purchase_date = CURRENT_TIMESTAMP, amount = ? WHERE purchase_id = ? AND student_id = ?',
                [$status, (float) $tute['price'], (int) $existing['purchase_id'], $studentId]);
            $purchaseId = (int) $existing['purchase_id'];
        } else {
            // The insert trigger sets the amount from the tute price.
            $purchaseId = Db::insert($conn, 'INSERT INTO tute_purchases (student_id, tute_resource_id, amount, purchase_status) VALUES (?, ?, 0, ?)', [$studentId, $resourceId, $status]);
        }

        if ($isFree) {
            Flash::success('The free tute "' . $tute['title'] . '" has been added to your account.');
            redirect('student/tute_store.php');
        }
        redirect(url('payments/checkout.php', ['type' => 'tute', 'id' => $purchaseId]));
    } catch (RuntimeException $e) {
        Flash::error(Db::userMessage($e));
    } catch (Throwable $e) {
        Flash::error(Db::friendlyError($e, 'The purchase could not be completed. Please try again.'));
    }
    redirect('student/tute_store.php');
}

$courseFilter = input_int('course_id');
$statusFilter = input('status', 'all');
$search = input('search');
$statusLabels = ['available' => 'Available', 'owned' => 'Owned', 'pending' => 'Awaiting payment'];
if ($statusFilter !== 'all' && !isset($statusLabels[$statusFilter])) {
    $statusFilter = 'all';
}

$courses = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

$like = '%' . $search . '%';
$allTutes = Db::all($conn, "
    SELECT lr.resource_id, lr.title, lr.description, lr.upload_date, t.price,
           m.module_name, c.course_id, c.course_name,
           tp.purchase_id, tp.purchase_date, tp.purchase_status
      FROM learning_resources lr
      JOIN tutes t ON t.resource_id = lr.resource_id
      JOIN modules m ON m.module_id = lr.module_id
      JOIN courses c ON c.course_id = m.course_id
      LEFT JOIN tute_purchases tp ON tp.student_id = ? AND tp.tute_resource_id = lr.resource_id
     WHERE lr.resource_type = 'tute' AND lr.approval_status = 'approved' AND t.availability_status = 'available'
       AND EXISTS (SELECT 1 FROM enrollments e JOIN batches b ON b.batch_id = e.batch_id
                    WHERE e.student_id = ? AND b.course_id = c.course_id AND e.enrollment_status IN ('Active','Completed'))
       AND (? = 0 OR c.course_id = ?)
       AND (? = '' OR lr.title LIKE ? OR lr.description LIKE ? OR m.module_name LIKE ? OR c.course_name LIKE ?)
     ORDER BY FIELD(tp.purchase_status, 'completed', 'pending') DESC, c.course_name, lr.title",
    [$studentId, $studentId, $courseFilter, $courseFilter, $search, $like, $like, $like, $like]);

$counts = ['available' => 0, 'owned' => 0, 'pending' => 0];
$tutes = [];
foreach ($allTutes as $tute) {
    $state = $tute['purchase_status'] === 'completed' ? 'owned' : ($tute['purchase_status'] === 'pending' ? 'pending' : 'available');
    $tute['state'] = $state;
    $counts[$state]++;
    if ($statusFilter === 'all' || $statusFilter === $state) {
        $tutes[] = $tute;
    }
}

$pageTitle = 'Tute Store';
$pageSubtitle = 'Printed and digital tutes for your courses';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-book"></i></span>
        <div class="stat-body"><div class="stat-label">All tutes</div><div class="stat-value"><?= count($allTutes) ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-success"><i class="fa-solid fa-circle-check"></i></span>
        <div class="stat-body"><div class="stat-label">Owned</div><div class="stat-value"><?= $counts['owned'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-hourglass-half"></i></span>
        <div class="stat-body"><div class="stat-label">Awaiting payment</div><div class="stat-value"><?= $counts['pending'] ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-cart-shopping"></i></span>
        <div class="stat-body"><div class="stat-label">Available</div><div class="stat-value"><?= $counts['available'] ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-store"></i> Tutes</h2>
        <a href="<?= e(url('student/payments.php')) ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-wallet"></i> Payment history</a>
    </div>
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="course_id">Course</label>
                <select id="course_id" name="course_id" class="form-control">
                    <option value="0">All courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['course_id'] ?>" <?= $courseFilter === (int) $course['course_id'] ? 'selected' : '' ?>><?= e($course['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="all">All tutes</option>
                    <?php foreach ($statusLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="search">Search</label>
                <input type="search" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Title, module or course">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a href="<?= e(url('student/tute_store.php')) ?>" class="btn btn-ghost">Reset</a>
            </div>
        </form>
    </div>

    <?php if (!$tutes): ?>
        <div class="empty-state">
            <i class="fa-solid fa-store"></i>
            <h3>No tutes found</h3>
            <p>Approved tutes for your enrolled courses will appear here.</p>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($tutes as $tute): ?>
                <?php $isFree = (float) $tute['price'] <= 0; ?>
                <article class="list-item">
                    <div class="list-item-main">
                        <span class="stat-icon tone-<?= $tute['state'] === 'owned' ? 'success' : ($tute['state'] === 'pending' ? 'warning' : 'info') ?>"><i class="fa-solid fa-book"></i></span>
                        <div class="flex-1">
                            <h4><?= e($tute['title']) ?></h4>
                            <?php if ($tute['description']): ?><p><?= e($tute['description']) ?></p><?php endif; ?>
                            <div class="meta-row">
                                <span><i class="fa-solid fa-book-open"></i> <?= e($tute['course_name']) ?></span>
                                <span><i class="fa-solid fa-layer-group"></i> <?= e($tute['module_name']) ?></span>
                                <span><i class="fa-solid fa-tag"></i> <?= $isFree ? 'Free' : e(money($tute['price'])) ?></span>
                                <?php if ($tute['purchase_date'] && $tute['state'] !== 'available'): ?><span><i class="fa-solid fa-clock"></i> <?= $tute['state'] === 'owned' ? 'Bought' : 'Requested' ?> <?= e(format_date($tute['purchase_date'])) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="table-actions">
                        <?php if ($tute['state'] === 'owned'): ?>
                            <?= status_badge('success', 'Owned') ?>
                            <a class="btn btn-primary btn-sm" href="<?= e(url('student/resource_access.php', ['resource_id' => (int) $tute['resource_id'], 'action' => 'download'])) ?>"><i class="fa-solid fa-download"></i> Download</a>
                        <?php elseif ($tute['state'] === 'pending'): ?>
                            <?= status_badge('warning', 'Awaiting payment') ?>
                            <a class="btn btn-primary btn-sm" href="<?= e(url('payments/checkout.php', ['type' => 'tute', 'id' => (int) $tute['purchase_id']])) ?>"><i class="fa-solid fa-credit-card"></i> Pay now</a>
                        <?php else: ?>
                            <form method="post" action="<?= e(url('student/tute_store.php')) ?>"<?= $isFree ? '' : ' data-confirm="Buy &quot;' . e($tute['title']) . '&quot; for ' . e(money($tute['price'])) . '? You will be taken to the payment page."' ?>>
                                <?= Csrf::field() ?>
                                <input type="hidden" name="resource_id" value="<?= (int) $tute['resource_id'] ?>">
                                <button type="submit" name="purchase_tute" value="1" class="btn btn-primary btn-sm">
                                    <?php if ($isFree): ?><i class="fa-solid fa-plus"></i> Get free tute<?php else: ?><i class="fa-solid fa-cart-shopping"></i> Buy <?= e(money($tute['price'])) ?><?php endif; ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
