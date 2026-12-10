<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/leave_application_helper.php';

requireLogin();
requireAccess('leave_applications', 'delete');
ensureLeaveApplicationTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$ok = $id > 0 ? restoreLeaveApplication($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Leave restored.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('leave_applications/index.php?msg=' . ($ok ? 'restored' : 'error')));
exit;