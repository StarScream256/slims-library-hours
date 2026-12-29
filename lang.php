<?php
/**
 * Library Hours & Status Banner — Self-Contained Multi-Language Helper
 *
 * Looks up strings in plugins/library_hours/lang/<locale>.php first,
 * then falls back to SLiMS's built-in __() gettext helper.
 */

if (!function_exists('lh_locale')) {
    function lh_locale(): string
    {
        global $sysconf;
        // Check $_GET['select_lang'] first because setcookie() does not update $_COOKIE until the next request
        $raw = $_GET['select_lang']
            ?? $_COOKIE['select_lang']
            ?? ($sysconf['default_lang'] ?? 'en_US');

        return preg_replace('/[^a-zA-Z0-9_]/', '', (string) $raw) ?: 'en_US';
    }
}

if (!function_exists('lht')) {
    function lht(string $text): string
    {
        static $dict = null;
        static $loadedLocale = null;

        $locale = lh_locale();

        if ($dict === null || $loadedLocale !== $locale) {
            $loadedLocale = $locale;
            $langFile = __DIR__ . '/lang/' . $locale . '.php';
            $dict = is_file($langFile) ? (require $langFile) : [];
            if (!is_array($dict)) {
                $dict = [];
            }
        }

        if (isset($dict[$text]) && $dict[$text] !== '') {
            return $dict[$text];
        }

        return function_exists('__') ? __($text) : $text;
    }
}
