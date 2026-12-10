<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/stock_transfer_helper.php';
requireLogin();
requireAccess('stock_transfers', 'delete');
ensureStockTransferTables();
$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && $_GET['ajax'] === '1';
$row = $id > 0 ? getStockTransferRow($id) : null;
$ok = ($row && canAccessStockTransferRecord($row)) ? softDeleteStockTransfer($id) : false;
if ($ajax) jsonResponse(['ok' => $ok, 'message' => $ok ? 'Deleted.' : 'Failed.'], $ok ? 200 : 500);
header('Location: ' . app_url('stock_transfers/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;