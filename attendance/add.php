<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/attendance_helper.php';

requireLogin();
requireAccess('attendance', 'view');
// Web mark attendance disabled — use mobile punch
header('Location: ' . app_url('attendance/index.php'));
exit;
ensureAttendanceTables();

$formError = (string) ($_SESSION['attendance_form_error'] ?? '');
unset($_SESSION['attendance_form_error']);
$formFlash = is_array($_SESSION['attendance_form_flash'] ?? null) ? $_SESSION['attendance_form_flash'] : [];
unset($_SESSION['attendance_form_flash']);

$row = ['id' => 0, 'attendance_date' => date('Y-m-d'), 'user_id' => (int) ($_SESSION['user_id'] ?? 0), 'attendance_status' => 'Present'];
if ($formFlash !== []) {
    $row = array_merge($row, $formFlash);
}
$userOptions = getAttendanceUserOptions();
$canPickUser = isAdmin() || canAccess('attendance', 'all_data');
$pageTitle = 'Mark Attendance';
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