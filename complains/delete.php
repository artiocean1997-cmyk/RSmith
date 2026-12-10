<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/complain_helper.php';

requireLogin();
requireAccess('complains', 'delete');
ensureComplainTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getComplainRow($id) : null;
$ok = ($row && canAccessComplainRecord($row)) ? softDeleteComplain($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Complain deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('complains/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;