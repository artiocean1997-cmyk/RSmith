<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';

requireLogin();
ensureInwardTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('inwards/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
$id > 0 ? requireAccess('inwards', 'edit') : requireAccess('inwards', 'add');
if ($id > 0) {
    $existing = getInwardRow($id);
    if (!$existing || !canAccessInwardRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('inwards/index.php'));
        exit;
    }
}
$result = saveInward($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['inw_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['inw_form_flash'] = $_POST;
    if ($id > 0) {
        $back = 'inwards/edit.php?id=' . $id;
    } else {
        $poBack = (int) ($_POST['purchase_order_id'] ?? 0);
        $back = 'inwards/add.php' . ($poBack > 0 ? ('?purchase_order_id=' . $poBack) : '');
    }
    header('Location: ' . app_url($back));
    exit;
}
header('Location: ' . app_url('inwards/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;