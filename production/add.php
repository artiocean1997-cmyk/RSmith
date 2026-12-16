<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/production_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';

requireLogin();
ensureProductionTables();

$soId = (int) ($_GET['sales_order_id'] ?? 0);
$so = $soId > 0 ? getSalesOrderRow($soId) : null;
if (!$so || !canCreateProductionFromSalesOrder($so)) {
    header('Location: ' . app_url($soId > 0 ? ('sales_orders/view.php?id=' . $soId) : 'sales_orders/index.php'));
    exit;
}
$existing = getActiveProductionBySalesOrder($soId);
if ($existing) {
    header('Location: ' . app_url('production/view.php?id=' . (int) $existing['id']));
    exit;
}

$isEdit = false;
$formError = '';
if (!empty($_SESSION['production_form_error'])) {
    $formError = (string) $_SESSION['production_form_error'];
    unset($_SESSION['production_form_error']);
}
$formFlash = [];
if (!empty($_SESSION['production_form_flash']) && is_array($_SESSION['production_form_flash'])) {
    $formFlash = $_SESSION['production_form_flash'];
    unset($_SESSION['production_form_flash']);
}

$row = [
    'id' => 0,
    'production_no' => generateProductionNo(),
    'sales_order_id' => $soId,
    'sales_order_no' => (string) ($so['sales_order_no'] ?? ''),
    'customer_name' => (string) ($so['customer_name'] ?? ''),
    'transfer_date' => date('Y-m-d'),
    'due_date' => '',
    'remarks' => '',
];
foreach ($formFlash as $k => $v) {
    if (!is_array($v)) {
        $row[$k] = $v;
    }
}
$items = getSalesOrderItems($soId);

$pageTitle = 'Create Production';
$useSidebar = true;
$sidebarActive = 'production';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('sales_orders/view.php?id=' . $soId); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>
    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
