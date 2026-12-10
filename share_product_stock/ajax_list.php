<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/share_product_stock_helper.php';
requireLogin();
requireAccess('share_product_stock', 'view');
jsonResponse(shareProductStockAjaxListJson());