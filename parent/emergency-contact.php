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
$errorSection = '';

$ensureParent = $conn->prepare("INSERT IGNORE INTO parents (parent_id) VALUES (?)");
$ensureParent->bind_param("i", $parentId);
$ensureParent->execute();
$ensureParent->close();

$allowedRelationships = array('Father', 'Mother', 'Guardian');
$allowedBloodGroups = array('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-');

$parentStmt = $conn->prepare(
    "SELECT u.user_id, u.fullname, u.phone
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

$parentName = $parent['fullname'] ?? '';

$studentStmt = $conn->prepare(
    "SELECT s.student_id AS StudentID,
            s.registration_no AS RegistrationNo,
            su.fullname AS StudentName,
            ps.relationship_type AS RelationshipType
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

function emergency_option_selected($current, $option)
{
    return (string) $current === (string) $option ? 'selected' : '';
}

function emergency_load_row($conn, $studentId)
{
    $stmt = $conn->prepare(
        "SELECT primary_name AS PrimaryName, primary_relationship AS PrimaryRelationship,
                primary_phone AS PrimaryPhone, primary_alt_phone AS PrimaryAltPhone,
                secondary_name AS SecondaryName, secondary_relationship AS SecondaryRelationship,
                secondary_phone AS SecondaryPhone,
                blood_group AS BloodGroup, family_doctor_contact AS FamilyDoctorContact,
                allergies AS Allergies, medical_conditions AS MedicalConditions
         FROM student_emergency_contacts
         WHERE student_id = ?
         LIMIT 1"
    );
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

function emergency_section_has_primary($row)
{
    if (!$row) {
        return false;
    }
    return trim((string) ($row['PrimaryName'] ?? '')) !== ''
        || trim((string) ($row['PrimaryPhone'] ?? '')) !== '';
}

function emergency_section_has_secondary($row)
{
    if (!$row) {
        return false;
    }
    return trim((string) ($row['SecondaryName'] ?? '')) !== ''
        || trim((string) ($row['SecondaryRelationship'] ?? '')) !== ''
        || trim((string) ($row['SecondaryPhone'] ?? '')) !== '';
}

function emergency_section_has_medical($row)
{
    if (!$row) {
        return false;
    }
    return trim((string) ($row['BloodGroup'] ?? '')) !== ''
        || trim((string) ($row['FamilyDoctorContact'] ?? '')) !== ''
        || trim((string) ($row['Allergies'] ?? '')) !== ''
        || trim((string) ($row['MedicalConditions'] ?? '')) !== '';
}

function emergency_delete_row_if_empty($conn, $studentId)
{
    $row = emergency_load_row($conn, $studentId);
    if (
        !emergency_section_has_primary($row)
        && !emergency_section_has_secondary($row)
        && !emergency_section_has_medical($row)
    ) {
        $deleteStmt = $conn->prepare(
            "DELETE FROM student_emergency_contacts WHERE student_id = ?"
        );
        $deleteStmt->bind_param("i", $studentId);
        $deleteStmt->execute();
        $deleteStmt->close();
    }
}

$parentPhone = trim((string) ($parent['phone'] ?? ''));
$parentRelationship = trim((string) ($linkedStudent['RelationshipType'] ?? ''));
$parentInitials = parent_initials($parentName);
$studentName = $linkedStudent['StudentName'] ?? '';
$studentRegNo = $linkedStudent['RegistrationNo'] ?? '';
$studentId = $linkedStudent ? (int) $linkedStudent['StudentID'] : 0;

$form = array(
    'primaryName' => '',
    'primaryRelationship' => '',
    'primaryPhone' => '',
    'primaryAltPhone' => '',
    'secondaryName' => '',
    'secondaryRelationship' => '',
    'secondaryPhone' => '',
    'bloodGroup' => '',
    'familyDoctor' => '',
    'allergies' => '',
    'medicalConditions' => '',
);

if ($linkedStudent && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_primary'])) {
        $form['primaryName'] = trim($_POST['primaryName'] ?? '');
        $form['primaryRelationship'] = trim($_POST['primaryRelationship'] ?? '');
        $form['primaryPhone'] = trim($_POST['primaryPhone'] ?? '');
        $form['primaryAltPhone'] = trim($_POST['primaryAltPhone'] ?? '');

        if ($form['primaryName'] === '' || $form['primaryPhone'] === '') {
            $errorMessage = 'Primary contact name and phone number are required.';
            $errorSection = 'primary';
        } elseif (
            $form['primaryRelationship'] === ''
            || !in_array($form['primaryRelationship'], $allowedRelationships, true)
        ) {
            $errorMessage = 'Please select a valid primary relationship.';
            $errorSection = 'primary';
        } else {
            $saveStmt = $conn->prepare(
                "INSERT INTO student_emergency_contacts
                    (student_id, primary_name, primary_relationship, primary_phone, primary_alt_phone, updated_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    primary_name = VALUES(primary_name),
                    primary_relationship = VALUES(primary_relationship),
                    primary_phone = VALUES(primary_phone),
                    primary_alt_phone = VALUES(primary_alt_phone),
                    updated_at = NOW()"
            );
            $saveStmt->bind_param(
                "issss",
                $studentId,
                $form['primaryName'],
                $form['primaryRelationship'],
                $form['primaryPhone'],
                $form['primaryAltPhone']
            );
            if (!$saveStmt->execute()) {
                $errorMessage = 'Could not save primary emergency contact. Please try again.';
                $errorSection = 'primary';
                $saveStmt->close();
            } else {
                $saveStmt->close();
                $_SESSION['emergency_success'] = 'Primary emergency contact saved successfully.';
                header('Location: emergency-contact.php');
                exit();
            }
        }
    } elseif (isset($_POST['save_secondary'])) {
        $form['secondaryName'] = trim($_POST['secondaryName'] ?? '');
        $form['secondaryRelationship'] = trim($_POST['secondaryRelationship'] ?? '');
        $form['secondaryPhone'] = trim($_POST['secondaryPhone'] ?? '');

        if (
            $form['secondaryRelationship'] !== ''
            && !in_array($form['secondaryRelationship'], $allowedRelationships, true)
        ) {
            $errorMessage = 'Please select a valid secondary relationship.';
            $errorSection = 'secondary';
        } elseif (
            $form['secondaryName'] === ''
            && $form['secondaryRelationship'] === ''
            && $form['secondaryPhone'] === ''
        ) {
            $errorMessage = 'Enter at least one secondary contact detail.';
            $errorSection = 'secondary';
        } else {
            $saveStmt = $conn->prepare(
                "INSERT INTO student_emergency_contacts
                    (student_id, secondary_name, secondary_relationship, secondary_phone, updated_at)
                 VALUES (?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    secondary_name = VALUES(secondary_name),
                    secondary_relationship = VALUES(secondary_relationship),
                    secondary_phone = VALUES(secondary_phone),
                    updated_at = NOW()"
            );
            $saveStmt->bind_param(
                "isss",
                $studentId,
                $form['secondaryName'],
                $form['secondaryRelationship'],
                $form['secondaryPhone']
            );
            if (!$saveStmt->execute()) {
                $errorMessage = 'Could not save secondary emergency contact. Please try again.';
                $errorSection = 'secondary';
                $saveStmt->close();
            } else {
                $saveStmt->close();
                $_SESSION['emergency_success'] = 'Secondary emergency contact saved successfully.';
                header('Location: emergency-contact.php');
                exit();
            }
        }
    } elseif (isset($_POST['save_medical'])) {
        $form['bloodGroup'] = trim($_POST['bloodGroup'] ?? '');
        $form['familyDoctor'] = trim($_POST['familyDoctor'] ?? '');
        $form['allergies'] = trim($_POST['allergies'] ?? '');
        $form['medicalConditions'] = trim($_POST['medicalConditions'] ?? '');

        if (
            $form['bloodGroup'] !== ''
            && !in_array($form['bloodGroup'], $allowedBloodGroups, true)
        ) {
            $errorMessage = 'Invalid blood group selected.';
            $errorSection = 'medical';
        } elseif (
            $form['bloodGroup'] === ''
            && $form['familyDoctor'] === ''
            && $form['allergies'] === ''
            && $form['medicalConditions'] === ''
        ) {
            $errorMessage = 'Enter at least one medical detail.';
            $errorSection = 'medical';
        } else {
            $saveStmt = $conn->prepare(
                "INSERT INTO student_emergency_contacts
                    (student_id, blood_group, family_doctor_contact, allergies, medical_conditions, updated_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    blood_group = VALUES(blood_group),
                    family_doctor_contact = VALUES(family_doctor_contact),
                    allergies = VALUES(allergies),
                    medical_conditions = VALUES(medical_conditions),
                    updated_at = NOW()"
            );
            $saveStmt->bind_param(
                "issss",
                $studentId,
                $form['bloodGroup'],
                $form['familyDoctor'],
                $form['allergies'],
                $form['medicalConditions']
            );
            if (!$saveStmt->execute()) {
                $errorMessage = 'Could not save medical information. Please try again.';
                $errorSection = 'medical';
                $saveStmt->close();
            } else {
                $saveStmt->close();
                $_SESSION['emergency_success'] = 'Medical information saved successfully.';
                header('Location: emergency-contact.php');
                exit();
            }
        }
    } elseif (isset($_POST['delete_primary'])) {
        $clearStmt = $conn->prepare(
            "UPDATE student_emergency_contacts
             SET primary_name = NULL, primary_relationship = NULL,
                 primary_phone = NULL, primary_alt_phone = NULL, updated_at = NOW()
             WHERE student_id = ?"
        );
        $clearStmt->bind_param("i", $studentId);
        $clearStmt->execute();
        $clearStmt->close();
        emergency_delete_row_if_empty($conn, $studentId);
        $_SESSION['emergency_success'] = 'Primary emergency contact deleted.';
        header('Location: emergency-contact.php');
        exit();
    } elseif (isset($_POST['delete_secondary'])) {
        $clearStmt = $conn->prepare(
            "UPDATE student_emergency_contacts
             SET secondary_name = NULL, secondary_relationship = NULL,
                 secondary_phone = NULL, updated_at = NOW()
             WHERE student_id = ?"
        );
        $clearStmt->bind_param("i", $studentId);
        $clearStmt->execute();
        $clearStmt->close();
        emergency_delete_row_if_empty($conn, $studentId);
        $_SESSION['emergency_success'] = 'Secondary emergency contact deleted.';
        header('Location: emergency-contact.php');
        exit();
    } elseif (isset($_POST['delete_medical'])) {
        $clearStmt = $conn->prepare(
            "UPDATE student_emergency_contacts
             SET blood_group = NULL, family_doctor_contact = NULL,
                 allergies = NULL, medical_conditions = NULL, updated_at = NOW()
             WHERE student_id = ?"
        );
        $clearStmt->bind_param("i", $studentId);
        $clearStmt->execute();
        $clearStmt->close();
        emergency_delete_row_if_empty($conn, $studentId);
        $_SESSION['emergency_success'] = 'Medical information deleted.';
        header('Location: emergency-contact.php');
        exit();
    }
}

if (isset($_SESSION['emergency_success'])) {
    $successMessage = $_SESSION['emergency_success'];
    unset($_SESSION['emergency_success']);
}

$emergency = $linkedStudent ? emergency_load_row($conn, $studentId) : null;
$hasPrimary = emergency_section_has_primary($emergency);
$hasSecondary = emergency_section_has_secondary($emergency);
$hasMedical = emergency_section_has_medical($emergency);

if ($errorSection !== 'primary') {
    $storedPrimaryName = trim((string) ($emergency['PrimaryName'] ?? ''));
    $storedPrimaryPhone = trim((string) ($emergency['PrimaryPhone'] ?? ''));
    $useParentFallback = !$hasPrimary;

    if ($useParentFallback) {
        $form['primaryName'] = $parentName;
        $form['primaryRelationship'] = $parentRelationship;
        $form['primaryPhone'] = $parentPhone;
        $form['primaryAltPhone'] = '';
    } else {
        $form['primaryName'] = $storedPrimaryName;
        $form['primaryRelationship'] = trim((string) ($emergency['PrimaryRelationship'] ?? ''));
        $form['primaryPhone'] = $storedPrimaryPhone;
        $form['primaryAltPhone'] = trim((string) ($emergency['PrimaryAltPhone'] ?? ''));
    }
}

if ($errorSection !== 'secondary') {
    $form['secondaryName'] = trim((string) ($emergency['SecondaryName'] ?? ''));
    $form['secondaryRelationship'] = trim((string) ($emergency['SecondaryRelationship'] ?? ''));
    $form['secondaryPhone'] = trim((string) ($emergency['SecondaryPhone'] ?? ''));
}

if ($errorSection !== 'medical') {
    $form['bloodGroup'] = trim((string) ($emergency['BloodGroup'] ?? ''));
    $form['familyDoctor'] = trim((string) ($emergency['FamilyDoctorContact'] ?? ''));
    $form['allergies'] = (string) ($emergency['Allergies'] ?? '');
    $form['medicalConditions'] = (string) ($emergency['MedicalConditions'] ?? '');
}

$primaryOpen = !$hasPrimary || $errorSection === 'primary';
$secondaryOpen = !$hasSecondary || $errorSection === 'secondary';
$medicalOpen = !$hasMedical || $errorSection === 'medical';

$studentLine = 'No linked student found for this parent account.';
if ($linkedStudent) {
    $studentLine = 'For: ' . $studentName;
    if ($studentRegNo !== '') {
        $studentLine .= ' • Student ID: ' . $studentRegNo;
    }
}

$statusLabel = ($hasPrimary || $hasSecondary || $hasMedical) ? 'Information Up to Date' : 'Not set yet';
$pageTitle = 'LEARNFLOW';
$activeNav = 'emergency-contact.php';
require '../includes/layout_top.php';
?>



        <section class="dashboard-content">


            <?php if ($successMessage !== ''): ?>
                <div class="profile-alert profile-alert-success">
                    <?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>


            <?php if ($errorMessage !== ''): ?>
                <div class="profile-alert profile-alert-error">
                    <?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>


            <div class="profile-header-card">


                <div class="profile-main-info">


                    <div class="large-profile-avatar">

                        <i class="fa-solid fa-phone-volume"></i>

                    </div>


                    <div>


                        <h1>
                            Emergency Contact Information
                        </h1>


                        <p>
                            <?php echo htmlspecialchars($studentLine, ENT_QUOTES, 'UTF-8'); ?>
                        </p>


                        <?php if ($linkedStudent): ?>
                        <span class="profile-status">

                            <i class="fa-solid fa-circle"></i>

                            <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>

                        </span>
                        <?php endif; ?>


                    </div>


                </div>


            </div>


            <?php if (!$linkedStudent): ?>

                <p>
                    No linked student found for this parent account.
                </p>

            <?php else: ?>


            <form
                id="primaryForm"
                class="profile-card"
                method="POST"
                action="emergency-contact.php"
            >


                <div class="profile-card-header">


                    <div>


                        <h3>
                            Primary Emergency Contact
                        </h3>


                        <p>
                            The first person the institute will contact in an emergency.
                        </p>


                    </div>


                    <div class="emergency-section-actions">

                        <?php if ($hasPrimary): ?>
                            <button
                                type="submit"
                                name="delete_primary"
                                value="1"
                                class="profile-delete-btn"
                                formnovalidate
                                onclick="return learnflowConfirmDelete('primary emergency contact');"
                            >
                                <i class="fa-solid fa-trash"></i>
                                Delete
                            </button>
                            <?php if (!$primaryOpen): ?>
                            <button
                                type="button"
                                class="profile-edit-btn"
                                id="primaryEditButton"
                            >
                                <i class="fa-solid fa-pen"></i>
                                Edit
                            </button>
                            <?php endif; ?>
                        <?php else: ?>
                            <button
                                type="submit"
                                name="save_primary"
                                value="1"
                                class="profile-save-btn"
                            >
                                <i class="fa-solid fa-check"></i>
                                Save
                            </button>
                        <?php endif; ?>

                    </div>


                </div>



                <div class="profile-form-grid">


                    <div class="profile-form-group">

                        <label for="primaryName">Full Name</label>

                        <input
                            type="text"
                            id="primaryName"
                            name="primaryName"
                            value="<?php echo htmlspecialchars($form['primaryName'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                            <?php echo $primaryOpen ? '' : 'disabled'; ?>
                        >

                    </div>


                    <div class="profile-form-group">

                        <label for="primaryRelationship">Relationship to Student</label>

                        <select
                            id="primaryRelationship"
                            name="primaryRelationship"
                            required
                            <?php echo $primaryOpen ? '' : 'disabled'; ?>
                        >
                            <option value="" <?php echo emergency_option_selected($form['primaryRelationship'], ''); ?>>
                                Select relationship
                            </option>
                            <?php foreach ($allowedRelationships as $option): ?>
                                <option
                                    value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo emergency_option_selected($form['primaryRelationship'], $option); ?>
                                >
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    </div>


                    <div class="profile-form-group">

                        <label for="primaryPhone">Phone Number</label>

                        <input
                            type="tel"
                            id="primaryPhone"
                            name="primaryPhone"
                            value="<?php echo htmlspecialchars($form['primaryPhone'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                            <?php echo $primaryOpen ? '' : 'disabled'; ?>
                        >

                    </div>


                    <div class="profile-form-group">

                        <label for="primaryAltPhone">Alternate Phone Number</label>

                        <input
                            type="tel"
                            id="primaryAltPhone"
                            name="primaryAltPhone"
                            value="<?php echo htmlspecialchars($form['primaryAltPhone'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $primaryOpen ? '' : 'disabled'; ?>
                        >

                    </div>


                </div>


                <div
                    class="profile-form-actions<?php echo ($hasPrimary && $primaryOpen) ? ' show' : ''; ?>"
                    id="primaryActions"
                >

                    <button type="button" class="profile-cancel-btn" id="primaryCancelButton">
                        Cancel
                    </button>

                    <button type="submit" name="save_primary" value="1" class="profile-save-btn">
                        <i class="fa-solid fa-check"></i>
                        Save
                    </button>

                </div>


            </form>



            <form
                id="secondaryForm"
                class="profile-card"
                method="POST"
                action="emergency-contact.php"
            >


                <div class="profile-card-header">


                    <div>


                        <h3>
                            Secondary Emergency Contact
                        </h3>


                        <p>
                            Contacted if the primary contact cannot be reached.
                        </p>


                    </div>


                    <div class="emergency-section-actions">

                        <?php if ($hasSecondary): ?>
                            <button
                                type="submit"
                                name="delete_secondary"
                                value="1"
                                class="profile-delete-btn"
                                formnovalidate
                                onclick="return learnflowConfirmDelete('secondary emergency contact');"
                            >
                                <i class="fa-solid fa-trash"></i>
                                Delete
                            </button>
                            <?php if (!$secondaryOpen): ?>
                            <button
                                type="button"
                                class="profile-edit-btn"
                                id="secondaryEditButton"
                            >
                                <i class="fa-solid fa-pen"></i>
                                Edit
                            </button>
                            <?php endif; ?>
                        <?php else: ?>
                            <button
                                type="submit"
                                name="save_secondary"
                                value="1"
                                class="profile-save-btn"
                            >
                                <i class="fa-solid fa-check"></i>
                                Save
                            </button>
                        <?php endif; ?>

                    </div>


                </div>



                <div class="profile-form-grid">


                    <div class="profile-form-group">

                        <label for="secondaryName">Full Name</label>

                        <input
                            type="text"
                            id="secondaryName"
                            name="secondaryName"
                            value="<?php echo htmlspecialchars($form['secondaryName'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $secondaryOpen ? '' : 'disabled'; ?>
                        >

                    </div>


                    <div class="profile-form-group">

                        <label for="secondaryRelationship">Relationship to Student</label>

                        <select
                            id="secondaryRelationship"
                            name="secondaryRelationship"
                            <?php echo $secondaryOpen ? '' : 'disabled'; ?>
                        >
                            <option value="" <?php echo emergency_option_selected($form['secondaryRelationship'], ''); ?>>
                                Select relationship
                            </option>
                            <?php foreach ($allowedRelationships as $option): ?>
                                <option
                                    value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo emergency_option_selected($form['secondaryRelationship'], $option); ?>
                                >
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    </div>


                    <div class="profile-form-group full-width">

                        <label for="secondaryPhone">Phone Number</label>

                        <input
                            type="tel"
                            id="secondaryPhone"
                            name="secondaryPhone"
                            value="<?php echo htmlspecialchars($form['secondaryPhone'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $secondaryOpen ? '' : 'disabled'; ?>
                        >

                    </div>


                </div>


                <div
                    class="profile-form-actions<?php echo ($hasSecondary && $secondaryOpen) ? ' show' : ''; ?>"
                    id="secondaryActions"
                >

                    <button type="button" class="profile-cancel-btn" id="secondaryCancelButton">
                        Cancel
                    </button>

                    <button type="submit" name="save_secondary" value="1" class="profile-save-btn">
                        <i class="fa-solid fa-check"></i>
                        Save
                    </button>

                </div>


            </form>



            <form
                id="medicalForm"
                class="profile-card"
                method="POST"
                action="emergency-contact.php"
            >


                <div class="profile-card-header">


                    <div>


                        <h3>
                            Medical Information
                        </h3>


                        <p>
                            Important medical details to share with teachers in an emergency.
                        </p>


                    </div>


                    <div class="emergency-section-actions">

                        <?php if ($hasMedical): ?>
                            <button
                                type="submit"
                                name="delete_medical"
                                value="1"
                                class="profile-delete-btn"
                                formnovalidate
                                onclick="return learnflowConfirmDelete('medical information');"
                            >
                                <i class="fa-solid fa-trash"></i>
                                Delete
                            </button>
                            <?php if (!$medicalOpen): ?>
                            <button
                                type="button"
                                class="profile-edit-btn"
                                id="medicalEditButton"
                            >
                                <i class="fa-solid fa-pen"></i>
                                Edit
                            </button>
                            <?php endif; ?>
                        <?php else: ?>
                            <button
                                type="submit"
                                name="save_medical"
                                value="1"
                                class="profile-save-btn"
                            >
                                <i class="fa-solid fa-check"></i>
                                Save
                            </button>
                        <?php endif; ?>

                    </div>


                </div>



                <div class="profile-form-grid">


                    <div class="profile-form-group">

                        <label for="bloodGroup">Blood Group</label>

                        <select
                            id="bloodGroup"
                            name="bloodGroup"
                            <?php echo $medicalOpen ? '' : 'disabled'; ?>
                        >
                            <option value="" <?php echo emergency_option_selected($form['bloodGroup'], ''); ?>>
                                Select blood group
                            </option>
                            <?php foreach ($allowedBloodGroups as $option): ?>
                                <option
                                    value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo emergency_option_selected($form['bloodGroup'], $option); ?>
                                >
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    </div>


                    <div class="profile-form-group">

                        <label for="familyDoctor">Family Doctor / Clinic Contact</label>

                        <input
                            type="tel"
                            id="familyDoctor"
                            name="familyDoctor"
                            value="<?php echo htmlspecialchars($form['familyDoctor'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $medicalOpen ? '' : 'disabled'; ?>
                        >

                    </div>


                    <div class="profile-form-group full-width">

                        <label for="allergies">Known Allergies</label>

                        <textarea
                            id="allergies"
                            name="allergies"
                            rows="2"
                            <?php echo $medicalOpen ? '' : 'disabled'; ?>
                        ><?php echo htmlspecialchars($form['allergies'], ENT_QUOTES, 'UTF-8'); ?></textarea>

                    </div>


                    <div class="profile-form-group full-width">

                        <label for="medicalConditions">Medical Conditions / Notes</label>

                        <textarea
                            id="medicalConditions"
                            name="medicalConditions"
                            rows="3"
                            <?php echo $medicalOpen ? '' : 'disabled'; ?>
                        ><?php echo htmlspecialchars($form['medicalConditions'], ENT_QUOTES, 'UTF-8'); ?></textarea>

                    </div>


                </div>


                <div
                    class="profile-form-actions<?php echo ($hasMedical && $medicalOpen) ? ' show' : ''; ?>"
                    id="medicalActions"
                >

                    <button type="button" class="profile-cancel-btn" id="medicalCancelButton">
                        Cancel
                    </button>

                    <button type="submit" name="save_medical" value="1" class="profile-save-btn">
                        <i class="fa-solid fa-check"></i>
                        Save
                    </button>

                </div>


            </form>


            <?php endif; ?>


        </section>
<script src="../assets/js/parent.js"></script>
<script>


document.addEventListener("DOMContentLoaded", function () {

    function bindEmergencySection(prefix) {

        const form = document.getElementById(prefix + "Form");

        if (!form) {
            return;
        }

        const editButton = document.getElementById(prefix + "EditButton");
        const cancelButton = document.getElementById(prefix + "CancelButton");
        const formActions = document.getElementById(prefix + "Actions");
        const fields = form.querySelectorAll("input, select, textarea");

        if (editButton && formActions) {

            editButton.addEventListener("click", function () {

                fields.forEach(function (field) {
                    field.disabled = false;
                });

                formActions.classList.add("show");
                editButton.style.display = "none";

            });

        }

        if (cancelButton) {

            cancelButton.addEventListener("click", function () {
                window.location.href = "emergency-contact.php";
            });

        }

        form.addEventListener("submit", function () {

            fields.forEach(function (field) {
                field.disabled = false;
            });

        });

    }

    bindEmergencySection("primary");
    bindEmergencySection("secondary");
    bindEmergencySection("medical");

});


</script>
<?php require '../includes/layout_bottom.php'; ?>
