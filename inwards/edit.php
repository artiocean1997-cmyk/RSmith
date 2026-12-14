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
requireAccess('inwards', 'edit');
ensureInwardTables();
ensureMasterTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getInwardRow($id) : null;
if (!$row || !canAccessInwardRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('inwards/index.php'));
    exit;
}

$formError = (string) ($_SESSION['inw_form_error'] ?? '');
unset($_SESSION['inw_form_error']);
$flash = is_array($_SESSION['inw_form_flash'] ?? null) ? $_SESSION['inw_form_flash'] : [];
unset($_SESSION['inw_form_flash']);
if ($flash !== []) {
    $row = array_merge($row, $flash);
}

$isEdit = true;
$fromPo = false;
$listItems = getInwardItems($id);
$productOptions = getPoProductOptions();
$poOptions = [];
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

$vendorInfo = [
    'company_name' => (string) (getCompanySettings()['company_name'] ?? 'Ocean CRM'),
    'vendor_name' => (string) ($row['vendor_name'] ?? ''),
    'phone' => '',
    'address' => '',
    'state' => '',
];
$vendorId = (int) ($row['vendor_id'] ?? 0);
if ($vendorId > 0) {
    $v = getVendorRow($vendorId);
    if ($v) {
        $vendorInfo['phone'] = (string) ($v['phone'] ?? '');
        $vendorInfo['address'] = (string) ($v['address'] ?? '');
        $stateId = (int) ($v['state_id'] ?? 0);
        if ($stateId > 0) {
            $states = getMasterSelectOptions('states');
            $vendorInfo['state'] = (string) ($states[$stateId] ?? '');
        }
    }
}

$whId = (int) ($row['warehouse_id'] ?? 0);
foreach ($listItems as &$it) {
    $pid = (int) ($it['product_id'] ?? 0);
    $vid = (int) ($it['variant_id'] ?? 0);
    $it['remaining_qty'] = (float) ($it['qty'] ?? 0);
    $it['available_qty'] = ($whId > 0 && $pid > 0) ? (float) getProductStockQty($whId, $pid, $vid) : 0.0;
}
unset($it);

$pageTitle = 'Edit Inward';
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
        <a href="<?php echo app_url('inwards/index.php'); ?>" class="back-link">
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
