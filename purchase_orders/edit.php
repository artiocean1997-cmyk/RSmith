<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';

requireLogin();
requireAccess('purchase_orders', 'edit');
ensurePurchaseOrderTables();
$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getPurchaseOrderRow($id) : null;
if (!$row || !canAccessPurchaseOrderRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('purchase_orders/index.php'));
    exit;
}
$formError = (string) ($_SESSION['po_form_error'] ?? '');
unset($_SESSION['po_form_error']);
$flash = is_array($_SESSION['po_form_flash'] ?? null) ? $_SESSION['po_form_flash'] : [];
unset($_SESSION['po_form_flash']);
if ($flash !== []) {
    $row = array_merge($row, $flash);
}
$isEdit = true;
$listItems = getPurchaseOrderItems($id);
$productOptions = getPoProductOptions();
$vendorOptions = getPoVendorOptions();
$warehouseOptions = getWarehouseOptions();
$pageTitle = 'Edit Purchase Order';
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
