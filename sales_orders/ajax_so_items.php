<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';

requireLogin();
requireAccess('dispatch', 'view');
ensureSalesOrderTables();

$soId = (int) ($_GET['so_id'] ?? 0);
$items = $soId > 0 ? getSalesOrderItemsForDispatch($soId) : [];
$out = [];
foreach ($items as $it) {
    $out[] = [
        'id' => (int) ($it['id'] ?? 0),
        'product_id' => (int) ($it['product_id'] ?? 0),
        'product_name' => (string) ($it['product_name'] ?? ''),
        'unit' => (string) ($it['unit'] ?? ''),
        'qty' => (float) ($it['qty'] ?? 0),
    ];
}
jsonResponse(['items' => $out]);