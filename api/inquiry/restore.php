<?php
/**
 * Ocean CRM API — Inquiry Restore
 *
 * POST /api/inquiry/restore
 * Auth: Bearer token
 * Body: { "id": <inquiry_id> }
 */
$_GET['action'] = 'inquiry_restore';
require dirname(__DIR__, 2) . '/api.php';
