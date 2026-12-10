<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/stock_transfer_helper.php';
requireLogin();
requireAccess('stock_transfers', 'view');
jsonResponse(stockTransferAjaxListJson());