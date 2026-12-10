<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';

requireLogin();
requireAccess('dispatch', 'delete');
ensureDispatchTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getDispatchRow($id) : null;
$ok = ($row && canAccessDispatchRecord($row)) ? softDeleteDispatch($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Dispatch deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
dbRedirect(app_url('dispatch/index.php?msg=' . ($ok ? 'deleted' : 'error')));
