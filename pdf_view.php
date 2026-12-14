<?php
/**
 * In-app PDF viewer — uses Company Settings favicon (raw PDF URLs cannot).
 * Query: ?f=uploads/pdf/quotation/QT-….pdf
 */
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/settings.php';

requireLogin();

$rel = ltrim(str_replace('\\', '/', (string) ($_GET['f'] ?? '')), '/');
$rel = rawurldecode($rel);

// Only allow stored document PDFs under uploads/pdf/
if ($rel === '' || strpos($rel, '..') !== false || !preg_match('#^uploads/pdf/[A-Za-z0-9_\-./]+\.pdf$#i', $rel)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PDF not found.';
    exit;
}

$abs = __DIR__ . '/' . $rel;
if (!is_file($abs)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PDF not found.';
    exit;
}

$pdfUrl = app_url($rel);
$pdfUrl .= (strpos($pdfUrl, '?') === false ? '?' : '&') . 'v=' . (string) (@filemtime($abs) ?: time());
$title = basename($rel);
$companyName = function_exists('getCompanyName') ? getCompanyName() : 'CRM';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title . ' — ' . $companyName); ?></title>
    <?php renderFaviconTags(); ?>
    <style>
        html, body { margin: 0; padding: 0; height: 100%; background: #525659; }
        iframe { border: 0; width: 100%; height: 100%; display: block; background: #525659; }
    </style>
</head>
<body>
    <iframe
        src="<?php echo htmlspecialchars($pdfUrl); ?>"
        title="<?php echo htmlspecialchars($title); ?>"
        type="application/pdf"
    ></iframe>
</body>
</html>
