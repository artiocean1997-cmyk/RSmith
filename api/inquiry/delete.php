<?php
/**
 * Ocean CRM API — Inquiry Delete
 *
 * POST /api/inquiry/delete
 * Auth: Bearer token
 * Body: { "id": <inquiry_id> }
 */
$_GET['action'] = 'inquiry_delete';
require dirname(__DIR__, 2) . '/api.php';
