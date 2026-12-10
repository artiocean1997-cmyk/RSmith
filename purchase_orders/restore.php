<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
requireLogin();
requireAccess('purchase_orders', 'delete');
ensurePurchaseOrderTables();
$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && $_GET['ajax'] === '1';
$ok = $id > 0 ? restorePurchaseOrder($id) : false;
if ($ajax) jsonResponse(['ok' => $ok, 'message' => $ok ? 'Restored.' : 'Failed.'], $ok ? 200 : 500);
header('Location: ' . app_url('purchase_orders/index.php?msg=' . ($ok ? 'restored' : 'error')));
exit;