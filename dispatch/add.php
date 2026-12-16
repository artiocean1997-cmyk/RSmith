<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';

requireLogin();
requireAccess('dispatch', 'add');
ensureDispatchTables();

$id = 0;
$isEdit = false;
$soId = (int) ($_GET['sales_order_id'] ?? 0);
$warehouseId = (int) ($_GET['warehouse_id'] ?? 0);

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

$row = [
    'id' => 0,
    'dispatch_no' => '',
    'dispatch_date' => date('Y-m-d'),
    'expected_dispatch_date' => date('Y-m-d'),
    'sales_order_id' => $soId,
    'warehouse_id' => $warehouseId,
    'transport_by' => '',
    'transporter_detail' => '',
    'vehicle_no' => '',
    'lr_no' => '',
    'transport_number' => '',
    'remarks' => '',
];
foreach ($formFlash as $k => $v) {
    if (!is_array($v)) {
        $row[$k] = $v;
    }
}
$soId = (int) ($row['sales_order_id'] ?? 0);
$warehouseId = (int) ($row['warehouse_id'] ?? 0);

if ($soId > 0) {
    $so = getSalesOrderRow($soId);
    if (!$so || !dbIsStatusActive($so['status'] ?? 0)) {
        header('Location: ' . app_url('sales_orders/index.php'));
        exit;
    }
    $stId = (int) ($so['sales_status_id'] ?? 0);
    $okStatus = function_exists('salesOrderAllowsDispatch')
        ? salesOrderAllowsDispatch($stId)
        : (isSalesOrderApproveStatus($stId)
            || $stId === getPartialDispatchSalesStatusId()
            || $stId === getFullDispatchedSalesStatusId());
    if (!$okStatus) {
        $_SESSION['dispatch_form_error'] = 'Sales Order must be Approve before Create Dispatch.';
        header('Location: ' . app_url('sales_orders/view.php?id=' . $soId));
        exit;
    }
    if (!array_key_exists('transport_by', $formFlash)) {
        $row['transport_by'] = (string) ($so['transport_by'] ?? '');
    }
    if (!array_key_exists('transporter_detail', $formFlash)) {
        $row['transporter_detail'] = (string) ($so['transporter_detail'] ?? '');
    }
}

// Second Create Dispatch: only pending (remaining) products
$dispatchItems = $soId > 0 ? getPendingSalesOrderDispatchLines($soId, $warehouseId, 0) : [];
if ($soId > 0 && $dispatchItems === []) {
    $_SESSION['dispatch_form_error'] = 'All products are already fully dispatched for this sales order.';
    header('Location: ' . app_url('sales_orders/view.php?id=' . $soId));
    exit;
}
if (!empty($formFlash['product_id']) && is_array($formFlash['product_id'])) {
    // Rebuild from flash after validation error (keep only posted rows)
    $bySoItem = [];
    foreach ($dispatchItems as $ln) {
        $bySoItem[(int) ($ln['sales_order_item_id'] ?? 0)] = $ln;
    }
    $rebuilt = [];
    foreach ($formFlash['product_id'] as $i => $pid) {
        $sid = isset($formFlash['sales_order_item_id'][$i]) ? (int) $formFlash['sales_order_item_id'][$i] : 0;
        if ($sid > 0 && isset($bySoItem[$sid])) {
            $ln = $bySoItem[$sid];
            $ln['qty'] = isset($formFlash['qty'][$i]) ? (float) $formFlash['qty'][$i] : (float) ($ln['qty'] ?? 0);
            $rebuilt[] = $ln;
        }
    }
    if ($rebuilt !== []) {
        $dispatchItems = $rebuilt;
    }
}

$soOptions = getDispatchSalesOrderOptions();
$warehouseOptions = getWarehouseOptions();

$pageTitle = 'Add Dispatch';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'dispatch';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url($soId > 0 ? 'sales_orders/index.php' : 'dispatch/index.php'); ?>" class="back-link">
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
