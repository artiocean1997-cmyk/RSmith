<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/share_product_stock_helper.php';

requireLogin();
ensureShareProductStockTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('share_product_stock/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('share_product_stock', 'edit');
    $existing = getShareProductStockRow($id);
    if (!$existing || !canAccessShareProductStockRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('share_product_stock/index.php'));
        exit;
    }
} else {
    requireAccess('share_product_stock', 'add');
}
$result = saveShareProductStock($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['share_product_stock_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['share_product_stock_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('share_product_stock/edit.php?id=' . $id) : app_url('share_product_stock/add.php');
    header('Location: ' . $redir);
    exit;
}
$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('share_product_stock/index.php?msg=' . $msg));
exit;