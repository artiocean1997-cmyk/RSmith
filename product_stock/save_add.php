<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';

requireLogin();
requireAccess('product_stock', 'edit');
ensureProductStockTables();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('product_stock/add.php'));
    exit;
}

$result = saveManualStockAdd($_POST, (int) ($_SESSION['user_id'] ?? 0));
$return = trim((string) ($_POST['return'] ?? ''));
if ($return !== '' && strpos($return, 'http') === 0) {
    $return = '';
}

if (!$result['ok']) {
    $_SESSION['stock_add_error'] = (string) ($result['error'] ?? 'Add stock failed.');
    $q = [];
    if ((int) ($_POST['warehouse_id'] ?? 0) > 0) {
        $q[] = 'warehouse_id=' . (int) $_POST['warehouse_id'];
    }
    if ((int) ($_POST['product_id'] ?? 0) > 0) {
        $q[] = 'product_id=' . (int) $_POST['product_id'];
    }
    if ((int) ($_POST['variant_id'] ?? 0) > 0) {
        $q[] = 'variant_id=' . (int) $_POST['variant_id'];
    }
    if ($return !== '') {
        $q[] = 'return=' . rawurlencode($return);
    }
    header('Location: ' . app_url('product_stock/add.php' . ($q !== [] ? ('?' . implode('&', $q)) : '')));
    exit;
}

if ($return !== '') {
    $sep = (strpos($return, '?') !== false) ? '&' : '?';
    header('Location: ' . app_url($return . $sep . 'stock=added'));
    exit;
}
header('Location: ' . app_url('product_stock/index.php?msg=added'));
exit;
