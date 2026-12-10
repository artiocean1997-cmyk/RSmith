<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';

requireLogin();
requireAccess('packing_slips', 'delete');
ensurePackingSlipTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getPackingSlipRow($id) : null;
$ok = ($row && canAccessPackingSlipRecord($row)) ? softDeletePackingSlip($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Packing Slip deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
dbRedirect(app_url('packing_slips/index.php?msg=' . ($ok ? 'deleted' : 'error')));
