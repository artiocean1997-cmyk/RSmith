<?php
/**
 * Masters — drag-drop reorder (sort_order)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireLogin();
requireAccess('masters', 'edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'Invalid request method.'], 405);
}

$masterKey = trim((string) ($_POST['master_key'] ?? ''));
$master = getMasterConfig($masterKey);
if (!$master || !masterConfigIsSortable($master)) {
    jsonResponse(['ok' => false, 'message' => 'Invalid or non-sortable master.'], 422);
}

$ids = $_POST['ids'] ?? [];
if (is_string($ids)) {
    $decoded = json_decode($ids, true);
    $ids = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $ids);
}
if (!is_array($ids)) {
    $ids = [];
}

$result = reorderMasterRows($master, $ids);
jsonResponse($result, !empty($result['ok']) ? 200 : 422);
