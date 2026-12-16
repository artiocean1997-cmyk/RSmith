<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/production_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';

requireLogin();
ensureProductionTables();
if (!canAccess('production', 'edit') && !canAccess('sales_orders', 'edit')) {
    header('Location: ' . app_url('dashboard.php') . '?msg=denied');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getProductionRow($id) : null;
if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('production/index.php'));
    exit;
}
$isEdit = true;
$formError = '';
if (!empty($_SESSION['production_form_error'])) {
    $formError = (string) $_SESSION['production_form_error'];
    unset($_SESSION['production_form_error']);
}
if (!empty($_SESSION['production_form_flash']) && is_array($_SESSION['production_form_flash'])) {
    foreach ($_SESSION['production_form_flash'] as $k => $v) {
        if (!is_array($v)) {
            $row[$k] = $v;
        }
    }
    unset($_SESSION['production_form_flash']);
}
$so = getSalesOrderRow((int) ($row['sales_order_id'] ?? 0));
$items = getProductionItems($id);

$pageTitle = 'Edit Production';
$useSidebar = true;
$sidebarActive = 'production';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('production/view.php?id=' . $id); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>
    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
