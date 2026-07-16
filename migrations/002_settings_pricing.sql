-- ============================================================================
-- Migration 002: settings, durations and pricing_plans
-- Safe to run on an existing database (uses IF NOT EXISTS / INSERT IGNORE).
--   mysql -u root -p anmeldung_system < migrations/002_settings_pricing.sql
-- ============================================================================
USE anmeldung_system;

CREATE TABLE IF NOT EXISTS settings (
    setting_key   VARCHAR(64) NOT NULL,
    setting_value TEXT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('site_name', ''),
    ('logo_path', '');

CREATE TABLE IF NOT EXISTS durations (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    months     SMALLINT UNSIGNED NOT NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_durations_months (months)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO durations (months, is_active, sort_order) VALUES
    (1, 1, 1), (6, 1, 2), (12, 1, 3), (24, 1, 4);

CREATE TABLE IF NOT EXISTS pricing_plans (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_type       ENUM('individual', 'group') NOT NULL,
    monthly_price    DECIMAL(10,2) NOT NULL,
    offer_price      DECIMAL(10,2) NULL DEFAULT NULL,
    offer_start      DATE NULL DEFAULT NULL,
    offer_end        DATE NULL DEFAULT NULL,
    price_valid_from DATE NULL DEFAULT NULL,
    price_valid_to   DATE NULL DEFAULT NULL,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pricing_class (class_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO pricing_plans (class_type, monthly_price) VALUES
    ('individual', 300.00),
    ('group', 150.00);
