<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/settings.php';

requireLogin();
requireAccess('inwards', 'view');

$poId = (int) ($_GET['po_id'] ?? $_POST['po_id'] ?? 0);
$po = $poId > 0 ? getPurchaseOrderRow($poId) : null;
if (!$po || !dbIsStatusActive($po['status'] ?? 0)) {
    jsonResponse(['ok' => false, 'message' => 'Purchase order not found.', 'items' => []]);
}
if (!canCreateInwardFromPurchaseOrder($po['po_status'] ?? '')) {
    jsonResponse(['ok' => false, 'message' => 'Only Approved purchase orders can create inward.', 'items' => []]);
}

$warehouseId = (int) ($po['warehouse_id'] ?? 0);
$items = getPendingPurchaseOrderInwardLines($poId, $warehouseId);

$companyName = (string) (getCompanySettings()['company_name'] ?? 'Ocean CRM');
$vendorName = (string) ($po['vendor_name'] ?? '');
$phone = '';
$address = '';
$state = '';
$vendorId = (int) ($po['vendor_id'] ?? 0);
if ($vendorId > 0) {
    $v = getVendorRow($vendorId);
    if ($v) {
        $phone = (string) ($v['phone'] ?? '');
        $address = (string) ($v['address'] ?? '');
        $stateId = (int) ($v['state_id'] ?? 0);
        if ($stateId > 0) {
            $states = getMasterSelectOptions('states');
            $state = (string) ($states[$stateId] ?? '');
        }
    }
}

jsonResponse([
    'ok' => true,
    'vendor_id' => $vendorId,
    'vendor_name' => $vendorName,
    'warehouse_id' => $warehouseId,
    'company_name' => $companyName,
    'phone' => $phone,
    'address' => $address,
    'state' => $state,
    'items' => $items,
]);
