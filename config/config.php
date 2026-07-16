<?php
/**
 * config.php
 * -----------------------------------------------------------------------------
 * Central application configuration: database credentials, business rules
 * (fees, contract durations) and small app-wide constants.
 *
 * Adjust the DB_* values below to match your local MySQL setup.
 */

// ---- Database connection settings -------------------------------------------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'anmeldung_system');
define('DB_USER', 'root');          // change to your MySQL user
define('DB_PASS', 'tqo1324DPO');    // change to your MySQL password
define('DB_CHARSET', 'utf8mb4');

// ---- Application constants ---------------------------------------------------
// Institute name is now provided per-language via the 'app_name' translation key
// (see lang/*.php). This constant is kept only as a non-UI fallback identifier.
define('APP_NAME', 'Al-Noor Academy');
define('CURRENCY', '€');

// Primary/default UI language. Supported: de (default), ar, en, ru, fa.
define('DEFAULT_LANG', 'de');

// ---- Business rules ----------------------------------------------------------
// Monthly fee per class type (in EUR). The total contract value is
// monthly_fee * duration_months, billed as one invoice per month.
define('FEES', [
    'individual' => 300.00, // one-on-one sessions
    'group'      => 150.00, // group sessions
]);

// Allowed contract durations (in months). Used to validate the form input.
define('ALLOWED_DURATIONS', [1, 6, 12, 24]);

// ---- Session / security ------------------------------------------------------
// Cookie parameters are applied in includes/bootstrap.php before session_start().
define('SESSION_NAME', 'anmeldung_sid');
