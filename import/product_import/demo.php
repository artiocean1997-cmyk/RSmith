<?php
/**
 * Download Product Import demo CSV (same fields as Product add — no image).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';
require_once __DIR__ . '/../../includes/permission_modules.php';
require_once __DIR__ . '/../../includes/product_import_helper.php';

requireLogin();
requireAccessMenu('product_import', 'view');

$csv = productImportBuildDemoCsv();
$filename = 'product_import_demo.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');
echo $csv;
exit;
