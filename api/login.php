<?php
/**
 * Ocean CRM API — Login
 *
 * POST /api/login
 * Body: username, password, role (admin|sales_person)
 */
$_GET['action'] = 'login';
require dirname(__DIR__) . '/api.php';
