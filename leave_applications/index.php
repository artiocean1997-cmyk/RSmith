<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/leave_application_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('leave_applications', 'view');
ensureLeaveApplicationTables();

$canAdd = canAccess('leave_applications', 'add');
$canDelete = canAccess('leave_applications', 'delete');
$pageTitle = 'Leave Applications';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'leave_applications';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = isset($_GET['msg']) ? (['added' => 'Leave saved.', 'updated' => 'Leave updated.', 'deleted' => 'Leave deleted.', 'restored' => 'Leave restored.', 'approved' => 'Leave approved.', 'rejected' => 'Leave rejected.'][$_GET['msg']] ?? '') : '';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('leaveFilterToggle', 'leaveFilterCard'); ?>
            <?php if ($canAdd): ?><a href="<?php echo app_url('leave_applications/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Apply Leave</a><?php endif; ?>
        </div>
    </div>
    <div class="list-header"><div class="master-list-title"><div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-calendar-minus"></i></div><div><h1>Leave Applications</h1><p>Apply and approve team leave</p></div></div></div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'leaveFilterCard',
        'form_id' => 'leaveFilterForm',
        'reset_id' => 'leaveFilterReset',
        'search_placeholder' => 'No / reason',
        'show_status' => $canDelete,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell"><table id="leaveTable" class="display data-table crm-dt-table w-full"><thead><tr><th>Sr.</th><th>No</th><th>Employee</th><th>Type</th><th>Dates</th><th>Days</th><th>Workflow</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</main>
<script>window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;window.LEAVE_AJAX_URL = <?php echo json_encode(app_url('leave_applications/ajax_list.php')); ?>;</script>
<?php
$extraJs = ['https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js', 'assets/js/leave_application_list.js'];
require_once __DIR__ . '/../includes/footer.php';