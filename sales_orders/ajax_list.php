<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';

requireLogin();
requireAccess('sales_orders', 'view');
ensureSalesOrderTables();
jsonResponse(salesOrderAjaxListJson());
