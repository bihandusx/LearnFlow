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
$successMessage = '';
$errorMessage = '';

$ensureParent = $conn->prepare("INSERT IGNORE INTO parents (parent_id) VALUES (?)");
$ensureParent->bind_param("i", $parentId);
$ensureParent->execute();
$ensureParent->close();

$allowedRelationships = array('Father', 'Mother', 'Guardian');

if (isset($_POST['link_student'])) {
    $registrationNo = strtoupper(trim($_POST['registration_no'] ?? ''));

    $existingLinkStmt = $conn->prepare(
        "SELECT student_id AS StudentID FROM parent_student WHERE parent_id = ? LIMIT 1"
    );
    $existingLinkStmt->bind_param("i", $parentId);
    $existingLinkStmt->execute();
    $existingLinkResult = $existingLinkStmt->get_result();
    $existingLink = $existingLinkResult ? $existingLinkResult->fetch_assoc() : null;
    $existingLinkStmt->close();

    if ($existingLink) {
        $errorMessage = "A student is already linked to your account.";
    } elseif ($registrationNo === '') {
        $errorMessage = "Please enter a student ID.";
    } else {
        $studentLookup = $conn->prepare(
            "SELECT s.student_id AS StudentID
             FROM students s
             INNER JOIN user_accounts u ON u.user_id = s.student_id
             WHERE s.registration_no = ? AND u.role = 'Student'
             LIMIT 1"
        );
        $studentLookup->bind_param("s", $registrationNo);
        $studentLookup->execute();
        $studentLookupResult = $studentLookup->get_result();
        $studentRow = $studentLookupResult ? $studentLookupResult->fetch_assoc() : null;
        $studentLookup->close();

        if (!$studentRow) {
            $errorMessage = "No student found with that ID.";
        } else {
            $studentIdToLink = (int) $studentRow['StudentID'];

            $alreadyLinkedStmt = $conn->prepare(
                "SELECT parent_id AS ParentID FROM parent_student WHERE student_id = ? LIMIT 1"
            );
            $alreadyLinkedStmt->bind_param("i", $studentIdToLink);
            $alreadyLinkedStmt->execute();
            $alreadyLinkedResult = $alreadyLinkedStmt->get_result();
            $alreadyLinked = $alreadyLinkedResult ? $alreadyLinkedResult->fetch_assoc() : null;
            $alreadyLinkedStmt->close();

            if ($alreadyLinked) {
                $errorMessage = "This student is already linked to a parent.";
            } else {
                $insertLink = $conn->prepare(
                    "INSERT INTO parent_student (parent_id, student_id, relationship_type)
                     VALUES (?, ?, 'Guardian')"
                );
                $insertLink->bind_param("ii", $parentId, $studentIdToLink);

                if ($insertLink->execute()) {
                    $insertLink->close();
                    $_SESSION['profile_success'] = "Student linked successfully.";
                    header("Location: profile.php");
                    exit();
                }

                $insertLink->close();
                $errorMessage = "Could not link student. Please try again.";
            }
        }
    }
}

if (isset($_POST['save_profile'])) {
    $fullName = trim($_POST['fullName'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $relationship = trim($_POST['relationship'] ?? '');

    if ($fullName === '' || $email === '') {
        $errorMessage = "Full name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = "Please enter a valid email address.";
    } elseif ($relationship !== '' && !in_array($relationship, $allowedRelationships, true)) {
        $errorMessage = "Invalid relationship selected.";
    } else {
        $emailCheck = $conn->prepare(
            "SELECT user_id FROM user_accounts WHERE email = ? AND user_id <> ?"
        );
        $emailCheck->bind_param("si", $email, $parentId);
        $emailCheck->execute();
        $emailResult = $emailCheck->get_result();

        if ($emailResult && $emailResult->num_rows > 0) {
            $errorMessage = "That email is already in use by another account.";
            $emailCheck->close();
        } else {
            $emailCheck->close();

            $updateUser = $conn->prepare(
                "UPDATE user_accounts
                 SET fullname = ?, email = ?, phone = ?, address = ?
                 WHERE user_id = ? AND role = 'Parent'"
            );
            $updateUser->bind_param(
                "ssssi",
                $fullName,
                $email,
                $phone,
                $address,
                $parentId
            );

            $userOk = $updateUser->execute();
            $updateUser->close();

            if (!$userOk) {
                $errorMessage = "Could not save profile changes. Please try again.";
            } else {
                $linkStmt = $conn->prepare(
                    "SELECT student_id AS StudentID
                     FROM parent_student
                     WHERE parent_id = ?
                     LIMIT 1"
                );
                $linkStmt->bind_param("i", $parentId);
                $linkStmt->execute();
                $linkResult = $linkStmt->get_result();
                $linkRow = $linkResult ? $linkResult->fetch_assoc() : null;
                $linkStmt->close();

                if ($linkRow && $relationship !== '') {
                    $studentId = (int) $linkRow['StudentID'];
                    $updateRel = $conn->prepare(
                        "UPDATE parent_student
                         SET relationship_type = ?
                         WHERE parent_id = ? AND student_id = ?"
                    );
                    $updateRel->bind_param("sii", $relationship, $parentId, $studentId);
                    $updateRel->execute();
                    $updateRel->close();
                }

                $_SESSION['name'] = $fullName;
                $_SESSION['profile_success'] = "Profile changes saved successfully.";
                header("Location: profile.php");
                exit();
            }
        }
    }
}

if (isset($_SESSION['profile_success'])) {
    $successMessage = $_SESSION['profile_success'];
    unset($_SESSION['profile_success']);
}

$parentStmt = $conn->prepare(
    "SELECT u.user_id, u.fullname, u.email AS Email, u.phone AS Phone,
            u.address AS Address, u.status AS Status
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

$studentStmt = $conn->prepare(
    "SELECT ps.student_id AS StudentID,
            ps.relationship_type AS RelationshipType,
            s.registration_no AS RegistrationNo,
            su.fullname AS StudentName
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

$program = '';
$stream = '';

if ($linkedStudent) {
    $linkedStudentId = (int) $linkedStudent['StudentID'];
    $courseStmt = $conn->prepare(
        "SELECT c.course_name AS CourseName, sub.subject_name AS Stream
         FROM enrollments e
         INNER JOIN batches b ON b.batch_id = e.batch_id
         INNER JOIN courses c ON c.course_id = b.course_id
         LEFT JOIN subjects sub ON sub.subject_id = c.subject_id
         WHERE e.student_id = ?
         ORDER BY e.enrollment_id
         LIMIT 1"
    );
    $courseStmt->bind_param("i", $linkedStudentId);
    $courseStmt->execute();
    $courseResult = $courseStmt->get_result();
    $courseRow = $courseResult ? $courseResult->fetch_assoc() : null;
    $courseStmt->close();

    if ($courseRow) {
        $program = (string) ($courseRow['CourseName'] ?? '');
        $stream = (string) ($courseRow['Stream'] ?? '');
    }
}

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

$parentName = $parent['fullname'] ?? '';
$parentEmail = $parent['Email'] ?? '';
$parentPhone = $parent['Phone'] ?? '';
$parentAddress = $parent['Address'] ?? '';
$parentNic = '';
$parentStatus = trim((string) ($parent['Status'] ?? ''));
$statusLabel = $parentStatus !== '' ? ucfirst($parentStatus) : 'Active';
$relationship = ($linkedStudent ?? [])['RelationshipType'] ?? '';
$studentName = ($linkedStudent ?? [])['StudentName'] ?? '';
$studentRegNo = ($linkedStudent ?? [])['RegistrationNo'] ?? '';
$initials = parent_initials($parentName);

if ($errorMessage !== '' && isset($_POST['save_profile'])) {
    $parentEmail = trim($_POST['email'] ?? $parentEmail);
    $parentPhone = trim($_POST['phone'] ?? $parentPhone);
    $parentAddress = trim($_POST['address'] ?? $parentAddress);
    $parentNic = trim($_POST['nic'] ?? $parentNic);
    $relationship = trim($_POST['relationship'] ?? $relationship);
    $initials = parent_initials($parentName);
}
$pageTitle = 'LEARNFLOW';
$activeNav = 'profile.php';
require '../includes/layout_top.php';
?>




        <!-- =================================================
             PROFILE CONTENT
        ================================================== -->

        <section class="dashboard-content">


            <?php if ($successMessage !== ''): ?>
                <div class="profile-alert profile-alert-success">
                    <?php echo htmlspecialchars($successMessage); ?>
                </div>
            <?php endif; ?>


            <?php if ($errorMessage !== ''): ?>
                <div class="profile-alert profile-alert-error">
                    <?php echo htmlspecialchars($errorMessage); ?>
                </div>
            <?php endif; ?>


            <!-- PROFILE HEADER -->

            <div class="profile-header-card">


                <div class="profile-main-info">


                    <div class="large-profile-avatar">

                        <?php echo htmlspecialchars($initials); ?>

                    </div>


                    <div>


                        <h1>
                            <?php echo htmlspecialchars($parentName); ?>
                        </h1>


                        <p>
                            Parent ID: <?php echo (int) $parentId; ?>
                        </p>


                        <span class="profile-status">

                            <i class="fa-solid fa-circle"></i>

                            <?php echo htmlspecialchars($statusLabel); ?>

                        </span>


                    </div>


                </div>


                <button
                    type="button"
                    class="profile-edit-btn"
                    id="editProfileButton"
                >

                    <i class="fa-solid fa-pen"></i>

                    Edit Profile

                </button>


            </div>



            <!-- PERSONAL INFORMATION -->

            <div class="profile-card">


                <div class="profile-card-header">


                    <div>


                        <h3>
                            Personal Information
                        </h3>


                        <p>
                            Your basic personal details and contact information.
                        </p>


                    </div>


                </div>



                <form
                    id="profileForm"
                    method="POST"
                    action="profile.php"
                >


                    <div class="profile-form-grid">


                        <!-- Full Name -->

                        <div class="profile-form-group">


                            <label for="fullName">
                                Full Name
                            </label>


                            <input
                                type="text"
                                id="fullName"
                                name="fullName"
                                value="<?php echo htmlspecialchars($parentName); ?>"
                                required
                                disabled
                            >


                        </div>



                        <!-- Parent ID -->

                        <div class="profile-form-group">


                            <label for="parentId">
                                Parent ID
                            </label>


                            <input
                                type="text"
                                id="parentId"
                                value="<?php echo (int) $parentId; ?>"
                                disabled
                            >


                        </div>



                        <!-- Email -->

                        <div class="profile-form-group">


                            <label for="email">
                                Email Address
                            </label>


                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="<?php echo htmlspecialchars($parentEmail); ?>"
                                required
                                disabled
                            >


                        </div>



                        <!-- Phone -->

                        <div class="profile-form-group">


                            <label for="phone">
                                Phone Number
                            </label>


                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                value="<?php echo htmlspecialchars($parentPhone); ?>"
                                disabled
                            >


                        </div>



                        <!-- Relationship to Student -->

                        <div class="profile-form-group">


                            <label for="relationship">
                                Relationship to Student
                            </label>


                            <select
                                id="relationship"
                                name="relationship"
                                disabled
                            >

                                <option value="" <?php echo $relationship === '' ? 'selected' : ''; ?>>
                                    Select relationship
                                </option>

                                <?php foreach ($allowedRelationships as $option): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($option); ?>"
                                        <?php echo $relationship === $option ? 'selected' : ''; ?>
                                    >
                                        <?php echo htmlspecialchars($option); ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>


                        </div>



                        <!-- NIC Number -->

                        <div class="profile-form-group">


                            <label for="nic">
                                NIC Number
                            </label>


                            <input
                                type="text"
                                id="nic"
                                name="nic"
                                value="<?php echo htmlspecialchars($parentNic); ?>"
                                disabled
                            >


                        </div>



                        <!-- Address -->

                        <div class="profile-form-group full-width">


                            <label for="address">
                                Address
                            </label>


                            <textarea
                                id="address"
                                name="address"
                                rows="3"
                                disabled
                            ><?php echo htmlspecialchars($parentAddress); ?></textarea>


                        </div>


                    </div>



                    <!-- FORM ACTIONS -->

                    <div
                        class="profile-form-actions"
                        id="profileFormActions"
                    >


                        <button
                            type="button"
                            class="profile-cancel-btn"
                            id="cancelEditButton"
                        >

                            Cancel

                        </button>


                        <button
                            type="submit"
                            name="save_profile"
                            value="1"
                            class="profile-save-btn"
                        >

                            <i class="fa-solid fa-check"></i>

                            Save Changes

                        </button>


                    </div>


                </form>


            </div>



            <!-- LINKED STUDENT / LINK YOUR STUDENT -->

            <div class="profile-card">


                <div class="profile-card-header">


                    <div>


                        <?php if ($linkedStudent): ?>

                            <h3>
                                Linked Student Information
                            </h3>


                            <p>
                                Details of the student linked to your parent account.
                            </p>

                        <?php else: ?>

                            <h3>
                                Link your student
                            </h3>


                            <p>
                                Enter the student ID (for example STU1234) to link your child.
                            </p>

                        <?php endif; ?>


                    </div>


                </div>


                <?php if ($linkedStudent): ?>

                    <div class="academic-info-grid">


                        <div class="academic-info-item">


                            <span class="academic-label">
                                Student Name
                            </span>


                            <strong>
                                <?php echo htmlspecialchars($studentName); ?>
                            </strong>


                        </div>



                        <div class="academic-info-item">


                            <span class="academic-label">
                                Student ID
                            </span>


                            <strong>
                                <?php echo htmlspecialchars($studentRegNo); ?>
                            </strong>


                        </div>



                        <div class="academic-info-item">


                            <span class="academic-label">
                                Program
                            </span>


                            <strong>
                                <?php echo htmlspecialchars($program); ?>
                            </strong>


                        </div>



                        <div class="academic-info-item">


                            <span class="academic-label">
                                Stream
                            </span>


                            <strong>
                                <?php echo htmlspecialchars($stream); ?>
                            </strong>


                        </div>


                    </div>

                <?php else: ?>

                    <form method="POST" action="">

                        <div class="profile-form-grid">

                            <div class="profile-form-group">

                                <label for="registration_no">
                                    Student ID
                                </label>

                                <input
                                    type="text"
                                    id="registration_no"
                                    name="registration_no"
                                    placeholder="STU1234"
                                    value="<?php echo isset($_POST['link_student']) ? htmlspecialchars(strtoupper(trim($_POST['registration_no'] ?? ''))) : ''; ?>"
                                    required
                                >

                            </div>

                        </div>

                        <div class="profile-form-actions" style="display: flex;">

                            <button
                                type="submit"
                                name="link_student"
                                value="1"
                                class="profile-save-btn"
                            >

                                <i class="fa-solid fa-link"></i>

                                Link Student

                            </button>

                        </div>

                    </form>

                <?php endif; ?>


            </div>



        </section>
<script src="../assets/js/parent.js"></script>
<script>


document.addEventListener(
    "DOMContentLoaded",
    function () {


        const editButton =
            document.getElementById("editProfileButton");


        const cancelButton =
            document.getElementById("cancelEditButton");


        const formActions =
            document.getElementById("profileFormActions");


        const profileForm =
            document.getElementById("profileForm");


        const editableFields =
            document.querySelectorAll(
                "#profileForm input, #profileForm select, #profileForm textarea"
            );


        const namedFields =
            profileForm.querySelectorAll(
                "input[name], select[name], textarea[name]"
            );


        const originalValues = {};


        namedFields.forEach(
            function (field) {

                originalValues[field.name] = field.value;

            }
        );


        function profileHasChanges() {

            for (let i = 0; i < namedFields.length; i++) {

                const field = namedFields[i];

                if (field.value !== originalValues[field.name]) {

                    return true;

                }

            }

            return false;

        }


        /* -------------------------
           EDIT PROFILE
        ------------------------- */

        editButton.addEventListener(
            "click",
            function () {


                editableFields.forEach(
                    function (field) {

                        /*
                         Parent ID is not editable
                         because it identifies the account.
                        */

                        if (field.id !== "parentId") {

                            field.disabled = false;

                        }

                    }
                );


                formActions.classList.add("show");


                editButton.style.display = "none";


            }
        );



        /* -------------------------
           CANCEL EDIT
        ------------------------- */

        cancelButton.addEventListener(
            "click",
            function () {

                window.location.href = "profile.php";

            }
        );



        /* -------------------------
           SAVE PROFILE
        ------------------------- */

        profileForm.addEventListener(
            "submit",
            function (event) {

                if (!profileHasChanges()) {

                    event.preventDefault();

                    editableFields.forEach(
                        function (field) {

                            field.disabled = true;

                        }
                    );

                    formActions.classList.remove("show");

                    editButton.style.display = "inline-flex";

                    return;

                }

                editableFields.forEach(
                    function (field) {

                        if (field.id !== "parentId") {

                            field.disabled = false;

                        }

                    }
                );

            }
        );


    }
);


</script>
<?php require '../includes/layout_bottom.php'; ?>
