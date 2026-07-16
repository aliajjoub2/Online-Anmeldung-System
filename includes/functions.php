<?php
/**
 * functions.php
 * -----------------------------------------------------------------------------
 * Reusable helper functions used across the whole application:
 *   - Output escaping (XSS protection)
 *   - Input sanitisation / validation
 *   - CSRF token generation & verification
 *   - Authentication / authorisation guards
 *   - Small formatting helpers
 */

/* -------------------------------------------------------------------------- */
/* Output & input helpers                                                     */
/* -------------------------------------------------------------------------- */

/**
 * Escape a string for safe output in HTML (prevents XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Trim and collapse whitespace on a raw input string.
 */
function clean_string(?string $value): string
{
    return trim(preg_replace('/\s+/u', ' ', (string) $value));
}

/**
 * Read a POST field as a cleaned string.
 */
function post_string(string $key): string
{
    return isset($_POST[$key]) ? clean_string((string) $_POST[$key]) : '';
}

/**
 * Validate an email address, returning the normalised value or null.
 */
function valid_email(string $email): ?string
{
    $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null;
}

/**
 * Validate a date string in YYYY-MM-DD format. Returns the value or null.
 */
function valid_date(string $date): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return ($d && $d->format('Y-m-d') === $date) ? $date : null;
}

/* -------------------------------------------------------------------------- */
/* CSRF protection                                                            */
/* -------------------------------------------------------------------------- */

/**
 * Return the current CSRF token, generating one if needed.
 * Store it in the session and embed it as a hidden field in every form.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render a hidden CSRF input field for embedding inside a <form>.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify the CSRF token sent with a POST request. Aborts on mismatch.
 * hash_equals() prevents timing attacks.
 */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !is_string($sent) || !hash_equals($_SESSION['csrf_token'], $sent)) {
        http_response_code(419);
        die(t('err_csrf'));
    }
}

/* -------------------------------------------------------------------------- */
/* Flash messages (one-time messages passed across a redirect)                */
/* -------------------------------------------------------------------------- */

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/* -------------------------------------------------------------------------- */
/* Authentication / authorisation                                             */
/* -------------------------------------------------------------------------- */

/**
 * True if a user is currently logged in.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/**
 * The role of the current user ('admin' | 'parent'), or null.
 */
function current_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

/**
 * Log the user in by storing identifiers in the session.
 * Regenerates the session id to prevent session fixation.
 */
function login_user(int $userId, string $role): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['role']    = $role;
}

/**
 * Destroy the session and log the user out.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Guard: require a logged-in user, otherwise redirect to login.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        redirect('/login.php');
    }
}

/**
 * Guard: require a specific role, otherwise redirect to the correct home.
 */
function require_role(string $role): void
{
    require_login();
    if (current_role() !== $role) {
        // Send the user to their own dashboard instead of showing a raw error.
        redirect(current_role() === 'admin' ? '/admin/dashboard.php' : '/parent/dashboard.php');
    }
}

/* -------------------------------------------------------------------------- */
/* Misc helpers                                                               */
/* -------------------------------------------------------------------------- */

/**
 * Redirect to a path (root-relative) and stop execution.
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Format a money amount with the configured currency symbol.
 */
function money(float $amount): string
{
    return number_format($amount, 2, ',', '.') . ' ' . CURRENCY;
}

/**
 * Localised label for a contract duration in months.
 */
function duration_label(int $months): string
{
    return match ($months) {
        1  => t('dur_1'),
        6  => t('dur_6'),
        12 => t('dur_12'),
        24 => t('dur_24'),
        default => $months . ' ' . t('months'),
    };
}

/**
 * Localised label for a class type.
 */
function class_type_label(string $type): string
{
    return $type === 'individual' ? t('class_individual') : t('class_group');
}

/**
 * Localised label for a payment method.
 */
function payment_method_label(string $method): string
{
    // Prefer an admin-configured label from the payment_methods table.
    if (function_exists('pm_admin_label')) {
        $label = pm_admin_label($method);
        if ($label !== null && $label !== '') {
            return $label;
        }
    }
    return match ($method) {
        'bank_transfer' => t('pm_bank'),
        'paypal'        => t('pm_paypal'),
        'credit_card'   => t('pm_card'),
        default         => $method,
    };
}

/**
 * Localised label for a payment/contract status.
 */
function status_label(string $status): string
{
    return match ($status) {
        'paid'      => t('status_paid'),
        'pending'   => t('status_pending'),
        'active'    => t('status_active'),
        'cancelled' => t('status_cancelled'),
        'completed' => t('status_completed'),
        default     => $status,
    };
}
