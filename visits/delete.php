<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/visit_helper.php';

requireLogin();
requireAccess('visits', 'delete');
ensureVisitTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getVisitRow($id) : null;
$ok = ($row && canAccessVisitRecord($row)) ? softDeleteVisit($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Visit deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('visits/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;