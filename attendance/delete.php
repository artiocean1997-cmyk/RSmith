<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/attendance_helper.php';

requireLogin();
requireAccess('attendance', 'delete');
ensureAttendanceTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getAttendanceRow($id) : null;
$ok = ($row && canAccessAttendanceRecord($row)) ? softDeleteAttendance($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Attendance deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('attendance/index.php?msg=' . ($ok ? 'deleted' : 'error')));
exit;