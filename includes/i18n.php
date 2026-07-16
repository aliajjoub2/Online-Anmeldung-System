<?php
/**
 * i18n.php
 * -----------------------------------------------------------------------------
 * Tiny internationalisation layer.
 *
 *   - Supported languages: German (default), Arabic, English, Russian, Persian.
 *   - The active language is stored in the session and can be switched via a
 *     ?lang=xx query parameter (handled in bootstrap.php).
 *   - t('key') returns the translated string for the current language, falling
 *     back to German (the default) and finally to the key itself.
 *   - Arabic and Persian are right-to-left; the others are left-to-right.
 */

if (!defined('DEFAULT_LANG')) {
    define('DEFAULT_LANG', 'de'); // German is the primary language
}

/**
 * List of supported languages: code => [native label, text direction].
 * The order here is the order shown in the language switcher.
 */
function supported_languages(): array
{
    return [
        'de' => ['label' => 'Deutsch',  'dir' => 'ltr'],
        'ar' => ['label' => 'العربية',  'dir' => 'rtl'],
        'en' => ['label' => 'English',  'dir' => 'ltr'],
        'ru' => ['label' => 'Русский',  'dir' => 'ltr'],
        'fa' => ['label' => 'فارسی',    'dir' => 'rtl'],
    ];
}

/**
 * The currently active language code (validated, defaults to German).
 */
function current_lang(): string
{
    $lang = $_SESSION['lang'] ?? DEFAULT_LANG;
    return array_key_exists($lang, supported_languages()) ? $lang : DEFAULT_LANG;
}

/**
 * Persist the chosen language in the session (only if supported).
 */
function set_lang(string $lang): void
{
    if (array_key_exists($lang, supported_languages())) {
        $_SESSION['lang'] = $lang;
    }
}

/**
 * Text direction ('rtl' | 'ltr') for the active language.
 */
function lang_dir(): string
{
    return supported_languages()[current_lang()]['dir'];
}

/**
 * Load (and cache) the translation array for a given language file.
 */
function load_translations(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $file = __DIR__ . '/../lang/' . $lang . '.php';
    $cache[$lang] = is_file($file) ? (array) require $file : [];
    return $cache[$lang];
}

/**
 * Translate a key for the current language.
 *
 * @param string $key   translation key
 * @param array  $repl  optional {placeholder} => value replacements
 */
function t(string $key, array $repl = []): string
{
    $text = load_translations(current_lang())[$key]
        ?? load_translations(DEFAULT_LANG)[$key]
        ?? $key;

    foreach ($repl as $k => $v) {
        $text = str_replace('{' . $k . '}', (string) $v, $text);
    }
    return $text;
}
