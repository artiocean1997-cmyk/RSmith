<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';

requireLogin();
requireAccess('packing_slips', 'edit');
ensurePackingSlipTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getPackingSlipRow($id) : null;
if (!$row || !canAccessPackingSlipRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
    header('Location: ' . app_url('packing_slips/index.php'));
    exit;
}

$formError = '';
if (!empty($_SESSION['packing_slips_form_error'])) {
    $formError = (string) $_SESSION['packing_slips_form_error'];
    unset($_SESSION['packing_slips_form_error']);
}
$formFlash = [];
if (!empty($_SESSION['packing_slips_form_flash']) && is_array($_SESSION['packing_slips_form_flash'])) {
    $formFlash = $_SESSION['packing_slips_form_flash'];
    unset($_SESSION['packing_slips_form_flash']);
    foreach ($formFlash as $k => $v) {
        if (!is_array($v) && array_key_exists($k, $row)) {
            $row[$k] = $v;
        }
    }
}

$dispatchId = (int) ($row['dispatch_id'] ?? 0);
$ctx = getPackingSlipFormContext($dispatchId, $id);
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
} else {
    $linesByProduct = [];
    foreach (($ctx['lines'] ?? []) as $ln) {
        $pidKey = (int) ($ln['product_id'] ?? 0);
        $vidKey = (int) ($ln['variant_id'] ?? 0);
        if ($pidKey > 0 && !isset($linesByProduct[$pidKey . ':' . $vidKey])) {
            $linesByProduct[$pidKey . ':' . $vidKey] = $ln;
        }
    }
    foreach (getPackingSlipItems($id) as $it) {
        $diId = (int) ($it['dispatch_item_id'] ?? 0);
        $pid = (int) ($it['product_id'] ?? 0);
        $vid = (int) ($it['variant_id'] ?? 0);
        if ($diId <= 0 && $pid > 0 && isset($linesByProduct[$pid . ':' . $vid])) {
            $diId = (int) ($linesByProduct[$pid . ':' . $vid]['dispatch_item_id'] ?? 0);
        }
        $packItems[] = [
            'dispatch_item_id' => $diId,
            'product_id' => $pid,
            'variant_id' => $vid,
            'product_name' => (string) ($it['product_name'] ?? ''),
            'item_packing_type_id' => (int) ($it['packing_type_id'] ?? 0),
            'packing_type_name' => (string) ($it['packing_type_name'] ?? ''),
            'carton_no' => (string) ($it['carton_no'] ?? ''),
            'qty' => (float) ($it['qty'] ?? 0),
            'weight' => (float) ($it['weight'] ?? 0),
            'unit' => (string) ($it['unit'] ?? ''),
        ];
    }
}

$packingTypes = getActiveMasterRows('packing_types', 'sort_order ASC, name ASC');
$isEdit = true;
$pageTitle = 'Edit Packing Slip';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'packing_slips';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('packing_slips/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/packing_slip_form.js',
];
require_once __DIR__ . '/../includes/footer.php';
