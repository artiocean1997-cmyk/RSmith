<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/complain_helper.php';

requireLogin();
requireAccess('complains', 'edit');
ensureComplainTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getComplainRow($id) : null;
if (!$row || !canAccessComplainRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('complains/index.php'));
    exit;
}
$isEdit = true;
$formError = (string) ($_SESSION['complain_form_error'] ?? '');
unset($_SESSION['complain_form_error']);
$customerOptions = getComplainCustomerOptions();
$userOptions = getComplainUserOptions();
$complainTypes = getComplainTypeOptions();
$statusOptions = getComplainWorkflowStatusOptions();
$pageTitle = 'Edit Complain';
$useSidebar = true;
$sidebarActive = 'complains';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('complains/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>