<?php
/**
 * App Rights / Permission Matrix — Role-wise Mobile App Permissions (Admin)
 * Opened from Users -> Actions -> App Rights / Permission.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/app_permission_helper.php';

requireAdmin();
ensureAppPermissionTables();

$userId = (int) ($_GET['user_id'] ?? 0);
$selectedUser = $userId > 0 ? getStaffUserById($userId) : null;

$roles = getAppPermissionRoles();
if (isset($_GET['role_id'])) {
    $roleId = (int) $_GET['role_id'];
} elseif ($selectedUser) {
    $roleId = (int) ($selectedUser['role_id'] ?? 0);
} else {
    $roleId = 0;
}

if (!isset($roles[$roleId])) {
    header('Location: ' . app_url('users/index.php?msg=error&err=' . rawurlencode('Role not found.')));
    exit;
}

$activeRole = $roles[$roleId];
$modules    = getAppPermissionModules();
$actions    = getAppPermissionActions();
$matrix     = getAppRolePermissionMatrix($roleId);

$pageTitle = 'App Rights / Permission';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'staff_users';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/app_permissions.js',
];

require_once __DIR__ . '/../includes/header.php';

$toast = '';
$toastType = 'success';
if (isset($_GET['msg'])) {
    $map = [
        'saved' => 'App rights / permissions saved for ' . ($activeRole['name'] ?? 'role') . '.',
        'error' => (string) ($_GET['err'] ?? 'Something went wrong.'),
    ];
    $toast = $map[$_GET['msg']] ?? '';
    if ($_GET['msg'] === 'error') {
        $toastType = 'error';
    }
}
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('users/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Users
        </a>
    </div>

    <div class="form-page-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon master-list-icon--blue">
                    <i class="fa-solid fa-mobile-screen-button"></i>
                </div>
                <div>
                    <h1>App Rights / Permission</h1>
                    <p>Configure role-wise mobile app rights (Add, View, Update, Delete, Restore, Personal Data, Approval, All Data)</p>
                </div>
            </div>
        </div>

        <form method="GET" class="employee-form register-filters" id="appPermRoleForm">
            <?php if ($userId > 0): ?>
                <input type="hidden" name="user_id" value="<?php echo $userId; ?>">
            <?php endif; ?>
            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="appPermRoleId">Role <span class="req">*</span></label>
                    <select name="role_id" id="appPermRoleId" class="form-control js-select2" required onchange="this.form.submit()">
                        <?php foreach ($roles as $rid => $r): ?>
                            <option value="<?php echo (int) $rid; ?>" <?php echo $roleId === (int) $rid ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) $r['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($selectedUser): ?>
                    <div class="form-group">
                        <label>Selected User</label>
                        <input type="text" class="form-control" readonly
                               value="<?php echo htmlspecialchars(trim((string) ($selectedUser['full_name'] ?: $selectedUser['username'])) . ' (' . ($activeRole['name'] ?? '') . ')'); ?>">
                    </div>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="form-page-card perm-matrix-card mt-14">
        <form method="POST" action="<?php echo app_url('users/app_permissions_save.php'); ?>" id="appPermMatrixForm">
            <input type="hidden" name="role_id" value="<?php echo $roleId; ?>">
            <input type="hidden" name="user_id" value="<?php echo $userId; ?>">

            <div class="flex-between flex-between mb-12-wrap">
                <div>
                    <strong><?php echo htmlspecialchars((string) ($activeRole['name'] ?? 'Role')); ?></strong>
                    <?php if (!empty($activeRole['code'])): ?>
                        <span class="badge badge-muted ml-6"><?php echo htmlspecialchars((string) $activeRole['code']); ?></span>
                    <?php endif; ?>
                </div>
                <div class="flex-wrap-gap-8">
                    <button type="button" class="btn-secondary btn-sm" id="appPermSelectAll">Select All</button>
                    <button type="button" class="btn-secondary btn-sm" id="appPermClearAll">Clear All</button>
                </div>
            </div>

            <?php
            $modDescriptions = [
                'inquiry'             => 'Add, view & manage leads/inquiries',
                'follow_ups'          => 'Schedule & update follow-up status',
                'customers'           => 'Customer directory & contact info',
                'product_category'    => 'Product category list for app',
                'product_subcategory' => 'Product sub category list for app',
            ];
            $scopeActions = ['personal_data', 'approval', 'all_data'];
            ?>

            <div class="table-wrap perm-matrix-wrap">
                <table class="data-table perm-matrix-table" id="appPermMatrixTable">
                    <thead>
                        <tr>
                            <th class="th-min-230">Module</th>
                            <?php foreach ($actions as $actKey => $actLabel): ?>
                                <?php $isScope = in_array($actKey, $scopeActions, true); ?>
                                <th class="text-center<?php echo $isScope ? ' perm-col-scope' : ''; ?>" class="th-w-110">
                                    <label class="perm-col-toggle">
                                        <input type="checkbox" class="perm-col-all" data-action="<?php echo htmlspecialchars($actKey); ?>" title="Toggle all <?php echo htmlspecialchars($actLabel); ?>">
                                        <span><?php echo htmlspecialchars($actLabel); ?></span>
                                    </label>
                                </th>
                            <?php endforeach; ?>
                            <th class="text-center perm-col-all-hdr th-w-76">All</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($modules as $modKey => $mod): ?>
                            <?php $flags = $matrix[$modKey] ?? appDefaultFlags(false); ?>
                            <tr data-module="<?php echo htmlspecialchars($modKey); ?>">
                                <td>
                                    <div class="perm-mod-cell">
                                        <span class="perm-mod-icon">
                                            <i class="fa-solid <?php echo htmlspecialchars($mod['icon']); ?>"></i>
                                        </span>
                                        <div class="perm-mod-info">
                                            <strong><?php echo htmlspecialchars($mod['label']); ?></strong>
                                            <small><?php echo htmlspecialchars($modDescriptions[$modKey] ?? ''); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <?php foreach ($actions as $actKey => $actLabel): ?>
                                    <?php $isScope = in_array($actKey, $scopeActions, true); ?>
                                    <td class="text-center<?php echo $isScope ? ' perm-cell-scope' : ''; ?>">
                                        <input type="checkbox"
                                               class="perm-check"
                                               name="perms[<?php echo htmlspecialchars($modKey); ?>][<?php echo htmlspecialchars($actKey); ?>]"
                                               value="1"
                                               data-action="<?php echo htmlspecialchars($actKey); ?>"
                                               aria-label="<?php echo htmlspecialchars($mod['label'] . ' - ' . $actLabel); ?>"
                                               <?php echo !empty($flags[$actKey]) ? 'checked' : ''; ?>>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center perm-cell-all">
                                    <input type="checkbox" class="perm-row-all" title="Toggle entire row">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="perm-matrix-legend">
                <span><span class="perm-legend-dot perm-legend-dot--amber"></span>Module Actions (Add / View / Update / Delete / Restore)</span>
                <span><span class="perm-legend-dot perm-legend-dot--blue"></span>Data Scope &amp; Approval (Personal Data / Approval / All Data)</span>
                <span><span class="perm-legend-dot master-list-icon--teal"></span>Row All</span>
            </div>

            <div class="form-actions sticky-actions mt-16">
                <button type="submit" name="save_action" value="save" class="btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Save
                </button>
                <button type="submit" name="save_action" value="save_back" class="btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Save &amp; Back
                </button>
                <a href="<?php echo app_url('users/index.php'); ?>" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</main>

<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toast); ?>;
window.CRM_TOAST_TYPE = <?php echo json_encode($toastType); ?>;
window.CRM_TOAST_MAP = {
    saved: <?php echo json_encode('App rights / permissions saved for ' . ($activeRole['name'] ?? 'role') . '.'); ?>,
    error: 'Something went wrong.'
};
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

