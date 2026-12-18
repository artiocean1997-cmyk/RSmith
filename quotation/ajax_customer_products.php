<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireLogin();
requireAccess('quotation', 'view');

$conn = getDBConnection();
$customerId = (int) ($_GET['customer_id'] ?? ($_POST['customer_id'] ?? 0));
$priceListId = 0;

if ($customerId > 0) {
    $cRes = @$conn->query("SELECT price_list_id FROM customers WHERE id = {$customerId} LIMIT 1");
    if ($cRes && ($cr = $cRes->fetch_assoc())) {
        $priceListId = (int) ($cr['price_list_id'] ?? 0);
    }
}

$items = [];
if ($priceListId > 0) {
    $res = @$conn->query(
        "SELECT pli.product_id,
                COALESCE(NULLIF(pli.product_variant_id, 0), NULLIF(pli.variant_id, 0), 0) AS variant_id,
                pli.rate AS price,
                p.name AS product_name, p.hsn, p.unit, p.gst_rate, p.code AS prod_code,
                v.name AS variant_name, v.code AS var_code
         FROM price_list_items pli
         JOIN master_products p ON p.id = pli.product_id AND p.status = 'active'
         LEFT JOIN master_product_variants v ON v.id = COALESCE(NULLIF(pli.product_variant_id, 0), NULLIF(pli.variant_id, 0), 0)
         WHERE pli.price_list_id = {$priceListId}
         ORDER BY pli.sort_order ASC, pli.id ASC"
    );
} else {
    $res = @$conn->query(
        "SELECT p.id AS product_id,
                IFNULL(v.id, 0) AS variant_id,
                IF(v.id IS NOT NULL AND v.price > 0, v.price, p.price) AS price,
                p.name AS product_name, p.hsn, p.unit, p.gst_rate, p.code AS prod_code,
                IFNULL(v.name, '') AS variant_name, IFNULL(v.code, '') AS var_code
         FROM master_products p
         LEFT JOIN master_product_variants v ON v.product_id = p.id AND v.status = 'active'
         WHERE p.status = 'active'
         ORDER BY p.name ASC, v.id ASC"
    );
}

if ($res) {
    while ($r = $res->fetch_assoc()) {
        $pid = (int) ($r['product_id'] ?? 0);
        $vid = (int) ($r['variant_id'] ?? 0);
        $pName = trim((string) ($r['product_name'] ?? ''));
        $vName = trim((string) ($r['variant_name'] ?? ''));
        $code = trim((string) ($vid > 0 && ($r['var_code'] ?? '') !== '' ? $r['var_code'] : ($r['prod_code'] ?? '')));
        $label = $pName;
        if ($vName !== '') {
            $label .= ' - ' . $vName;
        }
        if ($code !== '') {
            $label .= ' (' . $code . ')';
        }
        $items[] = [
            'product_id' => $pid,
            'variant_id' => $vid,
            'label'      => $label,
            'hsn'        => (string) ($r['hsn'] ?? ''),
            'unit'       => (string) ($r['unit'] ?? ''),
            'price'      => (float) ($r['price'] ?? 0),
            'gst_rate'   => (float) ($r['gst_rate'] ?? 0),
        ];
    }
}

jsonResponse(['ok' => true, 'price_list_id' => $priceListId, 'items' => $items]);
