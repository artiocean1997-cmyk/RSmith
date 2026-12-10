<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';
requireLogin();
requireAccess('product_stock', 'view');
jsonResponse(productStockHistoryAjaxListJson());