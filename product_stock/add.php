<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/product_stock_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';

requireLogin();
requireAccess('product_stock', 'edit');
ensureProductStockTables();
ensureMasterTables();

$warehouseOptions = getWarehouseOptions();
$categoryOptions = getMasterSelectOptions('product_categories', 'sort_order ASC, name ASC');
$subRows = [];
foreach (getActiveMasterRows('product_subcategories', 'name ASC') as $r) {
    $subRows[] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'product_category_id' => (int) ($r['product_category_id'] ?? 0),
    ];
}
$productOptions = getStockAddProductOptions();

$preWh = (int) ($_GET['warehouse_id'] ?? 0);
$prePid = (int) ($_GET['product_id'] ?? 0);
$preVid = (int) ($_GET['variant_id'] ?? 0);
$returnUrl = trim((string) ($_GET['return'] ?? ''));
if ($returnUrl !== '' && strpos($returnUrl, 'http') === 0) {
    $returnUrl = ''; // only relative returns
}

$preCat = 0;
$preSub = 0;
if ($prePid > 0) {
    foreach ($productOptions as $po) {
        if ((int) $po['id'] === $prePid && (int) $po['variant_id'] === $preVid) {
            $preCat = (int) $po['product_category_id'];
            $preSub = (int) $po['product_subcategory_id'];
            break;
        }
    }
    if ($preCat <= 0) {
        foreach ($productOptions as $po) {
            if ((int) $po['id'] === $prePid) {
                $preCat = (int) $po['product_category_id'];
                $preSub = (int) $po['product_subcategory_id'];
                if ($preVid <= 0) {
                    $preVid = (int) $po['variant_id'];
                }
                break;
            }
        }
    }
}

$formError = '';
if (!empty($_SESSION['stock_add_error'])) {
    $formError = (string) $_SESSION['stock_add_error'];
    unset($_SESSION['stock_add_error']);
}

$pageTitle = 'Add Stock';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'product_stock';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo htmlspecialchars($returnUrl !== '' ? app_url($returnUrl) : app_url('product_stock/index.php')); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>


    <div class="data-card data-card-pad">
        <?php if ($formError !== ''): ?>
            <div class="crm-view-banner is-deleted" style="margin-bottom:14px;"><?php echo htmlspecialchars($formError); ?></div>
        <?php endif; ?>

        <form method="post" action="<?php echo app_url('product_stock/save_add.php'); ?>" class="crm-form" id="stockAddForm" autocomplete="off">
            <?php if ($returnUrl !== ''): ?>
                <input type="hidden" name="return" value="<?php echo htmlspecialchars($returnUrl); ?>">
            <?php endif; ?>
            <input type="hidden" name="product_id" id="stock_product_id" value="<?php echo (int) $prePid; ?>">
            <input type="hidden" name="variant_id" id="stock_variant_id" value="<?php echo (int) $preVid; ?>">

            <div class="crm-row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="warehouse_id">Warehouse <span class="req">*</span></label>
                        <select name="warehouse_id" id="warehouse_id" class="form-control" required>
                            <option value="">Select Warehouse</option>
                            <?php foreach ($warehouseOptions as $wid => $wl): ?>
                                <option value="<?php echo (int) $wid; ?>"<?php echo $preWh === (int) $wid ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $wl); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_category_id">Product Category <span class="req">*</span></label>
                        <select id="product_category_id" class="form-control" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categoryOptions as $cid => $cl): ?>
                                <option value="<?php echo (int) $cid; ?>"<?php echo $preCat === (int) $cid ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $cl); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_subcategory_id">Product Sub Category <span class="req">*</span></label>
                        <select id="product_subcategory_id" class="form-control" required>
                            <option value="">Select Sub Category</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_pick">Product <span class="req">*</span></label>
                        <select id="product_pick" class="form-control" required>
                            <option value="">Select Product</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="qty">Quantity <span class="req">*</span></label>
                        <input type="number" name="qty" id="qty" class="form-control" min="0.001" step="0.001"
                               placeholder="Enter Quantity" required>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="stock_date">Date <span class="req">*</span></label>
                        <input type="date" name="stock_date" id="stock_date" class="form-control"
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="form-group">
                        <label for="remark">Remark</label>
                        <textarea name="remark" id="remark" class="form-control" rows="3"
                                  placeholder="Enter Remark"></textarea>
                    </div>
                </div>
            </div>

            <div class="form-actions" style="margin-top:12px;">
                <a href="<?php echo htmlspecialchars($returnUrl !== '' ? app_url($returnUrl) : app_url('product_stock/index.php')); ?>" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Stock</button>
            </div>
        </form>
    </div>
</main>
<script>
window.STOCK_ADD_SUBS = <?php echo json_encode($subRows, JSON_UNESCAPED_UNICODE); ?>;
window.STOCK_ADD_PRODUCTS = <?php echo json_encode($productOptions, JSON_UNESCAPED_UNICODE); ?>;
window.STOCK_ADD_PRE = {
    cat: <?php echo (int) $preCat; ?>,
    sub: <?php echo (int) $preSub; ?>,
    value: <?php echo json_encode($prePid > 0 ? ($prePid . ':' . $preVid) : ''); ?>
};
</script>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/product_stock_add.js',
];
require_once __DIR__ . '/../includes/footer.php';
