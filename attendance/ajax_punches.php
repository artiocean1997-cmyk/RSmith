<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/attendance_helper.php';

requireLogin();
requireAccess('attendance', 'view');
ensureAttendanceTables();

$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$result = attendancePunchesForDay($id);
if (empty($result['ok'])) {
    jsonResponse([
        'ok' => false,
        'message' => (string) ($result['error'] ?? 'Failed to load punches.'),
    ], 404);
}
jsonResponse([
    'ok' => true,
    'message' => 'OK',
    'attendance' => $result['attendance'] ?? null,
    'punches' => $result['punches'] ?? [],
]);
