<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/complain_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('complains', 'view');
ensureComplainTables();

$canAdd = canAccess('complains', 'add');
$canDelete = canAccess('complains', 'delete');
$pageTitle = 'Complains';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'complains';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = ['added' => 'Complain saved.', 'updated' => 'Complain updated.', 'deleted' => 'Complain deleted.', 'restored' => 'Complain restored.'];
    $toastMsg = $map[$_GET['msg']] ?? '';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('complainFilterToggle', 'complainFilterCard'); ?>
            <?php if ($canAdd): ?>
                <a href="<?php echo app_url('complains/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Complain</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-headset"></i></div>
            <div><h1>Customer Complains</h1><p>Track and resolve customer complaints</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'complainFilterCard',
        'form_id' => 'complainFilterForm',
        'reset_id' => 'complainFilterReset',
        'search_placeholder' => 'No / Customer / Subject',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="complainTable" class="display data-table crm-dt-table w-full">
            <thead><tr><th>Sr.</th><th>No</th><th>Date</th><th>Customer</th><th>Type</th><th>Subject</th><th>Status</th><th>Assigned</th><th>Active</th><th>Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.COMPLAIN_AJAX_URL = <?php echo json_encode(app_url('complains/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/complain_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
