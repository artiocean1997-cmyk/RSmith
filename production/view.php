<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/production_helper.php';

requireLogin();
ensureProductionTables();
if (!canAccess('production', 'view') && !canAccess('sales_orders', 'view')) {
    header('Location: ' . app_url('dashboard.php') . '?msg=denied');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getProductionRow($id) : null;
if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('production/index.php'));
    exit;
}
$items = getProductionItems($id);
$canEdit = canAccess('production', 'edit') || canAccess('sales_orders', 'edit');
if (!function_exists('isSalesOrderApproveStatus')) {
    require_once __DIR__ . '/../includes/sales_order_helper.php';
}
$soRow = getSalesOrderRow((int) ($row['sales_order_id'] ?? 0));
$soStatusId = (int) ($soRow['sales_status_id'] ?? 0);
$canDispatch = $soRow && canAccess('dispatch', 'add') && (
    isSalesOrderApproveStatus($soStatusId)
    || isSalesOrderInProductionStatus($soStatusId)
    || ($soStatusId > 0 && $soStatusId === getPartialDispatchSalesStatusId())
);
$fmt = static function ($d) {
    $d = trim((string) $d);
    return ($d !== '' && strtotime($d)) ? date('d-m-Y', strtotime($d)) : '—';
};
$saved = isset($_GET['msg']) && (string) $_GET['msg'] === 'saved';

$pageTitle = 'View Production';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'production';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('production/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Production
        </a>
        <div class="toolbar-actions">
            <?php if ($canDispatch): ?>
            <a href="<?php echo app_url('dispatch/add.php?sales_order_id=' . (int) ($row['sales_order_id'] ?? 0)); ?>" class="btn-primary">
                <i class="fa-solid fa-truck"></i> Create Dispatch
            </a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('production/edit.php?id=' . $id); ?>" class="btn-secondary">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-industry"></i></div>
            <div>
                <h1>Production</h1>
                <p><?php echo htmlspecialchars((string) ($row['production_no'] ?? '')); ?></p>
            </div>
        </div>
    </div>
    <div class="data-card data-card-pad">
        <?php if ($saved): ?>
            <div class="form-alert is-success mb-14">Production saved.</div>
        <?php endif; ?>
        <div class="crm-view-grid" style="margin-bottom:16px;">
            <div class="crm-view-item"><span class="crm-view-label">Production No</span>
                <span class="crm-view-value"><?php echo htmlspecialchars((string) ($row['production_no'] ?? '')); ?></span></div>
            <div class="crm-view-item"><span class="crm-view-label">Sales Order</span>
                <span class="crm-view-value">
                    <a class="crm-link" href="<?php echo app_url('sales_orders/view.php?id=' . (int) ($row['sales_order_id'] ?? 0)); ?>">
                        <?php echo htmlspecialchars((string) ($row['sales_order_no'] ?? '')); ?>
                    </a>
                </span></div>
            <div class="crm-view-item"><span class="crm-view-label">Transfer Date</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($fmt($row['transfer_date'] ?? '')); ?></span></div>
            <div class="crm-view-item"><span class="crm-view-label">Due Date</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($fmt($row['due_date'] ?? '')); ?></span></div>
        </div>
        <div class="table-wrap">
            <table class="data-table w-full">
                <thead>
                    <tr><th>Product</th><th>Qty</th><th>Unit</th></tr>
                </thead>
                <tbody>
                <?php if ($items === []): ?>
                    <tr><td colspan="3" class="text-center">No products.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($it['qty'] ?? 0), 2)); ?></td>
                            <td><?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (trim((string) ($row['remarks'] ?? '')) !== ''): ?>
            <div class="form-group" style="margin-top:14px;">
                <label>Remarks</label>
                <div><?php echo nl2br(htmlspecialchars((string) $row['remarks'])); ?></div>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/../includes/footer.php';
