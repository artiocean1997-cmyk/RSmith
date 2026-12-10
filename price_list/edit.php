<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';

requireLogin();
requireAccess('price_list', 'edit');
ensurePriceListTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getPriceListRow($id) : null;
if (!$row || !canAccessPriceListRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('price_list/index.php'));
    exit;
}
$isEdit = true;
$listItems = getPriceListItems($id);
$categoryOptions = getPriceListCategoryOptions();
$subcategoryTree = getPriceListSubcategoryTree();
$formError = (string) ($_SESSION['price_list_form_error'] ?? '');
unset($_SESSION['price_list_form_error']);
$pageTitle = 'Edit Price List';
$useSidebar = true;
$sidebarActive = 'price_list';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('price_list/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js', 'assets/js/price_list_form.js'];
require_once __DIR__ . '/../includes/footer.php';