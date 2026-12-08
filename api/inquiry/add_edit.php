<?php
/**
 * Ocean CRM API — Inquiry Add / Edit
 *
 * POST /api/inquiry/add_edit
 * Auth: Bearer token
 * Body: inquiry fields (id=0 add, id>0 edit)
 */
$_GET['action'] = 'inquiry_add_edit';
require dirname(__DIR__, 2) . '/api.php';
