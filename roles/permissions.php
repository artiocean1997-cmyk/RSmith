<?php
/**
 * Role Permissions Matrix — module × View/Add/Edit/Delete for a department scope (Admin)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireAdmin();
ensureRoleTables();

$roleId = (int) ($_GET['role_id'] ?? 0);
$departmentId = 0;
$roles = fetchRoles(true);
$role = $roleId > 0 ? getRoleById($roleId) : null;

if ($roleId > 0 && !$role) {
    header('Location: ' . app_url('roles/index.php?msg=error&err=' . rawurlencode('Role not found.')));
    exit;
}

$actions = getPermissionActions();
$matrix = $roleId > 0 ? getRolePermissionMatrix($roleId, $departmentId) : [];

$pageTitle = 'Role Permissions';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'roles';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/role_permissions.js',
];

require_once __DIR__ . '/../includes/header.php';

$toast = '';
$toastType = 'success';
if (isset($_GET['msg'])) {
    $map = [
        'added' => 'Role created — set permissions below.',
        'perms' => 'Permissions saved for this role & department.',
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
        <a href="<?php echo app_url('roles/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Roles
        </a>
    </div>

    <div class="form-page-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon master-list-icon--roles">
                    <i class="fa-solid fa-key"></i>
                </div>
                <div>
                    <h1>Set Permissions</h1>
                    <p>Modules are grouped like sidebar menus. Parent menu shows if any submenu module has View.</p>
                </div>
            </div>
        </div>

        <form method="GET" class="employee-form register-filters" id="permFilterForm">
            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="permRoleId">Role <span class="req">*</span></label>
                    <select name="role_id" id="permRoleId" class="form-control js-select2" required onchange="this.form.submit()">
                        <option value="">Select Role</option>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?php echo (int) $r['id']; ?>" <?php echo $roleId === (int) $r['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($r['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>
    </div>

    <?php if ($roleId > 0 && $role): ?>
    <div class="form-page-card perm-matrix-card mt-14">
        <form method="POST" action="<?php echo app_url('roles/permissions_save.php'); ?>" id="permMatrixForm">
            <input type="hidden" name="role_id" value="<?php echo $roleId; ?>">
            <input type="hidden" name="department_id" value="<?php echo $departmentId; ?>">

            <div class="flex-between flex-between mb-12-wrap">
                <div>
                    <strong><?php echo htmlspecialchars($role['name']); ?></strong>
                </div>
                <div class="flex-wrap-gap-8">
                    <button type="button" class="btn-secondary btn-sm" id="permSelectAll">Select All</button>
                    <button type="button" class="btn-secondary btn-sm" id="permClearAll">Clear All</button>
                </div>
            </div>

            <?php
            $scopeActions = ['personal_data', 'all_data'];
            $matrixRows = function_exists('getPermissionMatrixRows') ? getPermissionMatrixRows() : [];
            $colspan = count($actions) + 2;
            ?>
            <div class="table-wrap perm-matrix-wrap">
                <table class="data-table perm-matrix-table" id="permMatrixTable">
                    <thead>
                        <tr>
                            <th class="th-min-210">Main Menu / Sub Module</th>
                            <?php foreach ($actions as $actKey => $actLabel): ?>
                                <?php $isScope = in_array($actKey, $scopeActions, true); ?>
                                <th class="text-center<?php echo $isScope ? ' perm-col-scope' : ''; ?>" class="th-w-110">
                                    <label class="perm-col-toggle">
                                        <input type="checkbox" class="perm-col-all" data-action="<?php echo htmlspecialchars($actKey); ?>" title="Toggle column">
                                        <span><?php echo htmlspecialchars($actLabel); ?></span>
                                    </label>
                                </th>
                            <?php endforeach; ?>
                            <th class="text-center perm-col-all-hdr th-w-76">All</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($matrixRows as $row): ?>
                            <?php if (($row['type'] ?? '') === 'group'): ?>
                            <?php $groupKey = (string) ($row['key'] ?? ''); ?>
                            <tr class="perm-group-row" data-group="<?php echo htmlspecialchars($groupKey); ?>">
                                <td colspan="<?php echo (int) (count($actions) + 1); ?>">
                                    <div class="perm-group-cell">
                                        <span class="perm-group-icon"><i class="fa-solid <?php echo htmlspecialchars((string) ($row['icon'] ?? 'fa-folder')); ?>"></i></span>
                                        <strong><?php echo htmlspecialchars((string) ($row['label'] ?? '')); ?></strong>
                                        <small>Main menu — visible if any submenu below has View</small>
                                    </div>
                                </td>
                                <td class="text-center perm-cell-all perm-group-all-cell">
                                    <label class="perm-group-select-all" title="Select all permissions under this menu">
                                        <input type="checkbox" class="perm-group-all" data-group="<?php echo htmlspecialchars($groupKey); ?>">
                                        <span class="perm-group-select-all-text">Select all</span>
                                    </label>
                                </td>
                            </tr>
                            <?php
                                continue;
                            endif;
                            $mod = $row['module'] ?? null;
                            if (!is_array($mod) || empty($mod['key'])) {
                                continue;
                            }
                            $modKey = (string) $mod['key'];
                            $flags = $matrix[$modKey] ?? ['view' => 0, 'add' => 0, 'edit' => 0, 'delete' => 0, 'personal_data' => 0, 'all_data' => 0];
                            $modActions = getModulePermissionActions($modKey);
                            ?>
                            <tr data-module="<?php echo htmlspecialchars($modKey); ?>" data-group="<?php echo htmlspecialchars((string) ($row['group'] ?? '')); ?>" class="perm-module-row">
                                <td>
                                    <div class="perm-mod-cell perm-mod-cell--sub">
                                        <span class="perm-mod-icon">
                                            <i class="fa-solid <?php echo htmlspecialchars((string) ($mod['icon'] ?? 'fa-circle')); ?>"></i>
                                        </span>
                                        <div class="perm-mod-info">
                                            <strong><?php echo htmlspecialchars((string) ($mod['label'] ?? $modKey)); ?></strong>
                                            <small><?php echo htmlspecialchars((string) ($mod['desc'] ?? '')); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <?php foreach ($actions as $actKey => $actLabel): ?>
                                    <?php $isScope = in_array($actKey, $scopeActions, true); ?>
                                    <td class="text-center<?php echo $isScope ? ' perm-cell-scope' : ''; ?>">
                                        <?php if (in_array($actKey, $modActions, true)): ?>
                                        <input type="checkbox"
                                               class="perm-check"
                                               name="perms[<?php echo htmlspecialchars($modKey); ?>][<?php echo htmlspecialchars($actKey); ?>]"
                                               value="1"
                                               data-action="<?php echo htmlspecialchars($actKey); ?>"
                                               <?php echo !empty($flags[$actKey]) ? 'checked' : ''; ?>>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center perm-cell-all">
                                    <input type="checkbox" class="perm-row-all" title="Toggle row">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="perm-matrix-legend">
                <span><span class="perm-legend-dot perm-legend-dot--amber"></span>Module Rights (View / Add / Edit / Delete)</span>
                <span><span class="perm-legend-dot perm-legend-dot--blue"></span>Data Scope (Personal Data / All Data)</span>
                <span><span class="perm-legend-dot master-list-icon--teal"></span>Row / Menu Select All</span>
            </div>

            <div class="form-actions sticky-actions mt-16">
                <button type="submit" class="btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Save Permissions
                </button>
                <a href="<?php echo app_url('roles/index.php'); ?>" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
    <?php else: ?>
    <div class="form-page-card mt-14">
        <p class="text-muted text-center-pad-24">Select a role to configure permissions.</p>
    </div>
    <?php endif; ?>
</main>

<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toast); ?>;
window.CRM_TOAST_TYPE = <?php echo json_encode($toastType); ?>;
window.CRM_TOAST_MAP = {
    added: 'Role created — set permissions below.',
    perms: 'Permissions saved for this role & department.',
    error: 'Something went wrong.'
};
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
