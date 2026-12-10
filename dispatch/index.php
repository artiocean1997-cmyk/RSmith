<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';
requireLogin();
requireAccess('dispatch', 'view');
ensureDispatchTables();
$canAdd = canAccess('dispatch', 'add');
$canDelete = canAccess('dispatch', 'delete');
// TEMP: Packing Slip disabled
$canPacking = false;
// $canPacking = function_exists('canAccess') && canAccess('packing_slips', 'add');
$pageTitle = 'Dispatch';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'dispatch';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('dispatchFilterToggle', 'dispatchFilterCard'); ?>
            <?php /* TEMP: Packing Slip disabled
            <?php if ($canPacking): ?>
            <button type="button" id="btnCreatePackingSlip" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Create Packing Slip
            </button>
            <?php endif; ?>
            */ ?>
            <?php if ($canAdd): ?>
            <a href="<?php echo app_url('dispatch/add.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-truck"></i> Add Dispatch
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-truck"></i></div>
            <div>
                <h1>Dispatch</h1>
                <p>Shipments linked to sales orders</p>
            </div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'dispatchFilterCard',
        'form_id' => 'dispatchFilterForm',
        'reset_id' => 'dispatchFilterReset',
        'search_placeholder' => 'Dispatch / SO / Customer',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="dispatchTable" class="display data-table crm-dt-table w-full">
            <thead>
                <tr>
                    <th class="text-center" style="width:42px;">
                        <input type="checkbox" id="dispatchCheckAll" title="Select all">
                    </th>
                    <th>Sr.</th>
                    <th>Dispatch No</th>
                    <th>Date</th>
                    <th>Sales Order</th>
                    <th>Status</th>
                    <th>Customer</th>
                    <th>Qty</th>
                    <th>Active</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.DISPATCH_AJAX_URL = <?php echo json_encode(app_url('dispatch/ajax_list.php')); ?>;
// TEMP: Packing Slip disabled
// window.PACKING_SLIP_CREATE_URL = <?php echo json_encode(app_url('packing_slips/add.php')); ?>;
// window.PACKING_SLIP_BATCH_URL = <?php echo json_encode(app_url('packing_slips/create_batch.php')); ?>;
<?php if (!empty($_SESSION['dispatch_toast_error'])): ?>
window.DISPATCH_TOAST_ERROR = <?php echo json_encode((string) $_SESSION['dispatch_toast_error']); ?>;
<?php unset($_SESSION['dispatch_toast_error']); endif; ?>
<?php if (!empty($_SESSION['dispatch_toast_success'])): ?>
window.DISPATCH_TOAST_SUCCESS = <?php echo json_encode((string) $_SESSION['dispatch_toast_success']); ?>;
<?php unset($_SESSION['dispatch_toast_success']); endif; ?>
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/dispatch_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
