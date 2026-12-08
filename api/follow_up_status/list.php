<?php
/**
 * Ocean CRM API — Follow-Up Status List
 *
 * GET|POST /api/follow_up_status/list
 * Auth: Bearer token (optional header Role: admin | sales_person)
 */
$_GET['action'] = 'follow_up_status_list';
require dirname(__DIR__, 2) . '/api.php';

