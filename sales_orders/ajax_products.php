<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';

requireLogin();
requireAccess('sales_orders', 'view');
ensureSalesOrderTables();

$customerId = (int) ($_POST['customer_id'] ?? ($_GET['customer_id'] ?? 0));
$priceListId = (int) ($_POST['price_list_id'] ?? ($_GET['price_list_id'] ?? 0));
if ($priceListId <= 0 && $customerId > 0) {
    $priceListId = getCustomerPriceListId($customerId);
}

// Price list assigned → PL products/rates; no price list → all active master products
$options = getSalesOrderProductOptions($priceListId);
$data = [];
foreach ($options as $pid => $op) {
    $variants = !empty($op['variants']) && is_array($op['variants']) ? $op['variants'] : [];
    if ($variants !== []) {
        foreach ($variants as $v) {
            $vPrice = (float) ($v['price'] ?? 0);
            if ($vPrice <= 0) {
                $vPrice = (float) ($op['price'] ?? 0);
            }
            $data[] = [
                'value' => (int) $pid . ':' . (int) $v['id'],
                'label' => (string) ($v['label'] ?? crmProductOptionLabel($op, $v)),
                'product_id' => (int) $pid,
                'variant_id' => (int) $v['id'],
                'hsn' => (string) ($op['hsn'] ?? ''),
                'unit' => (string) ($op['unit'] ?? ''),
                'price' => $vPrice,
                'gst_rate' => (float) ($op['gst_rate'] ?? 0),
                'description' => (string) ($op['description'] ?? ''),
            ];
        }
    } else {
        $data[] = [
            'value' => (int) $pid . ':0',
            'label' => (string) ($op['label'] ?? crmProductOptionLabel($op)),
            'product_id' => (int) $pid,
            'variant_id' => 0,
            'hsn' => (string) ($op['hsn'] ?? ''),
            'unit' => (string) ($op['unit'] ?? ''),
            'price' => (float) ($op['price'] ?? 0),
            'gst_rate' => (float) ($op['gst_rate'] ?? 0),
            'description' => (string) ($op['description'] ?? ''),
        ];
    }
}

jsonResponse([
    'ok' => true,
    'price_list_id' => $priceListId,
    'count' => count($data),
    'data' => $data,
]);
