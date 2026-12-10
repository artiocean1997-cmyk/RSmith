<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';

requireLogin();
ensurePriceListTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('price_list/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('price_list', 'edit');
    $existing = getPriceListRow($id);
    if (!$existing || !canAccessPriceListRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('price_list/index.php'));
        exit;
    }
} else {
    requireAccess('price_list', 'add');
}
$result = savePriceList($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['price_list_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['price_list_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('price_list/edit.php?id=' . $id) : app_url('price_list/add.php');
    header('Location: ' . $redir);
    exit;
}
$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('price_list/index.php?msg=' . $msg));
exit;
