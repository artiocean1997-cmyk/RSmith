<?php
/**
 * Inquiry — transfer selected IDs (Admin AJAX)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';

requireLogin();
header('Content-Type: application/json; charset=utf-8');

if (!isAdmin() || !canAccess('inquiry', 'edit')) {
    echo json_encode(['ok' => false, 'error' => 'Not allowed.']);
    exit;
}

ensureInquiryTables();

$rawIds = $_POST['ids'] ?? [];
if (is_string($rawIds)) {
    $rawIds = preg_split('/\s*,\s*/', $rawIds) ?: [];
}
if (!is_array($rawIds)) {
    $rawIds = [];
}
$ids = [];
foreach ($rawIds as $v) {
    $id = (int) $v;
    if ($id > 0) {
        $ids[] = $id;
    }
}

$toUserId = (int) ($_POST['to_user_id'] ?? 0);
$result = transferSelectedInquiries($ids, $toUserId, (int) ($_SESSION['user_id'] ?? 0));

echo json_encode([
    'ok' => !empty($result['ok']),
    'error' => (string) ($result['error'] ?? ''),
    'count' => (int) ($result['count'] ?? 0),
    'to_name' => (string) ($result['to_name'] ?? ''),
    'batch_id' => (string) ($result['batch_id'] ?? ''),
]);
