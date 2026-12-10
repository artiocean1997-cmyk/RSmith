<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';
requireLogin();
requireAccess('packing_slips', 'view');
ensurePackingSlipTables();
$canAdd = canAccess('packing_slips', 'add');
$canDelete = canAccess('packing_slips', 'delete');
$pageTitle = 'Packing Slip';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'packing_slips';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('psFilterToggle', 'psFilterCard'); ?>
            <?php if ($canAdd): ?><a href="<?php echo app_url('packing_slips/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Packing Slip</a><?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-box"></i></div>
            <div><h1>Packing Slip</h1><p>Packages linked to sales orders</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'psFilterCard',
        'form_id' => 'psFilterForm',
        'reset_id' => 'psFilterReset',
        'search_placeholder' => 'Slip / SO / Customer',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="packingSlipTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>No</th><th>Date</th><th>SO</th><th>Type</th><th>Customer</th><th>Pkgs</th><th>Status</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>window.PACKING_SLIP_AJAX_URL = <?php echo json_encode(app_url('packing_slips/ajax_list.php')); ?>;</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/packing_slip_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
