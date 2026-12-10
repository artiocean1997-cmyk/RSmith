<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/stock_transfer_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';
requireLogin();
requireAccess('stock_transfers', 'view');
ensureStockTransferTables();
$canAdd = canAccess('stock_transfers', 'add');
$canDelete = canAccess('stock_transfers', 'delete');
$pageTitle = 'Stock Transfers';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'stock_transfers';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('stFilterToggle', 'stFilterCard'); ?>
            <?php if ($canAdd): ?><a href="<?php echo app_url('stock_transfers/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Transfer</a><?php endif; ?>
        </div>
    </div>
    <div class="list-header"><div class="master-list-title"><div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-right-left"></i></div><div><h1>Stock Transfers</h1><p>Move stock between warehouses</p></div></div></div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'stFilterCard',
        'form_id' => 'stFilterForm',
        'reset_id' => 'stFilterReset',
        'search_placeholder' => 'Transfer no',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell"><table id="stTable" class="display data-table crm-dt-table w-full"><thead><tr><th>Sr.</th><th>No</th><th>Date</th><th>From</th><th>To</th><th>Status</th><th>Active</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</main>
<script>window.ST_AJAX_URL = <?php echo json_encode(app_url('stock_transfers/ajax_list.php')); ?>;</script>
<?php
$extraJs = ['https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js', 'assets/js/stock_transfer_list.js'];
require_once __DIR__ . '/../includes/footer.php';