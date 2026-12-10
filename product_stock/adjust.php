<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';

requireLogin();
requireAccess('product_stock', 'edit');
ensureProductStockTables();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('product_stock/index.php'));
    exit;
}

$result = saveManualStockAdjust($_POST, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['stock_adjust_error'] = (string) ($result['error'] ?? 'Adjust failed.');
}
header('Location: ' . app_url('product_stock/index.php' . ($result['ok'] ? '?msg=adjusted' : '?msg=error')));
exit;