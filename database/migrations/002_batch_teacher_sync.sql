-- =====================================================================
-- LEARNFLOW MIGRATION 002 - BATCH TEACHER SYNC + WIDER ENCRYPTED FIELD
-- =====================================================================
-- For databases already upgraded with 001. Fresh installs from
-- learnflow_db.sql already include these changes.
--
-- Run once:  mysql -u root -p learnflow_db < database/migrations/002_batch_teacher_sync.sql
-- =====================================================================

USE learnflow_db;
SET NAMES utf8mb4;

-- Encrypted values are longer than the plain text.
ALTER TABLE student_emergency_contacts MODIFY family_doctor_contact VARCHAR(512) NULL;

-- Back-fill course-level assignments for existing batch assignments.
INSERT IGNORE INTO teacher_courses (teacher_id, course_id, assigned_by_coordinator_id)
SELECT bt.teacher_id, b.course_id, COALESCE(bt.assigned_by_coordinator_id, cca.coordinator_id)
FROM batch_teachers bt
INNER JOIN batches b ON b.batch_id = bt.batch_id
LEFT JOIN course_coordinator_assignments cca ON cca.course_id = b.course_id AND cca.is_lead = TRUE
WHERE COALESCE(bt.assigned_by_coordinator_id, cca.coordinator_id) IS NOT NULL;

DROP TRIGGER IF EXISTS trg_batch_teacher_after_insert;

DELIMITER $$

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
