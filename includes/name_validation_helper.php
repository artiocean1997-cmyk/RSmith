<?php
/**
 * Text-only name / company field validation (no digits).
 */

if (!function_exists('crmNameTextFieldLabels')) {
    function crmNameTextFieldLabels()
    {
        return [
            'customer_name'       => 'Customer Name',
            'contact_person_name' => 'Contact Person Name',
            'contact_person'      => 'Contact Person',
            'company_name'        => 'Company',
            'full_name'           => 'Full Name',
        ];
    }
}

if (!function_exists('isValidCrmNameText')) {
    /**
     * Letters / spaces / common name punctuation only — digits not allowed.
     */
    function isValidCrmNameText($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return true;
        }
        if (preg_match('/\d/u', $value)) {
            return false;
        }
        // At least one letter (Unicode)
        if (preg_match('/\p{L}/u', $value)) {
            return true;
        }
        return (bool) preg_match('/[a-zA-Z]/', $value);
    }
}

if (!function_exists('crmNameTextFieldLabel')) {
    function crmNameTextFieldLabel($field)
    {
        $map = crmNameTextFieldLabels();
        $field = (string) $field;
        if (isset($map[$field])) {
            return $map[$field];
        }
        // Fallback from field key: contact_person_name → Contact Person Name
        $label = str_replace('_', ' ', $field);
        return ucwords($label);
    }
}

if (!function_exists('validateCrmNameTextFields')) {
    /**
     * Validate known name fields present in $data (non-empty values only).
     *
     * @param array $data
     * @param array|null $fields Field keys to check (default: all known name fields)
     * @return array{ok:bool,error:string,field:string}
     */
    function validateCrmNameTextFields(array $data, $fields = null)
    {
        if ($fields === null) {
            $fields = array_keys(crmNameTextFieldLabels());
        }
        foreach ($fields as $field) {
            $field = (string) $field;
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = trim((string) ($data[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            if (!isValidCrmNameText($value)) {
                $label = crmNameTextFieldLabel($field);
                return [
                    'ok'    => false,
                    'error' => $label . ' must be text only (numbers are not allowed).',
                    'field' => $field,
                ];
            }
        }
        return ['ok' => true, 'error' => '', 'field' => ''];
    }
}
