-- ============================================================================
-- Migration 005: split names into first_name + last_name (parents & students)
--   mysql -u root -p anmeldung_system < migrations/005_split_names.sql
-- Run once. `full_name` is kept and maintained as first_name + ' ' + last_name.
-- ============================================================================
USE anmeldung_system;

ALTER TABLE parents
    ADD COLUMN first_name VARCHAR(100) NOT NULL DEFAULT '' AFTER user_id,
    ADD COLUMN last_name  VARCHAR(100) NOT NULL DEFAULT '' AFTER first_name;

ALTER TABLE students
    ADD COLUMN first_name VARCHAR(100) NOT NULL DEFAULT '' AFTER parent_id,
    ADD COLUMN last_name  VARCHAR(100) NOT NULL DEFAULT '' AFTER first_name;

-- Backfill: first token => first_name, remainder => last_name.
UPDATE parents SET
    first_name = SUBSTRING_INDEX(full_name, ' ', 1),
    last_name  = TRIM(SUBSTRING(full_name, LENGTH(SUBSTRING_INDEX(full_name, ' ', 1)) + 1))
WHERE (first_name = '' OR first_name IS NULL);

UPDATE students SET
    first_name = SUBSTRING_INDEX(full_name, ' ', 1),
    last_name  = TRIM(SUBSTRING(full_name, LENGTH(SUBSTRING_INDEX(full_name, ' ', 1)) + 1))
WHERE (first_name = '' OR first_name IS NULL);

-- Widen full_name to hold both parts comfortably.
ALTER TABLE parents  MODIFY full_name VARCHAR(201) NOT NULL;
ALTER TABLE students MODIFY full_name VARCHAR(201) NOT NULL;
