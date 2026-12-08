<?php
/**
 * Ocean CRM API — App Configuration (Version, Force Update & Maintenance Mode)
 *
 * GET|POST /api/app-configuration
 * Public endpoint (no auth required so mobile app can check maintenance before login)
 */
$_GET['action'] = 'app_configuration';
require dirname(__DIR__) . '/api.php';

