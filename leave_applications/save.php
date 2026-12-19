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
$existing = null;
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
$redirForm = $id > 0 ? app_url('leave_applications/edit.php?id=' . $id) : app_url('leave_applications/add.php');
$post = $_POST;
unset($post['attachment']);

if (!isAdmin()) {
    $post['user_id'] = $existing ? (int) ($existing['user_id'] ?? 0) : (int) ($_SESSION['user_id'] ?? 0);
    unset($post['leave_status'], $post['reject_reason']);
}

$halfFull = ($post['halfday_fullday'] ?? '') === 'halfday' ? 'halfday' : 'fullday';
$post['halfday_fullday'] = $halfFull;
if ($halfFull === 'halfday') {
    $post['singleday_multipleday'] = 'singleday';
    $post['todate_time'] = '';
} else {
    $post['firsthalf_secondhalf'] = '';
    $fromDt = normalizeLeaveDateTime($post['fromdate_time'] ?? '');
    $toDt = normalizeLeaveDateTime($post['todate_time'] ?? '');
    if ($toDt === '') {
        $_SESSION['leave_form_error'] = 'Valid to date is required.';
        $_SESSION['leave_form_flash'] = $post;
        header('Location: ' . $redirForm);
        exit;
    }
    if ($fromDt !== '' && $toDt < $fromDt) {
        $_SESSION['leave_form_error'] = 'To date must be on or after from date.';
        $_SESSION['leave_form_flash'] = $post;
        header('Location: ' . $redirForm);
        exit;
    }
    $post['singleday_multipleday'] = ($fromDt !== '' && substr($toDt, 0, 10) > substr($fromDt, 0, 10)) ? 'multipleday' : 'singleday';
}

if (trim((string) ($post['leave_reason'] ?? '')) === '') {
    $_SESSION['leave_form_error'] = 'Leave reason is required.';
    $_SESSION['leave_form_flash'] = $post;
    header('Location: ' . $redirForm);
    exit;
}

if (!empty($_FILES['attachment']) && is_array($_FILES['attachment'])) {
    $uploaded = storeLeaveAttachmentUpload($_FILES['attachment']);
    if (empty($uploaded['ok'])) {
        $_SESSION['leave_form_error'] = (string) ($uploaded['error'] ?? 'Attachment upload failed.');
        $_SESSION['leave_form_flash'] = $post;
        header('Location: ' . $redirForm);
        exit;
    }
    if (!empty($uploaded['path'])) {
        $post['attachment'] = (string) $uploaded['path'];
    }
}
$result = saveLeaveApplication($post, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['leave_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    unset($post['attachment']);
    $_SESSION['leave_form_flash'] = $post;
    header('Location: ' . $redirForm);
    exit;
}

if (isAdmin()) {
    $newStatus = ucfirst(strtolower(trim((string) ($post['leave_status'] ?? 'Pending'))));
    if (in_array($newStatus, ['Approved', 'Rejected'], true)) {
        $conn = getDBConnection();
        $by = (int) auditUserId();
        $rejectSql = $newStatus === 'Rejected'
            ? "'" . $conn->real_escape_string(trim((string) ($post['reject_reason'] ?? ''))) . "'"
            : 'NULL';
        $conn->query(
            "UPDATE leave_applications SET leave_status = '" . $newStatus . "', approved_by = " . $by
            . ', approved_at = NOW(), reject_reason = ' . $rejectSql . ', updated_by = ' . $by
            . ' WHERE id = ' . (int) $result['id']
        );
    }
}

header('Location: ' . app_url('leave_applications/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;
