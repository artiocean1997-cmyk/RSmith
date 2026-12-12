<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';
require_once __DIR__ . '/../../includes/permission_modules.php';
require_once __DIR__ . '/../../includes/sales_order_report_helper.php';

requireLogin();
if (!canAccessMenu('sales_order_report', 'view')) {
    jsonResponse(['ok' => false, 'message' => 'Access denied.'], 403);
}

$action = trim((string) ($_REQUEST['action'] ?? 'report'));

if ($action === 'customers') {
    $company = trim((string) ($_GET['company'] ?? ''));
    $typeId = (int) ($_GET['customer_type_id'] ?? 0);
    $list = getSalesOrderReportCustomerOptions($company, $typeId);
    jsonResponse(['ok' => true, 'customers' => $list]);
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

$report = fetchSalesOrderReport([
    'type' => $type,
    'date_from' => $parseYmd($_REQUEST['date_from'] ?? ''),
    'date_to' => $parseYmd($_REQUEST['date_to'] ?? ''),
    'company' => trim((string) ($_REQUEST['company'] ?? '')),
    'customer_type_id' => (int) ($_REQUEST['customer_type_id'] ?? 0),
    'customer_id' => (int) ($_REQUEST['customer_id'] ?? 0),
]);

jsonResponse([
    'ok' => true,
    'type' => $type,
    'periods' => $report['periods'],
    'rows' => $report['rows'],
    'totals' => $report['totals'],
]);
