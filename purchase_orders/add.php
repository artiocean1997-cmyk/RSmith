<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';

requireLogin();
requireAccess('purchase_orders', 'add');
ensurePurchaseOrderTables();

$formError = (string) ($_SESSION['po_form_error'] ?? '');
unset($_SESSION['po_form_error']);
$flash = is_array($_SESSION['po_form_flash'] ?? null) ? $_SESSION['po_form_flash'] : [];
unset($_SESSION['po_form_flash']);
$row = [
    'id' => 0,
    'po_no' => '',
    'po_date' => date('Y-m-d'),
    'vendor_id' => 0,
    'warehouse_id' => 0,
    'remarks' => '',
    'apply_gst' => 1,
    'subtotal' => 0,
    'tax_total' => 0,
    'grand_total' => 0,
];
if ($flash !== []) {
    $row = array_merge($row, $flash);
}
$isEdit = false;
$listItems = [];
$productOptions = getPoProductOptions();
$vendorOptions = getPoVendorOptions();
$warehouseOptions = getWarehouseOptions();
$pageTitle = 'Add Purchase Order';
$useSidebar = true;
$sidebarActive = 'purchase_orders';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('purchase_orders/index.php'); ?>" class="back-link">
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
    'assets/js/purchase_order_form.js',
];
require_once __DIR__ . '/../includes/footer.php';
