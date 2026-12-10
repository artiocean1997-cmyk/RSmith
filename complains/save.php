<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/complain_helper.php';

requireLogin();
ensureComplainTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('complains/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('complains', 'edit');
    $existing = getComplainRow($id);
    if (!$existing || !canAccessComplainRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('complains/index.php'));
        exit;
    }
} else {
    requireAccess('complains', 'add');
}
$result = saveComplain($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['complain_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['complain_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('complains/edit.php?id=' . $id) : app_url('complains/add.php');
    header('Location: ' . $redir);
    exit;
}
$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('complains/index.php?msg=' . $msg));
exit;