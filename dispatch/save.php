<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';

requireLogin();
ensureDispatchTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('dispatch', 'edit');
    $existing = getDispatchRow($id);
    if (!$existing || !canAccessDispatchRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('dispatch/index.php'));
        exit;
    }
} else {
    requireAccess('dispatch', 'add');
}
$result = saveDispatch($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['dispatch_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['dispatch_form_flash'] = $_POST;
    if (!empty($result['add_stock_url'])) {
        $_SESSION['dispatch_add_stock_url'] = (string) $result['add_stock_url'];
    }
    if (!empty($result['stock_short']) && is_array($result['stock_short'])) {
        $_SESSION['dispatch_stock_short'] = $result['stock_short'];
    } else {
        unset($_SESSION['dispatch_stock_short']);
    }
    $soId = (int) ($_POST['sales_order_id'] ?? 0);
    if ($id > 0) {
        $redir = app_url('dispatch/edit.php?id=' . $id);
    } else {
        $redir = app_url('dispatch/add.php' . ($soId > 0 ? ('?sales_order_id=' . $soId) : ''));
        $wh = (int) ($_POST['warehouse_id'] ?? 0);
        if ($wh > 0) {
            $redir .= ($soId > 0 ? '&' : '?') . 'warehouse_id=' . $wh;
        }
    }
    header('Location: ' . $redir);
    exit;
}
$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('dispatch/index.php?msg=' . $msg));
exit;
