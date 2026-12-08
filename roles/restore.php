<?php
/**
 * Restore Custom Role (Admin) — soft delete undo
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireAdmin();

$id = (int) ($_GET['id'] ?? 0);
$result = restoreRole($id);
if (!$result['ok']) {
    header('Location: ' . app_url('roles/index.php?msg=error&err=' . rawurlencode($result['error'] ?? 'Restore failed.')));
    exit;
}
header('Location: ' . app_url('roles/index.php?msg=restored&record_status=active'));
exit;
