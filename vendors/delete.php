<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';

requireLogin();
requireAccess('vendors', 'delete');
ensureVendorTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getVendorRow($id) : null;
$ok = ($row && canAccessVendorRecord($row)) ? softDeleteVendor($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Vendor deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('vendors/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;