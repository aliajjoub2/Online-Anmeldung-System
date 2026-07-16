<?php
/**
 * seed_admin.php
 * -----------------------------------------------------------------------------
 * One-off CLI helper to create (or reset) the default administrator account.
 * The password is hashed with password_hash() — never stored in plain text.
 *
 * Usage (from the project root):
 *   php seed_admin.php                       # uses defaults below
 *   php seed_admin.php admin@example.com  MySecret123
 *
 * Run this AFTER importing setup.sql.
 */
require __DIR__ . '/config/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('This script may only be run from the command line.');
}

$email    = $argv[1] ?? 'admin@nour-academy.test';
$password = $argv[2] ?? 'Admin@1234';

$email = filter_var(strtolower(trim($email)), FILTER_VALIDATE_EMAIL);
if (!$email) {
    fwrite(STDERR, "Invalid email address.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$pdo  = db();

// Insert, or update the password/role if the email already exists.
$stmt = $pdo->prepare(
    "INSERT INTO users (role, email, password_hash)
     VALUES ('admin', ?, ?)
     ON DUPLICATE KEY UPDATE role = 'admin', password_hash = VALUES(password_hash)"
);
$stmt->execute([$email, $hash]);

echo "Admin account is ready.\n";
echo "  Email:    {$email}\n";
echo "  Password: {$password}\n";
echo "Please change this password after your first login.\n";
