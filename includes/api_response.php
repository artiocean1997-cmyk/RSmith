<?php
/**
 * Ocean CRM — Common API Response Model
 *
 * Success (status true):
 * {
 *   "status": true,
 *   "message": "Inquiry added.",
 *   "data": { ... },
 *   "extraData": { ... }   // only when present / non-empty
 * }
 *
 * Fail (status false):
 * {
 *   "status": false,
 *   "message": "Customer Name is required.",
 *   "data": null
 * }
 */
class ApiResponse
{
    /**
     * Whether extraData should be included in the JSON response.
     *
     * @param mixed $value
     * @return bool
     */
    public static function hasExtraDataContent($value)
    {
        if ($value === null || $value === false || $value === '') {
            return false;
        }
        if (is_array($value)) {
            return $value !== [];
        }
        return true;
    }

    /**
     * Recursively cast id / *_id fields to strings for mobile clients.
     * Pagination counters stay integers (and bool flags untouched).
     *
     * @param mixed $value
     * @param array $keepIntKeys   Keys left as integers (set via $extra['_int_id_keys'])
     * @param array $nestedIntKeys parentKey => [keys] left as integers only directly inside that parent
     *                             (set via $extra['_nested_int_id_keys'])
     * @param array $levelIntKeys  Integer keys for the current level (internal)
     * @return mixed
     */
    public static function stringifyIdFields($value, array $keepIntKeys = [], array $nestedIntKeys = [], array $levelIntKeys = [])
    {
        if (!is_array($value)) {
            return $value;
        }
        static $paginationKeys = [
            'current_page' => true,
            'per_page' => true,
            'total_records' => true,
            'total_pages' => true,
            'page' => true,
            'limit' => true,
            'offset' => true,
            'total' => true,
            'draw' => true,
            'recordsTotal' => true,
            'recordsFiltered' => true,
            'records_total' => true,
            'records_filtered' => true,
            'has_next_page' => true,
            'has_prev_page' => true,
        ];
        $out = [];
        foreach ($value as $k => $v) {
            $key = (string) $k;
            if (is_array($v)) {
                $out[$k] = self::stringifyIdFields($v, $keepIntKeys, $nestedIntKeys, $nestedIntKeys[$key] ?? []);
                continue;
            }
            if (in_array($key, $keepIntKeys, true) || in_array($key, $levelIntKeys, true)) {
                $out[$k] = (int) ($v ?? 0);
                continue;
            }
            if (isset($paginationKeys[$key])) {
                $out[$k] = $v;
                continue;
            }
            if ($key === 'id' || substr($key, -3) === '_id') {
                $out[$k] = ($v === null || $v === false) ? '' : (string) $v;
                continue;
            }
            $out[$k] = $v;
        }
        return $out;
    }

    /**
     * Build response array (no output).
     *
     * @param bool        $status
     * @param string      $message
     * @param mixed|null  $data     Always present in JSON; null on fail unless details passed
     * @param array       $extra    Extra top-level keys (e.g. token on login)
     * @return array
     */
    public static function make($status, $message, $data = null, array $extra = [])
    {
        $ok = (bool) $status;
        $out = [
            'status'  => $ok,
            'message' => (string) $message,
        ];

        // Lift extraData from data{} or $extra — top-level only when it has content
        $extraData = null;
        if (is_array($data) && array_key_exists('extraData', $data)) {
            $extraData = $data['extraData'];
            unset($data['extraData']);
        }
        if (array_key_exists('extraData', $extra)) {
            $extraData = $extra['extraData'];
            unset($extra['extraData']);
        }

        $keepIntKeys = [];
        if (isset($extra['_int_id_keys']) && is_array($extra['_int_id_keys'])) {
            $keepIntKeys = $extra['_int_id_keys'];
        }
        unset($extra['_int_id_keys']);
        // Integer only at the top level of data (nested ids stay strings)
        $topIntKeys = [];
        if (isset($extra['_top_int_id_keys']) && is_array($extra['_top_int_id_keys'])) {
            $topIntKeys = $extra['_top_int_id_keys'];
        }
        unset($extra['_top_int_id_keys']);
        $nestedIntKeys = [];
        if (isset($extra['_nested_int_id_keys']) && is_array($extra['_nested_int_id_keys'])) {
            $nestedIntKeys = $extra['_nested_int_id_keys'];
        }
        unset($extra['_nested_int_id_keys']);

        if ($extra !== []) {
            $extra = self::stringifyIdFields($extra, $keepIntKeys);
        }
        if (is_array($data)) {
            $data = self::stringifyIdFields($data, $keepIntKeys, $nestedIntKeys);
            foreach ($topIntKeys as $k) {
                if (array_key_exists($k, $data)) {
                    $data[$k] = (int) ($data[$k] ?? 0);
                }
            }
        }

        foreach ($extra as $k => $v) {
            if ($k === 'status' || $k === 'ok' || $k === 'message' || $k === 'data' || $k === 'extraData') {
                continue;
            }
            $out[$k] = $v;
        }

        if ($data !== null || $ok) {
            $out['data'] = $data;
        }

        if (self::hasExtraDataContent($extraData)) {
            $out['extraData'] = is_array($extraData)
                ? self::stringifyIdFields($extraData)
                : $extraData;
        }

        return $out;
    }

    /** status: true */
    public static function success($message = 'OK', $data = null, $httpCode = 200, array $extra = [])
    {
        self::send(true, $message, $data, $httpCode, $extra);
    }

    /** status: false */
    public static function fail($message = 'Failed.', $data = null, $httpCode = 400, array $extra = [])
    {
        self::send(false, $message, $data, $httpCode, $extra);
    }

    /** Alias — status: false */
    public static function error($message = 'Failed.', $data = null, $httpCode = 400, array $extra = [])
    {
        self::fail($message, $data, $httpCode, $extra);
    }

    /** Send JSON + exit */
    public static function send($status, $message, $data = null, $httpCode = 200, array $extra = [])
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        http_response_code((int) $httpCode);
        echo json_encode(
            self::make($status, $message, $data, $extra),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if (function_exists('closeDBConnection')) {
            closeDBConnection();
        }
        exit;
    }
}
