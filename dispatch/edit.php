<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';

requireLogin();
requireAccess('dispatch', 'edit');
ensureDispatchTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getDispatchRow($id) : null;
if (!$row || !canAccessDispatchRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}
// Fully dispatched order → view only (no edit)
$viewCtx = getDispatchViewContext($row);
if (!empty($viewCtx['is_full'])) {
    header('Location: ' . app_url('dispatch/view.php?id=' . $id));
    exit;
}

$isEdit = true;
$formError = '';
$addStockUrl = '';
$stockShort = [];
if (!empty($_SESSION['dispatch_form_error'])) {
    $formError = (string) $_SESSION['dispatch_form_error'];
    unset($_SESSION['dispatch_form_error']);
}
if (!empty($_SESSION['dispatch_add_stock_url'])) {
    $addStockUrl = (string) $_SESSION['dispatch_add_stock_url'];
    unset($_SESSION['dispatch_add_stock_url']);
}
if (!empty($_SESSION['dispatch_stock_short']) && is_array($_SESSION['dispatch_stock_short'])) {
    $stockShort = $_SESSION['dispatch_stock_short'];
    unset($_SESSION['dispatch_stock_short']);
}

$formFlash = [];
if (!empty($_SESSION['dispatch_form_flash']) && is_array($_SESSION['dispatch_form_flash'])) {
    $formFlash = $_SESSION['dispatch_form_flash'];
    unset($_SESSION['dispatch_form_flash']);
}
foreach ($formFlash as $k => $v) {
    if (!is_array($v)) {
        $row[$k] = $v;
    }
}

$soId = (int) ($row['sales_order_id'] ?? 0);
$warehouseId = (int) ($row['warehouse_id'] ?? 0);
$existingItems = getDispatchItems($id);
$lines = $soId > 0 ? getSalesOrderDispatchLines($soId, $warehouseId, $id) : [];
// Merge saved dispatch qty onto remaining lines
$qtyBySoItem = [];
foreach ($existingItems as $ei) {
    $sid = (int) ($ei['sales_order_item_id'] ?? 0);
    if ($sid > 0) {
        $qtyBySoItem[$sid] = (float) ($ei['qty'] ?? 0);
    }
}
$dispatchItems = [];
foreach ($lines as $ln) {
    $sid = (int) ($ln['sales_order_item_id'] ?? 0);
    $savedQty = $qtyBySoItem[$sid] ?? 0.0;
    // remaining already excludes this dispatch; allow up to remaining + saved
    $ln['remaining_qty'] = (float) ($ln['remaining_qty'] ?? 0) + $savedQty;
    $ln['qty'] = $savedQty > 0 ? $savedQty : (float) ($ln['remaining_qty'] ?? 0);
    $dispatchItems[] = $ln;
}

$soOptions = getDispatchSalesOrderOptions();
$warehouseOptions = getWarehouseOptions();
$pageTitle = 'Edit Dispatch';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'dispatch';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('dispatch/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php
$extraJs = ['assets/js/transport_cascade.js', 'assets/js/dispatch_form.js'];
require_once __DIR__ . '/../includes/footer.php';
