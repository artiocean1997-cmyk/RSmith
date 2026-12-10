<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('inwards', 'view');
ensureInwardTables();
$canAdd = canAccess('inwards', 'add');
$canDelete = canAccess('inwards', 'delete');
$pageTitle = 'Inwards';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'inwards';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = isset($_GET['msg']) ? (['added' => 'Inward saved.', 'updated' => 'Inward updated.', 'deleted' => 'Inward deleted.', 'restored' => 'Inward restored.'][$_GET['msg']] ?? '') : '';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('inwFilterToggle', 'inwFilterCard'); ?>
            <?php if ($canAdd): ?>
                <a href="<?php echo app_url('inwards/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Inward</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-dolly"></i></div>
            <div><h1>Goods Inward</h1><p>Receive stock into warehouse</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'inwFilterCard',
        'form_id' => 'inwFilterForm',
        'reset_id' => 'inwFilterReset',
        'search_placeholder' => 'Inward No / Vendor',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="inwTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>No</th><th>Date</th><th>Vendor</th><th>Items</th><th>Status</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.INW_AJAX_URL = <?php echo json_encode(app_url('inwards/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/inward_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
