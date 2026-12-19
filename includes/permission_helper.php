<?php
/**
 * Custom Roles & department-wise module permissions (Admin configures).
 */

require_once __DIR__ . '/permission_modules.php';
require_once __DIR__ . '/text_case.php';

function ensureRoleTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!function_exists('syncDatabase')) {
        require_once __DIR__ . '/dbsync.php';
    }
    // Schema managed in includes/dbsync.php
    syncDatabase($conn, false);
    ensureSalesPersonDefaultPermissions($conn);
}

/**
 * Seed Sales Person defaults only when the role has zero permission rows.
 * Never overwrite Admin edits from Roles & Access.
 */
function ensureSalesPersonDefaultPermissions($conn = null)
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $res = $conn->query(
        "SELECT id FROM roles WHERE status = 'active' AND (code = 'SALES' OR name = 'Sales Person') ORDER BY id ASC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;
    if (!$row) {
        return;
    }
    $roleId = (int) $row['id'];
    $chk = $conn->query(
        'SELECT COUNT(*) AS c FROM role_permissions WHERE role_id = ' . $roleId
    );
    $count = $chk ? (int) ($chk->fetch_assoc()['c'] ?? 0) : 0;
    if ($count > 0) {
        return;
    }
    saveRolePermissionMatrix($roleId, 0, [
        'inquiry'   => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 1, 'personal_data' => 1, 'all_data' => 0],
        'customers' => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0, 'personal_data' => 1, 'all_data' => 0],
        'quotation' => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0, 'personal_data' => 1, 'all_data' => 0],
    ]);
}

/* ── Roles CRUD helpers ── */

function fetchRoles($activeOnly = false, $recordStatus = 'all')
{
    ensureRoleTables();
    $conn = getDBConnection();
    $sql = "SELECT r.*,
                   (SELECT COUNT(*) FROM users u
                    WHERE u.role_id = r.id AND u.status = 'active') AS user_count
            FROM roles r";
    $where = [];
    if ($activeOnly) {
        $where[] = "r.status = 'active'";
    } else {
        $recordStatus = strtolower(trim((string) $recordStatus));
        if ($recordStatus === 'active') {
            $where[] = "r.status = 'active'";
        } elseif ($recordStatus === 'inactive' || $recordStatus === 'deleted') {
            $where[] = "r.status = 'inactive'";
        }
    }
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY r.name ASC';
    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getRoleById($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    ensureRoleTables();
    $conn = getDBConnection();
    $res = $conn->query('SELECT * FROM roles WHERE id = ' . (int) $id . ' LIMIT 1');
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    return $row ?: null;
}

function saveRole(array $data, $id = 0)
{
    ensureRoleTables();
    $id = (int) $id;
    $name = trim((string) ($data['name'] ?? ''));
    $code = trim((string) ($data['code'] ?? ''));
    $description = trim((string) ($data['description'] ?? ''));
    if (!function_exists('dbNormalizeRecordStatus')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $status = dbNormalizeRecordStatus($data['status'] ?? 1);

    if ($name === '') {
        return ['ok' => false, 'error' => 'Role name is required.'];
    }

    $conn = getDBConnection();

    $nameEsc = $conn->real_escape_string($name);
    if ($id > 0) {
        $chkRes = $conn->query(
            "SELECT id FROM roles WHERE name = '{$nameEsc}' AND id <> " . (int) $id . ' LIMIT 1'
        );
    } else {
        $chkRes = $conn->query("SELECT id FROM roles WHERE name = '{$nameEsc}' LIMIT 1");
    }
    if ($chkRes && $chkRes->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Role name already exists.'];
    }

    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $actorId = auditUserId();

    $codeEsc = $conn->real_escape_string($code);
    $descEsc = $conn->real_escape_string($description);
    $statusEsc = $conn->real_escape_string($status);
    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE roles SET name = '{$nameEsc}', code = '{$codeEsc}', description = '{$descEsc}', status = '{$statusEsc}', updated_by = " . (int) $actorId . ' WHERE id = ' . (int) $id
        );
        if (!$ok) {
            return ['ok' => false, 'error' => 'Could not update role.'];
        }
        return ['ok' => true, 'id' => $id];
    }

    $ok = $conn->query(
        "INSERT INTO roles (name, code, description, status, created_by, updated_by)
         VALUES ('{$nameEsc}', '{$codeEsc}', '{$descEsc}', '{$statusEsc}', " . (int) $actorId . ', ' . (int) $actorId . ')'
    );
    $newId = (int) $conn->insert_id;
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not create role.'];
    }
    return ['ok' => true, 'id' => $newId];
}

function deleteRole($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Invalid role.'];
    }
    ensureRoleTables();
    $conn = getDBConnection();
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $deletedBy = auditUserId();

    $ok = $conn->query(
        "UPDATE roles SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $id . " AND status = 'active'"
    );
    $n = (int) $conn->affected_rows;

    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not delete role.'];
    }
    if ($n <= 0) {
        return ['ok' => false, 'error' => 'Role not found or already deleted.'];
    }
    return ['ok' => true];
}

function restoreRole($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Invalid role.'];
    }
    ensureRoleTables();
    $conn = getDBConnection();
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE roles SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . " AND status = 'inactive'"
    );
    $n = (int) $conn->affected_rows;
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not restore role.'];
    }
    if ($n <= 0) {
        return ['ok' => false, 'error' => 'Role not found or already active.'];
    }
    return ['ok' => true];
}

/**
 * Load permission rows for role + department scope into module => flags map.
 *
 * @return array<string, array{view:int,add:int,edit:int,delete:int}>
 */
function getRolePermissionMatrix($roleId, $departmentId = 0)
{
    $roleId = (int) $roleId;
    $departmentId = (int) $departmentId;
    $matrix = [];
    foreach (getPermissionModules() as $key => $mod) {
        $matrix[$key] = ['view' => 0, 'add' => 0, 'edit' => 0, 'delete' => 0, 'personal_data' => 0, 'all_data' => 0];
    }
    if ($roleId <= 0) {
        return $matrix;
    }

    ensureRoleTables();
    $conn = getDBConnection();
    $res = $conn->query(
        'SELECT module_key, can_view, can_add, can_edit, can_delete, can_personal_data, can_all_data
         FROM role_permissions
         WHERE role_id = ' . (int) $roleId . ' AND department_id = ' . (int) $departmentId
    );
    if ($res) {
    while ($row = $res->fetch_assoc()) {
        $key = (string) $row['module_key'];
        if (!isset($matrix[$key])) {
            continue;
        }
        $matrix[$key] = [
            'view'          => (int) $row['can_view'] ? 1 : 0,
            'add'           => (int) $row['can_add'] ? 1 : 0,
            'edit'          => (int) $row['can_edit'] ? 1 : 0,
            'delete'        => (int) $row['can_delete'] ? 1 : 0,
            'personal_data' => (int) ($row['can_personal_data'] ?? 0) ? 1 : 0,
            'all_data'      => (int) ($row['can_all_data'] ?? 0) ? 1 : 0,
        ];
    }
    }
    return $matrix;
}

/**
 * Replace permissions for one role + department scope.
 * $perms = [ module_key => ['view'=>0|1,'add'=>..., ...] ]
 */
function saveRolePermissionMatrix($roleId, $departmentId, array $perms)
{
    $roleId = (int) $roleId;
    $departmentId = (int) $departmentId;
    if ($roleId <= 0) {
        return ['ok' => false, 'error' => 'Invalid role.'];
    }
    if (!getRoleById($roleId)) {
        return ['ok' => false, 'error' => 'Role not found.'];
    }

    ensureRoleTables();
    $conn = getDBConnection();
    $conn->begin_transaction();
    try {
        if (!$conn->query(
            'DELETE FROM role_permissions WHERE role_id = ' . (int) $roleId . ' AND department_id = ' . (int) $departmentId
        )) {
            throw new RuntimeException('Could not clear old permissions: ' . $conn->error);
        }

        foreach (getPermissionModules() as $key => $mod) {
            $p  = $perms[$key] ?? [];
            $v  = !empty($p['view']) ? 1 : 0;
            $a  = !empty($p['add']) ? 1 : 0;
            $e  = !empty($p['edit']) ? 1 : 0;
            $d  = !empty($p['delete']) ? 1 : 0;
            $pd = !empty($p['personal_data']) ? 1 : 0;
            $ad = !empty($p['all_data']) ? 1 : 0;
            // Skip completely empty rows to keep table lean
            if ($v + $a + $e + $d + $pd + $ad === 0) {
                continue;
            }
            $keyEsc = $conn->real_escape_string($key);
            $ok = $conn->query(
                'INSERT INTO role_permissions
                    (role_id, module_key, department_id, can_view, can_add, can_edit, can_delete, can_personal_data, can_all_data)
                 VALUES ('
                . (int) $roleId . ", '{$keyEsc}', " . (int) $departmentId . ', '
                . (int) $v . ', ' . (int) $a . ', ' . (int) $e . ', ' . (int) $d . ', '
                . (int) $pd . ', ' . (int) $ad . ')'
            );
            if (!$ok) {
                throw new RuntimeException('Could not save permission for ' . $key . ': ' . $conn->error);
            }
        }
        $conn->commit();

        // Refresh session cache if current user has this role
        if (!empty($_SESSION['role_id']) && (int) $_SESSION['role_id'] === $roleId) {
            loadUserPermissionsIntoSession((int) $_SESSION['role_id'], true);
        }

        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/* ── Session permission cache ── */

/**
 * Load all permission rows for a role into $_SESSION['permissions'].
 * Structure: module => [ 'all' => flags, deptId => flags, ... ]
 * flags = ['view'=>bool,'add'=>bool,'edit'=>bool,'delete'=>bool]
 */
function loadUserPermissionsIntoSession($roleId, $force = false)
{
    $roleId = (int) $roleId;
    if (!$force && isset($_SESSION['permissions']) && (int) ($_SESSION['permissions_role_id'] ?? 0) === $roleId) {
        return;
    }

    $_SESSION['permissions'] = [];
    $_SESSION['permissions_role_id'] = $roleId;

    if ($roleId <= 0) {
        return;
    }

    ensureRoleTables();
    $conn = getDBConnection();
    $res = $conn->query(
        'SELECT module_key, department_id, can_view, can_add, can_edit, can_delete, can_personal_data, can_all_data
         FROM role_permissions WHERE role_id = ' . (int) $roleId
    );
    $map = [];
    if ($res) {
    while ($row = $res->fetch_assoc()) {
        $mod = (string) $row['module_key'];
        $dept = (int) $row['department_id'];
        $flags = [
            'view'          => (int) $row['can_view'] === 1,
            'add'           => (int) $row['can_add'] === 1,
            'edit'          => (int) $row['can_edit'] === 1,
            'delete'        => (int) $row['can_delete'] === 1,
            'personal_data' => (int) ($row['can_personal_data'] ?? 0) === 1,
            'all_data'      => (int) ($row['can_all_data'] ?? 0) === 1,
        ];
        if (!isset($map[$mod])) {
            $map[$mod] = [];
        }
        if ($dept === 0) {
            $map[$mod]['all'] = $flags;
        } else {
            $map[$mod][$dept] = $flags;
        }
    }
    }
    $_SESSION['permissions'] = $map;
}

function clearPermissionSessionCache()
{
    unset($_SESSION['permissions'], $_SESSION['permissions_role_id'], $_SESSION['role_id']);
}

/**
 * Resolve flags for module + optional department.
 * Prefers exact department row; falls back to All Departments (dept 0).
 *
 * @return array{view:bool,add:bool,edit:bool,delete:bool}
 */
function resolvePermissionFlags($module, $departmentId = 0)
{
    $empty = ['view' => false, 'add' => false, 'edit' => false, 'delete' => false, 'personal_data' => false, 'all_data' => false];
    $module = (string) $module;
    $departmentId = (int) $departmentId;

    $perms = $_SESSION['permissions'] ?? null;
    if (!is_array($perms) || !isset($perms[$module]) || !is_array($perms[$module])) {
        return $empty;
    }
    $modMap = $perms[$module];

    if ($departmentId > 0 && isset($modMap[$departmentId]) && is_array($modMap[$departmentId])) {
        return array_merge($empty, $modMap[$departmentId]);
    }
    if (isset($modMap['all']) && is_array($modMap['all'])) {
        return array_merge($empty, $modMap['all']);
    }
    // If checking "any dept" (0) and only specific depts exist, OR flags across depts
    if ($departmentId === 0) {
        $merged = $empty;
        foreach ($modMap as $k => $flags) {
            if ($k === 'all' || !is_array($flags)) {
                continue;
            }
            foreach (['view', 'add', 'edit', 'delete', 'personal_data', 'all_data'] as $act) {
                if (!empty($flags[$act])) {
                    $merged[$act] = true;
                }
            }
        }
        return $merged;
    }
    return $empty;
}

/**
 * Admin always true. Non-admin needs custom role + matching permission.
 * Reloads permissions once per request so Admin permission changes apply without re-login.
 * DEPT_HEAD is hard-scoped to headed departments only.
 */
function canAccess($module, $action = 'view', $departmentId = 0)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    if (!function_exists('isAdminOnlyPermissionModule')) {
        require_once __DIR__ . '/permission_modules.php';
    }
    if (isAdminOnlyPermissionModule($module)) {
        return false;
    }
    if (!isValidPermissionModule($module) || !isValidPermissionAction($action)) {
        return false;
    }
    if (empty($_SESSION['role_id'])) {
        return false;
    }

    static $permsLoadedFor = 0;
    $roleId = (int) $_SESSION['role_id'];
    if ($permsLoadedFor !== $roleId) {
        loadUserPermissionsIntoSession($roleId, true);
        $permsLoadedFor = $roleId;
        if (!function_exists('refreshHeadedDepartmentsSession')) {
            require_once __DIR__ . '/department_head_helper.php';
        }
        if (empty($_SESSION['role_code'])) {
            refreshHeadedDepartmentsSession();
        }
    }

    $departmentId = (int) $departmentId;
    $headed = $_SESSION['headed_department_ids'] ?? [];
    $isDeptHead = strtoupper((string) ($_SESSION['role_code'] ?? '')) === 'DEPT_HEAD';

    if ($isDeptHead) {
        if (!is_array($headed) || $headed === []) {
            return false;
        }
        if ($departmentId > 0 && !in_array($departmentId, array_map('intval', $headed), true)) {
            return false;
        }
        // Matrix stored as All (0) means "within headed depts"
        $flags = resolvePermissionFlags($module, 0);
        return !empty($flags[$action]);
    }

    $flags = resolvePermissionFlags($module, $departmentId);
    return !empty($flags[$action]);
}

function requireAccess($module, $action = 'view', $departmentId = 0)
{
    if (!function_exists('requireLogin')) {
        require_once __DIR__ . '/auth.php';
    }
    requireLogin();
    if (canAccess($module, $action, $departmentId)) {
        return;
    }
    require_once __DIR__ . '/../config/app.php';
    $dest = app_url('dashboard.php');
    header('Location: ' . $dest . '?msg=denied');
    exit;
}

/**
 * Department IDs the user may access for module+action.
 * Returns null = all departments (Admin or All-dept grant).
 * Returns [] = none. Returns int[] = specific.
 */
function allowedDepartmentsFor($module, $action = 'view')
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return null;
    }
    if (empty($_SESSION['role_id'])) {
        return [];
    }
    if (!isset($_SESSION['permissions']) || (int) ($_SESSION['permissions_role_id'] ?? 0) !== (int) $_SESSION['role_id']) {
        loadUserPermissionsIntoSession((int) $_SESSION['role_id'], true);
    }
    if (empty($_SESSION['role_code']) && function_exists('refreshHeadedDepartmentsSession')) {
        refreshHeadedDepartmentsSession();
    } elseif (empty($_SESSION['role_code'])) {
        require_once __DIR__ . '/department_head_helper.php';
        refreshHeadedDepartmentsSession();
    }

    $isDeptHead = strtoupper((string) ($_SESSION['role_code'] ?? '')) === 'DEPT_HEAD';
    $headed = array_map('intval', $_SESSION['headed_department_ids'] ?? []);

    if ($isDeptHead) {
        if ($headed === [] || !canAccess($module, $action, 0)) {
            return [];
        }
        return array_values(array_unique($headed));
    }

    $modMap = $_SESSION['permissions'][$module] ?? null;
    if (!is_array($modMap) || $modMap === []) {
        return [];
    }
    if (isset($modMap['all']) && !empty($modMap['all'][$action])) {
        return null;
    }
    $ids = [];
    foreach ($modMap as $k => $flags) {
        if ($k === 'all' || !is_array($flags)) {
            continue;
        }
        if (!empty($flags[$action])) {
            $ids[] = (int) $k;
        }
    }
    return array_values(array_unique($ids));
}

/**
 * Clamp a requested department filter to allowed set.
 * Returns 0 for "all allowed", or a single dept id, or -1 if none allowed.
 */
function clampDepartmentFilter($module, $requestedDeptId, $action = 'view')
{
    $requestedDeptId = (int) $requestedDeptId;
    $allowed = allowedDepartmentsFor($module, $action);
    if ($allowed === null) {
        return $requestedDeptId; // admin / all
    }
    if ($allowed === []) {
        return -1;
    }
    if ($requestedDeptId > 0) {
        return in_array($requestedDeptId, $allowed, true) ? $requestedDeptId : -1;
    }
    // "All" requested but user only has specific depts — keep 0 and let list filter use IN (...)
    return 0;
}

function getAllowedDepartmentIdsSql($module, $action = 'view')
{
    $allowed = allowedDepartmentsFor($module, $action);
    if ($allowed === null) {
        return null; // no SQL restriction
    }
    if ($allowed === []) {
        return '0'; // no match
    }
    return implode(',', array_map('intval', $allowed));
}

/* ── Team hierarchy (reports_to) ── */

/**
 * All user ids who report (directly or nested) to this manager.
 *
 * @return int[]
 */
function getUserSubordinateIds($managerId, $conn = null)
{
    $managerId = (int) $managerId;
    if ($managerId <= 0) {
        return [];
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $found = [];
    $queue = [$managerId];
    $guard = 0;
    while ($queue && $guard < 500) {
        $guard++;
        $parent = (int) array_shift($queue);
        $res = $conn->query(
            "SELECT id FROM users WHERE reports_to = " . (int) $parent . " AND status = 'active'"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cid = (int) $row['id'];
                if ($cid <= 0 || isset($found[$cid]) || $cid === $managerId) {
                    continue;
                }
                $found[$cid] = true;
                $queue[] = $cid;
            }
        }
    }
    return array_map('intval', array_keys($found));
}

/**
 * Team data scope: current user + all nested subordinates (reports_to tree).
 * Admin / all_data callers should skip filtering; this is for personal/team views.
 *
 * @return int[]
 */
function getTeamScopeUserIds($userId = null, $conn = null)
{
    $uid = $userId !== null ? (int) $userId : (int) ($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        return [];
    }
    $ids = [$uid];
    foreach (getUserSubordinateIds($uid, $conn) as $sid) {
        $sid = (int) $sid;
        if ($sid > 0) {
            $ids[] = $sid;
        }
    }
    return array_values(array_unique(array_map('intval', $ids)));
}

/**
 * Comma-separated id list for SQL IN (...). Empty → '0'.
 */
function sqlUserIdList(array $ids)
{
    $clean = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $clean[$id] = true;
        }
    }
    if ($clean === []) {
        return '0';
    }
    return implode(',', array_map('intval', array_keys($clean)));
}

/**
 * Whether an owner user id falls inside the viewer's team scope.
 */
function isUserInTeamScope($ownerUserId, $viewerUserId = null)
{
    $ownerUserId = (int) $ownerUserId;
    if ($ownerUserId <= 0) {
        return false;
    }
    return in_array($ownerUserId, getTeamScopeUserIds($viewerUserId), true);
}

/**
 * SQL fragment: col IN (self + subordinates).
 */
function teamScopeSql($column)
{
    $column = trim((string) $column);
    if ($column === '') {
        return '1=0';
    }
    return $column . ' IN (' . sqlUserIdList(getTeamScopeUserIds()) . ')';
}

/**
 * SQL fragment for modules that match created_by OR assign_to (inquiry-style).
 *
 * @param string[] $columns
 */
function teamScopeSqlAny(array $columns)
{
    $parts = [];
    $list = sqlUserIdList(getTeamScopeUserIds());
    foreach ($columns as $col) {
        $col = trim((string) $col);
        if ($col === '') {
            continue;
        }
        $parts[] = $col . ' IN (' . $list . ')';
    }
    if ($parts === []) {
        return '1=0';
    }
    if (count($parts) === 1) {
        return $parts[0];
    }
    return '(' . implode(' OR ', $parts) . ')';
}

/**
 * Data visibility scope for inquiry / marketing lists.
 * Self + child users under reports_to. Admin sees all (caller skips filter).
 *
 * @return int[]
 */
function getInquiryScopeUserIds($userId = null)
{
    return getTeamScopeUserIds($userId);
}

/**
 * Same team scope for customers / other modules.
 *
 * @return int[]
 */
function getOwnDataScopeUserIds($userId = null)
{
    return getTeamScopeUserIds($userId);
}

/**
 * Shared record access: Admin / all_data → yes; else owner in team scope.
 *
 * @param string[] $ownerKeys Row keys holding owning user id(s)
 */
function canAccessTeamOwnedRecord(array $row, $module, array $ownerKeys = ['created_by'])
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    if (function_exists('canAccess') && canAccess($module, 'all_data')) {
        return true;
    }
    if (function_exists('canAccess') && !canAccess($module, 'personal_data')) {
        return false;
    }
    $scope = getTeamScopeUserIds();
    if ($scope === []) {
        return false;
    }
    foreach ($ownerKeys as $key) {
        $oid = (int) ($row[$key] ?? 0);
        if ($oid > 0 && in_array($oid, $scope, true)) {
            return true;
        }
    }
    return false;
}

/**
 * Dropdown options for Reports To (exclude self + own team to avoid cycles).
 *
 * @return array<int,string> id => label
 */
function getReportsToOptions($excludeUserId = 0)
{
    ensureRoleTables();
    $conn = getDBConnection();
    $excludeUserId = (int) $excludeUserId;
    $blocked = [];
    if ($excludeUserId > 0) {
        $blocked[$excludeUserId] = true;
        foreach (getUserSubordinateIds($excludeUserId, $conn) as $sid) {
            $blocked[$sid] = true;
        }
    }
    $out = [];
    $res = $conn->query(
        "SELECT id, full_name, username FROM users
         WHERE status = 'active'
         ORDER BY full_name ASC, username ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            if (isset($blocked[$id])) {
                continue;
            }
            $name = trim((string) ($row['full_name'] ?? ''));
            $user = trim((string) ($row['username'] ?? ''));
            $label = $name !== '' ? $name : $user;
            if ($user !== '' && strcasecmp($name, $user) !== 0) {
                $label .= ' (' . $user . ')';
            }
            $out[$id] = $label;
        }
    }
    return $out;
}

/* ── Staff users helpers ── */

function staffUsersJoinFromWhere(array $where)
{
    return 'users u
            LEFT JOIN roles r ON r.id = u.role_id
            LEFT JOIN master_departments d ON d.id = u.department_id
            LEFT JOIN master_designations ds ON ds.id = u.designation_id
            LEFT JOIN master_branches b ON b.id = u.branch_id
            LEFT JOIN users m ON m.id = u.reports_to
            WHERE ' . implode(' AND ', $where);
}

function staffUsersBuildWhere($recordStatus, array $filters, mysqli $conn, $includeListFilters = true)
{
    $recordStatus = strtolower(trim((string) $recordStatus));
    if (!in_array($recordStatus, ['active', 'inactive', 'not_deleted', 'deleted', 'all'], true)) {
        $recordStatus = 'active';
    }

    $where = ['(u.employee_id IS NULL OR u.employee_id = 0)'];

    if ($recordStatus === 'active') {
        $where[] = "u.status = 'active'";
    } elseif ($recordStatus === 'inactive' || $recordStatus === 'deleted') {
        $where[] = "u.status = 'inactive'";
    } elseif ($recordStatus === 'not_deleted') {
        $where[] = 'u.deleted_at IS NULL';
    }

    if (!$includeListFilters) {
        return $where;
    }

    $deptId = (int) ($filters['department_id'] ?? 0);
    if ($deptId > 0) {
        $where[] = 'u.department_id = ' . $deptId;
    }

    $desigId = (int) ($filters['designation_id'] ?? 0);
    if ($desigId > 0) {
        $where[] = 'u.designation_id = ' . $desigId;
    }

    $roleFilter = trim((string) ($filters['role_id'] ?? ''));
    if ($roleFilter === 'admin') {
        $where[] = '(u.role_id IS NULL OR u.role_id = 0)';
    } elseif ($roleFilter !== '' && ctype_digit($roleFilter) && (int) $roleFilter > 0) {
        $where[] = 'u.role_id = ' . (int) $roleFilter;
    }

    $reportsToFilter = trim((string) ($filters['reports_to'] ?? ''));
    if ($reportsToFilter === 'none') {
        $where[] = '(u.reports_to IS NULL OR u.reports_to = 0)';
    } elseif ($reportsToFilter !== '' && ctype_digit($reportsToFilter) && (int) $reportsToFilter > 0) {
        $where[] = 'u.reports_to = ' . (int) $reportsToFilter;
    }

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $conn->real_escape_string($q) . '%';
        $where[] = "(u.full_name LIKE '{$like}' OR u.employee_code LIKE '{$like}' OR u.username LIKE '{$like}'
            OR IFNULL(u.email, '') LIKE '{$like}' OR IFNULL(u.phone, '') LIKE '{$like}'
            OR r.name LIKE '{$like}' OR d.name LIKE '{$like}' OR ds.name LIKE '{$like}'
            OR IFNULL(b.name, '') LIKE '{$like}' OR m.full_name LIKE '{$like}')";
    }

    return $where;
}

function countStaffUsers($recordStatus, array $filters, $forTotal = false)
{
    ensureRoleTables();
    $conn = getDBConnection();
    $where = staffUsersBuildWhere($recordStatus, $filters, $conn, !$forTotal);
    return crmDtCount($conn, 'SELECT COUNT(*) AS c FROM ' . staffUsersJoinFromWhere($where));
}

function fetchStaffUsers($recordStatus = 'active', array $filters = [])
{
    ensureRoleTables();
    $conn = getDBConnection();
    $where = staffUsersBuildWhere($recordStatus, $filters, $conn, true);

    $userCols = dbTableColumns($conn, 'users');
    $hasWorkingTimes = in_array('min_working_start_time', $userCols, true);
    $hasBranchId = in_array('branch_id', $userCols, true);
    $workingSelect = $hasWorkingTimes
        ? 'u.min_working_start_time, u.max_working_start_time, u.working_end_time,'
        : "'09:00:00' AS min_working_start_time, '21:00:00' AS max_working_start_time, '19:00:00' AS working_end_time,";
    $branchSelect = $hasBranchId ? 'u.branch_id, b.name AS branch_name,' : '0 AS branch_id, \'\' AS branch_name,';

    $sql = "SELECT u.id, u.username, u.full_name, u.employee_code, u.email, u.phone,
                   u.department_id, u.designation_id, u.role_id,
                   u.reports_to, u.status, u.deleted_at, u.employee_id,
                   {$workingSelect}
                   {$branchSelect}
                   r.name AS role_name, d.name AS department_name, ds.name AS designation_name,
                   m.full_name AS reports_to_name, m.username AS reports_to_username
            FROM " . staffUsersJoinFromWhere($where) . "
            ORDER BY (u.role_id IS NULL OR u.role_id = 0) DESC, u.id DESC";

    if (isset($filters['limit'])) {
        $sql .= crmDtLimitSql((int) ($filters['offset'] ?? 0), (int) $filters['limit']);
    }

    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getStaffUserById($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    ensureRoleTables();
    $conn = getDBConnection();
    $userCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'users') : [];
    $geoSelect = in_array('apply_geofence', $userCols, true) ? 'apply_geofence,' : '0 AS apply_geofence,';
    $birthSelect = in_array('birth_date', $userCols, true) ? 'birth_date,' : 'NULL AS birth_date,';
    $photoSelect = in_array('profile_image', $userCols, true) ? 'profile_image,' : 'NULL AS profile_image,';
    $res = $conn->query(
        "SELECT id, username, password, suggested_password, full_name, employee_code, email, phone, {$birthSelect} {$photoSelect}
                department_id, role_id, reports_to, designation_id, branch_id, {$geoSelect}
                country_id, state_id, city_id, area_id,
                address, min_working_start_time, max_working_start_time, working_end_time,
                status, employee_id
         FROM users
         WHERE id = " . (int) $id . ' AND (employee_id IS NULL OR employee_id = 0)
         LIMIT 1'
    );
    if (!$res) {
        // Fallback before schema sync adds working-time / branch columns
        $res = $conn->query(
            "SELECT id, username, password, suggested_password, full_name, employee_code, email, phone,
                    department_id, role_id, reports_to, designation_id, country_id, state_id, city_id, area_id,
                    address, status, employee_id
             FROM users
             WHERE id = " . (int) $id . ' AND (employee_id IS NULL OR employee_id = 0)
             LIMIT 1'
        );
    }
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    return $row ?: null;
}

/**
 * Store team person profile image from $_FILES entry into uploads/team/.
 *
 * @return array{ok:bool,path:string,error:string} path is '' when no file was chosen
 */
function storeStaffProfileImageUpload(array $file)
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'error' => ''];
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'path' => '', 'error' => 'Profile image is too large (max 2 MB).'];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'Profile image upload failed.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'path' => '', 'error' => 'Profile image upload failed.'];
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Profile image is too large (max 2 MB).'];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($tmp) === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Profile image must be jpg, jpeg, png or webp.'];
    }
    $dir = crmModuleUploadDir('team');
    $baseName = 'team_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    $savedExt = crmSaveUploadedFileAsWebp($tmp, $dir . $baseName, $ext);
    if ($savedExt === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Could not save profile image.'];
    }
    return ['ok' => true, 'path' => crmModuleUploadRel('team', $baseName . $savedExt), 'error' => ''];
}

/**
 * Delete a stored team profile image (only files inside uploads/team/).
 */
function deleteStaffProfileImageFile($relPath)
{
    $relPath = ltrim(str_replace('\\', '/', trim((string) $relPath)), '/');
    if ($relPath === '' || strpos($relPath, 'uploads/team/') !== 0 || strpos($relPath, '..') !== false) {
        return;
    }
    $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (is_file($abs)) {
        @unlink($abs);
    }
}

/**
 * Normalize HH:MM / HH:MM:SS to MySQL TIME (H:i:s).
 */
function normalizeStaffWorkingTime($value, $default = '09:00:00')
{
    $default = trim((string) $default);
    if ($default === '' || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $default)) {
        $default = '09:00:00';
    }
    $value = trim((string) $value);
    if ($value === '') {
        return $default;
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $m)) {
        return $default;
    }
    $h = (int) $m[1];
    $min = (int) $m[2];
    $s = isset($m[3]) ? (int) $m[3] : 0;
    if ($h > 23 || $min > 59 || $s > 59) {
        return $default;
    }
    return sprintf('%02d:%02d:%02d', $h, $min, $s);
}

/**
 * HTML time input value (HH:MM) from DB TIME.
 */
function staffWorkingTimeInputValue($value, $fallback = '09:00')
{
    $raw = trim((string) $value);
    if ($raw === '') {
        $raw = (string) $fallback;
    }
    if (preg_match('/^(\d{1,2}):(\d{2})/', $raw, $m)) {
        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }
    return $fallback;
}

function saveStaffUser(array $data, $id = 0)
{
    ensureRoleTables();
    $id = (int) $id;
    if (!function_exists('forceDetailLower') || !function_exists('forceNameTitle')) {
        require_once __DIR__ . '/text_case.php';
    }
    $username = forceDetailLower($data['username'] ?? '');
    $fullName = forceNameTitle($data['full_name'] ?? '');
    $employeeCode = forceDetailUpper($data['employee_code'] ?? '');
    $password = (string) ($data['password'] ?? '');
    $departmentId = (int) ($data['department_id'] ?? 0);
    $departmentId = $departmentId > 0 ? $departmentId : null;
    $roleId = (int) ($data['role_id'] ?? 0);
    $roleId = $roleId > 0 ? $roleId : null;
    if ($roleId !== null) {
        $roleRow = getRoleById($roleId);
        if (!$roleRow || !dbIsStatusActive($roleRow['status'] ?? 0)) {
            return ['ok' => false, 'error' => 'Select a valid role.'];
        }
    }
    $reportsTo = (int) ($data['reports_to'] ?? 0);
    if ($reportsTo < 0) {
        $reportsTo = 0;
    }
    $designationId = (int) ($data['designation_id'] ?? 0);
    if ($designationId < 0) {
        $designationId = 0;
    }
    $branchId = (int) ($data['branch_id'] ?? 0);
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Please select a Branch.'];
    }
    $applyGeofence = !empty($data['apply_geofence']) ? 1 : 0;
    $countryId = (int) ($data['country_id'] ?? 0);
    $stateId = (int) ($data['state_id'] ?? 0);
    $cityId = (int) ($data['city_id'] ?? 0);
    $areaId = (int) ($data['area_id'] ?? 0);
    $address = forceDetailLower($data['address'] ?? '');
    if (mb_strlen($address) > 255) {
        $address = mb_substr($address, 0, 255);
    }
    $minWorkingStart = normalizeStaffWorkingTime($data['min_working_start_time'] ?? '', '09:00:00');
    $maxWorkingStart = normalizeStaffWorkingTime($data['max_working_start_time'] ?? '', '21:00:00');
    $workingEnd = normalizeStaffWorkingTime($data['working_end_time'] ?? '', '19:00:00');
    if (!function_exists('forceEmailLower')) {
        require_once __DIR__ . '/text_case.php';
    }
    $email = forceEmailLower($data['email'] ?? '');
    if (mb_strlen($email) > 150) {
        $email = mb_substr($email, 0, 150);
    }
    $phone = preg_replace('/\D+/', '', (string) ($data['phone'] ?? ''));
    if (strlen($phone) > 15) {
        $phone = substr($phone, 0, 15);
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Enter a valid email address.'];
    }
    if ($countryId < 0) {
        $countryId = 0;
    }
    if ($stateId < 0) {
        $stateId = 0;
    }
    if ($cityId < 0) {
        $cityId = 0;
    }
    if ($areaId < 0) {
        $areaId = 0;
    }
    if (!function_exists('dbNormalizeRecordStatus')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $status = dbNormalizeRecordStatus($data['status'] ?? 1);

    if ($username === '' || $fullName === '') {
        return ['ok' => false, 'error' => 'Username and full name are required.'];
    }
    if ($id <= 0 && $password === '') {
        return ['ok' => false, 'error' => 'Password is required for new users.'];
    }

    if (!function_exists('isEmployeeCodeAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $empCodeAuto = isEmployeeCodeAuto();

    $conn = getDBConnection();

    if ($empCodeAuto) {
        if ($id > 0) {
            $keepRes = $conn->query('SELECT employee_code FROM users WHERE id = ' . (int) $id . ' LIMIT 1');
            $keepRow = ($keepRes && ($kr = $keepRes->fetch_assoc())) ? $kr : null;
            $employeeCode = forceDetailUpper($keepRow['employee_code'] ?? '');
            if ($employeeCode === '') {
                $employeeCode = generateStaffEmployeeCode($conn);
            }
        } else {
            $employeeCode = generateStaffEmployeeCode($conn);
        }
    } else {
        if ($employeeCode === '') {
            return ['ok' => false, 'error' => 'Employee code is required.'];
        }
    }

    $usernameEsc = $conn->real_escape_string($username);
    if ($id > 0) {
        $chkRes = $conn->query(
            "SELECT id FROM users WHERE username = '{$usernameEsc}' AND id <> " . (int) $id . ' LIMIT 1'
        );
    } else {
        $chkRes = $conn->query("SELECT id FROM users WHERE username = '{$usernameEsc}' LIMIT 1");
    }
    if ($chkRes && $chkRes->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Username already exists.'];
    }

    if ($employeeCode !== '') {
        $codeEsc = $conn->real_escape_string($employeeCode);
        if ($id > 0) {
            $codeChkRes = $conn->query(
                "SELECT id FROM users WHERE employee_code = '{$codeEsc}' AND id <> " . (int) $id . ' LIMIT 1'
            );
        } else {
            $codeChkRes = $conn->query(
                "SELECT id FROM users WHERE employee_code = '{$codeEsc}' LIMIT 1"
            );
        }
        if ($codeChkRes && $codeChkRes->fetch_assoc()) {
            return ['ok' => false, 'error' => 'Employee code already exists.'];
        }
    }

    // Prevent reporting to self or to own subordinate (cycle)
    if ($reportsTo > 0) {
        if ($id > 0 && $reportsTo === $id) {
            return ['ok' => false, 'error' => 'User cannot report to themselves.'];
        }
        if ($id > 0) {
            $subs = getUserSubordinateIds($id, $conn);
            if (in_array($reportsTo, $subs, true)) {
                return ['ok' => false, 'error' => 'Cannot report to a team member under this user.'];
            }
        }
        $mgrRes = $conn->query(
            "SELECT id FROM users WHERE id = " . (int) $reportsTo . " AND status = 'active' LIMIT 1"
        );
        $mgrOk = (bool) ($mgrRes && $mgrRes->fetch_assoc());
        if (!$mgrOk) {
            return ['ok' => false, 'error' => 'Invalid Reports To user.'];
        }
    }

    // mysqli bind_param does not send SQL NULL for type "i" reliably — use 0 sentinel then NULLIF
    $deptBind = $departmentId === null ? 0 : (int) $departmentId;
    $roleBind = $roleId === null ? 0 : (int) $roleId;
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $actorId = auditUserId();

    $esc = static function ($v) use ($conn) {
        return $conn->real_escape_string((string) $v);
    };
    $statusEsc = $esc($status);
    $userColsForSave = dbTableColumns($conn, 'users');
    $hasWorkingTimes = in_array('min_working_start_time', $userColsForSave, true);
    $hasBranchId = in_array('branch_id', $userColsForSave, true);
    $hasApplyGeofence = in_array('apply_geofence', $userColsForSave, true);
    $workingSet = '';
    if ($hasWorkingTimes) {
        $workingSet = ", min_working_start_time = '" . $esc($minWorkingStart) . "', max_working_start_time = '"
            . $esc($maxWorkingStart) . "', working_end_time = '" . $esc($workingEnd) . "'";
    }
    $branchSet = $hasBranchId ? (', branch_id = ' . (int) $branchId) : '';
    $geoSet = $hasApplyGeofence ? (', apply_geofence = ' . (int) $applyGeofence) : '';
    $commonSet = "username = '{$usernameEsc}', full_name = '" . $esc($fullName) . "', employee_code = NULLIF('" . $esc($employeeCode) . "', ''),
                 email = NULLIF('" . $esc($email) . "', ''), phone = NULLIF('" . $esc($phone) . "', ''),
                 department_id = NULLIF(" . (int) $deptBind . ', 0), role_id = NULLIF(' . (int) $roleBind . ', 0), reports_to = ' . (int) $reportsTo . ', designation_id = ' . (int) $designationId
                 . $branchSet . $geoSet . ',
                 country_id = ' . (int) $countryId . ', state_id = ' . (int) $stateId . ', city_id = ' . (int) $cityId . ', area_id = ' . (int) $areaId . ", address = NULLIF('" . $esc($address) . "', '')"
                 . $workingSet . ",
                 status = '{$statusEsc}', updated_by = " . (int) $actorId;

    if ($id > 0) {
        // Never re-hash an existing bcrypt/argon hash pasted back from the edit form.
        if ($password !== '' && function_exists('looksLikePasswordHash') && looksLikePasswordHash($password)) {
            $password = '';
        }
        $updatePassword = false;
        if ($password !== '') {
            $curHash = '';
            $hashRes = $conn->query('SELECT password FROM users WHERE id = ' . (int) $id . ' LIMIT 1');
            if ($hashRes && ($hr = $hashRes->fetch_assoc())) {
                $curHash = (string) ($hr['password'] ?? '');
            }
            // Same plain password already stored — skip re-hash to avoid needless churn.
            if ($curHash !== '' && password_verify($password, $curHash)) {
                $updatePassword = false;
            } else {
                $updatePassword = true;
            }
        }
        if ($updatePassword) {
            $sugSql = '';
            if (strtolower($username) !== 'admin' && function_exists('generateSuggestedPassword')) {
                $sugSql = ", suggested_password = '" . $esc(generateSuggestedPassword($password)) . "'";
            }
            $ok = $conn->query(
                'UPDATE users SET password = \'' . $esc(password_hash($password, PASSWORD_DEFAULT)) . '\'' . $sugSql . ', ' . $commonSet . '
                 WHERE id = ' . (int) $id . ' AND (employee_id IS NULL OR employee_id = 0)'
            );
        } else {
            $ok = $conn->query(
                'UPDATE users SET ' . $commonSet . '
                 WHERE id = ' . (int) $id . ' AND (employee_id IS NULL OR employee_id = 0)'
            );
        }
        if (!$ok) {
            return ['ok' => false, 'error' => 'Could not update user.'];
        }
        if (array_key_exists('birth_date', $data)) {
            $uCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'users') : [];
            if (!in_array('birth_date', $uCols, true)) {
                @$conn->query("ALTER TABLE users ADD COLUMN birth_date DATE DEFAULT NULL");
            }
            $bd = trim((string) ($data['birth_date'] ?? ''));
            if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $bd, $m)) {
                $bd = $m[3] . '-' . $m[2] . '-' . $m[1];
            }
            $bdSql = $bd !== '' ? ("'" . $esc($bd) . "'") : 'NULL';
            @$conn->query("UPDATE users SET birth_date = {$bdSql} WHERE id = " . (int) $id);
        }
        if (array_key_exists('profile_image', $data)) {
            $photo = trim((string) $data['profile_image']);
            $photoSql = $photo !== '' ? ("'" . $esc($photo) . "'") : 'NULL';
            @$conn->query("UPDATE users SET profile_image = {$photoSql} WHERE id = " . (int) $id);
        }
        return ['ok' => true, 'id' => $id];
    }

    $sugInsert = (strtolower($username) !== 'admin' && function_exists('generateSuggestedPassword'))
        ? ("'" . $esc(generateSuggestedPassword($password)) . "'")
        : 'NULL';
    $insertCols = 'username, password, suggested_password, full_name, employee_code, email, phone, department_id, role_id, reports_to, designation_id';
    $insertVals = '\'' . $usernameEsc . '\', \'' . $esc(password_hash($password, PASSWORD_DEFAULT)) . '\', ' . $sugInsert . ', \'' . $esc($fullName) . '\', NULLIF(\'' . $esc($employeeCode) . '\', \'\'),
          NULLIF(\'' . $esc($email) . '\', \'\'), NULLIF(\'' . $esc($phone) . '\', \'\'),
          NULLIF(' . (int) $deptBind . ', 0), NULLIF(' . (int) $roleBind . ', 0), ' . (int) $reportsTo . ', ' . (int) $designationId;
    if ($hasBranchId) {
        $insertCols .= ', branch_id';
        $insertVals .= ', ' . (int) $branchId;
    }
    if ($hasApplyGeofence) {
        $insertCols .= ', apply_geofence';
        $insertVals .= ', ' . (int) $applyGeofence;
    }
    $insertCols .= ', country_id, state_id, city_id, area_id, address';
    $insertVals .= ', ' . (int) $countryId . ', ' . (int) $stateId . ', ' . (int) $cityId . ', ' . (int) $areaId . ', NULLIF(\'' . $esc($address) . '\', \'\')';
    if ($hasWorkingTimes) {
        $insertCols .= ', min_working_start_time, max_working_start_time, working_end_time';
        $insertVals .= ', \'' . $esc($minWorkingStart) . '\', \'' . $esc($maxWorkingStart) . '\', \'' . $esc($workingEnd) . '\'';
    }
    $insertCols .= ', status, created_by, updated_by';
    $insertVals .= ', \'' . $statusEsc . '\', ' . (int) $actorId . ', ' . (int) $actorId;
    $ok = $conn->query(
        'INSERT INTO users (' . $insertCols . ') VALUES (' . $insertVals . ')'
    );
    $newId = (int) $conn->insert_id;
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not create user.'];
    }
    if (array_key_exists('birth_date', $data)) {
        $uCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'users') : [];
        if (!in_array('birth_date', $uCols, true)) {
            @$conn->query("ALTER TABLE users ADD COLUMN birth_date DATE DEFAULT NULL");
        }
        $bd = trim((string) ($data['birth_date'] ?? ''));
        $bdSql = $bd !== '' ? ("'" . $esc($bd) . "'") : 'NULL';
        @$conn->query("UPDATE users SET birth_date = {$bdSql} WHERE id = " . (int) $newId);
    }
    if (array_key_exists('profile_image', $data)) {
        $photo = trim((string) $data['profile_image']);
        if ($photo !== '') {
            @$conn->query("UPDATE users SET profile_image = '" . $esc($photo) . "' WHERE id = " . (int) $newId);
        }
    }
    return ['ok' => true, 'id' => $newId];
}

function deleteStaffUser($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Invalid user.'];
    }
    if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] === $id) {
        return ['ok' => false, 'error' => 'You cannot delete your own account.'];
    }
    $user = getStaffUserById($id);
    if (!$user) {
        return ['ok' => false, 'error' => 'User not found.'];
    }
    if (strtoupper(trim((string) ($user['username'] ?? ''))) === 'ADMIN') {
        // Prevent deleting the ADMIN super-user
        $conn = getDBConnection();
        $c = 0;
        $res = $conn->query(
            "SELECT COUNT(*) AS c FROM users
             WHERE status = 'active' AND UPPER(TRIM(username)) = 'ADMIN'
               AND (employee_id IS NULL OR employee_id = 0)"
        );
        if ($res) {
            $c = (int) ($res->fetch_assoc()['c'] ?? 0);
        }
        if ($c <= 1) {
            return ['ok' => false, 'error' => 'Cannot delete the last active Admin.'];
        }
    }

    if (!empty($user['deleted_at'])) {
        return ['ok' => false, 'error' => 'User already deleted.'];
    }

    $conn = getDBConnection();
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE users SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $id . ' AND deleted_at IS NULL AND (employee_id IS NULL OR employee_id = 0)'
    );
    $n = (int) $conn->affected_rows;
    if (!$ok || $n <= 0) {
        return ['ok' => false, 'error' => 'Could not delete user.'];
    }
    return ['ok' => true];
}

/**
 * Toggle staff user Active / Inactive without soft-deleting (keeps Edit & Delete actions).
 */
function updateStaffUserStatus($id, $targetStatus)
{
    $id = (int) $id;
    $targetStatus = strtolower(trim((string) $targetStatus));
    if ($id <= 0 || !in_array($targetStatus, ['active', 'inactive'], true)) {
        return ['ok' => false, 'error' => 'Invalid request parameters.'];
    }
    $user = getStaffUserById($id);
    if (!$user) {
        return ['ok' => false, 'error' => 'User not found.'];
    }
    if (!empty($user['deleted_at'])) {
        return ['ok' => false, 'error' => 'Restore deleted user first.'];
    }
    if ($targetStatus === 'inactive') {
        if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] === $id) {
            return ['ok' => false, 'error' => 'You cannot deactivate your own account.'];
        }
        if (strtoupper(trim((string) ($user['username'] ?? ''))) === 'ADMIN') {
            $conn = getDBConnection();
            $c = 0;
            $res = $conn->query(
                "SELECT COUNT(*) AS c FROM users
                 WHERE status = 'active' AND deleted_at IS NULL AND UPPER(TRIM(username)) = 'ADMIN'
                   AND (employee_id IS NULL OR employee_id = 0)"
            );
            if ($res) {
                $c = (int) ($res->fetch_assoc()['c'] ?? 0);
            }
            if ($c <= 1) {
                return ['ok' => false, 'error' => 'Cannot deactivate the last active Admin.'];
            }
        }
    }

    $conn = getDBConnection();
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $updatedBy = auditUserId();
    $targetEsc = $conn->real_escape_string($targetStatus);
    $ok = $conn->query(
        "UPDATE users SET status = '{$targetEsc}', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . ' AND deleted_at IS NULL AND (employee_id IS NULL OR employee_id = 0)'
    );
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not update user status.'];
    }
    return ['ok' => true, 'status' => $targetStatus];
}

function restoreStaffUser($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Invalid user.'];
    }
    $user = getStaffUserById($id);
    if (!$user) {
        return ['ok' => false, 'error' => 'User not found.'];
    }
    if (dbIsStatusActive($user['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'User already active.'];
    }
    $conn = getDBConnection();
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE users SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . " AND status = 'inactive' AND (employee_id IS NULL OR employee_id = 0)"
    );
    $n = (int) $conn->affected_rows;
    if (!$ok || $n <= 0) {
        return ['ok' => false, 'error' => 'Could not restore user.'];
    }
    return ['ok' => true];
}

/**
 * Staff Users DataTable AJAX payload — HTML cell rows.
 *
 * @return array{data: list<list<string>>}
 */
function userAjaxListJson()
{
    if (!function_exists('apiNormalizeRecordStatusFilter')) {
        require_once __DIR__ . '/dbsync.php';
    }
    if (!function_exists('dbIsStatusActive')) {
        require_once __DIR__ . '/dbsync.php';
    }

    $dt = crmDtParams(100);
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'all');
    $filters = [
        'q' => $dt['search'],
        'department_id' => (int) ($_POST['department_id'] ?? 0),
        'designation_id' => (int) ($_POST['designation_id'] ?? 0),
        'role_id' => trim((string) ($_POST['role_id'] ?? '')),
        'reports_to' => trim((string) ($_POST['reports_to'] ?? '')),
        'limit' => $dt['length'],
        'offset' => $dt['start'],
    ];
    $recordsTotal = countStaffUsers($recordStatus, $filters, true);
    $recordsFiltered = countStaffUsers($recordStatus, $filters, false);
    $rows = fetchStaffUsers($recordStatus, $filters);
    $sessionUid = (int) ($_SESSION['user_id'] ?? 0);
    $data = [];
    $sr = $dt['start'] + 1;

    foreach ($rows as $u) {
        $id = (int) ($u['id'] ?? 0);
        $uRoleId = (int) ($u['role_id'] ?? 0);
        $uNameDisplay = trim((string) (($u['full_name'] ?? '') !== '' ? $u['full_name'] : ($u['username'] ?? 'user')));
        $escName = htmlspecialchars($uNameDisplay);
        $uIsDeleted = !empty($u['deleted_at']);
        $uIsActive = !$uIsDeleted && dbIsStatusActive($u['status'] ?? 0);
        $uIsSelf = ($id > 0 && $id === $sessionUid);

        $roleLabel = $uRoleId <= 0
            ? 'Admin'
            : (trim((string) ($u['role_name'] ?? '')) !== '' ? (string) $u['role_name'] : '—');

        $deptName = trim((string) ($u['department_name'] ?? ''));
        $desigName = trim((string) ($u['designation_name'] ?? ''));
        if ($deptName !== '') {
            $deptHtml = '<div>' . htmlspecialchars($deptName) . '</div>';
            if ($desigName !== '') {
                $deptHtml .= '<small class="text-muted">' . htmlspecialchars($desigName) . '</small>';
            }
        } elseif ($desigName !== '') {
            $deptHtml = htmlspecialchars($desigName);
        } else {
            $deptHtml = '<span class="text-muted">&mdash;</span>';
        }

        $empCode = trim((string) ($u['employee_code'] ?? ''));
        $email = trim((string) ($u['email'] ?? ''));
        $phone = trim((string) ($u['phone'] ?? ''));
        $mgrName = trim((string) ($u['reports_to_name'] ?? ''));
        $branchName = trim((string) ($u['branch_name'] ?? ''));
        $startTime = staffWorkingTimeInputValue($u['min_working_start_time'] ?? '09:00:00', '09:00');
        $endTime = staffWorkingTimeInputValue($u['working_end_time'] ?? '19:00:00', '19:00');

        if ($uIsDeleted) {
            $statusHtml = '<span class="badge badge-muted">Inactive</span>';
        } elseif ($uIsSelf) {
            $statusHtml = '<span class="badge badge-success" title="You cannot change your own status">Active</span>';
        } else {
            $uCurStatus = $uIsActive ? 'active' : 'inactive';
            $statusHtml = '<div class="crm-action-menu crm-status-menu" data-id="' . $id . '" data-status="' . $uCurStatus . '">'
                . '<button type="button" class="crm-status-pill js-user-status-trigger '
                . ($uIsActive ? 'is-user-active' : 'is-user-inactive')
                . '" aria-haspopup="true" aria-expanded="false">'
                . '<span class="js-user-status-label">' . ($uIsActive ? 'Active' : 'Inactive') . '</span>'
                . '<i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>'
                . '<ul class="crm-action-dropdown crm-status-dropdown" role="menu" hidden>'
                . '<li><button type="button" class="crm-action-item is-success js-user-status-opt'
                . ($uIsActive ? ' is-current' : '') . '" data-status="active" role="menuitem">'
                . '<i class="fa-solid fa-circle-check"></i><span>Active</span></button></li>'
                . '<li><button type="button" class="crm-action-item is-danger js-user-status-opt'
                . (!$uIsActive ? ' is-current' : '') . '" data-status="inactive" role="menuitem">'
                . '<i class="fa-solid fa-circle-xmark"></i><span>Inactive</span></button></li>'
                . '</ul></div>';
        }

        if (!function_exists('crmActionMenuHtml')) {
            require_once __DIR__ . '/list_filter_ui.php';
        }
        $menuItems = '';
        if (!$uIsDeleted) {
            $menuItems .= crmActionItemLink(
                app_url('users/app_permissions.php?role_id=' . ($uRoleId > 0 ? $uRoleId : 0) . '&user_id=' . $id),
                'fa-key',
                'App Rights'
            );
            $menuItems .= crmActionItemLink(app_url('users/edit.php?id=' . $id), 'fa-pen', 'Edit');
            if (!$uIsSelf) {
                $menuItems .= crmActionItemLink(
                    app_url('users/delete.php?id=' . $id),
                    'fa-trash',
                    'Delete',
                    'is-danger btn-delete',
                    'data-name="' . $escName . '"'
                );
            }
        } else {
            $menuItems .= crmActionItemLink(
                app_url('users/restore.php?id=' . $id),
                'fa-rotate-left',
                'Restore',
                'btn-restore',
                'data-name="' . $escName . '"'
            );
        }
        $actions = crmActionMenuHtml($menuItems);

        $data[] = [
            '<span class="crm-sr">' . ($sr++) . '</span>',
            '<strong>' . htmlspecialchars((string) ($u['full_name'] ?? '')) . '</strong>',
            htmlspecialchars((string) ($u['username'] ?? '')),
            $uRoleId <= 0 ? 'Admin' : htmlspecialchars($roleLabel),
            $email !== '' ? htmlspecialchars($email) : '<span class="text-muted">&mdash;</span>',
            $phone !== '' ? htmlspecialchars($phone) : '<span class="text-muted">&mdash;</span>',
            $empCode !== '' ? htmlspecialchars($empCode) : '<span class="text-muted">&mdash;</span>',
            $deptHtml,
            $branchName !== '' ? htmlspecialchars($branchName) : '<span class="text-muted">&mdash;</span>',
            $mgrName !== '' ? htmlspecialchars($mgrName) : '<span class="text-muted">&mdash;</span>',
            '<span class="crm-meta-cell">' . htmlspecialchars($startTime) . '</span>',
            '<span class="crm-meta-cell">' . htmlspecialchars($endTime) . '</span>',
            $statusHtml,
            $actions,
        ];
    }

    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

/* ── Employee portal login assignment ── */

/**
 * Active employees for assign dropdown (code + name + dept).
 */
function fetchEmployeesForRoleAssign($departmentId = 0)
{
    if (!function_exists('ensureEmployeesTable')) {
        require_once __DIR__ . '/employee_helper.php';
    }
    ensureEmployeesTable();
    ensureRoleTables();
    $conn = getDBConnection();
    $departmentId = (int) $departmentId;
    $sql = "SELECT e.id, e.employee_code, e.employee_name, e.department_id, d.name AS department_name,
                   u.id AS portal_user_id, u.username AS portal_username, u.role_id, r.name AS role_name
            FROM employees e
            LEFT JOIN master_departments d ON d.id = e.department_id
            LEFT JOIN users u ON u.employee_id = e.id AND u.employee_id > 0
            LEFT JOIN roles r ON r.id = u.role_id
            WHERE e.status = 'active'
              AND (e.date_of_exit IS NULL OR e.date_of_exit = '' OR e.date_of_exit = '0000-00-00' OR e.date_of_exit > CURDATE())";
    if ($departmentId > 0) {
        $sql .= ' AND e.department_id = ' . $departmentId;
    }
    $sql .= ' ORDER BY e.employee_name ASC';
    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Users with role=employee (portal logins) for a role or all.
 */
function fetchEmployeePortalAssignments($roleId = 0)
{
    ensureRoleTables();
    $conn = getDBConnection();
    $roleId = (int) $roleId;
    $sql = "SELECT u.id, u.username, u.password, u.full_name, u.role_id, u.employee_id, u.department_id, u.status,
                   r.name AS role_name, e.employee_code, e.employee_name, d.name AS department_name
            FROM users u
            LEFT JOIN roles r ON r.id = u.role_id
            LEFT JOIN employees e ON e.id = u.employee_id
            LEFT JOIN master_departments d ON d.id = COALESCE(u.department_id, e.department_id)
            WHERE u.employee_id > 0";
    if ($roleId > 0) {
        $sql .= ' AND u.role_id = ' . $roleId;
    }
    $sql .= ' ORDER BY u.full_name ASC';
    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getEmployeePortalUserById($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    ensureRoleTables();
    $conn = getDBConnection();
    $res = $conn->query(
        "SELECT u.*, e.employee_code, e.employee_name, e.department_id AS emp_department_id, r.name AS role_name
         FROM users u
         LEFT JOIN employees e ON e.id = u.employee_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.id = " . (int) $id . ' AND u.employee_id > 0 LIMIT 1'
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    return $row ?: null;
}

/**
 * Portal login row for one employee (username + plain password for Admin display).
 */
function getEmployeePortalLoginByEmployeeId($employeeId)
{
    $employeeId = (int) $employeeId;
    if ($employeeId <= 0) {
        return null;
    }
    ensureRoleTables();
    $conn = getDBConnection();
    $res = $conn->query(
        "SELECT u.id, u.username, u.password, u.full_name, u.status, u.role_id, u.employee_id,
                r.name AS role_name, r.code AS role_code
         FROM users u
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.employee_id = " . (int) $employeeId . ' AND u.employee_id > 0
         ORDER BY u.id DESC
         LIMIT 1'
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    return $row ?: null;
}

/**
 * All active employees with portal Login ID + Password (Admin visibility).
 * Employees without login still appear with empty username/password.
 *
 * @return array<int,array>
 */
function fetchAllEmployeePortalCredentials($departmentId = 0)
{
    if (!function_exists('ensureEmployeesTable')) {
        require_once __DIR__ . '/employee_helper.php';
    }
    ensureEmployeesTable();
    ensureRoleTables();
    $conn = getDBConnection();
    $departmentId = (int) $departmentId;
    $sql = "SELECT e.id AS employee_id, e.employee_code, e.employee_name, e.designation, e.department_id,
                   d.name AS department_name,
                   u.id AS portal_user_id, u.username AS login_id, u.password AS login_password,
                   u.status AS login_status, r.name AS role_name, r.code AS role_code
            FROM employees e
            LEFT JOIN master_departments d ON d.id = e.department_id
            LEFT JOIN users u ON u.employee_id = e.id AND u.employee_id > 0
            LEFT JOIN roles r ON r.id = u.role_id
            WHERE e.status = 'active'
              AND (e.date_of_exit IS NULL OR e.date_of_exit = '' OR e.date_of_exit = '0000-00-00' OR e.date_of_exit > CURDATE())";
    if ($departmentId > 0) {
        $sql .= ' AND e.department_id = ' . $departmentId;
    }
    $sql .= ' ORDER BY d.name ASC, e.employee_code ASC';
    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Create / update employee portal login + assign custom role.
 * $data: employee_id, role_id, username, password, status, user_id (optional for edit)
 */
function assignEmployeePortalLogin(array $data)
{
    ensureRoleTables();
    if (!function_exists('getEmployeeById')) {
        require_once __DIR__ . '/employee_helper.php';
    }

    $userId = (int) ($data['user_id'] ?? 0);
    $employeeId = (int) ($data['employee_id'] ?? 0);
    $roleId = (int) ($data['role_id'] ?? 0);
    if (!function_exists('forceDetailLower') || !function_exists('forceNameTitle')) {
        require_once __DIR__ . '/text_case.php';
    }
    $username = forceDetailLower($data['username'] ?? '');
    $password = (string) ($data['password'] ?? '');
    if (!function_exists('dbNormalizeRecordStatus')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $status = dbNormalizeRecordStatus($data['status'] ?? 1);

    if ($employeeId <= 0) {
        return ['ok' => false, 'error' => 'Select an employee.'];
    }
    $portalRole = $roleId > 0 ? getRoleById($roleId) : null;
    if ($roleId <= 0 || !$portalRole) {
        return ['ok' => false, 'error' => 'Select a valid custom role.'];
    }
    if ($username === '') {
        return ['ok' => false, 'error' => 'Username is required.'];
    }

    $emp = getEmployeeById($employeeId);
    if (!$emp || !dbIsStatusActive($emp['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Employee not found or inactive.'];
    }
    $fullName = forceNameTitle($emp['employee_name'] ?? '');
    $departmentId = (int) ($emp['department_id'] ?? 0);
    $deptBind = $departmentId > 0 ? $departmentId : 0;

    $conn = getDBConnection();

    // Resolve existing portal login for this employee FIRST (update path)
    if ($userId <= 0) {
        $findRes = $conn->query(
            'SELECT id FROM users WHERE employee_id = ' . (int) $employeeId . ' AND employee_id > 0 LIMIT 1'
        );
        $found = ($findRes && ($frow = $findRes->fetch_assoc())) ? $frow : null;
        if ($found) {
            $userId = (int) $found['id'];
        }
    } else {
        // Ensure edit target is this employee's portal user
        $ownRes = $conn->query(
            'SELECT id, employee_id FROM users WHERE id = ' . (int) $userId . ' AND employee_id > 0 LIMIT 1'
        );
        $own = ($ownRes && ($orow = $ownRes->fetch_assoc())) ? $orow : null;
        if (!$own) {
            return ['ok' => false, 'error' => 'Employee login not found.'];
        }
        if ((int) ($own['employee_id'] ?? 0) !== $employeeId) {
            return ['ok' => false, 'error' => 'Login does not match selected employee.'];
        }
    }

    // If username already exists on another row belonging to SAME employee, use that row
    $usernameEsc = $conn->real_escape_string($username);
    $uChkRes = $conn->query(
        "SELECT id, employee_id FROM users WHERE username = '{$usernameEsc}' LIMIT 1"
    );
    $uRow = ($uChkRes && ($ur = $uChkRes->fetch_assoc())) ? $ur : null;
    if ($uRow) {
        $uRowId = (int) $uRow['id'];
        $uEmpId = (int) ($uRow['employee_id'] ?? 0);
        if ($userId > 0 && $uRowId === $userId) {
            // same record — OK
        } elseif ($uEmpId > 0 && $uEmpId === $employeeId) {
            $userId = $uRowId;
        } else {
            return ['ok' => false, 'error' => 'Username already exists.'];
        }
    }

    // Another portal login for same employee with different id?
    if ($userId > 0) {
        $dupRes = $conn->query(
            'SELECT id FROM users WHERE employee_id = ' . (int) $employeeId . ' AND employee_id > 0 AND id <> ' . (int) $userId . ' LIMIT 1'
        );
        $dupRow = ($dupRes && ($dr = $dupRes->fetch_assoc())) ? $dr : null;
        if ($dupRow) {
            return ['ok' => false, 'error' => 'This employee already has a portal login.'];
        }
    }

    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $actorId = auditUserId();

    $esc = static function ($v) use ($conn) {
        return $conn->real_escape_string((string) $v);
    };
    $statusEsc = $esc($status);
    $portalSet = "username = '{$usernameEsc}', full_name = '" . $esc($fullName) . "',
                 department_id = NULLIF(" . (int) $deptBind . ', 0), role_id = ' . (int) $roleId . ', employee_id = ' . (int) $employeeId . ",
                 status = '{$statusEsc}', updated_by = " . (int) $actorId;

    if ($userId > 0) {
        if ($password !== '') {
            $ok = $conn->query(
                'UPDATE users SET password = \'' . $esc(password_hash($password, PASSWORD_DEFAULT)) . '\', ' . $portalSet . '
                 WHERE id = ' . (int) $userId . ' AND employee_id > 0'
            );
        } else {
            $ok = $conn->query(
                'UPDATE users SET ' . $portalSet . '
                 WHERE id = ' . (int) $userId . ' AND employee_id > 0'
            );
        }
        if (!$ok) {
            return ['ok' => false, 'error' => 'Could not update employee login.'];
        }
        syncDepartmentHeadFromRoleAssignment($employeeId, $roleId);
        return ['ok' => true, 'id' => $userId, 'updated' => true];
    }

    if ($password === '') {
        return ['ok' => false, 'error' => 'Password is required for new login.'];
    }

    $ok = $conn->query(
        'INSERT INTO users (username, password, full_name, department_id, role_id, employee_id, status, created_by, updated_by)
         VALUES (\'' . $usernameEsc . '\', \'' . $esc(password_hash($password, PASSWORD_DEFAULT)) . '\', \'' . $esc($fullName) . '\', NULLIF(' . (int) $deptBind . ', 0), '
        . (int) $roleId . ', ' . (int) $employeeId . ', \'' . $statusEsc . '\', ' . (int) $actorId . ', ' . (int) $actorId . ')'
    );
    $newId = (int) $conn->insert_id;
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not create employee login.'];
    }
    syncDepartmentHeadFromRoleAssignment($employeeId, $roleId);
    return ['ok' => true, 'id' => $newId, 'updated' => false];
}

/**
 * When Dept Head role is assigned, register employee as that department's head (matrix).
 * When role is changed away from Dept Head, clear their headed departments.
 */
function syncDepartmentHeadFromRoleAssignment($employeeId, $roleId)
{
    $employeeId = (int) $employeeId;
    $roleId = (int) $roleId;
    if ($employeeId <= 0) {
        return;
    }
    if (!function_exists('setDepartmentHead')) {
        require_once __DIR__ . '/department_head_helper.php';
    }
    if (!function_exists('getEmployeeById')) {
        require_once __DIR__ . '/employee_helper.php';
    }

    $code = strtoupper((string) (getRoleCodeById($roleId) ?? ''));
    if ($code !== 'DEPT_HEAD') {
        foreach (getHeadedDepartmentIds($employeeId) as $deptId) {
            clearDepartmentHead((int) $deptId);
        }
        return;
    }

    $emp = getEmployeeById($employeeId);
    $deptId = (int) ($emp['department_id'] ?? 0);
    if ($deptId <= 0) {
        return;
    }
    setDepartmentHead($deptId, $employeeId, (int) ($_SESSION['user_id'] ?? 0));
}

function revokeEmployeePortalLogin($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return ['ok' => false, 'error' => 'Invalid user.'];
    }
    $user = getEmployeePortalUserById($userId);
    if (!$user) {
        return ['ok' => false, 'error' => 'Employee login not found.'];
    }
    $employeeId = (int) ($user['employee_id'] ?? 0);
    if ($employeeId > 0) {
        if (!function_exists('getHeadedDepartmentIds')) {
            require_once __DIR__ . '/department_head_helper.php';
        }
        foreach (getHeadedDepartmentIds($employeeId) as $deptId) {
            clearDepartmentHead((int) $deptId);
        }
    }
    $conn = getDBConnection();
    if (!function_exists('auditUserId')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE users SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $userId . " AND employee_id > 0 AND status = 'active'"
    );
    $n = (int) $conn->affected_rows;
    return ($ok && $n > 0) ? ['ok' => true] : ['ok' => false, 'error' => 'Could not revoke login.'];
}
