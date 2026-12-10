<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/share_product_stock_helper.php';

requireLogin();
requireAccess('share_product_stock', 'delete');
ensureShareProductStockTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getShareProductStockRow($id) : null;
$ok = ($row && canAccessShareProductStockRecord($row)) ? softDeleteShareProductStock($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Share record deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('share_product_stock/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;