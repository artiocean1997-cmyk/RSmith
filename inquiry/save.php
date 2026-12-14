<?php
/**
 * Inquiry — Save (add / update)
 * Normal form POST (no AJAX). Redirects back to list / form.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';

requireLogin();
ensureInquiryTables();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('inquiry/index.php'));
    exit;
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
if ($id > 0) {
    requireAccess('inquiry', 'edit');
} else {
    requireAccess('inquiry', 'add');
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$existingRow = ($id > 0 && function_exists('getInquiryRow')) ? getInquiryRow($id) : null;

$attRes = inquiryPrepareAttachmentUpload($_POST, $_FILES['attachment'] ?? null, $existingRow);
if (empty($attRes['ok'])) {
    $_SESSION['inquiry_form_error'] = (string) ($attRes['error'] ?? 'Invalid attachment.');
    $_SESSION['inquiry_form_flash'] = $_POST;
    $back = $id > 0 ? app_url('inquiry/edit.php?id=' . $id) : app_url('inquiry/add.php');
    header('Location: ' . $back);
    exit;
}
if (!empty($attRes['has_change'])) {
    $_POST['attachment'] = (string) ($attRes['value'] ?? '');
} else {
    unset($_POST['attachment']);
}

$_POST['_require_form_fields'] = 1;
$result = saveInquiry($_POST, $id, $userId);
if (!empty($result['ok'])) {
    if (!empty($attRes['old_file'])) {
        inquiryDeleteAttachmentFile($attRes['old_file']);
    }
    unset($_SESSION['inquiry_form_flash'], $_SESSION['inquiry_form_error']);
    $msg = $id > 0 ? 'updated' : 'added';
    header('Location: ' . app_url('inquiry/index.php?msg=' . $msg));
    exit;
}

if (!empty($attRes['new_file'])) {
    inquiryDeleteAttachmentFile($attRes['new_file']);
}

$_SESSION['inquiry_form_error'] = (string) ($result['error'] ?? 'Save failed');
$_SESSION['inquiry_form_flash'] = $_POST;
$back = $id > 0
    ? app_url('inquiry/edit.php?id=' . $id)
    : app_url('inquiry/add.php');
header('Location: ' . $back);
exit;
