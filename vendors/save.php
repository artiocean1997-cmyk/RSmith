<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';

requireLogin();
ensureVendorTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('vendors/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('vendors', 'edit');
    $existing = getVendorRow($id);
    if (!$existing || !canAccessVendorRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('vendors/index.php'));
        exit;
    }
} else {
    requireAccess('vendors', 'add');
}
$result = saveVendor($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['vendor_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['vendor_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('vendors/edit.php?id=' . $id) : app_url('vendors/add.php');
    header('Location: ' . $redir);
    exit;
}
header('Location: ' . app_url('vendors/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;