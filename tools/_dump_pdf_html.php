<?php
require __DIR__ . '/../config/app.php';
require __DIR__ . '/../includes/sales_order_helper.php';
require __DIR__ . '/../includes/document_pdf_helper.php';

$row = getSalesOrderRow(1);
$items = getSalesOrderItems(1);
$mapped = $row;
$mapped['quotation_no'] = (string) ($row['sales_order_no'] ?? '');
$mapped['quotation_date'] = (string) ($row['sales_order_date'] ?? '');
$html = crmBuildQuotationPdfHtml($mapped, $items, [
    'doc_title' => 'SALES ORDER',
    'meta_no_label' => 'Sales Order No',
    'show_sign' => false,
    'embed_letterhead_img' => false,
]);
file_put_contents(__DIR__ . '/_pdf_html_snip.html', $html);
foreach (['Customer Details', 'Billing Address', 'Delivery Details', 'kiyan', 'Name:'] as $s) {
    echo $s . '=' . (strpos($html, $s) !== false ? 'YES' : 'NO') . "\n";
}
// show snippet around Customer
$pos = strpos($html, 'Customer Details');
echo substr($html, max(0, $pos - 80), 500) . "\n";
