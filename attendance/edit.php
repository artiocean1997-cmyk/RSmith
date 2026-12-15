<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/attendance_helper.php';

requireLogin();
requireAccess('attendance', 'view');
// Web edit attendance disabled — use mobile punch
header('Location: ' . app_url('attendance/index.php'));
exit;
ensureAttendanceTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getAttendanceRow($id) : null;
if (!$row || !canAccessAttendanceRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('attendance/index.php'));
    exit;
}
$formError = (string) ($_SESSION['attendance_form_error'] ?? '');
unset($_SESSION['attendance_form_error']);
$formFlash = is_array($_SESSION['attendance_form_flash'] ?? null) ? $_SESSION['attendance_form_flash'] : [];
unset($_SESSION['attendance_form_flash']);
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$isEdit = true;
$userOptions = getAttendanceUserOptions();
$canPickUser = isAdmin() || canAccess('attendance', 'all_data');
$pageTitle = 'Edit Attendance';
$useSidebar = true;
$sidebarActive = 'attendance';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar"><h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1><a href="<?php echo app_url('attendance/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a></div>
    <div class="data-card data-card-pad"><?php require __DIR__ . '/_form.php'; ?></div>
</main>
<?php if ($formError !== ''): ?>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($formError); ?>;
window.CRM_TOAST_TYPE = 'error';
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php';