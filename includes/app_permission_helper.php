<?php
/**
 * Mobile App Role Permissions Helper
 * Modules match mobile Team Person menu (Order Unit / To-Do List / Expo excluded).
 * Actions: add, view, update, delete, restore, personal_data, approval, all_data
 */

require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/permission_helper.php';

function getAppPermissionModules()
{
    // Order follows mobile app menu; red-marked modules (order_unit, todo_list, expo) are omitted.
    return [
        'dashboard' => [
            'key'   => 'dashboard',
            'label' => 'Dashboard',
            'icon'  => 'fa-gauge-high',
        ],
        'attendance' => [
            'key'   => 'attendance',
            'label' => 'Attendance',
            'icon'  => 'fa-user-clock',
        ],
        'inquiry' => [
            'key'   => 'inquiry',
            'label' => 'Inquiry',
            'icon'  => 'fa-clipboard-question',
        ],
        'follow_ups' => [
            'key'   => 'follow_ups',
            'label' => 'Follow Up',
            'icon'  => 'fa-clock-rotate-left',
        ],
        'visits' => [
            'key'   => 'visits',
            'label' => 'Visit',
            'icon'  => 'fa-location-dot',
        ],
        'quotation' => [
            'key'   => 'quotation',
            'label' => 'My Quotation',
            'icon'  => 'fa-file-invoice-dollar',
        ],
        'sales_orders' => [
            'key'   => 'sales_orders',
            'label' => 'My Order',
            'icon'  => 'fa-cart-shopping',
        ],
        'customers' => [
            'key'   => 'customers',
            'label' => 'Customer',
            'icon'  => 'fa-users',
        ],
        'product_category' => [
            'key'   => 'product_category',
            'label' => 'Product Category',
            'icon'  => 'fa-layer-group',
        ],
        'product_subcategory' => [
            'key'   => 'product_subcategory',
            'label' => 'Product Sub Category',
            'icon'  => 'fa-sitemap',
        ],
        'product_variant' => [
            'key'   => 'product_variant',
            'label' => 'Product Variant',
            'icon'  => 'fa-cubes',
        ],
        'product' => [
            'key'   => 'product',
            'label' => 'Product',
            'icon'  => 'fa-box',
        ],
        'tax' => [
            'key'   => 'tax',
            'label' => 'Tax',
            'icon'  => 'fa-percent',
        ],
        'unit' => [
            'key'   => 'unit',
            'label' => 'Unit',
            'icon'  => 'fa-ruler',
        ],
        'expense' => [
            'key'   => 'expense',
            'label' => 'Expense',
            'icon'  => 'fa-receipt',
        ],
        'leave' => [
            'key'   => 'leave',
            'label' => 'Leave',
            'icon'  => 'fa-calendar-days',
        ],
        'indiamart_inquiry' => [
            'key'   => 'indiamart_inquiry',
            'label' => 'IndiaMart Inquiry',
            'icon'  => 'fa-globe',
        ],
        'visitor' => [
            'key'   => 'visitor',
            'label' => 'Visitor',
            'icon'  => 'fa-user-tag',
        ],
        'setting' => [
            'key'   => 'setting',
            'label' => 'Setting',
            'icon'  => 'fa-gear',
        ],
    ];
}

function getAppPermissionActions()
{
    return [
        'add'           => 'Add',
        'view'          => 'View',
        'update'        => 'Update',
        'delete'        => 'Delete',
        'restore'       => 'Restore',
        'personal_data' => 'Personal Data',
        'approval'      => 'Approval',
        'all_data'      => 'All Data',
    ];
}

function appDefaultFlags($allOn = false)
{
    $v = $allOn ? 1 : 0;
    return [
        'add'           => $v,
        'view'          => $v,
        'update'        => $v,
        'delete'        => $v,
        'restore'       => $v,
        'personal_data' => $v,
        'approval'      => $v,
        'all_data'      => $v,
    ];
}

function ensureAppPermissionTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    syncDatabase($conn, false);
    ensureAppDefaultPermissions($conn);
}

/**
 * Seed default app permissions once for Admin (role_id = 0) and active Sales role if missing.
 */
function ensureAppDefaultPermissions($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!dbTableExists($conn, 'app_role_permissions')) {
        return;
    }

    // Seed Admin (role_id = 0) once if empty
    $chkAdmin = $conn->query('SELECT COUNT(*) AS c FROM app_role_permissions WHERE role_id = 0');
    $cntAdmin = $chkAdmin ? (int) ($chkAdmin->fetch_assoc()['c'] ?? 0) : 0;
    if ($cntAdmin === 0) {
        $all = appDefaultFlags(true);
        $adminMatrix = [];
        foreach (getAppPermissionModules() as $key => $mod) {
            $adminMatrix[$key] = $all;
        }
        saveAppRolePermissionMatrix(0, $adminMatrix);
    }

    // Seed active Sales role once if empty
    $res = $conn->query(
        "SELECT id FROM roles WHERE status = 'active' AND (code = 'SALES' OR name = 'Sales Person') ORDER BY id ASC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;
    if ($row) {
        $salesRoleId = (int) $row['id'];
        $chkSales = $conn->query('SELECT COUNT(*) AS c FROM app_role_permissions WHERE role_id = ' . $salesRoleId);
        $cntSales = $chkSales ? (int) ($chkSales->fetch_assoc()['c'] ?? 0) : 0;
        if ($cntSales === 0) {
            saveAppRolePermissionMatrix($salesRoleId, [
                'inquiry' => [
                    'add' => 1, 'view' => 1, 'update' => 1, 'delete' => 1,
                    'restore' => 0, 'personal_data' => 1, 'all_data' => 0,
                ],
                'follow_ups' => [
                    'add' => 1, 'view' => 1, 'update' => 1, 'delete' => 0,
                    'restore' => 0, 'personal_data' => 1, 'all_data' => 0,
                ],
                'customers' => [
                    'add' => 1, 'view' => 1, 'update' => 1, 'delete' => 0,
                    'restore' => 0, 'personal_data' => 1, 'all_data' => 0,
                ],
                'product_category' => [
                    'add' => 0, 'view' => 1, 'update' => 0, 'delete' => 0,
                    'restore' => 0, 'personal_data' => 0, 'all_data' => 1,
                ],
                'product_subcategory' => [
                    'add' => 0, 'view' => 1, 'update' => 0, 'delete' => 0,
                    'restore' => 0, 'personal_data' => 0, 'all_data' => 1,
                ],
            ]);
        }
    }
}

/**
 * Resolve role options for App Rights dropdown (Admin + active custom roles).
 *
 * @return array<int, array{id:int, name:string, code:string}>
 */
function getAppPermissionRoles()
{
    ensureRoleTables();
    $list = [
        0 => ['id' => 0, 'name' => 'Admin', 'code' => 'ADMIN'],
    ];
    foreach (fetchRoles(true) as $r) {
        $rid = (int) ($r['id'] ?? 0);
        if ($rid > 0) {
            $list[$rid] = [
                'id'   => $rid,
                'name' => (string) ($r['name'] ?? ''),
                'code' => (string) ($r['code'] ?? ''),
            ];
        }
    }
    return $list;
}

/**
 * Load module => 7-flag matrix for role_id (0 = Admin, >0 = roles.id).
 *
 * @return array<string, array<string, int>>
 */
function getAppRolePermissionMatrix($roleId)
{
    $roleId = (int) $roleId;
    ensureAppPermissionTables();

    $matrix = [];
    foreach (getAppPermissionModules() as $key => $mod) {
        // Fresh array per module (avoid shared-reference bugs)
        $matrix[$key] = appDefaultFlags(false);
    }

    $conn = getDBConnection();
    $approvalSelect = in_array('can_approval', dbTableColumns($conn, 'app_role_permissions'), true)
        ? 'can_approval'
        : '0 AS can_approval';
    $res = $conn->query(
        'SELECT module_key, can_add, can_view, can_update, can_delete, can_restore, can_personal_data, ' . $approvalSelect . ', can_all_data
         FROM app_role_permissions
         WHERE role_id = ' . (int) $roleId
    );
    $legacyMasters = null;
    $fromDb = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $key = (string) ($row['module_key'] ?? '');
            $flags = [
                'add'           => !empty($row['can_add']) ? 1 : 0,
                'view'          => !empty($row['can_view']) ? 1 : 0,
                'update'        => !empty($row['can_update']) ? 1 : 0,
                'delete'        => !empty($row['can_delete']) ? 1 : 0,
                'restore'       => !empty($row['can_restore']) ? 1 : 0,
                'personal_data' => !empty($row['can_personal_data']) ? 1 : 0,
                'approval'      => !empty($row['can_approval']) ? 1 : 0,
                'all_data'      => !empty($row['can_all_data']) ? 1 : 0,
            ];
            if ($key === 'masters') {
                $legacyMasters = $flags;
                continue;
            }
            if (!isset($matrix[$key])) {
                continue;
            }
            $fromDb[$key] = true;
            $matrix[$key] = $flags;
        }
    }

    // Legacy `masters` → product_category + product_subcategory (until re-saved)
    if ($legacyMasters !== null) {
        foreach (['product_category', 'product_subcategory'] as $modKey) {
            if (!empty($fromDb[$modKey])) {
                continue;
            }
            $matrix[$modKey] = $legacyMasters;
            $fromDb[$modKey] = true;
        }
    }

    // Admin role: newly added modules default to full rights until explicitly saved
    if ($roleId === 0) {
        foreach ($matrix as $modKey => $flags) {
            if (empty($fromDb[$modKey])) {
                $matrix[$modKey] = appDefaultFlags(true);
            }
        }
    }

    return $matrix;
}

/**
 * Persist app permissions for role_id (0 = Admin, >0 = valid custom role).
 *
 * @return array{ok:bool,error?:string}
 */
function saveAppRolePermissionMatrix($roleId, array $perms)
{
    $roleId = (int) $roleId;
    if ($roleId < 0) {
        return ['ok' => false, 'error' => 'Invalid role.'];
    }
    if ($roleId > 0 && !getRoleById($roleId)) {
        return ['ok' => false, 'error' => 'Role not found.'];
    }

    $conn = getDBConnection();
    if (!dbTableExists($conn, 'app_role_permissions')) {
        syncDatabase($conn, false);
    }
    $colLog = [];
    dbAddColumnIfMissing($conn, 'app_role_permissions', 'can_approval', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER can_personal_data', $colLog);

    $actorId = function_exists('auditUserId') ? auditUserId() : (int) ($_SESSION['user_id'] ?? 0);

    $conn->begin_transaction();
    try {
        $conn->query('DELETE FROM app_role_permissions WHERE role_id = ' . (int) $roleId);

        foreach (getAppPermissionModules() as $key => $mod) {
            $p = is_array($perms[$key] ?? null) ? $perms[$key] : [];
            $a  = !empty($p['add']) ? 1 : 0;
            $v  = !empty($p['view']) ? 1 : 0;
            $u  = (!empty($p['update']) || !empty($p['edit'])) ? 1 : 0;
            $d  = !empty($p['delete']) ? 1 : 0;
            $r  = !empty($p['restore']) ? 1 : 0;
            $pd = !empty($p['personal_data']) ? 1 : 0;
            $ap = !empty($p['approval']) ? 1 : 0;
            $ad = !empty($p['all_data']) ? 1 : 0;

            $keyEsc = $conn->real_escape_string($key);
            $conn->query(
                'INSERT INTO app_role_permissions
                    (role_id, module_key, can_add, can_view, can_update, can_delete, can_restore, can_personal_data, can_approval, can_all_data, created_by, updated_by)
                 VALUES ('
                . (int) $roleId . ", '{$keyEsc}', " . (int) $a . ', ' . (int) $v . ', ' . (int) $u . ', ' . (int) $d . ', ' . (int) $r . ', ' . (int) $pd . ', ' . (int) $ap . ', ' . (int) $ad . ', ' . (int) $actorId . ', ' . (int) $actorId . ')'
            );
        }
        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Format role-wise app permissions payload for mobile API.
 */
function appApiPermissionsPayload(array $authUser, $requestedRoleId = null)
{
    ensureAppPermissionTables();

    $effectiveRole = (string) ($authUser['_effective_role'] ?? 'sales_person');
    $userRoleId    = (int) ($authUser['role_id'] ?? 0);

    $targetRoleId = 0;
    if ($requestedRoleId !== null && (int) $requestedRoleId >= 0 && $effectiveRole === 'admin') {
        $targetRoleId = (int) $requestedRoleId;
    } elseif ($effectiveRole === 'admin') {
        $targetRoleId = 0;
    } elseif ($userRoleId > 0) {
        $targetRoleId = $userRoleId;
    } else {
        // Admin token overriding header Role: sales_person -> pick Sales role
        $conn = getDBConnection();
        $res = $conn->query(
            "SELECT id FROM roles WHERE status = 'active' AND (code = 'SALES' OR name = 'Sales Person') ORDER BY id ASC LIMIT 1"
        );
        $rr = $res ? $res->fetch_assoc() : null;
        $targetRoleId = $rr ? (int) $rr['id'] : 1;
    }

    $roleName = 'Admin';
    $roleCode = 'ADMIN';
    $apiRole  = 'admin';
    if ($targetRoleId > 0) {
        $r = getRoleById($targetRoleId);
        if ($r) {
            $roleName = (string) ($r['name'] ?? 'Sales Person');
            $roleCode = strtoupper(trim((string) ($r['code'] ?? 'SALES')));
        } else {
            $roleName = 'Sales Person';
            $roleCode = 'SALES';
        }
        $apiRole = 'sales_person';
    }

    $matrix = getAppRolePermissionMatrix($targetRoleId);
    $modulesOut = [];
    foreach ($matrix as $modKey => $flags) {
        // Rights nathi (view off) → module API response ma j nathi — app show nahi kare
        if (empty($flags['view'])) {
            continue;
        }
        $rowBool = [];
        foreach (array_keys(getAppPermissionActions()) as $actKey) {
            $rowBool[$actKey] = !empty($flags[$actKey]);
        }
        $modulesOut[$modKey] = $rowBool;
    }

    return [
        'role_id'   => $targetRoleId,
        'role'      => $apiRole,
        'role_name' => $roleName,
        'role_code' => $roleCode,
        'modules'   => $modulesOut,
    ];
}
