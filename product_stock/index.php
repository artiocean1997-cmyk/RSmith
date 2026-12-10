<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('product_stock', 'view');
ensureProductStockTables();

$canEdit = canAccess('product_stock', 'edit');
$warehouseOptions = getWarehouseOptions();
$categoryOptions = getMasterSelectOptions('product_categories', 'sort_order ASC, name ASC');
$subCascade = [];
foreach (getActiveMasterRows('product_subcategories', 'name ASC') as $r) {
    $subCascade[] = [
        'id' => (int) ($r['id'] ?? 0),
        'name' => (string) ($r['name'] ?? ''),
        'product_category_id' => (int) ($r['product_category_id'] ?? 0),
    ];
}
$pageTitle = 'Product Stock';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'product_stock';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('stockFilterToggle', 'stockFilterCard'); ?>
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('product_stock/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Stock</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-warehouse"></i></div>
            <div><h1>Product Stock</h1><p>On-hand quantity by warehouse</p></div>
        </div>
    </div>
    <div class="data-card data-card-pad crm-filter-card" id="stockFilterCard" hidden>
        <form id="stockFilterForm" class="crm-filter-bar">
            <div class="crm-filter-grid stock-filter-grid">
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
                    <label for="flt_product_category_id">Category</label>
                    <select id="flt_product_category_id" class="form-control">
                        <option value="0">All</option>
                        <?php foreach ($categoryOptions as $cid => $clabel): ?>
                            <option value="<?php echo (int) $cid; ?>"><?php echo htmlspecialchars((string) $clabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_product_subcategory_id">Sub Category</label>
                    <select id="flt_product_subcategory_id" class="form-control">
                        <option value="0">All</option>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_q">Search product</label>
                    <input type="text" id="flt_q" class="form-control" placeholder="Product name / code">
                </div>
                <div class="crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="stockFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                </div>
            </div>
        </form>
    </div>
    <div class="data-card data-card-pad crm-dt-shell">
        <div class="table-wrap crm-dt-wrap">
            <table id="stockTable" class="display data-table crm-dt-table w-full stock-list-table">
                <thead>
                    <tr>
                        <th class="stock-th-wh">Warehouse</th>
                        <th class="stock-th-cat">Category</th>
                        <th class="stock-th-sub">Sub Category</th>
                        <th class="stock-th-name">Product Name</th>
                        <th class="stock-th-code">Code</th>
                        <th class="stock-th-qty">Available Qty</th>
                        <th class="stock-th-min">Min</th>
                        <th class="stock-th-max">Max</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</main>
<script>
window.STOCK_AJAX_URL = <?php echo json_encode(app_url('product_stock/ajax_list.php')); ?>;
window.STOCK_SUB_CASCADE = <?php echo json_encode($subCascade); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/product_stock_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
