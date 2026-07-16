-- ============================================================================
-- Migration 004: admin-managed payment methods
--   mysql -u root -p anmeldung_system < migrations/004_payment_methods.sql
-- Run once.
-- ============================================================================
USE anmeldung_system;

CREATE TABLE IF NOT EXISTS payment_methods (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    method_key  VARCHAR(32) NOT NULL,
    label       VARCHAR(100) NULL,       -- empty => fall back to translated label
    description VARCHAR(255) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 0,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pm_key (method_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO payment_methods (method_key, label, description, is_active, sort_order) VALUES
    ('bank_transfer', NULL, NULL, 1, 1),
    ('paypal',        NULL, NULL, 0, 2),
    ('credit_card',   NULL, NULL, 0, 3);

-- Allow arbitrary admin-defined methods (was an ENUM of three values).
ALTER TABLE invoices_payments
    MODIFY payment_method VARCHAR(32) NOT NULL DEFAULT 'bank_transfer';
