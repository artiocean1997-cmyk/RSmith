<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/settings.php';

requireLogin();
requireAccess('inwards', 'add');
ensureInwardTables();
ensureMasterTables();

$formError = (string) ($_SESSION['inw_form_error'] ?? '');
unset($_SESSION['inw_form_error']);
$flash = is_array($_SESSION['inw_form_flash'] ?? null) ? $_SESSION['inw_form_flash'] : [];
unset($_SESSION['inw_form_flash']);

$poId = (int) ($_GET['purchase_order_id'] ?? ($flash['purchase_order_id'] ?? 0));
$fromPo = $poId > 0;
$row = [
    'id' => 0,
    'inward_no' => '',
    'inward_date' => date('Y-m-d'),
    'purchase_order_id' => $poId,
    'warehouse_id' => 0,
    'vendor_id' => 0,
    'vendor_name' => '',
    'transport_by' => '',
    'transporter_detail' => '',
    'remarks' => '',
];
if ($flash !== []) {
    $row = array_merge($row, $flash);
    $poId = (int) ($row['purchase_order_id'] ?? $poId);
    $fromPo = $poId > 0;
}

$listItems = [];
$vendorInfo = [
    'company_name' => (string) (getCompanySettings()['company_name'] ?? 'Ocean CRM'),
    'vendor_name' => '',
    'phone' => '',
    'address' => '',
    'state' => '',
];

if ($fromPo) {
    $po = getPurchaseOrderRow($poId);
    if (!$po || !dbIsStatusActive($po['status'] ?? 0) || !canCreateInwardFromPurchaseOrder($po['po_status'] ?? '')) {
        $_SESSION['inw_form_error'] = 'Only Approved purchase orders can create inward.';
        header('Location: ' . app_url('purchase_orders/index.php'));
        exit;
    }
    $row['purchase_order_id'] = $poId;
    $row['vendor_id'] = (int) ($po['vendor_id'] ?? 0);
    $row['vendor_name'] = (string) ($po['vendor_name'] ?? '');
    $row['warehouse_id'] = (int) ($po['warehouse_id'] ?? 0);
    $listItems = getPendingPurchaseOrderInwardLines($poId, (int) $row['warehouse_id']);
    if ($listItems === [] && $formError === '') {
        $formError = 'No remaining quantity to inward for this purchase order.';
    }
    $vendorInfo['vendor_name'] = $row['vendor_name'];
    if ($row['vendor_id'] > 0) {
        $v = getVendorRow($row['vendor_id']);
        if ($v) {
            $vendorInfo['phone'] = (string) ($v['phone'] ?? '');
            $vendorInfo['address'] = (string) ($v['address'] ?? '');
            $stateId = (int) ($v['state_id'] ?? 0);
            if ($stateId > 0 && function_exists('getMasterSelectOptions')) {
                $states = getMasterSelectOptions('states');
                $vendorInfo['state'] = (string) ($states[$stateId] ?? '');
            }
        }
    }
}

$isEdit = false;
$productOptions = getPoProductOptions();
$poOptions = $fromPo ? [] : getInwardPoOptions();
$warehouseOptions = getWarehouseOptions();
$transportByOptions = [];
foreach (getActiveMasterRows('transport_by', 'sort_order ASC, name ASC') as $tpl) {
    $transportByOptions[] = ['id' => (int) ($tpl['id'] ?? 0), 'name' => (string) ($tpl['name'] ?? '')];
}
$transporterDetailOptions = [];
foreach (getActiveMasterRows('transporter_details', 'sort_order ASC, name ASC') as $tpl) {
    $transporterDetailOptions[] = [
        'id' => (int) ($tpl['id'] ?? 0),
        'name' => (string) ($tpl['name'] ?? ''),
        'transport_by_id' => (int) ($tpl['transport_by_id'] ?? 0),
    ];
}

$pageTitle = $fromPo ? 'Create Inward' : 'Add Inward';
$useSidebar = true;
$sidebarActive = 'inwards';
$extraCss = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
    'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.css',
];
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url($fromPo ? 'purchase_orders/index.php' : 'inwards/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>
    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.umd.js',
    'assets/js/transport_cascade.js',
    'assets/js/inward_form.js',
];
require_once __DIR__ . '/../includes/footer.php';
