<?php
/**
 * database.php
 * -----------------------------------------------------------------------------
 * Creates and returns a single, shared PDO connection.
 *
 * We use PDO because it supports prepared statements natively, which is the
 * primary defence against SQL injection. Errors are thrown as exceptions so
 * we can catch and handle them cleanly, and fetch mode defaults to associative
 * arrays for convenience.
 */

require_once __DIR__ . '/config.php';

/**
 * Return a shared PDO instance (created only once per request).
 *
 * @return PDO
 */
function db(): PDO
{
    // Static variable keeps the same connection alive for the whole request.
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // throw on error
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // associative arrays
        PDO::ATTR_EMULATE_PREPARES   => false,                   // use real prepared statements
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Do not leak credentials/details to the browser in production.
        http_response_code(500);
        die(function_exists('t') ? t('err_db') : 'Datenbankverbindung fehlgeschlagen.');
    }

    return $pdo;
}
