<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/visit_helper.php';

requireLogin();
requireAccess('visits', 'edit');
ensureVisitTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getVisitRow($id) : null;
if (!$row || !canAccessVisitRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('visits/index.php'));
    exit;
}
$isEdit = true;
$formError = (string) ($_SESSION['visit_form_error'] ?? '');
unset($_SESSION['visit_form_error']);
$customerOptions = getVisitCustomerOptions();
$userOptions = getVisitUserOptions();
$pageTitle = 'Edit Visit';
$useSidebar = true;
$sidebarActive = 'visits';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('visits/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>