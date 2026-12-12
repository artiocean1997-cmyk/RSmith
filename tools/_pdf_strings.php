<?php
$b = file_get_contents(__DIR__ . '/../uploads/pdf/sales_order/SO-2026-0001.pdf');
foreach (['Customer', 'kiyan', 'Billing', 'SALES', 'Compressor', 'Delivery', 'Authorised'] as $s) {
    echo $s . '=' . (strpos($b, $s) !== false ? 'yes' : 'no') . "\n";
}
