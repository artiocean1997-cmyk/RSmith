<?php
/**
 * Indian GSTIN helpers — format + validation
 * Format: 15 chars — 22AAAAA0000A1Z5
 *  2 digit state + 5 letter PAN + 4 digit + 1 letter + entity + Z + checksum
 */

/**
 * Normalize GSTIN: uppercase, strip spaces/hyphens, keep A–Z / 0–9 only.
 */
function normalizeGstin($value)
{
    $value = strtoupper(trim((string) $value));
    $value = preg_replace('/[^A-Z0-9]/', '', $value);
    if (strlen($value) > 15) {
        $value = substr($value, 0, 15);
    }
    return $value;
}

/**
 * Valid Indian GSTIN pattern (empty allowed — optional field).
 */
function isValidGstin($value, $allowEmpty = true)
{
    $gstin = normalizeGstin($value);
    if ($gstin === '') {
        return (bool) $allowEmpty;
    }
    return (bool) preg_match(
        '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',
        $gstin
    );
}

/**
 * Human-readable validation error, or '' when OK / empty.
 */
function gstinValidationError($value)
{
    $gstin = normalizeGstin($value);
    if ($gstin === '') {
        return '';
    }
    if (strlen($gstin) !== 15) {
        return 'GSTIN must be exactly 15 characters (e.g. 24ABCDE1234F1Z5).';
    }
    if (!isValidGstin($gstin, false)) {
        return 'Invalid GSTIN format. Use: 22AAAAA0000A1Z5';
    }
    return '';
}
