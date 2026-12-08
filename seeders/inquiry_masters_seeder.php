<?php
/**
 * Seed Inquiry Status / Follow-Up Status / Source of Inquiry.
 *
 * CLI: php seeders/inquiry_masters_seeder.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/master_helper.php';

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
if (!$isCli) {
    require_once __DIR__ . '/../includes/auth.php';
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Admin access required.\n";
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$conn = getDBConnection();
syncDatabase($conn, false);
$result = seedInquiryPipelineMasters($conn);

echo (!empty($result['ok']) ? 'OK' : 'ERROR') . ': ' . (string) ($result['message'] ?? '') . PHP_EOL;
if (!empty($result['counts']) && is_array($result['counts'])) {
    foreach ($result['counts'] as $k => $v) {
        echo " - {$k}: {$v}" . PHP_EOL;
    }
}
exit(!empty($result['ok']) ? 0 : 1);
