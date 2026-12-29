<?php
/**
 * Class schedule (student).
 * Weekly timetable of active batches (timetable_slots), dated class
 * sessions and the exam schedule, filterable by course and date.
 */
require __DIR__ . '/includes/bootstrap.php';

$studentId = (int) Auth::id();
$selectedCourse = input_int('course_id');
$selectedDate = input('date');
$d = DateTime::createFromFormat('Y-m-d', $selectedDate);
if (!$d || $d->format('Y-m-d') !== $selectedDate) {
    $selectedDate = '';
}

$courseOptions = Db::all($conn, "
    SELECT DISTINCT c.course_id, c.course_name
      FROM enrollments e
      JOIN batches b ON b.batch_id = e.batch_id
      JOIN courses c ON c.course_id = b.course_id
     WHERE e.student_id = ? AND e.enrollment_status IN ('Active','Completed')
     ORDER BY c.course_name", [$studentId]);

$slots = Db::all($conn, "
    SELECT ts.day_of_week, ts.start_time, ts.end_time, b.batch_name, c.course_name,
           u.fullname AS teacher_name, cr.room_name
      FROM timetable_slots ts
      JOIN batches b ON b.batch_id = ts.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ? AND e.enrollment_status = 'Active'
      JOIN user_accounts u ON u.user_id = ts.teacher_id
      LEFT JOIN classrooms cr ON cr.classroom_id = ts.classroom_id
     WHERE ts.status = 'active'
       AND (ts.effective_to IS NULL OR ts.effective_to >= CURDATE())
       AND (? = 0 OR c.course_id = ?)
     ORDER BY ts.day_of_week, ts.start_time", [$studentId, $selectedCourse, $selectedCourse]);

$slotsByDay = [];
foreach ($slots as $slot) {
    $slotsByDay[(int) $slot['day_of_week']][] = $slot;
}

$classes = Db::all($conn, "
    SELECT cs.session_id, cs.class_date, cs.start_time, cs.end_time, cs.venue, cs.topic, cs.status,
           b.batch_name, c.course_id, c.course_name, u.fullname AS teacher_name
      FROM class_sessions cs
      JOIN batches b ON b.batch_id = cs.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
           AND (e.enrollment_status = 'Active'
                OR (e.enrollment_status = 'Completed' AND TIMESTAMP(cs.class_date, cs.end_time) <= NOW()))
      JOIN user_accounts u ON u.user_id = cs.teacher_id
     WHERE (? = 0 OR c.course_id = ?)
       AND (? = '' OR cs.class_date = ?)
     ORDER BY cs.class_date, cs.start_time",
    [$studentId, $selectedCourse, $selectedCourse, $selectedDate, $selectedDate]);

$exams = Db::all($conn, "
    SELECT a.assessment_id, a.title, c.course_name, b.batch_name,
           ex.exam_date, ex.start_time, ex.end_time, ex.venue, a.status
      FROM assessments a
      JOIN exams ex ON ex.exam_id = a.assessment_id
      JOIN batches b ON b.batch_id = a.batch_id
      JOIN courses c ON c.course_id = b.course_id
      JOIN enrollments e ON e.batch_id = b.batch_id AND e.student_id = ?
           AND (e.enrollment_status = 'Active'
                OR (e.enrollment_status = 'Completed' AND TIMESTAMP(ex.exam_date, ex.end_time) <= NOW()))
     WHERE a.assessment_type = 'exam'
       AND a.status IN ('published','closed')
       AND (? = 0 OR c.course_id = ?)
       AND (? = '' OR ex.exam_date = ?)
     ORDER BY ex.exam_date, ex.start_time",
    [$studentId, $selectedCourse, $selectedCourse, $selectedDate, $selectedDate]);

$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');
$todayClasses = $upcomingClasses = $upcomingExams = 0;
foreach ($classes as $class) {
    if ($class['class_date'] === $today && $class['status'] !== 'cancelled') {
        $todayClasses++;
    }
    if ($class['class_date'] . ' ' . $class['start_time'] > $now && $class['status'] === 'scheduled') {
        $upcomingClasses++;
    }
}
foreach ($exams as $exam) {
    if ($exam['exam_date'] . ' ' . $exam['start_time'] > $now && $exam['status'] === 'published') {
        $upcomingExams++;
    }
}

$hm = static fn (string $time): string => substr($time, 0, 5);
$days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

$pageTitle = 'Class Schedule';
$pageSubtitle = 'Your weekly timetable, class sessions and exams';
require '../includes/layout_top.php';
?>
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-icon"><i class="fa-solid fa-calendar-day"></i></span>
        <div class="stat-body"><div class="stat-label">Classes today</div><div class="stat-value"><?= $todayClasses ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-info"><i class="fa-solid fa-calendar-week"></i></span>
        <div class="stat-body"><div class="stat-label">Upcoming classes</div><div class="stat-value"><?= $upcomingClasses ?></div></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-warning"><i class="fa-solid fa-file-signature"></i></span>
        <div class="stat-body"><div class="stat-label">Upcoming exams</div><div class="stat-value"><?= $upcomingExams ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-body">
        <form method="get" class="filter-form">
            <div class="form-field">
                <label for="course_id">Course</label>
                <select id="course_id" name="course_id" class="form-control">
                    <option value="0">All courses</option>
                    <?php foreach ($courseOptions as $course): ?>
                        <option value="<?= (int) $course['course_id'] ?>" <?= $selectedCourse === (int) $course['course_id'] ? 'selected' : '' ?>><?= e($course['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="date">Date</label>
                <input type="date" id="date" name="date" class="form-control" value="<?= e($selectedDate) ?>">
            </div>
            <div class="filter-actions">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Apply</button>
                <a class="btn btn-ghost" href="<?= e(url('student/schedule.php')) ?>"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-calendar-week"></i> Weekly timetable</h2>
        <p>Recurring class times of your active batches.</p>
    </div>
    <div class="card-body">
        <?php if (!$slots): ?>
            <div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><p>No weekly timetable has been published for your batches yet.</p></div>
        <?php else: ?>
            <div class="timetable">
                <?php foreach ($days as $num => $dayName): ?>
                    <div class="timetable-day">
                        <h4><?= e($dayName) ?></h4>
                        <?php foreach ($slotsByDay[$num] ?? [] as $slot): ?>
                            <div class="timetable-slot">
                                <strong><?= e($hm($slot['start_time'])) ?> – <?= e($hm($slot['end_time'])) ?></strong>
                                <span><?= e($slot['course_name']) ?></span>
                                <span><?= e($slot['batch_name']) ?> · <?= e($slot['teacher_name']) ?></span>
                                <?php if ($slot['room_name']): ?><span><i class="fa-solid fa-location-dot"></i> <?= e($slot['room_name']) ?></span><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-chalkboard"></i> Class sessions</h2>
        <span class="text-muted text-sm"><?= count($classes) ?> session(s)</span>
    </div>
    <?php if (!$classes): ?>
        <div class="empty-state">
            <i class="fa-solid fa-calendar-xmark"></i>
            <h3>No class sessions found</h3>
            <p>Your enrolled batches have no sessions matching the selected filters.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Course</th><th>Topic</th><th>Time</th><th>Teacher</th><th>Venue</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($classes as $class): ?>
                    <tr>
                        <td class="nowrap"><span class="cell-main"><?= e(format_date($class['class_date'])) ?></span><span class="cell-sub"><?= e(format_date($class['class_date'], 'l')) ?></span></td>
                        <td><span class="cell-main"><?= e($class['course_name']) ?></span><span class="cell-sub"><?= e($class['batch_name']) ?></span></td>
                        <td><?= e($class['topic'] ?: 'Class session') ?></td>
                        <td class="nowrap"><?= e($hm($class['start_time'])) ?> – <?= e($hm($class['end_time'])) ?></td>
                        <td><?= e($class['teacher_name']) ?></td>
                        <td><?= e($class['venue'] ?: 'TBA') ?></td>
                        <td><?= status_badge($class['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <h2><i class="fa-solid fa-file-signature"></i> Exam schedule</h2>
        <span class="text-muted text-sm"><?= count($exams) ?> exam(s)</span>
    </div>
    <?php if (!$exams): ?>
        <div class="empty-state">
            <i class="fa-solid fa-clipboard-list"></i>
            <h3>No exams found</h3>
            <p>No matching examinations are currently scheduled.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Exam</th><th>Course</th><th>Time</th><th>Venue</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($exams as $exam): ?>
                    <tr>
                        <td class="nowrap"><?= e(format_date($exam['exam_date'])) ?></td>
                        <td class="cell-main"><?= e($exam['title']) ?></td>
                        <td><?= e($exam['course_name']) ?><span class="cell-sub"><?= e($exam['batch_name']) ?></span></td>
                        <td class="nowrap"><?= e($hm($exam['start_time'])) ?> – <?= e($hm($exam['end_time'])) ?></td>
                        <td><?= e($exam['venue'] ?: 'TBA') ?></td>
                        <td><?= status_badge($exam['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require '../includes/layout_bottom.php'; ?>
