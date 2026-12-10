<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';

requireLogin();
requireAccess('sales_orders', 'delete');
ensureSalesOrderTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getSalesOrderRow($id) : null;
$ok = ($row && canAccessSalesOrderRecord($row)) ? softDeleteSalesOrder($id) : false;

if ($ajax) {
    jsonResponse([
        'ok' => $ok,
        'message' => $ok ? 'Sales order deleted.' : 'Delete failed.',
    ], $ok ? 200 : 500);
}

dbRedirect(app_url('sales_orders/index.php?msg=' . ($ok ? 'deleted' : 'error')));
