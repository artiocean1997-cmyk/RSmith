<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/leave_application_helper.php';

requireLogin();
requireAccess('leave_applications', 'edit');
ensureLeaveApplicationTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getLeaveApplicationRow($id) : null;
if (!$row || !canAccessLeaveRecord($row) || !dbIsStatusActive($row['status'] ?? 0) || strtolower((string) ($row['leave_status'] ?? '')) !== 'pending') {
    header('Location: ' . app_url('leave_applications/index.php'));
    exit;
}
$formError = (string) ($_SESSION['leave_form_error'] ?? '');
unset($_SESSION['leave_form_error']);
$formFlash = is_array($_SESSION['leave_form_flash'] ?? null) ? $_SESSION['leave_form_flash'] : [];
unset($_SESSION['leave_form_flash']);
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$isEdit = true;
$userOptions = getLeaveUserOptions();
$leaveTypeRows = getLeaveTypeRows();
$leaveTypeOptions = [];
foreach ($leaveTypeRows as $lt) {
    $leaveTypeOptions[(int) $lt['id']] = (string) $lt['name'];
}
$canPickUser = isAdmin() || canAccess('leave_applications', 'all_data');
$pageTitle = 'Edit Leave';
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