<?php
/**
 * Ocean CRM API — Source of Inquiry List
 *
 * GET|POST /api/source_of_inquiry/list
 * Auth: Bearer token (optional header Role: admin | sales_person)
 */
$_GET['action'] = 'source_of_inquiry_list';
require dirname(__DIR__, 2) . '/api.php';

