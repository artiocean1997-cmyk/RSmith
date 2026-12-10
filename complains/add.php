<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/complain_helper.php';

requireLogin();
requireAccess('complains', 'add');
ensureComplainTables();

$isEdit = false;
$formError = (string) ($_SESSION['complain_form_error'] ?? '');
unset($_SESSION['complain_form_error']);
$formFlash = is_array($_SESSION['complain_form_flash'] ?? null) ? $_SESSION['complain_form_flash'] : [];
unset($_SESSION['complain_form_flash']);

$row = [
    'id' => 0,
    'complain_no' => '',
    'complain_date' => date('Y-m-d'),
    'customer_id' => 0,
    'complain_type_id' => 0,
    'subject' => '',
    'description' => '',
    'complain_status' => 'Open',
    'resolution_note' => '',
    'assigned_to' => 0,
];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$customerOptions = getComplainCustomerOptions();
$userOptions = getComplainUserOptions();
$complainTypes = getComplainTypeOptions();
$statusOptions = getComplainWorkflowStatusOptions();
$pageTitle = 'Add Complain';
$useSidebar = true;
$sidebarActive = 'complains';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('complains/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>