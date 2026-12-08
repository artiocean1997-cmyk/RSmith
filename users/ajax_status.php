<?php
/**
 * Staff Users — quick status update from list grid (AJAX)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireAdmin();
ensureRoleTables();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'Invalid method.'], 405);
}

$id = (int) ($_POST['id'] ?? 0);
$target = strtolower(trim((string) ($_POST['status'] ?? '')));

if ($id <= 0 || !in_array($target, ['active', 'inactive'], true)) {
    jsonResponse(['ok' => false, 'message' => 'Invalid request parameters.'], 400);
}

$user = getStaffUserById($id);
if (!$user) {
    jsonResponse(['ok' => false, 'message' => 'User not found.'], 404);
}

$result = updateStaffUserStatus($id, $target);

if (empty($result['ok'])) {
    jsonResponse([
        'ok'      => false,
        'message' => (string) ($result['error'] ?? 'Failed to update status.'),
    ], 400);
}

jsonResponse([
    'ok'      => true,
    'message' => $target === 'active' ? 'Staff user activated.' : 'Staff user marked inactive.',
    'status'  => (string) ($result['status'] ?? $target),
]);

