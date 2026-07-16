<?php
/**
 * bootstrap.php
 * -----------------------------------------------------------------------------
 * Single entry point that every page includes first. It:
 *   1. Configures secure session cookies and starts the session.
 *   2. Loads the DB connection and helper functions.
 *
 * Include this at the very top of every PHP page:  require __DIR__ . '/../includes/bootstrap.php';
 */

// Harden session cookies before the session starts.
if (session_status() === PHP_SESSION_NONE) {
    session_name(defined('SESSION_NAME') ? SESSION_NAME : 'anmeldung_sid');
    session_set_cookie_params([
        'lifetime' => 0,          // expires when the browser closes
        'path'     => '/',
        'httponly' => true,       // not accessible from JavaScript (XSS mitigation)
        'samesite' => 'Lax',      // CSRF mitigation for cross-site requests
    ]);
}

require_once __DIR__ . '/../config/database.php'; // also loads config.php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/settings.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Language switching: ?lang=xx sets the language, then we redirect to the same
// URL without the parameter (so refreshing/bookmarking stays clean).
if (isset($_GET['lang'])) {
    set_lang((string) $_GET['lang']);
    $params = $_GET;
    unset($params['lang']);
    $path  = strtok($_SERVER['REQUEST_URI'], '?');
    $query = http_build_query($params);
    header('Location: ' . $path . ($query !== '' ? '?' . $query : ''));
    exit;
}
