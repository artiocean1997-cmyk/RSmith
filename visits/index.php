<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/visit_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('visits', 'view');
ensureVisitTables();

$canAdd = canAccess('visits', 'add');
$canDelete = canAccess('visits', 'delete');
$pageTitle = 'Visits';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'visits';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = ['added' => 'Visit saved.', 'updated' => 'Visit updated.', 'deleted' => 'Visit deleted.', 'restored' => 'Visit restored.'];
    $toastMsg = $map[$_GET['msg']] ?? '';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('visitFilterToggle', 'visitFilterCard'); ?>
            <?php if ($canAdd): ?>
                <a href="<?php echo app_url('visits/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Visit</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-location-dot"></i></div>
            <div><h1>Customer Visits</h1><p>Field visits and customer meet logs</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'visitFilterCard',
        'form_id' => 'visitFilterForm',
        'reset_id' => 'visitFilterReset',
        'search_placeholder' => 'No / Customer / Purpose',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="visitTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>No</th><th>Date</th><th>Customer</th><th>Purpose</th><th>Visited By</th><th>Status</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.VISIT_AJAX_URL = <?php echo json_encode(app_url('visits/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/visit_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
