<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/leave_application_helper.php';

requireLogin();
requireAccess('leave_applications', 'add');
ensureLeaveApplicationTables();

$formError = (string) ($_SESSION['leave_form_error'] ?? '');
unset($_SESSION['leave_form_error']);
$formFlash = is_array($_SESSION['leave_form_flash'] ?? null) ? $_SESSION['leave_form_flash'] : [];
unset($_SESSION['leave_form_flash']);

$row = ['id' => 0, 'user_id' => (int) ($_SESSION['user_id'] ?? 0)];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$userOptions = getLeaveUserOptions();
$leaveTypeRows = getLeaveTypeRows();
$leaveTypeOptions = [];
foreach ($leaveTypeRows as $lt) {
    $leaveTypeOptions[(int) $lt['id']] = (string) $lt['name'];
}
$canPickUser = isAdmin() || canAccess('leave_applications', 'all_data');
$pageTitle = 'Apply Leave';
$extraJs = ['assets/js/leave_form.js'];
$useSidebar = true;
$sidebarActive = 'leave_applications';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('leave_applications/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php if ($formError !== ''): ?>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($formError); ?>;
window.CRM_TOAST_TYPE = 'error';
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php';