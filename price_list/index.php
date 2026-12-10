<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('price_list', 'view');
ensurePriceListTables();

$canAdd = canAccess('price_list', 'add');
$canDelete = canAccess('price_list', 'delete');
$pageTitle = 'Price List';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'price_list';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = ['added' => 'Price list added.', 'updated' => 'Price list updated.', 'deleted' => 'Price list deleted.', 'restored' => 'Price list restored.'];
    $toastMsg = $map[$_GET['msg']] ?? '';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('priceListFilterToggle', 'priceListFilterCard'); ?>
            <?php if ($canAdd): ?>
                <a href="<?php echo app_url('price_list/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Price List</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-tags"></i></div>
            <div><h1>Price List</h1><p>Product rates by price list</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'priceListFilterCard',
        'form_id' => 'priceListFilterForm',
        'reset_id' => 'priceListFilterReset',
        'search_placeholder' => 'No / Title',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="priceListTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>No</th><th>Title</th><th>Items</th><th>Status</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.PRICE_LIST_AJAX_URL = <?php echo json_encode(app_url('price_list/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/price_list_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
