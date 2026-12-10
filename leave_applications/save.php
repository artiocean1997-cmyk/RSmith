<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/leave_application_helper.php';

requireLogin();
ensureLeaveApplicationTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('leave_applications/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('leave_applications', 'edit');
    $existing = getLeaveApplicationRow($id);
    if (!$existing || !canAccessLeaveRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('leave_applications/index.php'));
        exit;
    }
} else {
    requireAccess('leave_applications', 'add');
}
$result = saveLeaveApplication($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['leave_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['leave_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('leave_applications/edit.php?id=' . $id) : app_url('leave_applications/add.php');
    header('Location: ' . $redir);
    exit;
}
header('Location: ' . app_url('leave_applications/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;