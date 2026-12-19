<?php
/**
 * Save Staff User (Admin)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dbsync.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('users/index.php'));
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$data = [
    'username' => $_POST['username'] ?? '',
    'full_name' => $_POST['full_name'] ?? '',
    'employee_code' => $_POST['employee_code'] ?? '',
    'email' => $_POST['email'] ?? '',
    'phone' => $_POST['phone'] ?? '',
    'birth_date' => $_POST['birth_date'] ?? '',
    'password' => $_POST['password'] ?? '',
    'department_id' => $_POST['department_id'] ?? 0,
    'designation_id' => (int) ($_POST['designation_id'] ?? 0),
    'branch_id' => (int) ($_POST['branch_id'] ?? 0),
    'apply_geofence' => !empty($_POST['apply_geofence']) ? 1 : 0,
    'role_id' => (int) ($_POST['role_id'] ?? 0),
    'reports_to' => $_POST['reports_to'] ?? 0,
    'country_id' => (int) ($_POST['country_id'] ?? 0),
    'state_id' => (int) ($_POST['state_id'] ?? 0),
    'city_id' => (int) ($_POST['city_id'] ?? 0),
    'area_id' => (int) ($_POST['area_id'] ?? 0),
    'address' => $_POST['address'] ?? '',
    'min_working_start_time' => $_POST['min_working_start_time'] ?? '09:00',
    'max_working_start_time' => $_POST['max_working_start_time'] ?? '21:00',
    'working_end_time' => $_POST['working_end_time'] ?? '19:00',
    'status' => $_POST['status'] ?? 1,
];

$redirectToForm = static function ($error) use ($id, $data) {
    $_SESSION['staff_user_form'] = ['error' => $error, 'data' => $data];
    $q = $id > 0 ? ('?id=' . $id) : '';
    header('Location: ' . app_url('users/edit.php' . $q));
    exit;
};

$dbLog = [];
dbAddColumnIfMissing(getDBConnection(), 'users', 'profile_image', 'VARCHAR(255) DEFAULT NULL AFTER address', $dbLog);

$existing = $id > 0 ? getStaffUserById($id) : null;
$oldPhoto = trim((string) ($existing['profile_image'] ?? ''));

$upload = storeStaffProfileImageUpload($_FILES['profile_image'] ?? []);
if (!$upload['ok']) {
    $redirectToForm($upload['error']);
}
$newPhoto = $upload['path'];
$removePhoto = !empty($_POST['remove_profile_image']);

$data['profile_image'] = $newPhoto !== '' ? $newPhoto : ($removePhoto ? '' : $oldPhoto);

$result = saveStaffUser($data, $id);
if (!$result['ok']) {
    if ($newPhoto !== '') {
        deleteStaffProfileImageFile($newPhoto);
    }
    $redirectToForm($result['error']);
}

if ($oldPhoto !== '' && $oldPhoto !== $data['profile_image']) {
    deleteStaffProfileImageFile($oldPhoto);
}

header('Location: ' . app_url('users/index.php?msg=' . ($id > 0 ? 'updated' : 'added')));
exit;
