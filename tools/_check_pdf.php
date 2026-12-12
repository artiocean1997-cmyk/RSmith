<?php
require __DIR__ . '/../config/app.php';
require __DIR__ . '/../includes/sales_order_helper.php';
require __DIR__ . '/../includes/document_pdf_helper.php';

$conn = getDBConnection();
$res = $conn->query('SELECT id FROM sales_orders WHERE status = \'active\' ORDER BY id DESC LIMIT 1');
$id = 0;
if ($res && ($r = $res->fetch_assoc())) {
    $id = (int) $r['id'];
}
$row = $id > 0 ? getSalesOrderRow($id) : null;
if (!$row) {
    echo "no sales order\n";
    exit(1);
}
$items = getSalesOrderItems($id);
$path = crmDocumentPdfStoragePath('sales_order', (string) $row['sales_order_no']);
if (is_file($path)) {
    @unlink($path);
}
$out = crmOutputSalesOrderPdf($row, $items, [
    'dest' => 'F',
    'file' => $path,
    'terms_html' => '',
    'watermark' => true,
]);
echo "id=$id saved=$out size=" . filesize($out) . "\n";
echo 'customer=' . ($row['customer_name'] ?? '') . ' phone=' . ($row['phone'] ?? '') . "\n";
