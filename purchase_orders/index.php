<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/purchase_order_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('purchase_orders', 'view');
ensurePurchaseOrderTables();

$canAdd = canAccess('purchase_orders', 'add');
$canDelete = canAccess('purchase_orders', 'delete');
$pageTitle = 'Purchase Orders';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'purchase_orders';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = isset($_GET['msg']) ? (['added' => 'PO saved.', 'updated' => 'PO updated.', 'deleted' => 'PO deleted.', 'restored' => 'PO restored.'][$_GET['msg']] ?? '') : '';

$poStatusExtra = '<div class="col-md-3"><div class="form-group crm-filter-item">'
    . '<label for="flt_po_status">PO Status</label>'
    . '<select id="flt_po_status" name="po_status" class="form-control">'
    . '<option value="">All</option>'
    . '<option value="pending">Pending</option>'
    . '<option value="approve">Approve</option>'
    . '<option value="partial_received">Partial Received</option>'
    . '<option value="full_received">Full Received</option>'
    . '</select></div></div>';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('poFilterToggle', 'poFilterCard'); ?>
            <?php if ($canAdd): ?>
                <a href="<?php echo app_url('purchase_orders/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Add PO</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-file-invoice"></i></div>
            <div><h1>Purchase Orders</h1><p>Pending → Approve → Create Inward</p></div>
        </div>
    </div>
    <?php
    echo crmListBasicFilterCardHtml([
        'card_id' => 'poFilterCard',
        'form_id' => 'poFilterForm',
        'reset_id' => 'poFilterReset',
        'search_placeholder' => 'PO / Vendor',
        'show_status' => $canDelete,
        'extra_fields_html' => $poStatusExtra,
    ]);
    ?>
    <div class="data-card data-card-pad crm-dt-shell">
        <table id="poTable" class="display data-table crm-dt-table w-full">
            <thead>
                <tr>
                    <th>Sr.</th><th>PO No</th><th>Date</th><th>Vendor</th>
                    <th>PO Status</th><th>Total</th><th>Items</th><th>Status</th><th>Action</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.PO_AJAX_URL = <?php echo json_encode(app_url('purchase_orders/ajax_list.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/purchase_order_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
