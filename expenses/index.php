<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/expense_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('expenses', 'view');
ensureExpenseTables();

$canAdd = canAccess('expenses', 'add');
$canDelete = canAccess('expenses', 'delete');
$userOptions = getExpenseUserOptions();
$showUserFilter = isAdmin() || canAccess('expenses', 'all_data');
$pageTitle = 'Expenses';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'expenses';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = isset($_GET['msg']) ? (['added' => 'Expense saved.', 'updated' => 'Expense updated.', 'deleted' => 'Expense deleted.', 'restored' => 'Expense restored.', 'approved' => 'Expense approved.', 'rejected' => 'Expense rejected.'][$_GET['msg']] ?? '') : '';

$employeeFilterHtml = '';
if ($showUserFilter) {
    $employeeFilterHtml = '<div class="col-md-3"><div class="form-group crm-filter-item">'
        . '<label for="flt_user_id">Employee</label>'
        . '<select id="flt_user_id" name="user_id" class="form-control js-select2">'
        . '<option value="">All</option>';
    foreach ($userOptions as $uid => $label) {
        $employeeFilterHtml .= '<option value="' . (int) $uid . '">' . htmlspecialchars((string) $label) . '</option>';
    }
    $employeeFilterHtml .= '</select></div></div>';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('expFilterToggle', 'expFilterCard'); ?>
            <?php if ($canAdd): ?><a href="<?php echo app_url('expenses/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add Expense</a><?php endif; ?>
        </div>
    </div>
    <div class="list-header"><div class="master-list-title"><div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-receipt"></i></div><div><h1>Expenses</h1><p>Staff expense claims</p></div></div></div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'expFilterCard',
        'form_id' => 'expFilterForm',
        'reset_id' => 'expFilterReset',
        'search_placeholder' => 'No / description',
        'show_status' => $canDelete,
        'extra_fields_html' => $employeeFilterHtml,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell"><table id="expTable" class="display data-table crm-dt-table w-full"><thead><tr><th>Sr.</th><th>No</th><th>Date</th><th>Employee</th><th>Category</th><th>Amount</th><th>Workflow</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</main>
<script>window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;window.EXP_AJAX_URL = <?php echo json_encode(app_url('expenses/ajax_list.php')); ?>;</script>
<?php
$extraJs = ['https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js', 'assets/js/expense_list.js'];
require_once __DIR__ . '/../includes/footer.php';