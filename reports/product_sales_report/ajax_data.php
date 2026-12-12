<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';
require_once __DIR__ . '/../../includes/permission_modules.php';
require_once __DIR__ . '/../../includes/sales_order_report_helper.php';
require_once __DIR__ . '/../../includes/product_sales_report_helper.php';

requireLogin();
if (!canAccessMenu('product_sales_report', 'view')) {
    jsonResponse(['ok' => false, 'message' => 'Access denied.'], 403);
}

$action = trim((string) ($_REQUEST['action'] ?? 'report'));

if ($action === 'customers') {
    $company = trim((string) ($_GET['company'] ?? ''));
    jsonResponse([
        'ok' => true,
        'customers' => getSalesOrderReportCustomerOptions($company, 0),
    ]);
}

if ($action === 'subcategories') {
    $categoryId = (int) ($_GET['category_id'] ?? 0);
    $opts = getProductSalesReportSubcategoryOptions($categoryId);
    $list = [];
    foreach ($opts as $id => $name) {
        $list[] = ['id' => (int) $id, 'label' => (string) $name];
    }
    jsonResponse(['ok' => true, 'items' => $list]);
}

if ($action === 'products') {
    $categoryId = (int) ($_GET['category_id'] ?? 0);
    $subcategoryId = (int) ($_GET['subcategory_id'] ?? 0);
    $opts = getProductSalesReportProductOptions($categoryId, $subcategoryId);
    $list = [];
    foreach ($opts as $id => $name) {
        $list[] = ['id' => (int) $id, 'label' => (string) $name];
    }
    jsonResponse(['ok' => true, 'items' => $list]);
}

$parseYmd = static function ($raw) {
    $raw = trim((string) $raw);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return $raw;
    }
    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    return '';
};

$type = strtolower(trim((string) ($_REQUEST['type'] ?? 'month')));
if (!in_array($type, ['month', 'day', 'year'], true)) {
    $type = 'month';
}

$report = fetchProductSalesReport([
    'type' => $type,
    'date_from' => $parseYmd($_REQUEST['date_from'] ?? ''),
    'date_to' => $parseYmd($_REQUEST['date_to'] ?? ''),
    'company' => trim((string) ($_REQUEST['company'] ?? '')),
    'customer_id' => (int) ($_REQUEST['customer_id'] ?? 0),
    'category_id' => (int) ($_REQUEST['category_id'] ?? 0),
    'subcategory_id' => (int) ($_REQUEST['subcategory_id'] ?? 0),
    'product_id' => (int) ($_REQUEST['product_id'] ?? 0),
]);

jsonResponse([
    'ok' => true,
    'type' => $type,
    'periods' => $report['periods'],
    'rows' => $report['rows'],
    'totals' => $report['totals'],
]);
