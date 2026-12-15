<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/attendance_helper.php';

requireLogin();
ensureAttendanceTables();
// Web mark/edit disabled — attendance via mobile punch only
header('Location: ' . app_url('attendance/index.php'));
exit;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('attendance/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('attendance', 'edit');
    $existing = getAttendanceRow($id);
    if (!$existing || !canAccessAttendanceRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('attendance/index.php'));
        exit;
    }
} else {
    requireAccess('attendance', 'add');
}
$result = saveAttendance($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['attendance_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['attendance_form_flash'] = $_POST;
    $redir = $id > 0 ? app_url('attendance/edit.php?id=' . $id) : app_url('attendance/add.php');
    header('Location: ' . $redir);
    exit;
}
header('Location: ' . app_url('attendance/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;