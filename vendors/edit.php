<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';

requireLogin();
requireAccess('vendors', 'edit');
ensureVendorTables();
ensureMasterTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getVendorRow($id) : null;
if (!$row || !canAccessVendorRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('vendors/index.php'));
    exit;
}
$formError = (string) ($_SESSION['vendor_form_error'] ?? '');
unset($_SESSION['vendor_form_error']);
$formFlash = is_array($_SESSION['vendor_form_flash'] ?? null) ? $_SESSION['vendor_form_flash'] : [];
unset($_SESSION['vendor_form_flash']);
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$isEdit = true;
$countries = getMasterSelectOptions('countries');
$pageTitle = 'Edit Vendor';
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