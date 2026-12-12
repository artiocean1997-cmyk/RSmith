<?php
/**
 * Company letterhead — uploaded PDF from Company Settings, else mPDF-generated Armor letterhead.
 */
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/mpdf_helper.php';

requireLogin();

$download = isset($_GET['download']) && (string) $_GET['download'] === '1';
$autoPrint = isset($_GET['print']) && (string) $_GET['print'] === '1';

try {
    crmMpdfOutputLetterhead([
        'dest' => $download ? 'D' : 'I',
        'filename' => 'RSmith-Letterhead.pdf',
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PDF generation failed: ' . $e->getMessage();
    if ($autoPrint) {
        // no-op
    }
    exit;
}
