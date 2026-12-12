<?php
/**
 * Product Import — CSV upload + demo file download.
 * Fields match Product add form; attachment / image is not included.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';
require_once __DIR__ . '/../../includes/permission_modules.php';
require_once __DIR__ . '/../../includes/product_import_helper.php';

requireLogin();
requireAccessMenu('product_import', 'view');

$canImport = canAccessMenu('product_import', 'add') || canAccessMenu('products', 'add');
$message = '';
$messageType = '';
$importErrors = [];
$importNotes = [];
$importSummary = null;

// POST → process → redirect (PRG) so refresh does not resubmit / show browser popup
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flash = [
        'message' => '',
        'type'    => 'error',
        'summary' => null,
        'errors'  => [],
        'notes'   => [],
    ];
    if (!$canImport) {
        $flash['message'] = 'You do not have permission to import products.';
    } else {
        $file = $_FILES['import_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $flash['message'] = 'Please select a CSV file to import.';
        } elseif ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            $flash['message'] = 'File upload failed. Please try again.';
        } else {
            $orig = (string) ($file['name'] ?? '');
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if ($ext !== 'csv') {
                $flash['message'] = 'Only .csv files are allowed. Download the demo file for the correct format.';
            } else {
                $parsed = productImportParseCsvFile((string) ($file['tmp_name'] ?? ''));
                if (empty($parsed['ok'])) {
                    $flash['message'] = (string) ($parsed['error'] ?? 'Invalid CSV file.');
                } else {
                    $result = productImportRun($parsed['rows'] ?? []);
                    $flash['summary'] = [
                        'imported' => (int) ($result['imported'] ?? 0),
                        'skipped'  => (int) ($result['skipped'] ?? 0),
                    ];
                    $flash['errors'] = $result['errors'] ?? [];
                    $flash['notes'] = $result['notes'] ?? [];
                    $flash['message'] = (string) ($result['message'] ?? 'Import finished.');
                    $flash['type'] = ((int) ($result['imported'] ?? 0) > 0) ? 'success' : 'error';
                    if ((int) ($result['imported'] ?? 0) > 0 && (int) ($result['skipped'] ?? 0) > 0) {
                        $flash['type'] = 'success';
                    }
                }
            }
        }
    }
    $_SESSION['product_import_flash'] = $flash;
    header('Location: ' . app_url('import/product_import/index.php'));
    exit;
}

if (!empty($_SESSION['product_import_flash']) && is_array($_SESSION['product_import_flash'])) {
    $flash = $_SESSION['product_import_flash'];
    unset($_SESSION['product_import_flash']);
    $message = (string) ($flash['message'] ?? '');
    $messageType = (string) ($flash['type'] ?? 'error');
    $importSummary = $flash['summary'] ?? null;
    $importErrors = is_array($flash['errors'] ?? null) ? $flash['errors'] : [];
    $importNotes = is_array($flash['notes'] ?? null) ? $flash['notes'] : [];
}

$pageTitle = 'Product Import';
$useSidebar = true;
$sidebarActive = 'product_import';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions">
            <a href="<?php echo app_url('import/product_import/demo.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-download"></i> Download Demo File
            </a>
            <?php if (canAccessMenu('products', 'view')): ?>
            <a href="<?php echo app_url('masters/products/index.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-cube"></i> Products
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-file-csv"></i>
            </div>
            <div>
                <h1>Product Import</h1>
                <p>Upload CSV to add products in bulk (same fields as Product add — no image)</p>
            </div>
        </div>
    </div>

    <?php if ($message !== ''): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?>" style="margin-bottom:14px;">
        <?php echo htmlspecialchars($message); ?>
        <?php if ($importSummary): ?>
            <div style="margin-top:6px;font-size:13px;">
                Imported: <strong><?php echo (int) ($importSummary['imported'] ?? 0); ?></strong>
                &nbsp;|&nbsp; Skipped: <strong><?php echo (int) ($importSummary['skipped'] ?? 0); ?></strong>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($importNotes !== [] || $importErrors !== []): ?>
    <div class="data-card data-card-pad" style="margin-bottom:14px;">
        <?php if ($importNotes !== []): ?>
        <h3 style="margin:0 0 10px;font-size:15px;">Masters created</h3>
        <ul style="margin:0 0 12px;padding-left:18px;font-size:13px;line-height:1.5;">
            <?php foreach (array_slice($importNotes, 0, 40) as $note): ?>
                <li><?php echo htmlspecialchars((string) $note); ?></li>
            <?php endforeach; ?>
            <?php if (count($importNotes) > 40): ?>
                <li>… and <?php echo count($importNotes) - 40; ?> more</li>
            <?php endif; ?>
        </ul>
        <?php endif; ?>
        <?php if ($importErrors !== []): ?>
        <h3 style="margin:0 0 10px;font-size:15px;">Import notes / errors</h3>
        <ul style="margin:0;padding-left:18px;font-size:13px;line-height:1.5;">
            <?php foreach (array_slice($importErrors, 0, 50) as $err): ?>
                <li><?php echo htmlspecialchars((string) $err); ?></li>
            <?php endforeach; ?>
            <?php if (count($importErrors) > 50): ?>
                <li>… and <?php echo count($importErrors) - 50; ?> more</li>
            <?php endif; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="data-card data-card-pad max-w-720">
        <form method="post" enctype="multipart/form-data" id="productImportForm" autocomplete="off">
            <div class="form-group">
                <label for="import_file">Select CSV File <span class="req">*</span></label>
                <input type="file" name="import_file" id="import_file" class="form-control"
                       accept=".csv,text/csv" <?php echo $canImport ? 'required' : 'disabled'; ?>>
                <small class="form-help">
                    Use the demo file format. Category, Sub Category, Tax, Order Unit (and Variant Name) — master ma na hoy to auto create થશે,
                    પછી તેનું id product માં store થશે. Image / attachment column is not used.
                </small>
            </div>

            <div class="form-actions flex-wrap-gap-10">
                <a href="<?php echo app_url('import/product_import/demo.php'); ?>" class="btn-secondary">
                    <i class="fa-solid fa-file-arrow-down"></i> Demo File
                </a>
                <?php if ($canImport): ?>
                <button type="submit" class="btn-primary" id="productImportBtn">
                    <i class="fa-solid fa-upload"></i> Import Products
                </button>
                <?php else: ?>
                <span class="form-help">Add permission required to import.</span>
                <?php endif; ?>
            </div>
        </form>
    </div>
</main>
<script>
(function () {
    var form = document.getElementById('productImportForm');
    var btn = document.getElementById('productImportBtn');
    if (!form || !btn) return;
    form.addEventListener('submit', function () {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Importing…';
    });
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
