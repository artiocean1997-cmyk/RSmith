<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/settings.php';

requireLogin();
ensureCustomerTables();
ensureMasterTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: ' . app_url('customers/add.php'));
    exit;
}
requireAccess('customers', 'edit');
$isEdit = true;

$formError = '';
if (!empty($_SESSION['customer_form_error'])) {
    $formError = (string) $_SESSION['customer_form_error'];
    unset($_SESSION['customer_form_error']);
}
$formFlash = [];
if (!empty($_SESSION['customer_form_flash']) && is_array($_SESSION['customer_form_flash'])) {
    $formFlash = $_SESSION['customer_form_flash'];
    unset($_SESSION['customer_form_flash']);
}

$row = getCustomerRow($id);
if (!$row || !dbIsStatusActive($row['status'] ?? 0) || !canAccessCustomerRecord($row)) {
    header('Location: ' . app_url('customers/index.php'));
    exit;
}
if ($formFlash !== []) {
    foreach ($formFlash as $k => $v) {
        if ($k === 'id') continue;
        $row[$k] = $v;
    }
}

$countries = getMasterSelectOptions('countries');
$customerTypes = getCustomerTypeOptions();
$formCascade = ['states' => [], 'cities' => [], 'areas' => []];

$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = [
        'converted' => 'Inquiry converted to customer successfully. Please review or update any remaining details.',
        'already_customer' => 'This inquiry was already converted to a customer.',
    ];
    $toastMsg = $map[$_GET['msg']] ?? '';
}

$pageTitle = 'Edit Customer';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'customers';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('customers/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Customers
        </a>
        <div class="toolbar-actions">
            <?php if ((int) ($row['inquiry_id'] ?? 0) > 0): ?>
            <a href="<?php echo app_url('inquiry/view.php?id=' . (int) $row['inquiry_id']); ?>" class="btn-secondary">
                <i class="fa-solid fa-clipboard-question"></i> View Inquiry
            </a>
            <?php endif; ?>
            <?php if (canAccess('customers', 'view')): ?>
            <a href="<?php echo app_url('customers/view.php?id=' . $id); ?>" class="btn-secondary">
                <i class="fa-solid fa-eye"></i> View Customer
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand"><i class="fa-solid fa-user-pen"></i></div>
            <div>
                <h1>Edit Customer</h1>
                <p><?php echo htmlspecialchars((string) ($row['customer_code'] ?? '')); ?></p>
            </div>
        </div>
    </div>
    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.CUSTOMER_TOAST_MSG = window.CRM_TOAST_MSG;
window.CRM_TOAST_MAP = {
    converted: 'Inquiry converted to customer successfully. Please review or update any remaining details.',
    already_customer: 'This inquiry was already converted to a customer.'
};
</script>
<?php
$extraJs = [
    'https://cdn.jsdelivr.net/npm/autosize@4.0.2/dist/autosize.min.js',
    'assets/js/location_cascade.js',
    'assets/js/customer_form.js',
];
require_once __DIR__ . '/../includes/footer.php';
?>
