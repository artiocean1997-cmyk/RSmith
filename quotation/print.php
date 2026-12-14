<?php
/**
 * Quotation print → save PDF to uploads/pdf/quotation/ then open that file URL.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/letterhead_helper.php';
require_once __DIR__ . '/../includes/document_pdf_helper.php';

requireLogin();
ensureQuotationTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: ' . app_url('quotation/index.php'));
    exit;
}
requireAccess('quotation', 'view');

$row = getQuotationRow($id);
if (!$row || !canAccessQuotationRecord($row)) {
    header('Location: ' . app_url('quotation/index.php'));
    exit;
}

$downloadPdf = isset($_GET['download']) && (string) $_GET['download'] === '1';
$items = getQuotationItems($id);

if (!function_exists('isIndiaCountryId')) {
    require_once __DIR__ . '/../includes/master_helper.php';
}
$showGst = isIndiaCountryId((int) ($row['country_id'] ?? 0));
$isIGST = $showGst && isIgstForCustomerState((int) ($row['state_id'] ?? 0));

$termsHtml = function_exists('sanitizeQuotationHtml')
    ? sanitizeQuotationHtml($row['terms_conditions'] ?? '')
    : trim((string) ($row['terms_conditions'] ?? ''));

$docNo = (string) ($row['quotation_no'] ?? ('quotation_' . $id));
$storePath = crmDocumentPdfStoragePath('quotation', $docNo);
// Always replace previous file so Print shows the latest data
if ($storePath !== '' && is_file($storePath)) {
    @unlink($storePath);
}

try {
    $saved = crmOutputQuotationPdf($row, $items, [
        'dest' => 'F',
        'file' => $storePath,
        'is_igst' => $isIGST,
        'show_gst' => $showGst,
        'terms_html' => $termsHtml,
        'doc_title' => 'QUOTATION',
        'letterhead' => true,
        'show_sign' => false,
        'embed_letterhead_img' => false,
        'watermark' => true,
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

// Show uploaded file URL (not print.php stream)
crmRedirectToStoredPdf($abs);
