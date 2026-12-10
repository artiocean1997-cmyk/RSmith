<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/visit_helper.php';

requireLogin();
ensureVisitTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('visits/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('visits', 'edit');
    $existing = getVisitRow($id);
    if (!$existing || !canAccessVisitRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('visits/index.php'));
        exit;
    }
} else {
    requireAccess('visits', 'add');
}
$result = saveVisit($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['visit_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['visit_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('visits/edit.php?id=' . $id) : app_url('visits/add.php');
    header('Location: ' . $redir);
    exit;
}
$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('visits/index.php?msg=' . $msg));
exit;