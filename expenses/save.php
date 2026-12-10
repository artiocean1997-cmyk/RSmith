<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/expense_helper.php';

requireLogin();
ensureExpenseTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('expenses/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('expenses', 'edit');
    $existing = getExpenseRow($id);
    if (!$existing || !canAccessExpenseRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('expenses/index.php'));
        exit;
    }
} else {
    requireAccess('expenses', 'add');
}

$post = $_POST;
if (!empty($_FILES['attachment']) && is_array($_FILES['attachment'])) {
    $uploaded = storeExpenseAttachmentUpload($_FILES['attachment']);
    if (empty($uploaded['ok'])) {
        $_SESSION['expense_form_error'] = (string) ($uploaded['error'] ?? 'Image upload failed.');
        $_SESSION['expense_form_flash'] = $post;
        $redir = $id > 0 ? app_url('expenses/edit.php?id=' . $id) : app_url('expenses/add.php');
        header('Location: ' . $redir);
        exit;
    }
    if (!empty($uploaded['path'])) {
        $post['attachment'] = (string) $uploaded['path'];
    }
}

$result = saveExpense($post, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['expense_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['expense_form_flash'] = $post;
    $redir = $id > 0 ? app_url('expenses/edit.php?id=' . $id) : app_url('expenses/add.php');
    header('Location: ' . $redir);
    exit;
}
header('Location: ' . app_url('expenses/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;
