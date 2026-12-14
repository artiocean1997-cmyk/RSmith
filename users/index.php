<?php
/**
 * Staff Users — DataTable list (Admin only)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';

requireAdmin();
ensureRoleTables();
ensureMasterTables();

$departments = getMasterSelectOptions('departments');
$designationsCascade = [];
foreach (getActiveMasterRows('designations', 'name ASC') as $r) {
    $designationsCascade[] = [
        'id'            => (int) ($r['id'] ?? 0),
        'name'          => (string) ($r['name'] ?? ''),
        'department_id' => (int) ($r['department_id'] ?? 0),
    ];
}
$roleOptions = fetchRoles(true, 'active');
$managerOptions = fetchStaffUsers('active');

$pageTitle = 'Staff Users';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'staff_users';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];

require_once __DIR__ . '/../includes/header.php';

$toast = '';
$toastType = 'success';
if (isset($_GET['msg'])) {
    $map = [
        'added'     => 'Staff user created.',
        'updated'   => 'Staff user updated.',
        'deleted'   => 'Staff user soft-deleted.',
        'restored'  => 'Staff user restored.',
        'app_perms' => 'App rights / permissions saved.',
        'error'     => (string) ($_GET['err'] ?? 'Something went wrong.'),
    ];
    $toast = $map[$_GET['msg']] ?? '';
    if ($_GET['msg'] === 'error') {
        $toastType = 'error';
    }
}
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('roles/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Roles
        </a>
        <div class="toolbar-actions crm-list-tools">
            <button type="button"
                    class="crm-tool-btn"
                    id="userFilterToggle"
                    title="Filters"
                    aria-expanded="false"
                    aria-controls="userFilterCard">
                <i class="fa-solid fa-filter"></i>
            </button>
            <div class="crm-tool-dropdown" id="userSettingsMenu">
                <button type="button" class="crm-tool-btn" id="userSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="userExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="userPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
            <a href="<?php echo app_url('users/edit.php'); ?>" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Add Staff User
            </a>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--blue">
                <i class="fa-solid fa-user-gear"></i>
            </div>
            <div>
                <h1>Staff Users</h1>
                <p>Team hierarchy (Reports To) &middot; Admin always has full access</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card" id="userFilterCard" hidden>
        <form id="userFilterForm" class="crm-filter-bar" autocomplete="off">
            <div class="crm-row">
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_q">Search</label>
                        <input type="text"
                               id="flt_q"
                               name="q"
                               class="form-control"
                               placeholder="Name / Username / Email / Phone">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_department_id">Department</label>
                        <select id="flt_department_id" name="department_id" class="form-control js-select2 js-user-filter">
                            <option value="">All</option>
                            <?php foreach ($departments as $did => $dname): ?>
                                <option value="<?php echo (int) $did; ?>">
                                    <?php echo htmlspecialchars((string) $dname); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_designation_id">Designation</label>
                        <select id="flt_designation_id" name="designation_id" class="form-control js-select2 js-user-filter">
                            <option value="">All</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_role_id">Role / Type</label>
                        <select id="flt_role_id" name="role_id" class="form-control js-select2 js-user-filter">
                            <option value="">All</option>
                            <option value="admin">Admin</option>
                            <?php foreach ($roleOptions as $r): ?>
                                <?php $rid = (int) ($r['id'] ?? 0); ?>
                                <option value="<?php echo $rid; ?>">
                                    <?php echo htmlspecialchars((string) ($r['name'] ?? '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_reports_to">Reports To</label>
                        <select id="flt_reports_to" name="reports_to" class="form-control js-select2 js-user-filter">
                            <option value="">All</option>
                            <option value="none">None (Top Level)</option>
                            <?php foreach ($managerOptions as $mu): ?>
                                <?php $muId = (int) ($mu['id'] ?? 0); ?>
                                <option value="<?php echo $muId; ?>">
                                    <?php echo htmlspecialchars((string) (($mu['full_name'] ?? '') !== '' ? $mu['full_name'] : ($mu['username'] ?? ''))); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_record_status">Status</label>
                        <select id="flt_record_status" name="record_status" class="form-control js-select2">
                            <option value="all" selected>All</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="userFilterReset">
                        <i class="fa-solid fa-rotate-left"></i> Reset
                    </button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad crm-dt-shell">
        <div class="table-wrap crm-dt-wrap">
            <table id="usersTable" class="display data-table crm-dt-table w-full">
                <thead>
                    <tr>
                        <th>Sr</th>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Emp. Code</th>
                        <th>Department</th>
                        <th>Branch</th>
                        <th>Reports To</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</main>

<script>
window.USER_DESIGNATIONS_CASCADE = <?php echo json_encode($designationsCascade); ?>;
window.USER_AJAX_URL = <?php echo json_encode(app_url('users/ajax_list.php')); ?>;
window.USER_STATUS_URL = <?php echo json_encode(app_url('users/ajax_status.php')); ?>;
window.CRM_TOAST_MSG = <?php echo json_encode($toast); ?>;
window.CRM_TOAST_TYPE = <?php echo json_encode($toastType); ?>;
window.CRM_TOAST_MAP = {
    added: 'Staff user created.',
    updated: 'Staff user updated.',
    deleted: 'Staff user soft-deleted.',
    restored: 'Staff user restored.',
    app_perms: 'App rights / permissions saved.',
    error: 'Something went wrong.'
};
</script>

<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/user_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
