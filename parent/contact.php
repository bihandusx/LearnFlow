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

function contact_format_date($datetime)
{
    $ts = strtotime((string) $datetime);
    return $ts ? date('d M Y', $ts) : '';
}

function contact_role_label($role)
{
    $role = trim((string) $role);
    if ($role === 'Admin') {
        return 'Admin';
    }
    if ($role === 'Teacher') {
        return 'Teacher';
    }
    return $role !== '' ? $role : 'Contact';
}

$parentInitials = parent_initials($parentName);

$contacts = [];
$allowedRecipientIds = [];
$messages = [];
$flashError = '';
$flashSuccess = '';
$selectedMessageId = isset($_GET['msg']) ? (int) $_GET['msg'] : 0;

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
                'role' => 'Teacher',
                'role_label' => 'Teacher',
                'subtitle' => trim((string) ($row['CourseName'] ?? 'Teacher')),
                'is_admin' => false,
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

    // All admins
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
                'role' => 'Admin',
                'role_label' => 'Admin',
                'subtitle' => 'Admin',
                'is_admin' => true,
            ];
            $allowedRecipientIds[$uid] = true;
        }
    }

    // Compose / send
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
        $recipientId = (int) ($_POST['recipient_id'] ?? 0);
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));

        if ($recipientId <= 0 || !isset($allowedRecipientIds[$recipientId])) {
            $flashError = 'Please select a valid teacher or admin.';
        } elseif ($subject === '' || $body === '') {
            $flashError = 'Subject and message are required.';
        } else {
            $subjectStore = substr($subject, 0, 150);
            $ins = $conn->prepare(
                "INSERT INTO messages
                   (sender_user_id, receiver_user_id, subject, content, sent_at, is_read)
                 VALUES (?, ?, ?, ?, NOW(), 0)"
            );
            $ins->bind_param("iiss", $parentId, $recipientId, $subjectStore, $body);
            if ($ins->execute()) {
                $newId = (int) $conn->insert_id;
                $ins->close();
                header('Location: contact.php?msg=' . $newId . '&sent=1');
                exit();
            }
            $flashError = 'Unable to send message. Please try again.';
            $ins->close();
        }
    }

    if (isset($_GET['sent']) && (string) $_GET['sent'] === '1') {
        $flashSuccess = 'Your message has been sent.';
    }

    // Root messages for this parent
    $msgStmt = $conn->prepare(
        "SELECT m.message_id AS MessageID, m.subject AS Subject, m.content AS Body,
                m.sent_at AS SentDate, m.receiver_user_id AS RecipientID,
                ru.fullname AS RecipientName, ru.role AS RecipientRole,
                (SELECT r.message_id FROM messages r
                  WHERE r.sender_user_id = m.receiver_user_id
                    AND r.receiver_user_id = m.sender_user_id
                    AND r.sent_at >= m.sent_at
                    AND r.message_id <> m.message_id
                  ORDER BY r.sent_at ASC
                  LIMIT 1) AS ReplyMessageID
         FROM messages m
         INNER JOIN user_accounts ru ON ru.user_id = m.receiver_user_id
         WHERE m.sender_user_id = ?
         ORDER BY m.sent_at DESC, m.message_id DESC"
    );
    $msgStmt->bind_param("i", $parentId);
    $msgStmt->execute();
    $msgResult = $msgStmt->get_result();

    while ($row = $msgResult->fetch_assoc()) {
        $isReplied = !empty($row['ReplyMessageID']);
        $messages[] = [
            'message_id' => (int) $row['MessageID'],
            'subject' => (string) $row['Subject'],
            'body' => (string) $row['Body'],
            'sent_date' => $row['SentDate'],
            'sent_label' => contact_format_date($row['SentDate']),
            'recipient_id' => (int) $row['RecipientID'],
            'recipient_name' => (string) $row['RecipientName'],
            'recipient_role' => contact_role_label($row['RecipientRole']),
            'is_replied' => $isReplied,
            'status_label' => $isReplied ? 'Replied' : 'Sent',
            'status_class' => $isReplied ? 'status-completed' : 'status-submitted',
        ];
    }
    $msgStmt->close();
}

$contactCount = count($contacts);
$messagesSent = count($messages);
$repliedCount = 0;
foreach ($messages as $m) {
    if ($m['is_replied']) {
        $repliedCount++;
    }
}

$selectedMessage = null;
if ($messages) {
    if ($selectedMessageId > 0) {
        foreach ($messages as $m) {
            if ($m['message_id'] === $selectedMessageId) {
                $selectedMessage = $m;
                break;
            }
        }
    }
    if ($selectedMessage === null) {
        $selectedMessage = $messages[0];
        $selectedMessageId = $selectedMessage['message_id'];
    }
}
$pageTitle = 'LEARNFLOW';
$activeNav = 'contact.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PAGE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADER -->

            <div class="contact-page-header">


                <div>

                    <h1>
                        Contact Teachers & Admins
                    </h1>

                    <p>
                        <?php if ($linkedStudent): ?>
                            Send a message about
                            <?php echo htmlspecialchars($linkedStudent['StudentName'], ENT_QUOTES, 'UTF-8'); ?>
                            to a teacher or the administration office.
                        <?php else: ?>
                            No linked student found for this parent account.
                        <?php endif; ?>
                    </p>

                </div>


                <div class="contact-summary">


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $contactCount; ?>
                        </strong>

                        <span>
                            Contacts
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $messagesSent; ?>
                        </strong>

                        <span>
                            Messages Sent
                        </span>

                    </div>


                    <div class="summary-item">

                        <strong>
                            <?php echo (int) $repliedCount; ?>
                        </strong>

                        <span>
                            Replied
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
                 Row 1: Compose | Teachers & Admins
                 Row 2: Message History | Message Details
            ================================================== -->

            <div class="dashboard-grid contact-page-grid">


                <!-- COMPOSE MESSAGE -->

                <div
                    class="dashboard-card"
                    id="composeCard"
                >


                    <div class="card-header">


                        <h3>
                            Compose Message
                        </h3>


                    </div>



                    <form
                        id="contactForm"
                        method="post"
                        action="contact.php"
                    >

                        <input
                            type="hidden"
                            name="send_message"
                            value="1"
                        >


                        <div class="profile-form-grid">


                            <!-- RECIPIENT -->

                            <div class="profile-form-group full-width">


                                <label for="recipientSelect">
                                    To
                                </label>


                                <select
                                    id="recipientSelect"
                                    name="recipient_id"
                                    required
                                    <?php echo $linkedStudent && $contacts ? '' : 'disabled'; ?>
                                >

                                    <?php if (!$contacts): ?>
                                        <option value="">
                                            No contacts available
                                        </option>
                                    <?php else: ?>
                                        <?php foreach ($contacts as $contact): ?>
                                            <option value="<?php echo (int) $contact['user_id']; ?>">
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


                                <label for="messageSubject">
                                    Subject
                                </label>


                                <input
                                    type="text"
                                    id="messageSubject"
                                    name="subject"
                                    placeholder="Enter a subject"
                                    maxlength="150"
                                    required
                                    <?php echo $linkedStudent && $contacts ? '' : 'disabled'; ?>
                                >


                            </div>



                            <!-- MESSAGE -->

                            <div class="profile-form-group full-width">


                                <label for="messageBody">
                                    Message
                                </label>


                                <textarea
                                    id="messageBody"
                                    name="body"
                                    rows="5"
                                    placeholder="Type your message here..."
                                    required
                                    <?php echo $linkedStudent && $contacts ? '' : 'disabled'; ?>
                                ></textarea>


                            </div>


                        </div>



                        <div class="compose-form-actions">


                            <button
                                type="submit"
                                class="profile-save-btn"
                                <?php echo $linkedStudent && $contacts ? '' : 'disabled'; ?>
                            >

                                <i class="fa-solid fa-paper-plane"></i>

                                Send Message

                            </button>


                        </div>


                    </form>


                </div>



                <!-- CONTACT DIRECTORY -->

                <div class="dashboard-card">


                    <div class="card-header">


                        <h3>
                            Teachers & Admins
                        </h3>


                    </div>



                    <div class="contact-directory-list">


                        <?php if (!$contacts): ?>

                            <p class="contact-empty-state">
                                <?php echo $linkedStudent
                                    ? 'No teachers or admins available yet.'
                                    : 'Link a student to see contacts.'; ?>
                            </p>

                        <?php else: ?>

                            <?php foreach ($contacts as $contact): ?>

                                <div class="contact-list-item">


                                    <div class="contact-avatar<?php echo $contact['is_admin'] ? ' admin-avatar' : ''; ?>">
                                        <?php echo htmlspecialchars(parent_initials($contact['name']), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>


                                    <div class="contact-info">

                                        <h4>
                                            <?php echo htmlspecialchars($contact['name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h4>

                                        <p>
                                            <?php echo htmlspecialchars($contact['subtitle'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>

                                    </div>


                                    <button
                                        type="button"
                                        class="message-btn"
                                        data-recipient="<?php echo (int) $contact['user_id']; ?>"
                                    >

                                        Message

                                    </button>


                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>


                    </div>


                </div>



                <!-- MESSAGE HISTORY -->

                <div class="dashboard-card">


                    <div class="card-header">


                        <h3>
                            Message History
                        </h3>


                    </div>


                    <?php if (!$messages): ?>

                        <p class="contact-empty-state">
                            No messages sent yet.
                        </p>

                    <?php else: ?>

                        <?php foreach ($messages as $msg): ?>

                            <a
                                href="contact.php?msg=<?php echo (int) $msg['message_id']; ?>"
                                class="message-history-item<?php echo $selectedMessageId === $msg['message_id'] ? ' is-selected' : ''; ?>"
                            >


                                <div class="message-history-icon">

                                    <i class="fa-solid fa-envelope"></i>

                                </div>


                                <div class="message-history-info">

                                    <h4>
                                        <?php echo htmlspecialchars($msg['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                    </h4>

                                    <p>
                                        To:
                                        <?php echo htmlspecialchars($msg['recipient_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        •
                                        <?php echo htmlspecialchars($msg['sent_label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>

                                </div>


                                <span class="status-badge <?php echo htmlspecialchars($msg['status_class'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($msg['status_label'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>


                            </a>

                        <?php endforeach; ?>

                    <?php endif; ?>


                </div>



                <!-- MESSAGE DETAILS -->

                <div
                    class="dashboard-card"
                    id="messageDetailCard"
                >


                    <div class="card-header">


                        <h3>
                            Message Details
                        </h3>


                    </div>


                    <?php if (!$selectedMessage): ?>

                        <p class="contact-empty-state">
                            Select a message from history to view details.
                        </p>

                    <?php else: ?>

                        <div class="message-detail-meta">

                            <div class="message-detail-row">
                                <span class="message-detail-label">Subject</span>
                                <span class="message-detail-value">
                                    <?php echo htmlspecialchars($selectedMessage['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="message-detail-row">
                                <span class="message-detail-label">To</span>
                                <span class="message-detail-value">
                                    <?php
                                    echo htmlspecialchars(
                                        $selectedMessage['recipient_name'] . ' (' . $selectedMessage['recipient_role'] . ')',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                    ?>
                                </span>
                            </div>

                            <div class="message-detail-row">
                                <span class="message-detail-label">Sent</span>
                                <span class="message-detail-value">
                                    <?php echo htmlspecialchars($selectedMessage['sent_label'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <div class="message-detail-row">
                                <span class="message-detail-label">Status</span>
                                <span class="message-detail-value">
                                    <span class="status-badge <?php echo htmlspecialchars($selectedMessage['status_class'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($selectedMessage['status_label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <span class="message-detail-status-date">
                                        •
                                        <?php echo htmlspecialchars($selectedMessage['sent_label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </span>
                            </div>

                        </div>

                        <div class="message-detail-body">

                            <span class="message-detail-label">Message</span>

                            <p>
                                <?php echo nl2br(htmlspecialchars($selectedMessage['body'], ENT_QUOTES, 'UTF-8')); ?>
                            </p>

                        </div>

                    <?php endif; ?>


                </div>


            </div>


        </section>
<script src="../assets/js/parent.js"></script>
<script>


document.addEventListener(
    "DOMContentLoaded",
    function () {


        const recipientSelect =
            document.getElementById("recipientSelect");


        const composeCard =
            document.getElementById("composeCard");


        const messageButtons =
            document.querySelectorAll(".message-btn");



        /* -------------------------
           MESSAGE A CONTACT
        ------------------------- */

        messageButtons.forEach(
            function (button) {


                button.addEventListener(
                    "click",
                    function () {


                        const recipient =
                            button.getAttribute("data-recipient");


                        if (!recipientSelect || recipientSelect.disabled) {
                            return;
                        }


                        recipientSelect.value = recipient;


                        composeCard.scrollIntoView(
                            {
                                behavior: "smooth"
                            }
                        );


                        document
                            .getElementById("messageSubject")
                            .focus();


                    }
                );


            }
        );


    }
);


</script>
<?php require '../includes/layout_bottom.php'; ?>
