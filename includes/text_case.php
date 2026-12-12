<?php
/**
 * Text case helpers — details UPPERCASE, emails lowercase,
 * names Title Case, usernames/addresses lowercase where needed.
 */

if (!function_exists('forceDetailUpper')) {
    function forceDetailUpper($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($value, 'UTF-8');
        }
        return strtoupper($value);
    }
}

if (!function_exists('forceDetailLower')) {
    function forceDetailLower($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }
        return strtolower($value);
    }
}

/**
 * Full name style: each word's first letter uppercase, rest lowercase.
 * e.g. "rahul kumar" → "Rahul Kumar"
 */
if (!function_exists('forceNameTitle')) {
    function forceNameTitle($value)
    {
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));
        if ($value === '') {
            return '';
        }
        $lower = function_exists('mb_strtolower')
            ? mb_strtolower($value, 'UTF-8')
            : strtolower($value);
        if (function_exists('mb_convert_case')) {
            return mb_convert_case($lower, MB_CASE_TITLE, 'UTF-8');
        }
        return ucwords($lower);
    }
}

if (!function_exists('forceEmailLower')) {
    function forceEmailLower($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }
        return strtolower($value);
    }
}
