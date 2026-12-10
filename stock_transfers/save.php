<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/stock_transfer_helper.php';
requireLogin();
ensureStockTransferTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('stock_transfers/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
$id > 0 ? requireAccess('stock_transfers', 'edit') : requireAccess('stock_transfers', 'add');
if ($id > 0) {
    $existing = getStockTransferRow($id);
    if (!$existing || !canAccessStockTransferRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('stock_transfers/index.php'));
        exit;
    }
}
$result = saveStockTransfer($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['st_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['st_form_flash'] = $_POST;
    header('Location: ' . app_url($id > 0 ? 'stock_transfers/edit.php?id=' . $id : 'stock_transfers/add.php'));
    exit;
}
header('Location: ' . app_url('stock_transfers/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;