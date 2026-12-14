<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';

requireLogin();
ensureQuotationTables();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('quotation/index.php'));
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('quotation', 'edit');
    $existing = getQuotationRow($id);
    if (!$existing || !canAccessQuotationRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0) || isQuotationExpired($existing)) {
        header('Location: ' . app_url('quotation/index.php'));
        exit;
    }
} else {
    requireAccess('quotation', 'add');
}

$result = saveQuotation($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['quotation_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['quotation_form_flash'] = $_POST;
    $redir = $id > 0
        ? app_url('quotation/edit.php?id=' . $id)
        : app_url('quotation/add.php');
    header('Location: ' . $redir);
    exit;
}

$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('quotation/index.php?msg=' . $msg));
exit;
