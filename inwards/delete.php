<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';
requireLogin();
requireAccess('inwards', 'delete');
ensureInwardTables();
$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && $_GET['ajax'] === '1';
$row = $id > 0 ? getInwardRow($id) : null;
$ok = ($row && canAccessInwardRecord($row)) ? softDeleteInward($id) : false;
if ($ajax) jsonResponse(['ok' => $ok, 'message' => $ok ? 'Deleted.' : 'Failed.'], $ok ? 200 : 500);
header('Location: ' . app_url('inwards/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;