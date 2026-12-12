<?php
/**
 * Inward print → save PDF to uploads/pdf/inward/ then open that file URL.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/letterhead_helper.php';
require_once __DIR__ . '/../includes/document_pdf_helper.php';

requireLogin();
ensureInwardTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: ' . app_url('inwards/index.php'));
    exit;
}
requireAccess('inwards', 'view');

$row = getInwardRow($id);
if (!$row || !canAccessInwardRecord($row)) {
    header('Location: ' . app_url('inwards/index.php'));
    exit;
}

$downloadPdf = isset($_GET['download']) && (string) $_GET['download'] === '1';
$items = getInwardItems($id);

$vendor = null;
$vendorId = (int) ($row['vendor_id'] ?? 0);
if ($vendorId > 0) {
    $vendor = getVendorRow($vendorId);
}

$poNo = '';
$poId = (int) ($row['purchase_order_id'] ?? 0);
if ($poId > 0) {
    $conn = getDBConnection();
    if (function_exists('dbTableExists') && dbTableExists($conn, 'purchase_orders')) {
        $pres = $conn->query('SELECT po_no FROM purchase_orders WHERE id = ' . $poId . ' LIMIT 1');
        if ($pres && ($prow = $pres->fetch_assoc())) {
            $poNo = (string) ($prow['po_no'] ?? '');
        }
    }
}

$docNo = (string) ($row['inward_no'] ?? ('inward_' . $id));
$storePath = crmDocumentPdfStoragePath('inward', $docNo);
if ($storePath !== '' && is_file($storePath)) {
    @unlink($storePath);
}

try {
    $saved = crmOutputInwardPdf($row, $items, [
        'dest' => 'F',
        'file' => $storePath,
        'doc_title' => 'INWARD',
        'letterhead' => true,
        'show_sign' => false,
        'embed_letterhead_img' => false,
        'watermark' => true,
        'vendor' => $vendor ?: [],
        'po_no' => $poNo,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PDF generation failed: ' . $e->getMessage();
    exit;
}

$abs = is_string($saved) && is_file($saved) ? $saved : $storePath;
if (!is_file($abs)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PDF was not saved.';
    exit;
}

if ($downloadPdf) {
    crmStreamStoredPdf($abs, basename($abs), 'attachment');
}

crmRedirectToStoredPdf($abs);
