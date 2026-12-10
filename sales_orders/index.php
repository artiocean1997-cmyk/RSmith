<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';

requireLogin();
requireAccess('sales_orders', 'view');
ensureSalesOrderTables();

$isProductionView = function_exists('isProductionRole') && isProductionRole();
$canAdd = !$isProductionView && canAccess('sales_orders', 'add');
$canDelete = !$isProductionView && canAccess('sales_orders', 'delete');

$pageTitle = 'Sales Orders';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'sales_orders';
require_once __DIR__ . '/../includes/header.php';

$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = [
        'added'    => 'Sales order added successfully.',
        'updated'  => 'Sales order updated successfully.',
        'deleted'  => 'Sales order deleted successfully.',
        'restored' => 'Sales order restored successfully.',
    ];
    $toastMsg = $map[$_GET['msg']] ?? '';
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <button type="button" class="crm-tool-btn" id="salesOrderFilterToggle" title="Filters" aria-expanded="false" aria-controls="salesOrderFilterCard">
                <i class="fa-solid fa-filter"></i>
            </button>
            <div class="crm-tool-dropdown" id="salesOrderSettingsMenu">
                <button type="button" class="crm-tool-btn" id="salesOrderSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="quotationExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="quotationPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
            <?php if ($canAdd): ?>
            <a href="<?php echo app_url('sales_orders/add.php'); ?>" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Add Sales Order
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal">
                <i class="fa-solid fa-file-invoice-dollar"></i>
            </div>
            <div>
                <h1>Sales order</h1>
                <p><?php echo $isProductionView ? 'Pending orders for production — products &amp; qty only' : 'Pending → Approve → Create Dispatch'; ?></p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card" id="salesOrderFilterCard" hidden>
        <form id="salesOrderFilterForm" class="crm-filter-bar" autocomplete="off">
            <div class="crm-row">
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_q">Search</label>
                        <input type="text" id="flt_q" name="q" class="form-control"
                               placeholder="<?php echo $isProductionView ? 'Sales Order No' : 'No / Name / Phone / Email'; ?>">
                    </div>
                </div>
                <?php if ($canDelete): ?>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_record_status">Status</label>
                        <select id="flt_record_status" name="record_status" class="form-control">
                            <option value="all">All</option>
                            <option value="active" selected>Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="salesOrderFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad crm-dt-shell">
        <div class="table-wrap crm-dt-wrap">
            <table id="salesOrderTable" class="display data-table crm-dt-table w-full">
                <thead>
                    <tr>
                        <th>Sr.</th>
                        <th>Sales Order No</th>
                        <th>Date</th>
                        <th>Inquiry</th>
                        <th>Sales Status</th>
                        <?php if ($isProductionView): ?>
                        <th>Items</th>
                        <?php else: ?>
                        <th>Customer</th>
                        <th>Company</th>
                        <th>Phone</th>
                        <th>Items</th>
                        <th>GST Amt</th>
                        <th>Total</th>
                        <?php endif; ?>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</main>
<script>
    window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
    window.CRM_TOAST_MAP = {
        added: 'Sales order added successfully.',
        updated: 'Sales order updated successfully.',
        deleted: 'Sales order deleted successfully.',
        restored: 'Sales order restored successfully.'
    };
    window.SALES_ORDER_AJAX_URL = <?php echo json_encode(app_url('sales_orders/ajax_list.php')); ?>;
    window.SO_PRODUCTION_VIEW = <?php echo $isProductionView ? 'true' : 'false'; ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/sales_order_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
