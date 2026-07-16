-- ============================================================================
-- setup.sql
-- Database schema for the Online Registration & Contract System (Anmeldung)
-- Engine: MySQL 8.x  | Charset: utf8mb4 (full Arabic/Unicode support)
--
-- Run with:  mysql -u root -p < setup.sql
-- ============================================================================

-- Create the database (drop if you want a clean re-install)
CREATE DATABASE IF NOT EXISTS anmeldung_system
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE anmeldung_system;

-- Clean slate: drop tables in dependency-safe order (children first)
DROP TABLE IF EXISTS invoices_payments;
DROP TABLE IF EXISTS contracts;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS parents;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS pricing_plans;
DROP TABLE IF EXISTS durations;
DROP TABLE IF EXISTS settings;

-- ----------------------------------------------------------------------------
-- users: authentication table for BOTH admins and parents.
-- The `role` column decides which dashboard the user can access.
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role           ENUM('admin', 'parent') NOT NULL DEFAULT 'parent',
    email          VARCHAR(190) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,          -- output of PHP password_hash()
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- parents: profile data for a parent user (1:1 with a `parent` role user).
-- ----------------------------------------------------------------------------
CREATE TABLE parents (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    first_name  VARCHAR(100) NOT NULL,
    last_name   VARCHAR(100) NOT NULL,
    full_name   VARCHAR(201) NOT NULL,              -- derived: first_name + ' ' + last_name
    address     VARCHAR(255) NOT NULL,
    phone       VARCHAR(40)  NOT NULL,
    dob         DATE NULL,                          -- parent's date of birth
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parents_user (user_id),
    CONSTRAINT fk_parents_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- students: children linked to a parent. A parent may have several students.
-- ----------------------------------------------------------------------------
CREATE TABLE students (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id   INT UNSIGNED NOT NULL,
    first_name  VARCHAR(100) NOT NULL,
    last_name   VARCHAR(100) NOT NULL,
    full_name   VARCHAR(201) NOT NULL,              -- derived: first_name + ' ' + last_name
    dob         DATE NOT NULL,                      -- student's date of birth
    grade       VARCHAR(100) NOT NULL,              -- current grade / school level
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_students_parent (parent_id),
    CONSTRAINT fk_students_parent FOREIGN KEY (parent_id)
        REFERENCES parents (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- contracts: the signed agreement between a parent and the institute
-- for a specific student.
-- ----------------------------------------------------------------------------
CREATE TABLE contracts (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id        INT UNSIGNED NOT NULL,
    student_id       INT UNSIGNED NOT NULL,
    duration_months  SMALLINT UNSIGNED NOT NULL,    -- 1, 6, 12 or 24
    class_type       ENUM('individual', 'group') NOT NULL,
    signature_data   MEDIUMTEXT NOT NULL,           -- base64 PNG of the drawn signature
    agreed_to_terms  TINYINT(1) NOT NULL DEFAULT 0, -- boolean: AGB + Widerruf accepted
    start_date       DATE NOT NULL,
    end_date         DATE NOT NULL,
    price_per_session  DECIMAL(10,2) NULL,          -- price per 45-min session at signup
    sessions_per_month SMALLINT UNSIGNED NULL,      -- sessions billed per month
    discount_percent   DECIMAL(5,2) NOT NULL DEFAULT 0, -- sibling/family discount applied
    monthly_fee      DECIMAL(10,2) NOT NULL,        -- final monthly fee (after discount)
    funding_status   ENUM('none', 'requested', 'approved') NOT NULL DEFAULT 'none',
    funding_source   VARCHAR(100) NULL,             -- e.g. Jobcenter, Sozialamt, Wohngeld
    status           ENUM('active', 'cancelled', 'completed') NOT NULL DEFAULT 'active',
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_contracts_parent (parent_id),
    KEY idx_contracts_student (student_id),
    CONSTRAINT fk_contracts_parent FOREIGN KEY (parent_id)
        REFERENCES parents (id) ON DELETE CASCADE,
    CONSTRAINT fk_contracts_student FOREIGN KEY (student_id)
        REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- invoices_payments: the payment schedule generated from a contract.
-- One row = one monthly instalment (pending or paid).
-- ----------------------------------------------------------------------------
CREATE TABLE invoices_payments (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    contract_id     INT UNSIGNED NOT NULL,
    amount          DECIMAL(10,2) NOT NULL,
    due_date        DATE NOT NULL,
    status          ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    payment_method  VARCHAR(32) NOT NULL DEFAULT 'bank_transfer', -- key into payment_methods
    paid_at         TIMESTAMP NULL DEFAULT NULL,    -- filled when admin marks as paid
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_payments_contract (contract_id),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_contract FOREIGN KEY (contract_id)
        REFERENCES contracts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- settings: simple key/value store for admin-configurable options such as the
-- institute name and logo path. Kept generic so new options can be added later.
-- ----------------------------------------------------------------------------
CREATE TABLE settings (
    setting_key   VARCHAR(64) NOT NULL,
    setting_value TEXT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key, setting_value) VALUES
    ('site_name', ''),                  -- empty => fall back to the translated app name
    ('logo_path', ''),                  -- empty => show the default text/emoji brand mark
    ('sibling_discount_percent', '10'), -- family bonus applied when 2+ children register
    ('session_minutes', '45'),          -- length of one lesson (informational)
    ('assistance_note', ''),            -- optional note about social-assistance funding
    ('price_intro', '');                -- optional intro text on the public price list

-- ----------------------------------------------------------------------------
-- payment_methods: admin-managed list of accepted payment methods. An empty
-- `label` falls back to a translated default (for the built-in keys). The
-- registration form renders the active methods; if only one is active it is
-- shown as a small note instead of a selectable list.
-- ----------------------------------------------------------------------------
CREATE TABLE payment_methods (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    method_key  VARCHAR(32) NOT NULL,
    label       VARCHAR(100) NULL,
    description VARCHAR(255) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 0,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pm_key (method_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO payment_methods (method_key, label, description, is_active, sort_order) VALUES
    ('bank_transfer', NULL, NULL, 1, 1),
    ('paypal',        NULL, NULL, 0, 2),
    ('credit_card',   NULL, NULL, 0, 3);

-- ----------------------------------------------------------------------------
-- durations: the contract durations offered on the registration form.
-- Admins can enable/disable or add new ones (e.g. a 3-month promo period).
-- ----------------------------------------------------------------------------
CREATE TABLE durations (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    months     SMALLINT UNSIGNED NOT NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_durations_months (months)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO durations (months, is_active, sort_order) VALUES
    (1, 1, 1), (6, 1, 2), (12, 1, 3), (24, 1, 4);

-- ----------------------------------------------------------------------------
-- pricing_plans: a matrix of plans keyed by (class_type, duration_months).
-- Prices are stored PER SESSION; the monthly price is price_per_session *
-- sessions_per_month. Each plan may carry an optional time-limited offer
-- (offer_price_per_session within offer_start..offer_end). The effective price
-- and monthly total are computed in PHP (see includes/settings.php).
-- ----------------------------------------------------------------------------
CREATE TABLE pricing_plans (
    id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_type              ENUM('individual', 'group') NOT NULL,
    duration_months         SMALLINT UNSIGNED NOT NULL,
    price_per_session       DECIMAL(10,2) NOT NULL,
    sessions_per_month      SMALLINT UNSIGNED NOT NULL DEFAULT 8,
    offer_price_per_session DECIMAL(10,2) NULL DEFAULT NULL,
    offer_start             DATE NULL DEFAULT NULL,
    offer_end               DATE NULL DEFAULT NULL,
    is_active               TINYINT(1) NOT NULL DEFAULT 1,
    sort_order              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plan (class_type, duration_months)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed with the example price list (individual: 4 sessions/mo, group: 8/mo).
INSERT INTO pricing_plans
    (class_type, duration_months, price_per_session, sessions_per_month, sort_order) VALUES
    ('individual', 1,  30.00, 4, 1),
    ('individual', 6,  26.99, 4, 2),
    ('group',      1,  13.00, 8, 1),
    ('group',      6,   9.99, 8, 2),
    ('group',      12,  8.99, 8, 3);

-- ============================================================================
-- NOTE: The default administrator account is created by running `seed_admin.php`
-- (so the password is hashed with PHP's password_hash()). See README.md.
-- ============================================================================
