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
$ok = $id > 0 ? restoreInward($id) : false;
if ($ajax) jsonResponse(['ok' => $ok, 'message' => $ok ? 'Restored.' : 'Failed.'], $ok ? 200 : 500);
header('Location: ' . app_url('inwards/index.php?msg=' . ($ok ? 'restored' : 'error')));
exit;