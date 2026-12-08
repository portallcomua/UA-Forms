<?php
/**
 * Locale helper for UA Forms.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('uaf_t')) {
    /**
     * Return Ukrainian text for Ukrainian WordPress locales and English otherwise.
     *
     * @param string $uk Ukrainian text.
     * @param string $en English text.
     * @return string
     */
    function uaf_t($uk, $en) {
        $locale = strtolower((string) get_locale());
        return strpos($locale, 'uk') === 0 ? (string) $uk : (string) $en;
    }
}
