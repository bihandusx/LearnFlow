-- =====================================================================
-- LEARNFLOW MIGRATION 001 - REALISTIC INSTITUTE SCOPE
-- =====================================================================
-- Use this file ONLY to upgrade a database that was created from the
-- old learnflow_db.sql + patch_for_existing_forms.sql +
-- parent_module_additions.sql. Fresh installs do not need it: the same
-- changes are already included at the end of database/learnflow_db.sql.
--
-- Run once:  mysql -u root -p learnflow_db < database/migrations/001_realistic_scope.sql
-- =====================================================================

USE learnflow_db;
SET NAMES utf8mb4;

-- Upgrade-only: tables created by the old parent_module_additions.sql
ALTER TABLE meeting_requests
    MODIFY meeting_status ENUM('pending','confirmed','rescheduled','declined','completed','cancelled') NOT NULL DEFAULT 'pending',
    ADD COLUMN confirmed_datetime DATETIME NULL AFTER meeting_status,
    ADD COLUMN location_or_link VARCHAR(255) NULL AFTER confirmed_datetime,
    ADD COLUMN response_note TEXT NULL AFTER location_or_link,
    ADD COLUMN responded_by INT UNSIGNED NULL AFTER response_note,
    ADD COLUMN responded_at DATETIME NULL AFTER responded_by,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD INDEX idx_meeting_recipient_status (recipient_user_id, meeting_status),
    ADD CONSTRAINT fk_meeting_responder FOREIGN KEY (responded_by) REFERENCES user_accounts(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE student_emergency_contacts
    MODIFY family_doctor_contact VARCHAR(512) NULL,
    ADD COLUMN updated_by_user_id INT UNSIGNED NULL AFTER medical_conditions,
    ADD CONSTRAINT fk_emergency_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES user_accounts(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- Upgrade-only: the old patch made courses.coordinator_id nullable;
-- make sure that is the case here too.
ALTER TABLE courses MODIFY coordinator_id INT UNSIGNED NULL;

-- ---------------------------------------------------------------------
-- 15.1 DEPARTMENTS
-- An institute is organised into departments (Computing, Business ...).
-- Courses, teachers and coordinators belong to a department; one
-- coordinator is the department head and can manage all of its courses.
-- ---------------------------------------------------------------------
CREATE TABLE departments (
    department_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_code VARCHAR(20) NOT NULL UNIQUE,
    department_name VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NULL,
    head_coordinator_id INT UNSIGNED NULL COMMENT 'Department head (an Academic Coordinator)',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_departments_head FOREIGN KEY (head_coordinator_id) REFERENCES course_coordinators(coordinator_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE courses
    ADD COLUMN department_id INT UNSIGNED NULL AFTER subject_id,
    ADD COLUMN course_code VARCHAR(30) NULL UNIQUE AFTER department_id,
    ADD COLUMN duration_weeks SMALLINT UNSIGNED NULL AFTER course_fee,
    ADD CONSTRAINT fk_courses_department FOREIGN KEY (department_id) REFERENCES departments(department_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE course_coordinators
    ADD COLUMN department_id INT UNSIGNED NULL,
    ADD COLUMN designation VARCHAR(100) NULL,
    ADD CONSTRAINT fk_coordinators_department FOREIGN KEY (department_id) REFERENCES departments(department_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE teachers
    ADD COLUMN department_id INT UNSIGNED NULL,
    ADD COLUMN experience_years TINYINT UNSIGNED NULL,
    ADD COLUMN employment_type ENUM('full_time','part_time','visiting') NOT NULL DEFAULT 'full_time',
    ADD CONSTRAINT fk_teachers_department FOREIGN KEY (department_id) REFERENCES departments(department_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 15.2 MANY COORDINATORS PER COURSE
-- courses.coordinator_id is kept as the "lead coordinator" for old
-- queries, but authority now comes from this table (plus department head).
-- ---------------------------------------------------------------------
ALTER TABLE courses MODIFY coordinator_id INT UNSIGNED NULL COMMENT 'Lead coordinator (see course_coordinator_assignments)';

CREATE TABLE course_coordinator_assignments (
    course_id INT UNSIGNED NOT NULL,
    coordinator_id INT UNSIGNED NOT NULL,
    is_lead BOOLEAN NOT NULL DEFAULT FALSE,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (course_id, coordinator_id),
    INDEX idx_cca_coordinator (coordinator_id),
    CONSTRAINT fk_cca_course FOREIGN KEY (course_id) REFERENCES courses(course_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cca_coordinator FOREIGN KEY (coordinator_id) REFERENCES course_coordinators(coordinator_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO course_coordinator_assignments (course_id, coordinator_id, is_lead)
SELECT course_id, coordinator_id, TRUE FROM courses WHERE coordinator_id IS NOT NULL;

-- ---------------------------------------------------------------------
-- 15.3 SEVERAL TEACHERS PER BATCH (lead + assistants)
-- teacher_courses (course level) is still maintained by the application
-- whenever a teacher is assigned to a batch of that course.
-- ---------------------------------------------------------------------
CREATE TABLE batch_teachers (
    batch_id INT UNSIGNED NOT NULL,
    teacher_id INT UNSIGNED NOT NULL,
    teaching_role ENUM('lead','assistant') NOT NULL DEFAULT 'lead',
    assigned_by_coordinator_id INT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (batch_id, teacher_id),
    INDEX idx_batch_teachers_teacher (teacher_id),
    CONSTRAINT fk_bt_batch FOREIGN KEY (batch_id) REFERENCES batches(batch_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bt_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(teacher_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bt_coordinator FOREIGN KEY (assigned_by_coordinator_id) REFERENCES course_coordinators(coordinator_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO batch_teachers (batch_id, teacher_id, teaching_role, assigned_by_coordinator_id)
SELECT b.batch_id, tc.teacher_id, 'lead', tc.assigned_by_coordinator_id
FROM batches b
INNER JOIN teacher_courses tc ON tc.course_id = b.course_id;

ALTER TABLE batches
    ADD COLUMN max_students SMALLINT UNSIGNED NULL AFTER batch_name;

-- ---------------------------------------------------------------------
-- 15.4 CLASSROOMS AND WEEKLY TIMETABLE
-- Coordinators define recurring weekly slots; class_sessions (dated
-- classes used for attendance) can be generated from them.
-- ---------------------------------------------------------------------
CREATE TABLE classrooms (
    classroom_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_code VARCHAR(30) NOT NULL UNIQUE,
    room_name VARCHAR(120) NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    room_type ENUM('lecture_hall','computer_lab','classroom','online') NOT NULL DEFAULT 'classroom',
    location VARCHAR(150) NULL,
    status ENUM('available','maintenance','inactive') NOT NULL DEFAULT 'available',
    CONSTRAINT chk_classroom_capacity CHECK (capacity > 0)
) ENGINE=InnoDB;

CREATE TABLE timetable_slots (
    slot_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL,
    teacher_id INT UNSIGNED NOT NULL,
    classroom_id INT UNSIGNED NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    effective_from DATE NULL,
    effective_to DATE NULL,
    created_by_coordinator_id INT UNSIGNED NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_slot_day CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT chk_slot_time CHECK (end_time > start_time),
    INDEX idx_slot_room_day (classroom_id, day_of_week, start_time),
    INDEX idx_slot_teacher_day (teacher_id, day_of_week, start_time),
    INDEX idx_slot_batch (batch_id),
    CONSTRAINT fk_slot_batch FOREIGN KEY (batch_id) REFERENCES batches(batch_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_slot_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(teacher_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_slot_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(classroom_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_slot_coordinator FOREIGN KEY (created_by_coordinator_id) REFERENCES course_coordinators(coordinator_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE class_sessions
    ADD COLUMN classroom_id INT UNSIGNED NULL AFTER venue,
    ADD COLUMN slot_id INT UNSIGNED NULL AFTER classroom_id,
    ADD CONSTRAINT fk_sessions_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(classroom_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_sessions_slot FOREIGN KEY (slot_id) REFERENCES timetable_slots(slot_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 15.5 SPECIFIC ADMINISTRATIVE ROLES
-- super_admin     : everything, including staff accounts, settings, audit log
-- registrar       : people, approvals, departments, courses, classrooms
-- finance_officer : payments and outstanding fees
-- ---------------------------------------------------------------------
ALTER TABLE system_administrators
    ADD COLUMN admin_level ENUM('super_admin','registrar','finance_officer') NOT NULL DEFAULT 'super_admin',
    ADD COLUMN designation VARCHAR(100) NULL;

-- ---------------------------------------------------------------------
-- 15.6 ACCOUNT SECURITY
-- ---------------------------------------------------------------------
ALTER TABLE user_accounts
    ADD COLUMN must_change_password BOOLEAN NOT NULL DEFAULT FALSE AFTER password,
    ADD COLUMN last_login_at DATETIME NULL AFTER profile_image;

CREATE TABLE login_attempts (
    attempt_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    success BOOLEAN NOT NULL DEFAULT FALSE,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_email_time (email, attempted_at),
    INDEX idx_login_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB;

-- NIC numbers are encrypted in the application (AES-256-GCM), so the
-- column grows and uniqueness moves to a keyed hash ("blind index").
ALTER TABLE students
    DROP INDEX nic,
    MODIFY nic VARCHAR(255) NULL COMMENT 'Encrypted by the application (Crypto::encrypt)',
    ADD COLUMN nic_hash CHAR(64) NULL UNIQUE AFTER nic,
    ADD COLUMN preferred_course_id INT UNSIGNED NULL,
    ADD COLUMN guardian_name VARCHAR(150) NULL,
    ADD COLUMN guardian_phone VARCHAR(30) NULL,
    ADD CONSTRAINT fk_students_preferred_course FOREIGN KEY (preferred_course_id) REFERENCES courses(course_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 15.7 VERIFIED PARENT -> CHILD LINKING
-- A parent requests a link with the child's registration number AND date
-- of birth. The registrar approves it before parent_student is written,
-- so nobody can attach themselves to a stranger's child.
-- ---------------------------------------------------------------------
CREATE TABLE parent_link_requests (
    request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NULL COMMENT 'Resolved student (NULL if registration number not found)',
    registration_no VARCHAR(60) NOT NULL,
    student_dob DATE NOT NULL,
    relationship_type VARCHAR(50) NOT NULL,
    dob_matches BOOLEAN NOT NULL DEFAULT FALSE,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    review_note VARCHAR(255) NULL,
    reviewed_by_admin_id INT UNSIGNED NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    INDEX idx_link_status (status, requested_at),
    CONSTRAINT fk_link_parent FOREIGN KEY (parent_id) REFERENCES parents(parent_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_link_student FOREIGN KEY (student_id) REFERENCES students(student_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_link_admin FOREIGN KEY (reviewed_by_admin_id) REFERENCES system_administrators(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 15.8 TEACHER APPLICATION DETAILS (registration wizard)
-- ---------------------------------------------------------------------
CREATE TABLE teacher_applications (
    teacher_id INT UNSIGNED PRIMARY KEY,
    preferred_department_id INT UNSIGNED NULL,
    highest_qualification VARCHAR(255) NULL,
    experience_summary TEXT NULL,
    cv_link VARCHAR(500) NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_teacher_app_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(teacher_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_teacher_app_department FOREIGN KEY (preferred_department_id) REFERENCES departments(department_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 15.9 LEARNING OUTCOMES (curriculum, managed by coordinators)
-- ---------------------------------------------------------------------
CREATE TABLE learning_outcomes (
    outcome_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    outcome_code VARCHAR(20) NOT NULL,
    description TEXT NOT NULL,
    bloom_level ENUM('remember','understand','apply','analyze','evaluate','create') NOT NULL DEFAULT 'understand',
    created_by_coordinator_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_outcome_code (course_id, outcome_code),
    CONSTRAINT fk_outcome_course FOREIGN KEY (course_id) REFERENCES courses(course_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_outcome_coordinator FOREIGN KEY (created_by_coordinator_id) REFERENCES course_coordinators(coordinator_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 15.10 DEMO PAYMENT DETAILS
-- No real gateway: the demo checkout records a transaction reference and
-- the last 4 card digits only (full card numbers are never stored).
-- ---------------------------------------------------------------------
ALTER TABLE payments
    ADD COLUMN gateway VARCHAR(30) NULL AFTER reference_no,
    ADD COLUMN gateway_txn_id VARCHAR(100) NULL AFTER gateway,
    ADD COLUMN card_last4 CHAR(4) NULL AFTER gateway_txn_id,
    ADD COLUMN paid_by_user_id INT UNSIGNED NULL AFTER card_last4,
    ADD COLUMN verified_by_admin_id INT UNSIGNED NULL AFTER paid_by_user_id,
    ADD COLUMN paid_at DATETIME NULL AFTER verified_by_admin_id,
    ADD CONSTRAINT fk_payments_paid_by FOREIGN KEY (paid_by_user_id) REFERENCES user_accounts(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_payments_verified_by FOREIGN KEY (verified_by_admin_id) REFERENCES system_administrators(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 15.11 UPDATED BUSINESS-RULE TRIGGERS
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_user_accounts_before_insert;
DROP TRIGGER IF EXISTS trg_resource_uploader_before_insert;
DROP TRIGGER IF EXISTS trg_resource_uploader_before_update;
DROP TRIGGER IF EXISTS trg_report_generator_before_insert;

DELIMITER $$

-- Self-registered teachers start as 'pending' until an administrator
-- approves them. Accounts created by an authorised administrator
-- (@learnflow_allow_privileged_user_create = 1) may be active at once.
CREATE TRIGGER trg_user_accounts_before_insert
BEFORE INSERT ON user_accounts
FOR EACH ROW
BEGIN
    IF NEW.role IN ('Admin','AcademicCoordinator')
       AND COALESCE(@learnflow_allow_privileged_user_create, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Privileged Admin/Coordinator accounts must be created by an authorized administrator';
    END IF;

    IF NEW.role = 'Teacher' AND COALESCE(@learnflow_allow_privileged_user_create, 0) <> 1 THEN
        SET NEW.status = 'pending';
    ELSEIF NEW.role <> 'Teacher' AND NEW.status = 'pending' THEN
        SET NEW.status = 'active';
    END IF;
END$$

-- A coordinator is responsible for a course when assigned to it in
-- course_coordinator_assignments OR when heading the course's department.
CREATE TRIGGER trg_resource_uploader_before_insert
BEFORE INSERT ON learning_resources
FOR EACH ROW
BEGIN
    DECLARE v_role VARCHAR(50);
    DECLARE v_course_id INT UNSIGNED;
    DECLARE v_allowed INT DEFAULT 0;

    SELECT role INTO v_role FROM user_accounts WHERE user_id = NEW.uploaded_by_user_id;
    SELECT m.course_id INTO v_course_id FROM modules m WHERE m.module_id = NEW.module_id;

    IF v_role = 'Teacher' THEN
        SELECT COUNT(*) INTO v_allowed FROM teacher_courses
        WHERE teacher_id = NEW.uploaded_by_user_id AND course_id = v_course_id;
        IF v_allowed = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Teacher may upload resources only to an assigned course';
        END IF;
    ELSEIF v_role <> 'Admin' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only Teacher or System Administrator may upload learning resources';
    END IF;

    IF NEW.approved_by_coordinator_id IS NOT NULL THEN
        SELECT COUNT(*) INTO v_allowed FROM course_coordinator_assignments
        WHERE course_id = v_course_id AND coordinator_id = NEW.approved_by_coordinator_id;
        IF v_allowed = 0 THEN
            SELECT COUNT(*) INTO v_allowed FROM courses c
            INNER JOIN departments d ON d.department_id = c.department_id
            WHERE c.course_id = v_course_id AND d.head_coordinator_id = NEW.approved_by_coordinator_id;
        END IF;
        IF v_allowed = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Resource approval must be performed by a coordinator responsible for the course';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_resource_uploader_before_update
BEFORE UPDATE ON learning_resources
FOR EACH ROW
BEGIN
    DECLARE v_role VARCHAR(50);
    DECLARE v_course_id INT UNSIGNED;
    DECLARE v_allowed INT DEFAULT 0;

    SELECT role INTO v_role FROM user_accounts WHERE user_id = NEW.uploaded_by_user_id;
    SELECT m.course_id INTO v_course_id FROM modules m WHERE m.module_id = NEW.module_id;

    IF v_role = 'Teacher' THEN
        SELECT COUNT(*) INTO v_allowed FROM teacher_courses
        WHERE teacher_id = NEW.uploaded_by_user_id AND course_id = v_course_id;
        IF v_allowed = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Teacher may manage resources only for an assigned course';
        END IF;
    ELSEIF v_role <> 'Admin' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only Teacher or System Administrator may manage learning resources';
    END IF;

    IF NEW.approved_by_coordinator_id IS NOT NULL
       AND NOT (NEW.approved_by_coordinator_id <=> OLD.approved_by_coordinator_id) THEN
        SELECT COUNT(*) INTO v_allowed FROM course_coordinator_assignments
        WHERE course_id = v_course_id AND coordinator_id = NEW.approved_by_coordinator_id;
        IF v_allowed = 0 THEN
            SELECT COUNT(*) INTO v_allowed FROM courses c
            INNER JOIN departments d ON d.department_id = c.department_id
            WHERE c.course_id = v_course_id AND d.head_coordinator_id = NEW.approved_by_coordinator_id;
        END IF;
        IF v_allowed = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Resource approval must be performed by a coordinator responsible for the course';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_report_generator_before_insert
BEFORE INSERT ON academic_reports
FOR EACH ROW
BEGIN
    DECLARE v_role VARCHAR(50);
    DECLARE v_enrolled INT DEFAULT 0;
    DECLARE v_allowed INT DEFAULT 0;

    SELECT role INTO v_role FROM user_accounts WHERE user_id = NEW.generated_by_user_id;

    IF v_role IS NULL OR v_role NOT IN ('AcademicCoordinator','Admin') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Academic Reports may only be generated by Course Coordinator or System Administrator';
    END IF;

    IF v_role = 'AcademicCoordinator' THEN
        SELECT COUNT(*) INTO v_allowed FROM course_coordinator_assignments
        WHERE course_id = NEW.course_id AND coordinator_id = NEW.generated_by_user_id;
        IF v_allowed = 0 THEN
            SELECT COUNT(*) INTO v_allowed FROM courses c
            INNER JOIN departments d ON d.department_id = c.department_id
            WHERE c.course_id = NEW.course_id AND d.head_coordinator_id = NEW.generated_by_user_id;
        END IF;
        IF v_allowed = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Coordinator may generate reports only for courses they coordinate';
        END IF;
    END IF;

    SELECT COUNT(*) INTO v_enrolled
    FROM enrollments e
    INNER JOIN batches b ON b.batch_id = e.batch_id
    WHERE e.student_id = NEW.student_id AND b.course_id = NEW.course_id AND b.term_id = NEW.term_id;

    IF v_enrolled = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic report requires a matching student course/term enrollment';
    END IF;
END$$

-- Two timetable slots may not use the same room, or the same teacher,
-- at overlapping times on the same day.
CREATE TRIGGER trg_timetable_slot_before_insert
BEFORE INSERT ON timetable_slots
FOR EACH ROW
BEGIN
    DECLARE v_clash INT DEFAULT 0;
    SELECT COUNT(*) INTO v_clash FROM timetable_slots
    WHERE status = 'active' AND day_of_week = NEW.day_of_week
      AND start_time < NEW.end_time AND end_time > NEW.start_time
      AND ((NEW.classroom_id IS NOT NULL AND classroom_id = NEW.classroom_id) OR teacher_id = NEW.teacher_id);
    IF v_clash > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable clash: the classroom or teacher is already booked at that time';
    END IF;
END$$

-- Older business-rule triggers (assessments, discussions, class sessions,
-- resources) check teacher_courses. Keep it in step with batch_teachers so
-- a teacher assigned to a batch is always allowed to work on that course.
CREATE TRIGGER trg_batch_teacher_after_insert
AFTER INSERT ON batch_teachers
FOR EACH ROW
BEGIN
    DECLARE v_course INT UNSIGNED;
    DECLARE v_coordinator INT UNSIGNED;

    SELECT course_id INTO v_course FROM batches WHERE batch_id = NEW.batch_id;

    SET v_coordinator = NEW.assigned_by_coordinator_id;
    IF v_coordinator IS NULL THEN
        SELECT coordinator_id INTO v_coordinator FROM course_coordinator_assignments
        WHERE course_id = v_course ORDER BY is_lead DESC, assigned_at LIMIT 1;
    END IF;

    IF v_coordinator IS NOT NULL THEN
        INSERT IGNORE INTO teacher_courses (teacher_id, course_id, assigned_by_coordinator_id)
        VALUES (NEW.teacher_id, v_course, v_coordinator);
    END IF;
END$$

DELIMITER ;

