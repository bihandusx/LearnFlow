-- =====================================================================
-- Optional patch on top of learnflow_db.sql
-- =====================================================================
-- The admin "Add Course" form and the coordinator "Add Learning
-- Resource" form (as already built) don't collect every NOT NULL
-- foreign key the base schema expects (a course's coordinator_id, a
-- resource's module_id). Rather than build new picker UIs right now,
-- this patch relaxes those two columns to NULL-able so the existing
-- simple forms keep working as-is.
--
-- Run this AFTER importing learnflow_db.sql.
-- If/when you add a "choose coordinator" / "choose module" field to
-- those forms, you can drop this patch and re-tighten the columns.
-- =====================================================================

ALTER TABLE courses
    MODIFY coordinator_id INT UNSIGNED NULL;

ALTER TABLE learning_resources
    MODIFY module_id INT UNSIGNED NULL;
