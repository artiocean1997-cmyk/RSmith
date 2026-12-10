<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';

requireLogin();
requireAccess('purchase_orders', 'edit');
ensurePurchaseOrderTables();

$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$result = approvePurchaseOrder($id);

$wantsJson = (
    (!empty($_GET['ajax']) || !empty($_POST['ajax']))
    || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => !empty($result['ok']),
        'message' => (string) ($result['message'] ?? ''),
    ]);
    exit;
}

header('Location: ' . app_url('purchase_orders/index.php' . (!empty($result['ok']) ? '?msg=updated' : '')));
exit;
