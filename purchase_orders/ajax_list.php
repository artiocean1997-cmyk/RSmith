<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
requireLogin();
requireAccess('purchase_orders', 'view');
jsonResponse(purchaseOrderAjaxListJson());