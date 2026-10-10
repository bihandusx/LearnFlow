<?php
require __DIR__ . '/includes/bootstrap.php';
if (
    !isset($_SESSION['user_id'], $_SESSION['role'])
    || $_SESSION['role'] !== 'Parent'
) {
    header("Location: ../auth/login.php");
    exit();
}

$parentId = (int) $_SESSION['user_id'];

$ensureParent = $conn->prepare("INSERT IGNORE INTO parents (parent_id) VALUES (?)");
$ensureParent->bind_param("i", $parentId);
$ensureParent->execute();
$ensureParent->close();

$parentStmt = $conn->prepare(
    "SELECT u.user_id, u.fullname
     FROM user_accounts u
     INNER JOIN parents p ON p.parent_id = u.user_id
     WHERE u.user_id = ? AND u.role = 'Parent'
     LIMIT 1"
);
$parentStmt->bind_param("i", $parentId);
$parentStmt->execute();
$parentResult = $parentStmt->get_result();
$parent = $parentResult ? $parentResult->fetch_assoc() : null;
$parentStmt->close();

if (!$parent) {
    header("Location: ../auth/login.php");
    exit();
}

$parentName = $parent['fullname'];

$studentStmt = $conn->prepare(
    "SELECT s.student_id AS StudentID, su.fullname AS StudentName
     FROM parent_student ps
     INNER JOIN students s ON s.student_id = ps.student_id
     INNER JOIN user_accounts su ON su.user_id = s.student_id
     WHERE ps.parent_id = ?
     LIMIT 1"
);
$studentStmt->bind_param("i", $parentId);
$studentStmt->execute();
$studentResult = $studentStmt->get_result();
$linkedStudent = $studentResult ? $studentResult->fetch_assoc() : null;
$studentStmt->close();

function parent_initials($name)
{
    $parts = preg_split('/\s+/', trim((string) $name));
    $initials = '';

    if (!empty($parts[0])) {
        $initials .= strtoupper(substr($parts[0], 0, 1));
    }

    if (count($parts) > 1 && !empty($parts[count($parts) - 1])) {
        $initials .= strtoupper(substr($parts[count($parts) - 1], 0, 1));
    }

    return $initials !== '' ? $initials : 'P';
}

function meeting_format_date($date)
{
    $ts = strtotime((string) $date);
    return $ts ? date('d M Y', $ts) : '';
}

function meeting_format_time($time)
{
    $ts = strtotime((string) $time);
    return $ts ? date('g:i A', $ts) : '';
}

function meeting_status_class($status)
{
    if ($status === 'Confirmed') {
        return 'status-confirmed';
    }
    if ($status === 'Declined') {
        return 'status-declined';
    }
    return 'status-pending';
}

function meeting_mode_label($mode)
{
    return $mode === 'In-Person' ? 'In-Person' : 'Online';
}

function meeting_mode_from_post($modeInput)
{
    if ($modeInput === 'in-person') {
        return 'in_person';
    }
    if ($modeInput === 'online') {
        return 'online';
    }
    return '';
}

function meeting_mode_to_form($dbMode)
{
    return $dbMode === 'in_person' ? 'in-person' : 'online';
}

function meeting_time_input_value($time)
{
    $ts = strtotime((string) $time);
    return $ts ? date('H:i', $ts) : '';
}

function meeting_form_from_post()
{
    return array(
        'recipient_id' => (int) ($_POST['recipient_id'] ?? 0),
        'subject' => trim((string) ($_POST['subject'] ?? '')),
        'meeting_date' => trim((string) ($_POST['meeting_date'] ?? '')),
        'meeting_time' => trim((string) ($_POST['meeting_time'] ?? '')),
        'meeting_mode' => trim((string) ($_POST['meeting_mode'] ?? '')),
        'reason' => trim((string) ($_POST['reason'] ?? '')),
    );
}

$parentInitials = parent_initials($parentName);

$contacts = [];
$allowedRecipientIds = [];
$meetings = [];
$upcomingMeetings = [];
$flashError = '';
$flashSuccess = '';
$editingId = 0;
$formValues = array(
    'recipient_id' => 0,
    'subject' => '',
    'meeting_date' => '',
    'meeting_time' => '',
    'meeting_mode' => 'online',
    'reason' => '',
);

if ($linkedStudent) {
    $studentId = (int) $linkedStudent['StudentID'];

    $teacherStmt = $conn->prepare(
        "SELECT DISTINCT u.user_id AS UserID, u.fullname AS Name, u.role AS Role,
                c.course_name AS CourseName
         FROM enrollments e
         INNER JOIN batches b ON b.batch_id = e.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         INNER JOIN teacher_courses tc ON tc.course_id = c.course_id
         INNER JOIN teachers t ON t.teacher_id = tc.teacher_id
         INNER JOIN user_accounts u ON u.user_id = t.teacher_id
         WHERE e.student_id = ?
         ORDER BY u.fullname ASC, c.course_name ASC"
    );
    $teacherStmt->bind_param("i", $studentId);
    $teacherStmt->execute();
    $teacherResult = $teacherStmt->get_result();

    $teachersById = [];
    while ($row = $teacherResult->fetch_assoc()) {
        $uid = (int) $row['UserID'];
        if (!isset($teachersById[$uid])) {
            $teachersById[$uid] = [
                'user_id' => $uid,
                'name' => $row['Name'],
                'subtitle' => trim((string) ($row['CourseName'] ?? 'Teacher')),
            ];
        } else {
            $courseName = trim((string) ($row['CourseName'] ?? ''));
            if ($courseName !== '' && strpos($teachersById[$uid]['subtitle'], $courseName) === false) {
                $teachersById[$uid]['subtitle'] .= ', ' . $courseName;
            }
        }
        $allowedRecipientIds[$uid] = true;
    }
    $teacherStmt->close();

    foreach ($teachersById as $t) {
        $contacts[] = $t;
    }

    $adminResult = $conn->query(
        "SELECT u.user_id AS UserID, u.fullname AS Name, u.role AS Role
         FROM system_administrators a
         INNER JOIN user_accounts u ON u.user_id = a.admin_id
         ORDER BY u.fullname ASC"
    );
    if ($adminResult) {
        while ($row = $adminResult->fetch_assoc()) {
            $uid = (int) $row['UserID'];
            $contacts[] = [
                'user_id' => $uid,
                'name' => $row['Name'],
                'subtitle' => 'Admin',
            ];
            $allowedRecipientIds[$uid] = true;
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_meeting'])) {
        $deleteId = (int) ($_POST['meeting_request_id'] ?? 0);
        if ($deleteId > 0) {
            $del = $conn->prepare(
                "DELETE FROM meeting_requests
                 WHERE meeting_request_id = ?
                   AND parent_id = ?
                   AND meeting_status = 'pending'"
            );
            $del->bind_param("ii", $deleteId, $parentId);
            $del->execute();
            $deleted = $del->affected_rows > 0;
            $del->close();
            if ($deleted) {
                header('Location: meetings.php?deleted=1');
                exit();
            }
        }
        $flashError = 'This meeting request could not be deleted. It may already have been confirmed or declined.';
    }

    $isSendPost = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_meeting']);
    $isUpdatePost = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_meeting']);

    if ($isSendPost || $isUpdatePost) {
        $formValues = meeting_form_from_post();
        $recipientId = $formValues['recipient_id'];
        $subject = $formValues['subject'];
        $reason = $formValues['reason'];
        $preferredDate = $formValues['meeting_date'];
        $preferredTime = $formValues['meeting_time'];
        $mode = meeting_mode_from_post($formValues['meeting_mode']);
        $editingId = $isUpdatePost ? (int) ($_POST['meeting_request_id'] ?? 0) : 0;

        if ($isUpdatePost && $editingId > 0) {
            $origStmt = $conn->prepare(
                "SELECT recipient_user_id
                 FROM meeting_requests
                 WHERE meeting_request_id = ?
                   AND parent_id = ?
                   AND meeting_status = 'pending'
                 LIMIT 1"
            );
            $origStmt->bind_param("ii", $editingId, $parentId);
            $origStmt->execute();
            $origRow = $origStmt->get_result()->fetch_assoc();
            $origStmt->close();
            if ($origRow) {
                $origRecipientId = (int) $origRow['recipient_user_id'];
                if ($origRecipientId > 0 && !isset($allowedRecipientIds[$origRecipientId])) {
                    $allowedRecipientIds[$origRecipientId] = true;
                }
            }
        }

        if ($isUpdatePost && $editingId <= 0) {
            $flashError = 'Invalid meeting request.';
            $editingId = 0;
        } elseif ($recipientId <= 0 || !isset($allowedRecipientIds[$recipientId])) {
            $flashError = 'Please select a valid teacher or admin.';
        } elseif ($subject === '' || $reason === '') {
            $flashError = 'Subject and reason are required.';
        } elseif ($preferredDate === '' || $preferredTime === '' || $mode === '') {
            $flashError = 'Preferred date, time, and meeting mode are required.';
        } else {
            $subjectStore = substr($subject, 0, 150);
            if ($isUpdatePost) {
                $upd = $conn->prepare(
                    "UPDATE meeting_requests
                     SET recipient_user_id = ?, subject = ?, reason = ?,
                         preferred_date = ?, preferred_time = ?, meeting_mode = ?
                     WHERE meeting_request_id = ?
                       AND parent_id = ?
                       AND meeting_status = 'pending'"
                );
                $upd->bind_param(
                    "isssssii",
                    $recipientId,
                    $subjectStore,
                    $reason,
                    $preferredDate,
                    $preferredTime,
                    $mode,
                    $editingId,
                    $parentId
                );
                $updatedOk = $upd->execute();
                $upd->close();
                if ($updatedOk) {
                    $check = $conn->prepare(
                        "SELECT meeting_request_id
                         FROM meeting_requests
                         WHERE meeting_request_id = ?
                           AND parent_id = ?
                           AND meeting_status = 'pending'
                         LIMIT 1"
                    );
                    $check->bind_param("ii", $editingId, $parentId);
                    $check->execute();
                    $stillPending = $check->get_result()->fetch_assoc();
                    $check->close();
                    if ($stillPending) {
                        header('Location: meetings.php?updated=1');
                        exit();
                    }
                }
                $flashError = 'This request is no longer pending and cannot be changed.';
            } else {
                $ins = $conn->prepare(
                    "INSERT INTO meeting_requests
                       (parent_id, student_id, recipient_user_id, subject, reason,
                        preferred_date, preferred_time, meeting_mode, meeting_status, requested_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())"
                );
                $ins->bind_param(
                    "iiisssss",
                    $parentId,
                    $studentId,
                    $recipientId,
                    $subjectStore,
                    $reason,
                    $preferredDate,
                    $preferredTime,
                    $mode
                );
                if ($ins->execute()) {
                    $ins->close();
                    header('Location: meetings.php?sent=1');
                    exit();
                }
                $flashError = 'Unable to send meeting request. Please try again.';
                $ins->close();
            }
        }
    } elseif (isset($_GET['edit'])) {
        $editingId = (int) $_GET['edit'];
        if ($editingId > 0) {
            $editStmt = $conn->prepare(
                "SELECT recipient_user_id, subject, reason, preferred_date,
                        preferred_time, meeting_mode
                 FROM meeting_requests
                 WHERE meeting_request_id = ?
                   AND parent_id = ?
                   AND meeting_status = 'pending'
                 LIMIT 1"
            );
            $editStmt->bind_param("ii", $editingId, $parentId);
            $editStmt->execute();
            $editResult = $editStmt->get_result();
            $editRow = $editResult ? $editResult->fetch_assoc() : null;
            $editStmt->close();

            if ($editRow) {
                $formValues = array(
                    'recipient_id' => (int) $editRow['recipient_user_id'],
                    'subject' => (string) $editRow['subject'],
                    'meeting_date' => (string) $editRow['preferred_date'],
                    'meeting_time' => meeting_time_input_value($editRow['preferred_time']),
                    'meeting_mode' => meeting_mode_to_form($editRow['meeting_mode']),
                    'reason' => (string) ($editRow['reason'] ?? ''),
                );

                if (!isset($allowedRecipientIds[$formValues['recipient_id']])) {
                    $missingId = $formValues['recipient_id'];
                    $missingStmt = $conn->prepare(
                        "SELECT u.user_id AS UserID, u.fullname AS Name, u.role AS Role
                         FROM user_accounts u
                         WHERE u.user_id = ?
                         LIMIT 1"
                    );
                    $missingStmt->bind_param("i", $missingId);
                    $missingStmt->execute();
                    $missingResult = $missingStmt->get_result();
                    $missingRow = $missingResult ? $missingResult->fetch_assoc() : null;
                    $missingStmt->close();
                    if ($missingRow) {
                        $contacts[] = array(
                            'user_id' => (int) $missingRow['UserID'],
                            'name' => $missingRow['Name'],
                            'subtitle' => $missingRow['Role'] === 'Admin' ? 'Admin' : 'Teacher',
                        );
                        $allowedRecipientIds[(int) $missingRow['UserID']] = true;
                    }
                }
            } else {
                $flashError = 'Only pending meeting requests can be edited.';
                $editingId = 0;
            }
        } else {
            $editingId = 0;
        }
    }

    if (isset($_GET['sent']) && (string) $_GET['sent'] === '1') {
        $flashSuccess = 'Your meeting request has been sent.';
    } elseif (isset($_GET['updated']) && (string) $_GET['updated'] === '1') {
        $flashSuccess = 'Your meeting request has been updated.';
    } elseif (isset($_GET['deleted']) && (string) $_GET['deleted'] === '1') {
        $flashSuccess = 'Your meeting request has been deleted.';
    }

    $meetStmt = $conn->prepare(
        "SELECT m.meeting_request_id AS MeetingRequestID, m.subject AS Subject,
                m.reason AS Reason, m.preferred_date AS PreferredDate,
                m.preferred_time AS PreferredTime,
                m.meeting_mode AS MeetingMode,
                CASE m.meeting_mode WHEN 'in_person' THEN 'In-Person' ELSE 'Online' END AS Mode,
                CASE m.meeting_status
                    WHEN 'confirmed' THEN 'Confirmed'
                    WHEN 'declined' THEN 'Declined'
                    ELSE 'Pending'
                END AS Status,
                m.requested_at AS RequestedAt, m.recipient_user_id AS RecipientID,
                ru.fullname AS RecipientName, ru.role AS RecipientRole
         FROM meeting_requests m
         INNER JOIN user_accounts ru ON ru.user_id = m.recipient_user_id
         WHERE m.parent_id = ?
         ORDER BY m.requested_at DESC, m.meeting_request_id DESC"
    );
    $meetStmt->bind_param("i", $parentId);
    $meetStmt->execute();
    $meetResult = $meetStmt->get_result();

    $today = date('Y-m-d');

    while ($row = $meetResult->fetch_assoc()) {
        $status = (string) $row['Status'];
        $mode = (string) $row['Mode'];
        $item = [
            'id' => (int) $row['MeetingRequestID'],
            'subject' => (string) $row['Subject'],
            'reason' => (string) $row['Reason'],
            'recipient_name' => (string) $row['RecipientName'],
            'requested_label' => meeting_format_date($row['RequestedAt']),
            'preferred_date' => (string) $row['PreferredDate'],
            'preferred_time' => (string) $row['PreferredTime'],
            'preferred_time_label' => meeting_format_time($row['PreferredTime']),
            'mode' => $mode,
            'mode_label' => meeting_mode_label($mode),
            'status' => $status,
            'status_class' => meeting_status_class($status),
            'can_modify' => $status === 'Pending',
            'day' => $row['PreferredDate'] ? date('d', strtotime($row['PreferredDate'])) : '',
            'month' => $row['PreferredDate'] ? date('M', strtotime($row['PreferredDate'])) : '',
        ];
        $meetings[] = $item;

        if ($status === 'Confirmed' && $row['PreferredDate'] >= $today) {
            $upcomingMeetings[] = $item;
        }
    }
    $meetStmt->close();

    usort($upcomingMeetings, function ($a, $b) {
        $dateCmp = strcmp($a['preferred_date'], $b['preferred_date']);
        if ($dateCmp !== 0) {
            return $dateCmp;
        }
        return strcmp($a['preferred_time'], $b['preferred_time']);
    });
}

$totalCount = count($meetings);
$confirmedCount = 0;
$pendingCount = 0;
foreach ($meetings as $m) {
    if ($m['status'] === 'Confirmed') {
        $confirmedCount++;
    } elseif ($m['status'] === 'Pending') {
        $pendingCount++;
    }
}

$canSubmit = $linkedStudent && $contacts;
$isEditing = $editingId > 0;
$pageTitle = 'LEARNFLOW';
$activeNav = 'meetings.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="meeting-page-header">


                <div>

                    <h1>
                        Request a Meeting
                    </h1>

                    <p>
                        <?php if ($linkedStudent): ?>
                            Arrange a discussion about
                            <?php echo htmlspecialchars($linkedStudent['StudentName'], ENT_QUOTES, 'UTF-8'); ?>
                            with a teacher or the administration office.
                        <?php else: ?>
                            No linked student found for this parent account.
                        <?php endif; ?>
                    </p>

                </div>


                <div class="meeting-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $totalCount; ?>
                        </strong>

                        <span>
                            Total Requests
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $confirmedCount; ?>
                        </strong>

                        <span>
                            Confirmed
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $pendingCount; ?>
                        </strong>

                        <span>
                            Pending
                        </span>

                    </div>


                </div>


            </div>


            <?php if ($flashError !== ''): ?>
                <p class="contact-flash contact-flash-error">
                    <?php echo htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>

            <?php if ($flashSuccess !== ''): ?>
                <p class="contact-flash contact-flash-success">
                    <?php echo htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>



            <!-- =================================================
                 CONTENT GRID
            ================================================== -->

            <div class="dashboard-grid">


                <!-- LEFT COLUMN -->

                <div>


                    <!-- REQUEST MEETING FORM -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                <?php echo $isEditing ? 'Edit Meeting Request' : 'New Meeting Request'; ?>
                            </h3>


                        </div>



                        <form
                            id="meetingForm"
                            method="post"
                            action="meetings.php"
                        >

                            <?php if ($isEditing): ?>
                                <input
                                    type="hidden"
                                    name="update_meeting"
                                    value="1"
                                >
                                <input
                                    type="hidden"
                                    name="meeting_request_id"
                                    value="<?php echo (int) $editingId; ?>"
                                >
                            <?php else: ?>
                                <input
                                    type="hidden"
                                    name="send_meeting"
                                    value="1"
                                >
                            <?php endif; ?>


                            <div class="profile-form-grid">


                                <!-- TEACHER -->

                                <div class="profile-form-group full-width">


                                    <label for="teacherSelect">
                                        Teacher / Department
                                    </label>


                                    <select
                                        id="teacherSelect"
                                        name="recipient_id"
                                        required
                                        <?php echo $canSubmit ? '' : 'disabled'; ?>
                                    >

                                        <?php if (!$contacts): ?>
                                            <option value="">
                                                No teachers or admins available
                                            </option>
                                        <?php else: ?>
                                            <?php foreach ($contacts as $contact): ?>
                                                <option
                                                    value="<?php echo (int) $contact['user_id']; ?>"
                                                    <?php echo (int) $formValues['recipient_id'] === (int) $contact['user_id'] ? 'selected' : ''; ?>
                                                >
                                                    <?php
                                                    echo htmlspecialchars(
                                                        $contact['name'] . ' — ' . $contact['subtitle'],
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    );
                                                    ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>

                                    </select>


                                </div>



                                <!-- SUBJECT -->

                                <div class="profile-form-group full-width">


                                    <label for="meetingSubject">
                                        Subject
                                    </label>


                                    <input
                                        type="text"
                                        id="meetingSubject"
                                        name="subject"
                                        placeholder="Enter a subject"
                                        maxlength="150"
                                        value="<?php echo htmlspecialchars($formValues['subject'], ENT_QUOTES, 'UTF-8'); ?>"
                                        required
                                        <?php echo $canSubmit ? '' : 'disabled'; ?>
                                    >


                                </div>



                                <!-- PREFERRED DATE -->

                                <div class="profile-form-group">


                                    <label for="meetingDate">
                                        Preferred Date
                                    </label>


                                    <input
                                        type="date"
                                        id="meetingDate"
                                        name="meeting_date"
                                        value="<?php echo htmlspecialchars($formValues['meeting_date'], ENT_QUOTES, 'UTF-8'); ?>"
                                        required
                                        <?php echo $canSubmit ? '' : 'disabled'; ?>
                                    >


                                </div>



                                <!-- PREFERRED TIME -->

                                <div class="profile-form-group">


                                    <label for="meetingTime">
                                        Preferred Time
                                    </label>


                                    <input
                                        type="time"
                                        id="meetingTime"
                                        name="meeting_time"
                                        value="<?php echo htmlspecialchars($formValues['meeting_time'], ENT_QUOTES, 'UTF-8'); ?>"
                                        required
                                        <?php echo $canSubmit ? '' : 'disabled'; ?>
                                    >


                                </div>



                                <!-- MODE -->

                                <div class="profile-form-group full-width">


                                    <label for="meetingMode">
                                        Meeting Mode
                                    </label>


                                    <select
                                        id="meetingMode"
                                        name="meeting_mode"
                                        required
                                        <?php echo $canSubmit ? '' : 'disabled'; ?>
                                    >

                                        <option
                                            value="online"
                                            <?php echo $formValues['meeting_mode'] === 'online' ? 'selected' : ''; ?>
                                        >
                                            Online (Video Call)
                                        </option>

                                        <option
                                            value="in-person"
                                            <?php echo $formValues['meeting_mode'] === 'in-person' ? 'selected' : ''; ?>
                                        >
                                            In-Person at the Institute
                                        </option>

                                    </select>


                                </div>



                                <!-- REASON -->

                                <div class="profile-form-group full-width">


                                    <label for="meetingReason">
                                        Reason for Meeting
                                    </label>


                                    <textarea
                                        id="meetingReason"
                                        name="reason"
                                        rows="4"
                                        placeholder="Briefly describe what you'd like to discuss..."
                                        required
                                        <?php echo $canSubmit ? '' : 'disabled'; ?>
                                    ><?php echo htmlspecialchars($formValues['reason'], ENT_QUOTES, 'UTF-8'); ?></textarea>


                                </div>


                            </div>



                            <div class="compose-form-actions">

                                <?php if ($isEditing): ?>
                                    <a
                                        href="meetings.php"
                                        class="profile-cancel-btn"
                                    >
                                        Cancel
                                    </a>
                                <?php endif; ?>

                                <button
                                    type="submit"
                                    class="profile-save-btn"
                                    <?php echo $canSubmit ? '' : 'disabled'; ?>
                                >

                                    <i class="fa-solid <?php echo $isEditing ? 'fa-check' : 'fa-handshake'; ?>"></i>

                                    <?php echo $isEditing ? 'Update Request' : 'Send Request'; ?>

                                </button>


                            </div>


                        </form>


                    </div>


                    <!-- MEETING REQUEST HISTORY -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                My Meeting Requests
                            </h3>


                        </div>


                        <?php if (!$meetings): ?>

                            <p class="contact-empty-state">
                                No meeting requests yet.
                            </p>

                        <?php else: ?>

                            <?php foreach ($meetings as $meeting): ?>

                                <div class="meeting-history-item<?php echo $isEditing && (int) $meeting['id'] === (int) $editingId ? ' is-editing' : ''; ?>">


                                    <div class="meeting-history-icon">

                                        <i class="fa-solid fa-handshake"></i>

                                    </div>


                                    <div class="meeting-history-info">

                                        <h4>
                                            <?php echo htmlspecialchars($meeting['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h4>

                                        <p>
                                            <?php echo htmlspecialchars($meeting['recipient_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            • Requested
                                            <?php echo htmlspecialchars($meeting['requested_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>

                                    </div>


                                    <div class="meeting-history-actions">

                                        <span class="status-badge <?php echo htmlspecialchars($meeting['status_class'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($meeting['status'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>

                                        <?php if (!empty($meeting['can_modify'])): ?>
                                            <div class="meeting-item-btns">
                                                <a
                                                    href="meetings.php?edit=<?php echo (int) $meeting['id']; ?>#meetingForm"
                                                    class="meeting-item-btn"
                                                    title="Edit request"
                                                >
                                                    <i class="fa-solid fa-pen"></i>
                                                </a>
                                                <form
                                                    class="meeting-delete-form"
                                                    method="post"
                                                    action="meetings.php"
                                                    onsubmit="return learnflowConfirmDelete('pending meeting request');"
                                                >
                                                    <input type="hidden" name="delete_meeting" value="1">
                                                    <input type="hidden" name="meeting_request_id" value="<?php echo (int) $meeting['id']; ?>">
                                                    <button
                                                        type="submit"
                                                        class="meeting-item-btn meeting-item-btn-danger"
                                                        title="Delete request"
                                                    >
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>

                                    </div>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>


                </div>



                <!-- RIGHT COLUMN -->

                <div>


                    <!-- UPCOMING MEETINGS -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Upcoming Meetings
                            </h3>


                        </div>


                        <?php if (!$upcomingMeetings): ?>

                            <p class="contact-empty-state">
                                No upcoming confirmed meetings.
                            </p>

                        <?php else: ?>

                            <?php foreach ($upcomingMeetings as $upcoming): ?>

                                <div class="upcoming-meeting-item">


                                    <div class="meeting-date-badge">

                                        <strong>
                                            <?php echo htmlspecialchars($upcoming['day'], ENT_QUOTES, 'UTF-8'); ?>
                                        </strong>

                                        <span>
                                            <?php echo htmlspecialchars($upcoming['month'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>

                                    </div>


                                    <div class="upcoming-meeting-info">

                                        <h4>
                                            <?php echo htmlspecialchars($upcoming['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h4>

                                        <p>

                                            <i class="fa-solid fa-user-tie"></i>

                                            <?php echo htmlspecialchars($upcoming['recipient_name'], ENT_QUOTES, 'UTF-8'); ?>

                                        </p>

                                        <p>

                                            <i class="fa-solid <?php echo $upcoming['mode'] === 'In-Person' ? 'fa-building' : 'fa-video'; ?>"></i>

                                            <?php echo htmlspecialchars($upcoming['mode_label'], ENT_QUOTES, 'UTF-8'); ?>
                                            •
                                            <?php echo htmlspecialchars($upcoming['preferred_time_label'], ENT_QUOTES, 'UTF-8'); ?>

                                        </p>

                                    </div>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>


                    <!-- QUICK ACTIONS -->

                    <div class="dashboard-card">


                        <div class="card-header">


                            <h3>
                                Quick Actions
                            </h3>


                        </div>



                        <div class="quick-actions">


                            <a
                                href="contact.php"
                                class="quick-action"
                            >

                                <i class="fa-solid fa-comments"></i>

                                Message Teacher

                            </a>


                            <a
                                href="progress.php"
                                class="quick-action"
                            >

                                <i class="fa-solid fa-chart-line"></i>

                                View Progress

                            </a>


                        </div>


                    </div>


                </div>


            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<?php require '../includes/layout_bottom.php'; ?>
