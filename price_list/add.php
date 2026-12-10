<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';
require_once __DIR__ . '/../includes/settings.php';

requireLogin();
requireAccess('price_list', 'add');
ensurePriceListTables();

$id = 0;
$isEdit = false;
$formError = (string) ($_SESSION['price_list_form_error'] ?? '');
unset($_SESSION['price_list_form_error']);
$formFlash = is_array($_SESSION['price_list_form_flash'] ?? null) ? $_SESSION['price_list_form_flash'] : [];
unset($_SESSION['price_list_form_flash']);

$row = ['id' => 0, 'price_list_no' => '', 'title' => ''];
$listItems = [];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
    foreach ((array) ($formFlash['product_id'] ?? []) as $i => $pid) {
        if ((int) $pid <= 0) {
            continue;
        }
        $listItems[] = [
            'product_id' => (int) $pid,
            'product_name' => (string) ($formFlash['product_name'][$i] ?? ''),
            'unit' => (string) ($formFlash['unit'][$i] ?? ''),
            'base_price' => (float) ($formFlash['base_price'][$i] ?? 0),
            'gst_rate' => (float) ($formFlash['gst_rate'][$i] ?? 0),
            'rate' => (float) ($formFlash['rate'][$i] ?? 0),
            'discount_percent' => (float) ($formFlash['discount_percent'][$i] ?? 0),
        ];
    }
}
$categoryOptions = getPriceListCategoryOptions();
$subcategoryTree = getPriceListSubcategoryTree();
$pageTitle = 'Add Price List';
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