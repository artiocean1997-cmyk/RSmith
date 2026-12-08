<?php
/**
 * Ocean CRM API — Inquiry Status List
 *
 * GET|POST /api/inquiry_status/list
 * Auth: Bearer token (optional header Role: admin | sales_person)
 */
$_GET['action'] = 'inquiry_status_list';
require dirname(__DIR__, 2) . '/api.php';

