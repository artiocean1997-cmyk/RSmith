<?php
/**
 * Masters — set record Active / Inactive from list (AJAX)
 */
require_once __DIR__ . '/bootstrap.php';

requireAccessMenu($masterKey, 'delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'Invalid method.'], 405);
}

$id = (int) ($_POST['id'] ?? 0);
$target = strtolower(trim((string) ($_POST['status'] ?? '')));

if ($id <= 0 || !in_array($target, ['active', 'inactive'], true)) {
    jsonResponse(['ok' => false, 'message' => 'Invalid request.'], 400);
}

$row = getMasterRow($master['table'], $id);
if (!$row) {
    jsonResponse(['ok' => false, 'message' => 'Record not found.'], 404);
}

$isActive = dbIsStatusActive($row['status'] ?? 0);
if ($target === 'active') {
    if ($isActive) {
        jsonResponse(['ok' => true, 'message' => 'Already active.', 'status' => 'active']);
    }
    $ok = restoreMasterRow($master['table'], $id);
    if (!$ok) {
        jsonResponse(['ok' => false, 'message' => 'Failed to activate.'], 500);
    }
    jsonResponse([
        'ok' => true,
        'message' => $master['singular'] . ' activated.',
        'status' => 'active',
    ]);
}

if (!$isActive) {
    jsonResponse(['ok' => true, 'message' => 'Already inactive.', 'status' => 'inactive']);
}
$ok = softDeleteMasterRow($master['table'], $id);
if (!$ok) {
    jsonResponse(['ok' => false, 'message' => 'Failed to deactivate.'], 500);
}
jsonResponse([
    'ok' => true,
    'message' => $master['singular'] . ' marked inactive.',
    'status' => 'inactive',
]);
