<?php
/**
 * Masters — Active/Inactive from list (shared for all master modules)
 * POST: id, status=active|inactive
 * GET/POST: key = master key (e.g. units, products)
 */
$masterKey = trim((string) ($_POST['key'] ?? $_GET['key'] ?? ''));
if ($masterKey === '') {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Master key required.']);
    exit;
}
require __DIR__ . '/_core/status.php';
