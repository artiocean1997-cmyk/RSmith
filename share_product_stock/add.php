<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/share_product_stock_helper.php';

requireLogin();
requireAccess('share_product_stock', 'add');
ensureShareProductStockTables();

$isEdit = false;
$formError = (string) ($_SESSION['share_product_stock_form_error'] ?? '');
unset($_SESSION['share_product_stock_form_error']);
$formFlash = is_array($_SESSION['share_product_stock_form_flash'] ?? null) ? $_SESSION['share_product_stock_form_flash'] : [];
unset($_SESSION['share_product_stock_form_flash']);

$row = [
    'id' => 0,
    'customer_id' => 0,
    'warehouse_id' => 0,
    'product_id' => 0,
    'variant_id' => 0,
    'qty' => '1',
    'remarks' => '',
];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$customerOptions = getShareProductStockCustomerOptions();
$warehouseOptions = getWarehouseOptions();
$productOptions = getShareProductStockProductOptions();
$pageTitle = 'Share Product Stock';
$useSidebar = true;
$sidebarActive = 'share_product_stock';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('share_product_stock/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>