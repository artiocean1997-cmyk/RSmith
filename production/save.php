<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/production_helper.php';

requireLogin();
ensureProductionTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('production/index.php'));
    exit;
}
if (!canAccess('production', 'add') && !canAccess('production', 'edit') && !canAccess('sales_orders', 'edit')) {
    header('Location: ' . app_url('dashboard.php') . '?msg=denied');
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$soId = (int) ($_POST['sales_order_id'] ?? 0);
$result = saveProduction($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['production_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['production_form_flash'] = $_POST;
    $existingId = (int) ($result['id'] ?? 0);
    if ($id <= 0 && $existingId > 0 && stripos((string) ($result['error'] ?? ''), 'already exists') !== false) {
        header('Location: ' . app_url('production/view.php?id=' . $existingId));
        exit;
    }
    if ($id > 0) {
        header('Location: ' . app_url('production/edit.php?id=' . $id));
    } else {
        header('Location: ' . app_url('production/add.php?sales_order_id=' . $soId));
    }
    exit;
}
header('Location: ' . app_url('production/view.php?id=' . (int) $result['id'] . '&msg=saved'));
exit;
