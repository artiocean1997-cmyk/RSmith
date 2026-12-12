<?php
/**
 * Dispatch print → save PDF to uploads/pdf/dispatch/ then open that file URL.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/letterhead_helper.php';
require_once __DIR__ . '/../includes/document_pdf_helper.php';

requireLogin();
ensureDispatchTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}
requireAccess('dispatch', 'view');

$row = getDispatchRow($id);
if (!$row || !canAccessDispatchRecord($row)) {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

$downloadPdf = isset($_GET['download']) && (string) $_GET['download'] === '1';
$items = getDispatchItems($id);
$ctx = getDispatchViewContext($row);

$docNo = (string) ($row['dispatch_no'] ?? ('dispatch_' . $id));
$storePath = crmDocumentPdfStoragePath('dispatch', $docNo);
// Always replace previous file so Print shows the latest data
if ($storePath !== '' && is_file($storePath)) {
    @unlink($storePath);
}

try {
    $saved = crmOutputDispatchPdf($row, $items, [
        'dest' => 'F',
        'file' => $storePath,
        'doc_title' => 'DISPATCH',
        'letterhead' => true,
        'show_sign' => false,
        'embed_letterhead_img' => false,
        'watermark' => true,
        'context' => $ctx,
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
