<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('product_stock', 'view');
ensureProductStockTables();

$warehouseOptions = getWarehouseOptions();
$pageTitle = 'Product Stock History';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css'];
$useSidebar = true;
$sidebarActive = 'product_stock_history';
require_once __DIR__ . '/../includes/header.php';
$today = date('Y-m-d');
$monthStart = date('Y-m-01');
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('stockHistFilterToggle', 'stockHistFilterCard'); ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-clock-rotate-left"></i></div>
            <div><h1>Product Stock History</h1><p>Read-only stock movement log</p></div>
        </div>
    </div>
    <div class="data-card data-card-pad crm-filter-card" id="stockHistFilterCard" hidden>
        <form id="stockHistFilterForm" class="crm-filter-bar" data-default-from="<?php echo htmlspecialchars($monthStart); ?>" data-default-to="<?php echo htmlspecialchars($today); ?>">
            <div class="crm-filter-grid stock-hist-filter-grid">
                <div class="form-group crm-filter-item">
                    <label for="flt_warehouse_id">Warehouse</label>
                    <select id="flt_warehouse_id" class="form-control">
                        <option value="0">All</option>
                        <?php foreach ($warehouseOptions as $wid => $wl): ?>
                            <option value="<?php echo (int) $wid; ?>"><?php echo htmlspecialchars($wl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_ref_type">Ref Type</label>
                    <select id="flt_ref_type" class="form-control">
                        <option value="">All</option>
                        <option value="add_stock">Add Stock</option>
                        <option value="inward">Inward</option>
                        <option value="dispatch">Dispatch</option>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_q">Search</label>
                    <input type="text" id="flt_q" class="form-control" placeholder="Product / notes / ref">
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_date_from">From</label>
                    <input type="date" id="flt_date_from" class="form-control" value="<?php echo htmlspecialchars($monthStart); ?>">
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_date_to">To</label>
                    <input type="date" id="flt_date_to" class="form-control" value="<?php echo htmlspecialchars($today); ?>">
                </div>
                <div class="crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="stockHistFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                </div>
            </div>
        </form>
    </div>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="stockHistTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>Date</th><th>Warehouse</th><th>Product</th><th>Qty Change</th><th>Qty After</th><th>Ref Type</th><th>Ref No</th><th>Notes</th><th>By</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>window.STOCK_HIST_AJAX_URL = <?php echo json_encode(app_url('product_stock_history/ajax_list.php')); ?>;</script>
<?php
$extraJs = ['https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js', 'assets/js/product_stock_history_list.js'];
require_once __DIR__ . '/../includes/footer.php';