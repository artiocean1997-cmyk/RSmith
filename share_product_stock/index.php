<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/share_product_stock_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('share_product_stock', 'view');
ensureShareProductStockTables();

$canAdd = canAccess('share_product_stock', 'add');
$canDelete = canAccess('share_product_stock', 'delete');
$warehouseOptions = getWarehouseOptions();
$pageTitle = 'Share Product Stock';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'share_product_stock';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = ['added' => 'Share record saved.', 'updated' => 'Share record updated.', 'deleted' => 'Share record deleted.', 'restored' => 'Share record restored.'];
    $toastMsg = $map[$_GET['msg']] ?? '';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('shareStockFilterToggle', 'shareStockFilterCard'); ?>
            <?php if ($canAdd): ?><a href="<?php echo app_url('share_product_stock/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Share Stock</a><?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-share-nodes"></i></div>
            <div><h1>Share Product Stock</h1><p>Customer stock allocation (no warehouse deduction)</p></div>
        </div>
    </div>
    <div class="data-card data-card-pad crm-filter-card" id="shareStockFilterCard" hidden>
        <form id="shareStockFilterForm" class="crm-filter-bar">
            <div class="crm-row">
                <div class="col-md-3"><div class="form-group crm-filter-item"><label for="flt_warehouse_id">Warehouse</label><select id="flt_warehouse_id" class="form-control"><option value="0">All</option><?php foreach ($warehouseOptions as $wid => $wl): ?><option value="<?php echo (int) $wid; ?>"><?php echo htmlspecialchars($wl); ?></option><?php endforeach; ?></select></div></div>
                <div class="col-md-4"><div class="form-group crm-filter-item"><label for="flt_q">Search</label><input type="text" id="flt_q" name="q" class="form-control" placeholder="Customer / product / remarks"></div></div>
                <?php if ($canDelete): ?>
                <div class="col-md-2"><div class="form-group crm-filter-item"><label for="flt_record_status">Status</label><select id="flt_record_status" class="form-control"><option value="active" selected>Active</option><option value="inactive">Inactive</option><option value="all">All</option></select></div></div>
                <?php endif; ?>
                <div class="col-md-2 crm-filter-actions"><button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button><button type="button" class="btn-secondary" id="shareStockFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button></div>
            </div>
        </form>
    </div>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="shareStockTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>Customer</th><th>Warehouse</th><th>Product</th><th>Qty</th><th>Remarks</th><th>Status</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;window.SHARE_STOCK_AJAX_URL = <?php echo json_encode(app_url('share_product_stock/ajax_list.php')); ?>;</script>
<?php
$extraJs = ['https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js', 'assets/js/share_product_stock_list.js'];
require_once __DIR__ . '/../includes/footer.php';