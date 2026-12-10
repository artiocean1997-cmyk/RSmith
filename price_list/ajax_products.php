<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';

requireLogin();
requireAccess('price_list', 'view');
ensurePriceListTables();
jsonResponse(priceListProductsAjaxJson());
