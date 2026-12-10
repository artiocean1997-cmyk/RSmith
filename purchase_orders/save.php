<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';

requireLogin();
ensurePurchaseOrderTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('purchase_orders/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
$id > 0 ? requireAccess('purchase_orders', 'edit') : requireAccess('purchase_orders', 'add');
if ($id > 0) {
    $existing = getPurchaseOrderRow($id);
    if (!$existing || !canAccessPurchaseOrderRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('purchase_orders/index.php'));
        exit;
    }
}
$result = savePurchaseOrder($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['po_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['po_form_flash'] = $_POST;
    header('Location: ' . app_url($id > 0 ? 'purchase_orders/edit.php?id=' . $id : 'purchase_orders/add.php'));
    exit;
}
header('Location: ' . app_url('purchase_orders/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;