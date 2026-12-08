<?php
/**
 * Ocean CRM API — Inquiry List
 *
 * GET|POST /api/inquiry/list
 * Auth: Bearer token
 * Query/Body: search, status, filters...
 */
$_GET['action'] = 'inquiry_list';
require dirname(__DIR__, 2) . '/api.php';
