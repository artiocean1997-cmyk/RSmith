<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/expense_helper.php';

requireLogin();
requireAccess('expenses', 'add');
ensureExpenseTables();

$formError = (string) ($_SESSION['expense_form_error'] ?? '');
unset($_SESSION['expense_form_error']);
$formFlash = is_array($_SESSION['expense_form_flash'] ?? null) ? $_SESSION['expense_form_flash'] : [];
unset($_SESSION['expense_form_flash']);

$row = ['id' => 0, 'expense_date' => date('Y-m-d'), 'user_id' => (int) ($_SESSION['user_id'] ?? 0), 'amount' => ''];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$userOptions = getExpenseUserOptions();
$categoryOptions = getExpenseCategoryOptions();
$subcategoryRows = getExpenseSubcategoryRows();
$canPickUser = isAdmin() || canAccess('expenses', 'all_data');
$pageTitle = 'Add Expense';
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