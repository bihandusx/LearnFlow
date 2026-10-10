-- =====================================================================
-- Additions needed for the Parent module
-- =====================================================================
-- The parent module (meetings.php, emergency-contact.php) needs two
-- tables that don't exist anywhere in learnflow_db.sql. Everything
-- else the parent module needs (attendance, assignments, exams,
-- payments, messages, announcements...) already exists in the base
-- schema; these two are genuinely new.
--
-- Run this AFTER learnflow_db.sql and patch_for_existing_forms.sql.
-- =====================================================================

CREATE TABLE meeting_requests (
    meeting_request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    recipient_user_id INT UNSIGNED NOT NULL,
    subject VARCHAR(150) NOT NULL,
    reason TEXT NULL,
    preferred_date DATE NOT NULL,
    preferred_time TIME NOT NULL,
    meeting_mode ENUM('online','in_person') NOT NULL DEFAULT 'online',
    meeting_status ENUM('pending','confirmed','declined') NOT NULL DEFAULT 'pending',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_meeting_parent FOREIGN KEY (parent_id) REFERENCES parents(parent_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_meeting_student FOREIGN KEY (student_id) REFERENCES students(student_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_meeting_recipient FOREIGN KEY (recipient_user_id) REFERENCES user_accounts(user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE student_emergency_contacts (
    student_id INT UNSIGNED PRIMARY KEY,
    primary_name VARCHAR(100) NULL,
    primary_relationship VARCHAR(50) NULL,
    primary_phone VARCHAR(20) NULL,
    primary_alt_phone VARCHAR(20) NULL,
    secondary_name VARCHAR(100) NULL,
    secondary_relationship VARCHAR(50) NULL,
    secondary_phone VARCHAR(20) NULL,
    blood_group VARCHAR(10) NULL,
    family_doctor_contact VARCHAR(20) NULL,
    allergies TEXT NULL,
    medical_conditions TEXT NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_emergency_student FOREIGN KEY (student_id) REFERENCES students(student_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
