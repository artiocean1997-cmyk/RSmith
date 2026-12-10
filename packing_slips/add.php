<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';

requireLogin();
requireAccess('packing_slips', 'add');
ensurePackingSlipTables();

$dispatchId = (int) ($_GET['dispatch_id'] ?? 0);
$formError = '';
$formNotice = '';
if (!empty($_SESSION['packing_slips_form_error'])) {
    $formError = (string) $_SESSION['packing_slips_form_error'];
    unset($_SESSION['packing_slips_form_error']);
}
if (!empty($_SESSION['packing_slips_form_notice'])) {
    $formNotice = (string) $_SESSION['packing_slips_form_notice'];
    unset($_SESSION['packing_slips_form_notice']);
}
$formFlash = [];
if (!empty($_SESSION['packing_slips_form_flash']) && is_array($_SESSION['packing_slips_form_flash'])) {
    $formFlash = $_SESSION['packing_slips_form_flash'];
    unset($_SESSION['packing_slips_form_flash']);
    if ($dispatchId <= 0) {
        $dispatchId = (int) ($formFlash['dispatch_id'] ?? 0);
    }
}

if ($dispatchId <= 0) {
    $_SESSION['dispatch_form_error'] = 'Please select at least one dispatch.';
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

$dispatch = getDispatchRow($dispatchId);
if (!$dispatch || !dbIsStatusActive($dispatch['status'] ?? 0)) {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

// Already has packing slip → block recreate from list
$conn = getDBConnection();
$psCheck = $conn->query(
    "SELECT id FROM packing_slips WHERE dispatch_id = {$dispatchId} AND status = 'active' LIMIT 1"
);
if ($psCheck && $psCheck->num_rows > 0) {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

$ctx = getPackingSlipFormContext($dispatchId, 0);
$row = [
    'id' => 0,
    'packing_slip_no' => '',
    'packing_date' => date('Y-m-d'),
    'sales_order_id' => (int) ($dispatch['sales_order_id'] ?? 0),
    'dispatch_id' => $dispatchId,
    'packing_type_id' => 0,
    'packages_count' => 1,
    'actual_weight' => 0,
    'remarks' => '',
];
foreach ($formFlash as $k => $v) {
    if (!is_array($v) && array_key_exists($k, $row)) {
        $row[$k] = $v;
    }
}

$packItems = [];
if (!empty($formFlash['product_id']) && is_array($formFlash['product_id'])) {
    foreach ($formFlash['product_id'] as $i => $pid) {
        if ((int) $pid <= 0) {
            continue;
        }
        $packItems[] = [
            'dispatch_item_id' => (int) ($formFlash['dispatch_item_id'][$i] ?? 0),
            'product_id' => (int) $pid,
            'variant_id' => (int) ($formFlash['variant_id'][$i] ?? 0),
            'product_name' => (string) ($formFlash['product_name'][$i] ?? ''),
            'item_packing_type_id' => (int) ($formFlash['item_packing_type_id'][$i] ?? 0),
            'carton_no' => (string) ($formFlash['carton_no'][$i] ?? ''),
            'qty' => (float) ($formFlash['qty'][$i] ?? 0),
            'weight' => (float) ($formFlash['weight'][$i] ?? 0),
            'unit' => (string) ($formFlash['unit'][$i] ?? ''),
        ];
    }
}

$packingTypes = getActiveMasterRows('packing_types', 'sort_order ASC, name ASC');
$isEdit = false;
$pageTitle = 'Create Packing Slip';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'packing_slips';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('dispatch/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="data-card data-card-pad">
        <?php if ($formNotice !== ''): ?>
            <div class="alert alert-success" style="margin-bottom:14px;"><?php echo htmlspecialchars($formNotice); ?></div>
        <?php endif; ?>
        <?php
        $queueLeft = !empty($_SESSION['ps_dispatch_queue']) && is_array($_SESSION['ps_dispatch_queue'])
            ? count($_SESSION['ps_dispatch_queue']) : 0;
        if ($queueLeft > 0):
        ?>
            <div class="crm-view-banner" style="margin-bottom:14px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;">
                <?php echo (int) $queueLeft; ?> more packing slip(s) will open after save (different orders).
            </div>
        <?php endif; ?>
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/packing_slip_form.js',
];
require_once __DIR__ . '/../includes/footer.php';
