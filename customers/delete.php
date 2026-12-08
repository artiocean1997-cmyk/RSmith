<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';

requireLogin();
requireAccess('customers', 'delete');
ensureCustomerTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getCustomerRow($id) : null;
$ok = ($row && canAccessCustomerRecord($row)) ? softDeleteCustomer($id) : false;

if ($ajax) {
    jsonResponse([
        'ok' => $ok,
        'message' => $ok ? 'Customer deleted.' : 'Delete failed.',
    ], $ok ? 200 : 500);
}

dbRedirect(app_url('customers/index.php?msg=' . ($ok ? 'deleted' : 'error')));
