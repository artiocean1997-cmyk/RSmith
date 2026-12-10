<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/stock_transfer_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';
requireLogin();
requireAccess('stock_transfers', 'add');
ensureStockTransferTables();
$formError = (string) ($_SESSION['st_form_error'] ?? '');
unset($_SESSION['st_form_error']);
$flash = is_array($_SESSION['st_form_flash'] ?? null) ? $_SESSION['st_form_flash'] : [];
unset($_SESSION['st_form_flash']);
$row = ['id' => 0, 'transfer_no' => '', 'transfer_date' => date('Y-m-d'), 'from_warehouse_id' => 0, 'to_warehouse_id' => 0, 'transfer_status' => 'Pending', 'remarks' => ''];
if ($flash !== []) $row = array_merge($row, $flash);
$isEdit = false;
$listItems = [];
$productOptions = getStProductOptions();
$warehouseOptions = getWarehouseOptions();
$pageTitle = 'Add Stock Transfer';
$useSidebar = true;
$sidebarActive = 'stock_transfers';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main"><div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('stock_transfers/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div><div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div></main>
<?php $extraJs = ['assets/js/stock_transfer_form.js']; require_once __DIR__ . '/../includes/footer.php';