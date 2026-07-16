-- ============================================================================
-- Migration 003: per-session pricing matrix, family discount, funding, notes
--   mysql -u root -p anmeldung_system < migrations/003_pricing_matrix.sql
--
-- NOTE: rebuilds pricing_plans (default data only) and adds columns to
-- contracts. Run once. Existing contracts keep their stored monthly_fee.
-- ============================================================================
USE anmeldung_system;

-- --- New pricing matrix (per-session) ---------------------------------------
DROP TABLE IF EXISTS pricing_plans;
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

INSERT INTO pricing_plans
    (class_type, duration_months, price_per_session, sessions_per_month, sort_order) VALUES
    ('individual', 1,  30.00, 4, 1),
    ('individual', 6,  26.99, 4, 2),
    ('group',      1,  13.00, 8, 1),
    ('group',      6,   9.99, 8, 2),
    ('group',      12,  8.99, 8, 3);

-- --- New settings keys ------------------------------------------------------
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('sibling_discount_percent', '10'),
    ('session_minutes', '45'),
    ('assistance_note', ''),
    ('price_intro', '');

-- --- Extra contract columns -------------------------------------------------
-- (MySQL 8 has no ADD COLUMN IF NOT EXISTS; run this migration only once.)
ALTER TABLE contracts
    ADD COLUMN price_per_session  DECIMAL(10,2) NULL AFTER end_date,
    ADD COLUMN sessions_per_month SMALLINT UNSIGNED NULL AFTER price_per_session,
    ADD COLUMN discount_percent   DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER sessions_per_month,
    ADD COLUMN funding_status     ENUM('none','requested','approved') NOT NULL DEFAULT 'none' AFTER monthly_fee,
    ADD COLUMN funding_source     VARCHAR(100) NULL AFTER funding_status;
