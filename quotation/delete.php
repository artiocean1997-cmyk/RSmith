<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';

requireLogin();
requireAccess('quotation', 'delete');
ensureQuotationTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getQuotationRow($id) : null;
$ok = ($row && canAccessQuotationRecord($row)) ? softDeleteQuotation($id) : false;

if ($ajax) {
    jsonResponse([
        'ok' => $ok,
        'message' => $ok ? 'Quotation deleted.' : 'Delete failed.',
    ], $ok ? 200 : 500);
}

dbRedirect(app_url('quotation/index.php?msg=' . ($ok ? 'deleted' : 'error')));
