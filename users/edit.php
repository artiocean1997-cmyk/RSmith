<?php
/**
 * Add / Edit Staff User (Admin)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';

requireAdmin();
ensureRoleTables();
ensureMasterTables();
syncDatabase(getDBConnection(), false);
$employeeCodeAuto = isEmployeeCodeAuto();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getStaffUserById($id) : null;
if ($id > 0 && !$row) {
    header('Location: ' . app_url('users/index.php?msg=error&err=' . rawurlencode('User not found.')));
    exit;
}

$formError = '';
$formData = [];
if (!empty($_SESSION['staff_user_form']) && is_array($_SESSION['staff_user_form'])) {
    $formError = (string) ($_SESSION['staff_user_form']['error'] ?? '');
    $formData = is_array($_SESSION['staff_user_form']['data'] ?? null) ? $_SESSION['staff_user_form']['data'] : [];
    unset($_SESSION['staff_user_form']);
}

$val = static function ($key, $fallback = '') use ($formData, $row) {
    if (array_key_exists($key, $formData)) {
        return (string) $formData[$key];
    }
    if ($row && array_key_exists($key, $row) && $row[$key] !== null) {
        return (string) $row[$key];
    }
    return (string) $fallback;
};

$statusVal = array_key_exists('status', $formData)
    ? (int) $formData['status']
    : ($row ? (dbIsStatusActive($row['status'] ?? 1) ? 1 : 0) : 1);
$roleId = array_key_exists('role_id', $formData)
    ? (int) $formData['role_id']
    : (int) ($row['role_id'] ?? 0);
$reportsToId = array_key_exists('reports_to', $formData)
    ? (int) $formData['reports_to']
    : (int) ($row['reports_to'] ?? 0);
$reportsToOptions = getReportsToOptions($id);
$roleOptions = fetchRoles(true);
$countries = getMasterSelectOptions('countries');
$departments = getMasterSelectOptions('departments');
$branches = getMasterSelectOptions('branches');
$formCascade = ['states' => [], 'cities' => [], 'areas' => [], 'designations' => []];
foreach (getActiveMasterRows('designations', 'name ASC') as $r) {
    $formCascade['designations'][] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'department_id' => (int) ($r['department_id'] ?? 0),
    ];
}
$departmentId = (int) $val('department_id', '0');
$designationId = (int) $val('designation_id', '0');
$branchId = (int) $val('branch_id', '0');
$applyGeofence = !empty($val('apply_geofence', '0')) ? 1 : 0;
$countryId = (int) $val('country_id', '0');
$stateId = (int) $val('state_id', '0');
$cityId = (int) $val('city_id', '0');
$areaId = (int) $val('area_id', '0');
$profileImagePath = trim((string) ($row['profile_image'] ?? ''));
$profileImageUrl = $profileImagePath !== '' && is_file(dirname(__DIR__) . '/' . ltrim($profileImagePath, '/'))
    ? app_url(ltrim($profileImagePath, '/')) . '?v=' . (int) @filemtime(dirname(__DIR__) . '/' . ltrim($profileImagePath, '/'))
    : '';

$pageTitle = $row ? 'Edit Staff User' : 'Add Staff User';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'staff_users';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/case_force.js',
    'assets/js/location_cascade.js',
    'assets/js/user_form.js',
];

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('users/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="form-page-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon master-list-icon--blue">
                    <i class="fa-solid fa-user-gear"></i>
                </div>
                <div>
                    <h1><?php echo $row ? 'Edit Staff User' : 'Add Staff User'; ?></h1>
                    <p>Role access + team hierarchy (Reports To)</p>
                </div>
            </div>
        </div>

        <form method="POST" action="<?php echo app_url('users/save.php'); ?>" class="employee-form" autocomplete="off" enctype="multipart/form-data">
            <input type="hidden" name="id" value="<?php echo (int) $id; ?>">

            <div class="form-group team-photo-field">
                <label for="profileImage">Profile Image</label>
                <div class="team-photo-row">
                    <div class="team-photo-preview" id="profileImagePreview">
                        <?php if ($profileImageUrl !== ''): ?>
                            <img src="<?php echo htmlspecialchars($profileImageUrl); ?>" alt="Profile image">
                        <?php else: ?>
                            <i class="fa-solid fa-user"></i>
                        <?php endif; ?>
                    </div>
                    <div class="team-photo-actions">
                        <input type="file" name="profile_image" id="profileImage" class="form-control"
                               accept="image/jpeg,image/png,image/webp">
                        <small class="form-help">jpg, jpeg, png or webp — max 2 MB.</small>
                        <?php if ($profileImageUrl !== ''): ?>
                            <label class="checkbox-inline">
                                <input type="checkbox" name="remove_profile_image" id="removeProfileImage" value="1">
                                <span>Remove current image</span>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="form-grid form-grid-3">
                <div class="form-group">
                    <label for="fullName">Full Name <span class="req">*</span></label>
                    <input type="text" name="full_name" id="fullName" class="form-control force-title" required maxlength="100"
                           value="<?php echo htmlspecialchars($val('full_name')); ?>">
                </div>
                <div class="form-group">
                    <label for="employeeCode">
                        Employee Code <?php if (!$employeeCodeAuto): ?><span class="req">*</span><?php endif; ?>
                        <?php if ($employeeCodeAuto): ?>
                            <small class="form-help form-help-inline">Auto generated</small>
                        <?php else: ?>
                            <small class="form-help form-help-inline">Manual entry</small>
                        <?php endif; ?>
                    </label>
                    <?php if ($employeeCodeAuto): ?>
                        <input type="text" id="employeeCode" class="form-control is-readonly-soft"
                               value="<?php echo htmlspecialchars($val('employee_code')); ?>"
                               placeholder="<?php echo $id > 0 ? '' : 'Will generate on save'; ?>" readonly>
                    <?php else: ?>
                        <input type="text" name="employee_code" id="employeeCode" class="form-control force-upper" required maxlength="50"
                               value="<?php echo htmlspecialchars($val('employee_code')); ?>"
                               placeholder="e.g. EMP0001">
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="username">Username <span class="req">*</span></label>
                    <input type="text" name="username" id="username" class="form-control force-lower" required maxlength="50"
                           value="<?php echo htmlspecialchars($val('username')); ?>" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="form-control force-lower" maxlength="150"
                           value="<?php echo htmlspecialchars($val('email')); ?>"
                           placeholder="name@company.com" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="text" name="phone" id="phone" class="form-control js-phone-digits" maxlength="15"
                           inputmode="numeric" pattern="[0-9]*" autocomplete="off"
                           value="<?php echo htmlspecialchars($val('phone')); ?>"
                           placeholder="Mobile / phone">
                </div>
                <div class="form-group">
                    <label for="birth_date">Birth Date</label>
                    <input type="date" name="birth_date" id="birth_date" class="form-control"
                           value="<?php echo htmlspecialchars($val('birth_date')); ?>">
                </div>
                <div class="form-group">
                    <label for="password">Password <?php echo $id > 0 ? '' : '<span class="req">*</span>'; ?></label>
                    <?php
                    $pwdShow = '';
                    if (array_key_exists('password', $formData)) {
                        $pwdShow = (string) $formData['password'];
                        if (function_exists('looksLikePasswordHash') && looksLikePasswordHash($pwdShow)) {
                            $pwdShow = '';
                        }
                    } elseif ($id > 0 && $row) {
                        if (function_exists('unwrapSuggestedPassword')) {
                            $pwdShow = unwrapSuggestedPassword($row['suggested_password'] ?? '');
                        }
                    }
                    ?>
                    <div class="pwd-show-wrap">
                        <input type="text" name="password" id="password" class="form-control" maxlength="100"
                               <?php echo $id > 0 ? '' : 'required'; ?>
                               value="<?php echo htmlspecialchars($pwdShow); ?>"
                               placeholder="<?php echo $id > 0 ? 'Leave as-is or type a new password' : ''; ?>"
                               autocomplete="off">
                        <button type="button" class="pwd-show-toggle" id="pwdShowToggle" title="Hide / Show" aria-label="Hide or show password">
                            <i class="fa-solid fa-eye-slash"></i>
                        </button>
                    </div>
                    <?php if ($id > 0): ?>
                        <small class="form-help">Leave unchanged to keep the current password. Type a new value only to reset it.</small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="department_id">Department</label>
                    <select name="department_id" id="department_id" class="form-control js-select2 js-user-dept">
                        <option value="0">Select</option>
                        <?php foreach ($departments as $did => $dlabel): ?>
                            <option value="<?php echo (int) $did; ?>" <?php echo $departmentId === (int) $did ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) $dlabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="designation_id">Designation</label>
                    <select name="designation_id" id="designation_id" class="form-control js-select2 js-user-dept" data-parent="department_id"></select>
                </div>
                <div class="form-group">
                    <label for="branch_id">Branch <span class="req">*</span></label>
                    <select name="branch_id" id="branch_id" class="form-control js-select2" required>
                        <option value="">Select</option>
                        <?php foreach ($branches as $bid => $blabel): ?>
                            <option value="<?php echo (int) $bid; ?>" <?php echo $branchId === (int) $bid ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) $blabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Apply Geofence</label>
                    <label class="checkbox-inline checkbox-inline-mt8">
                        <input type="hidden" name="apply_geofence" value="0">
                        <input type="checkbox" name="apply_geofence" id="apply_geofence" value="1"
                               <?php echo $applyGeofence === 1 ? 'checked' : ''; ?>>
                        <span>Punch in/out only inside branch radiance</span>
                    </label>
                    <small class="text-muted">Unchecked = punch from any location.</small>
                </div>
                <div class="form-group">
                    <label for="roleId">Role <span class="req">*</span></label>
                    <select name="role_id" id="roleId" class="form-control js-select2" required>
                        <option value="0" <?php echo $roleId <= 0 ? 'selected' : ''; ?>>
                            Admin (Full access)
                        </option>
                        <?php foreach ($roleOptions as $r): ?>
                            <option value="<?php echo (int) $r['id']; ?>" <?php echo $roleId === (int) $r['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) $r['name']); ?>
                                <?php if (!empty($r['code'])): ?>
                                    (<?php echo htmlspecialchars((string) $r['code']); ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Selected role na permissions mujab modules show thase.</small>
                </div>
                <div class="form-group">
                    <label for="reportsTo">Reports To</label>
                    <select name="reports_to" id="reportsTo" class="form-control js-select2">
                        <option value="0">— No manager —</option>
                        <?php foreach ($reportsToOptions as $rid => $rlabel): ?>
                            <option value="<?php echo (int) $rid; ?>" <?php echo $reportsToId === (int) $rid ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($rlabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Manager can view this user's inquiries (team data).</small>
                </div>
                <div class="form-group">
                    <label for="country_id">Country</label>
                    <select name="country_id" id="country_id" class="form-control js-select2 js-user-loc">
                        <option value="0">Select</option>
                        <?php foreach ($countries as $oid => $olabel): ?>
                            <option value="<?php echo (int) $oid; ?>" <?php echo $countryId === (int) $oid ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) $olabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="state_id">State</label>
                    <select name="state_id" id="state_id" class="form-control js-select2 js-user-loc" data-parent="country_id"></select>
                </div>
                <div class="form-group">
                    <label for="city_id">City</label>
                    <select name="city_id" id="city_id" class="form-control js-select2 js-user-loc" data-parent="state_id"></select>
                </div>
                <div class="form-group">
                    <label for="area_id">Area</label>
                    <select name="area_id" id="area_id" class="form-control js-select2 js-user-loc" data-parent="city_id"></select>
                </div>
                <div class="form-group grid-span-full">
                    <label for="address">Address</label>
                    <textarea name="address" id="address" class="form-control autosize" rows="2" maxlength="255"
                              placeholder="Street / landmark / full address"><?php echo htmlspecialchars($val('address')); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="min_working_start_time">Min Working Start Time</label>
                    <input type="time" name="min_working_start_time" id="min_working_start_time" class="form-control"
                           value="<?php echo htmlspecialchars(staffWorkingTimeInputValue($val('min_working_start_time', '09:00:00'), '09:00')); ?>">
                </div>
                <div class="form-group">
                    <label for="max_working_start_time">Max Working Start Time</label>
                    <input type="time" name="max_working_start_time" id="max_working_start_time" class="form-control"
                           value="<?php echo htmlspecialchars(staffWorkingTimeInputValue($val('max_working_start_time', '21:00:00'), '21:00')); ?>">
                </div>
                <div class="form-group">
                    <label for="working_end_time">Working End Time</label>
                    <input type="time" name="working_end_time" id="working_end_time" class="form-control"
                           value="<?php echo htmlspecialchars(staffWorkingTimeInputValue($val('working_end_time', '19:00:00'), '19:00')); ?>">
                </div>
                <div class="form-group">
                    <label for="userStatus">Status</label>
                    <select name="status" id="userStatus" class="form-control js-select2">
                        <option value="1" <?php echo $statusVal === 1 ? 'selected' : ''; ?>>Active</option>
                        <option value="0" <?php echo $statusVal === 0 ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="form-actions sticky-actions">
                <button type="submit" class="btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Save User
                </button>
                <a href="<?php echo app_url('users/index.php'); ?>" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</main>
<script>
window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
window.USER_FORM_CASCADE = <?php echo json_encode($formCascade); ?>;
window.USER_FORM_SELECTED = {
    department_id: <?php echo (int) $departmentId; ?>,
    designation_id: <?php echo (int) $designationId; ?>,
    country_id: <?php echo (int) $countryId; ?>,
    state_id: <?php echo (int) $stateId; ?>,
    city_id: <?php echo (int) $cityId; ?>,
    area_id: <?php echo (int) $areaId; ?>
};
</script>
<?php if ($formError !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof toastr !== 'undefined') {
        toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 4000 };
        toastr.error(<?php echo json_encode($formError); ?>);
    }
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
