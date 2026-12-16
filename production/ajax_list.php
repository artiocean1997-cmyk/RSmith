<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/production_helper.php';

requireLogin();
if (!canAccess('production', 'view') && !(function_exists('isProductionRole') && isProductionRole() && canAccess('sales_orders', 'view'))) {
    requireAccess('production', 'view');
}
jsonResponse(productionAjaxListJson());
