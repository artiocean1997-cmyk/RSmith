<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';

requireLogin();
requireAccess('vendors', 'add');
ensureVendorTables();
ensureMasterTables();

$formError = (string) ($_SESSION['vendor_form_error'] ?? '');
unset($_SESSION['vendor_form_error']);
$formFlash = is_array($_SESSION['vendor_form_flash'] ?? null) ? $_SESSION['vendor_form_flash'] : [];
unset($_SESSION['vendor_form_flash']);

$row = [
    'id' => 0,
    'vendor_code' => '',
    'name' => '',
    'email' => '',
    'phone' => '',
    'whatsapp' => '',
    'gstin' => '',
    'address' => '',
    'pincode' => '',
    'country_id' => 0,
    'state_id' => 0,
    'city_id' => 0,
    'area_id' => 0,
    'status' => 'active',
];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$isEdit = false;
$countries = getMasterSelectOptions('countries');
$pageTitle = 'Add Vendor';
$useSidebar = true;
$sidebarActive = 'vendors';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('vendors/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/location_cascade.js',
    'assets/js/gstin_input.js',
    'assets/js/vendor_form.js',
];
require_once __DIR__ . '/../includes/footer.php';