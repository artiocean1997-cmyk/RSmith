<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/visit_helper.php';

requireLogin();
requireAccess('visits', 'add');
ensureVisitTables();

$isEdit = false;
$formError = (string) ($_SESSION['visit_form_error'] ?? '');
unset($_SESSION['visit_form_error']);
$formFlash = is_array($_SESSION['visit_form_flash'] ?? null) ? $_SESSION['visit_form_flash'] : [];
unset($_SESSION['visit_form_flash']);

$row = [
    'id' => 0,
    'visit_no' => '',
    'visit_date' => date('Y-m-d'),
    'customer_id' => 0,
    'purpose' => '',
    'notes' => '',
    'visited_by' => (int) ($_SESSION['user_id'] ?? 0),
];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$customerOptions = getVisitCustomerOptions();
$userOptions = getVisitUserOptions();
$pageTitle = 'Add Visit';
$useSidebar = true;
$sidebarActive = 'visits';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('visits/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>