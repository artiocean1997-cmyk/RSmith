<?php
function xf($s)
{
    $map = [
        'includes/quotation_helper.php' => 'includes/sales_order_helper.php',
        "'quotation'" => "'sales_orders'",
        'quotation/' => 'sales_orders/',
        "sidebarActive = 'quotation'" => "sidebarActive = 'sales_orders'",
        'quotation_items' => 'sales_order_items',
        'quotation_no' => 'sales_order_no',
        'quotation_date' => 'sales_order_date',
        ' FROM quotation ' => ' FROM sales_orders ',
        'UPDATE quotation ' => 'UPDATE sales_orders ',
        'INSERT INTO quotation ' => 'INSERT INTO sales_orders ',
        'ensureQuotationTables' => 'ensureSalesOrderTables',
        'getQuotationRow' => 'getSalesOrderRow',
        'getQuotationItems' => 'getSalesOrderItems',
        'saveQuotationItems' => 'saveSalesOrderItems',
        'saveQuotation' => 'saveSalesOrder',
        'softDeleteQuotation' => 'softDeleteSalesOrder',
        'restoreQuotation' => 'restoreSalesOrder',
        'canAccessQuotationRecord' => 'canAccessSalesOrderRecord',
        'quotationAjaxListJson' => 'salesOrderAjaxListJson',
        'generateQuotationNo' => 'generateSalesOrderNo',
        'isQuotationNoAuto' => 'isSalesOrderNoAuto',
        'getQuotationNoPrefix' => 'getSalesOrderNoPrefix',
        'getQuotationNoMode' => 'getSalesOrderNoMode',
        'sanitizeQuotationHtml' => 'sanitizeSalesOrderHtml',
        'getQuotationCustomerOptions' => 'getSalesOrderCustomerOptions',
        'getQuotationProductOptions' => 'getSalesOrderProductOptions',
        'quotation_form_error' => 'sales_order_form_error',
        'quotation_form_flash' => 'sales_order_form_flash',
        'quotationForm' => 'salesOrderForm',
        '$quotationItems' => '$salesOrderItems',
        '@var array $quotationItems' => '@var array $salesOrderItems',
        'quotationItems' => 'salesOrderItems',
        'QUOTATION_AJAX_URL' => 'SALES_ORDER_AJAX_URL',
        'quotationTable' => 'salesOrderTable',
        'quotationFilter' => 'salesOrderFilter',
        'quotationSettings' => 'salesOrderSettings',
        'quotation_list.js' => 'sales_order_list.js',
        'quotation_form.js' => 'sales_order_form.js',
        "requireAccess('quotation" => "requireAccess('sales_orders",
        "canAccess('quotation" => "canAccess('sales_orders",
    ];
    foreach ($map as $from => $to) {
        $s = str_replace($from, $to, $s);
    }
    $s = str_replace('quotation_id', 'sales_order_id', $s);
    $label = [
        'Quotation helper' => 'Sales Order helper',
        'Quotation list' => 'Sales order list',
        'Quotation form' => 'Sales order form',
        'Add Quotation' => 'Add Sales Order',
        'Edit Quotation' => 'Edit Sales Order',
        'View Quotation' => 'View Sales Order',
        'Back to Quotation' => 'Back to Sales Orders',
        'Quotation added' => 'Sales order added',
        'Quotation updated' => 'Sales order updated',
        'Quotation deleted' => 'Sales order deleted',
        'Quotation restored' => 'Sales order restored',
        'Delete Quotation' => 'Delete Sales Order',
        'Restore Quotation' => 'Restore Sales Order',
        'Quotation No' => 'Sales Order No',
        'Quotation Date' => 'Sales Order Date',
        'Quotation Details' => 'Sales Order Details',
        "pageTitle = 'Quotation'" => "pageTitle = 'Sales Orders'",
        '$pageTitle = \'Quotation\'' => '$pageTitle = \'Sales Orders\'',
        'quotations' => 'sales orders',
        'Quotation' => 'Sales order',
    ];
    foreach ($label as $from => $to) {
        $s = str_replace($from, $to, $s);
    }
    return $s;
}

$base = dirname(__DIR__);
foreach (glob($base . '/sales_orders/*.php') as $f) {
    file_put_contents($f, xf(file_get_contents($f)));
}
foreach ([
    $base . '/includes/sales_order_helper.php',
    $base . '/assets/js/sales_order_list.js',
    $base . '/assets/js/sales_order_form.js',
] as $f) {
    if (is_file($f)) {
        file_put_contents($f, xf(file_get_contents($f)));
    }
}
echo "transform ok\n";