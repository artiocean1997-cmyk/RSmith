<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/production_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
ensureProductionTables();
if (!canAccess('production', 'view') && !(function_exists('isProductionRole') && isProductionRole() && canAccess('sales_orders', 'view'))) {
    requireAccess('production', 'view');
}

$pageTitle = 'Production';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'production';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('productionFilterToggle', 'productionFilterCard'); ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-industry"></i></div>
            <div>
                <h1>Production</h1>
                <p>Create Dispatch from a production order</p>
            </div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'productionFilterCard',
        'form_id' => 'productionFilterForm',
        'reset_id' => 'productionFilterReset',
        'search_placeholder' => 'Production / Sales Order',
        'show_status' => false,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="productionTable" class="display data-table crm-dt-table w-full">
            <thead>
                <tr>
                    <th>Sr.</th>
                    <th>Production No</th>
                    <th>Transfer Date</th>
                    <th>Due Date</th>
                    <th>Sales Order</th>
                    <th>Items</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.PRODUCTION_AJAX_URL = <?php echo json_encode(app_url('production/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/production_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
