<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/expense_helper.php';

requireLogin();
requireAccess('expenses', 'edit');
ensureExpenseTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getExpenseRow($id) : null;
if (!$row || !canAccessExpenseRecord($row) || !dbIsStatusActive($row['status'] ?? 0) || strtolower((string) ($row['expense_status'] ?? '')) !== 'pending') {
    header('Location: ' . app_url('expenses/index.php'));
    exit;
}
$formError = (string) ($_SESSION['expense_form_error'] ?? '');
unset($_SESSION['expense_form_error']);
$formFlash = is_array($_SESSION['expense_form_flash'] ?? null) ? $_SESSION['expense_form_flash'] : [];
unset($_SESSION['expense_form_flash']);
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$isEdit = true;
$userOptions = getExpenseUserOptions();
$categoryOptions = getExpenseCategoryOptions();
$subcategoryRows = getExpenseSubcategoryRows();
$canPickUser = isAdmin() || canAccess('expenses', 'all_data');
$pageTitle = 'Edit Expense';
$extraJs = ['assets/js/expense_form.js'];
$useSidebar = true;
$sidebarActive = 'expenses';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('expenses/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php';