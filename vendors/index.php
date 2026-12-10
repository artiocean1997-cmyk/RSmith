<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('vendors', 'view');
ensureVendorTables();

$canAdd = canAccess('vendors', 'add');
$canDelete = canAccess('vendors', 'delete');
$pageTitle = 'Vendors';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'vendors';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = ['added' => 'Vendor saved.', 'updated' => 'Vendor updated.', 'deleted' => 'Vendor deleted.', 'restored' => 'Vendor restored.'];
    $toastMsg = $map[$_GET['msg']] ?? '';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('vendorFilterToggle', 'vendorFilterCard'); ?>
            <?php if ($canAdd): ?>
                <a href="<?php echo app_url('vendors/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Vendor</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-truck-field"></i></div>
            <div><h1>Vendors</h1><p>Supplier / vendor master</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'vendorFilterCard',
        'form_id' => 'vendorFilterForm',
        'reset_id' => 'vendorFilterReset',
        'search_placeholder' => 'Code / Name / Phone / Email',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="vendorTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>Code</th><th>Name</th><th>Phone</th><th>Email</th><th>Status</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.VENDOR_AJAX_URL = <?php echo json_encode(app_url('vendors/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/vendor_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
