<?php
/**
 * logout.php
 * -----------------------------------------------------------------------------
 * Destroys the session and returns the user to the login page.
 */
require __DIR__ . '/includes/bootstrap.php';

logout_user();
redirect('/login.php');
