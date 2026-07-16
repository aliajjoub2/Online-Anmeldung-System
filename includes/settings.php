<?php
/**
 * settings.php
 * -----------------------------------------------------------------------------
 * Admin-configurable options and dynamic pricing.
 *
 * Provides helpers for:
 *   - Key/value site settings (institute name, logo) with in-request caching.
 *   - Contract durations (dynamic list, admin-managed).
 *   - Pricing plans per class type, including time-limited offers and the
 *     "effective price" calculation (old price struck through + offer price).
 *
 * All reads use prepared statements. Callers must have the DB available (db()).
 */

/* -------------------------------------------------------------------------- */
/* Key/value settings                                                         */
/* -------------------------------------------------------------------------- */

/**
 * Load all settings once per request into a cached associative array.
 */
function all_settings(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    try {
        foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        $cache = []; // table may not exist yet (pre-migration) — fall back gracefully
    }
    return $cache;
}

/**
 * Get a single setting value with a default fallback.
 */
function get_setting(string $key, ?string $default = null): ?string
{
    $all = all_settings();
    $val = $all[$key] ?? null;
    return ($val === null || $val === '') ? $default : $val;
}

/**
 * Persist a setting (insert or update) and refresh the cache.
 */
function set_setting(string $key, ?string $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);

    // Keep the in-request cache in sync without another query.
    $ref = &all_settings_ref();
    $ref[$key] = $value;
}

/**
 * Internal: reference to the static settings cache so set_setting() can update it.
 */
function &all_settings_ref(): array
{
    static $init = false;
    static $store = [];
    if (!$init) {
        $store = all_settings();
        $init = true;
    }
    return $store;
}

/**
 * The institute name shown in the UI: admin setting, else the translated
 * default app name.
 */
function site_name(): string
{
    return get_setting('site_name') ?? t('app_name');
}

/**
 * The configured logo web path (e.g. /assets/uploads/logo.png), or null.
 */
function logo_path(): ?string
{
    return get_setting('logo_path');
}

/* -------------------------------------------------------------------------- */
/* Durations                                                                  */
/* -------------------------------------------------------------------------- */

/**
 * All durations (for admin management), ordered.
 */
function get_all_durations(): array
{
    try {
        return db()->query('SELECT * FROM durations ORDER BY sort_order, months')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Active duration values (months) offered on the registration form.
 * Falls back to the ALLOWED_DURATIONS constant if the table is empty/missing.
 */
function get_active_durations(): array
{
    try {
        $rows = db()->query('SELECT months FROM durations WHERE is_active = 1 ORDER BY sort_order, months')
                    ->fetchAll(PDO::FETCH_COLUMN);
        if ($rows) {
            return array_map('intval', $rows);
        }
    } catch (Throwable $e) {
        // ignore and fall back
    }
    return ALLOWED_DURATIONS;
}

/* -------------------------------------------------------------------------- */
/* Pricing plans (matrix: class_type x duration) & offers                     */
/* -------------------------------------------------------------------------- */

/**
 * All pricing plans (for admin management), ordered.
 */
function get_all_plans(): array
{
    try {
        return db()->query(
            'SELECT * FROM pricing_plans ORDER BY class_type, sort_order, duration_months'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Active pricing plans offered on the registration form, ordered.
 */
function get_active_plans(): array
{
    try {
        return db()->query(
            'SELECT * FROM pricing_plans WHERE is_active = 1 ORDER BY class_type, sort_order, duration_months'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * A single plan by id (or null).
 */
function get_plan(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM pricing_plans WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Effective PER-SESSION price for a plan, honouring any active time-limited offer.
 *
 * @return array{price: float, old: ?float, is_offer: bool, offer_end: ?string}
 */
function effective_session_price(array $plan): array
{
    $today   = date('Y-m-d');
    $regular = (float) $plan['price_per_session'];
    $offer   = $plan['offer_price_per_session'] ?? null;

    $hasOffer = ($offer !== null && $offer !== '')
        && ($plan['offer_start'] === null || $plan['offer_start'] === '' || $today >= $plan['offer_start'])
        && ($plan['offer_end']   === null || $plan['offer_end']   === '' || $today <= $plan['offer_end']);

    if ($hasOffer) {
        return ['price' => (float) $offer, 'old' => $regular, 'is_offer' => true, 'offer_end' => $plan['offer_end'] ?: null];
    }
    return ['price' => $regular, 'old' => null, 'is_offer' => false, 'offer_end' => null];
}

/**
 * Monthly price for a plan BEFORE any family discount:
 *   effective per-session price * sessions per month.
 * Returns [ 'session' => effective_session_price(), 'monthly' => float,
 *           'monthly_old' => ?float ].
 */
function plan_monthly(array $plan): array
{
    $eff      = effective_session_price($plan);
    $sessions = (int) $plan['sessions_per_month'];
    return [
        'session'     => $eff,
        'monthly'     => round($eff['price'] * $sessions, 2),
        'monthly_old' => $eff['is_offer'] ? round((float) $eff['old'] * $sessions, 2) : null,
    ];
}

/* -------------------------------------------------------------------------- */
/* Family discount, funding & informational settings                          */
/* -------------------------------------------------------------------------- */

/**
 * The sibling/family discount percentage (admin-configurable, default 10%).
 */
function sibling_discount_percent(): float
{
    return (float) (get_setting('sibling_discount_percent', '10'));
}

/**
 * Apply the family discount to a monthly amount when it applies.
 */
function apply_discount(float $monthly, float $percent): float
{
    if ($percent <= 0) {
        return round($monthly, 2);
    }
    return round($monthly * (1 - $percent / 100), 2);
}

/**
 * Lesson length in minutes (informational, default 45).
 */
function session_minutes(): int
{
    return (int) (get_setting('session_minutes', '45'));
}

/**
 * Available social-assistance / funding sources for the registration form.
 * Keys are stored; labels are localised via t('funding_<key>').
 */
function funding_sources(): array
{
    return ['jobcenter', 'sozialamt', 'wohngeld', 'kinderzuschlag', 'other'];
}

/* -------------------------------------------------------------------------- */
/* Payment methods (admin-managed)                                            */
/* -------------------------------------------------------------------------- */

/**
 * All payment methods (for admin management), ordered.
 */
function get_all_payment_methods(): array
{
    try {
        return db()->query('SELECT * FROM payment_methods ORDER BY sort_order, id')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Active payment methods offered on the registration form, ordered.
 */
function get_active_payment_methods(): array
{
    try {
        return db()->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * The displayed label for a payment method row: the admin-entered label, or a
 * translated fallback for the three built-in keys, or the raw key.
 */
function pm_label(array $method): string
{
    $label = trim((string) ($method['label'] ?? ''));
    if ($label !== '') {
        return $label;
    }
    return match ($method['method_key'] ?? '') {
        'bank_transfer' => t('pay_bank_title'),
        'paypal'        => t('pay_paypal_title'),
        'credit_card'   => t('pay_card_title'),
        default         => (string) ($method['method_key'] ?? ''),
    };
}

/**
 * The displayed description for a payment method row (admin text or fallback).
 */
function pm_desc(array $method): string
{
    $desc = trim((string) ($method['description'] ?? ''));
    if ($desc !== '') {
        return $desc;
    }
    return ($method['method_key'] ?? '') === 'bank_transfer' ? t('pay_bank_desc') : '';
}

/**
 * Cached lookup of the admin label for a method key (used by
 * payment_method_label() when rendering invoices). Returns null if unknown.
 */
function pm_admin_label(string $key): ?string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (get_all_payment_methods() as $m) {
            $map[$m['method_key']] = $m;
        }
    }
    return isset($map[$key]) ? pm_label($map[$key]) : null;
}
