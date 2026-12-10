<?php
/**
 * TEMP: Packing Slip module disabled.
 * Comment out / delete this require from pages to re-enable.
 */
if (!defined('PACKING_SLIP_MODULE_ENABLED') || !PACKING_SLIP_MODULE_ENABLED) {
    if (!function_exists('app_url')) {
        require_once dirname(__DIR__) . '/config/app.php';
    }
    header('Location: ' . app_url('dashboard.php'));
    exit;
}
