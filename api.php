<?php
/**
 * Ocean CRM — API Core (Helpers, Endpoint Handlers & Router)
 *
 * Structure:
 *   1. CORS & Bootstrap
 *   2. Request & Response Helpers
 *   3. Authentication, Role & Token Helpers
 *   4. Payload & Formatting Helpers
 *   5. Endpoint Handlers
 *   6. Central Router Dispatch
 *
 * Endpoints:
 *   Public:
 *     GET|POST  /api/app-configuration
 *     POST      /api/login
 *     GET|POST  /api/logout
 *   Protected (Authorization: Bearer <token>, optional header Role: admin|sales_person):
 *     GET|POST  /api/permissions
 *     GET|POST  /api/inquiry/list
 *     POST      /api/inquiry/add_edit
 *     POST      /api/inquiry/update-status
 *     GET|POST  /api/inquiry_status/list
 *     GET|POST  /api/follow_up_status/list
 *     GET|POST  /api/source_of_inquiry/list
 *     GET|POST  /api/product_category/list
 *     GET|POST  /api/product_subcategory/list
 *     GET|POST  /api/product/list
 *
 * Docs: API.txt | API.json | Ocean_CRM_API.postman_collection.json
 */

/* ==========================================================================
 * 1. CORS & Bootstrap
 * ========================================================================== */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Api-Token, Role, X-Role, X-User-Role, X-Requested-With');
header('Access-Control-Expose-Headers: Role');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/dbsync.php';
require_once __DIR__ . '/includes/permission_helper.php';
require_once __DIR__ . '/includes/api_response.php';

/* ==========================================================================
 * 2. Request & Response Helpers
 * ========================================================================== */

/**
 * Common API JSON output via ApiResponse model.
 * status true  → success + message + data
 * status false → fail + message + data(null)
 */
function apiJson($status, $message, $data = null, $httpCode = 200, array $extra = [])
{
    ApiResponse::send($status, $message, $data, $httpCode, $extra);
}

function apiSuccess($message = 'OK', $data = null, $httpCode = 200, array $extra = [])
{
    ApiResponse::success($message, $data, $httpCode, $extra);
}

function apiFail($message = 'Failed.', $data = null, $httpCode = 400, array $extra = [])
{
    ApiResponse::fail($message, $data, $httpCode, $extra);
}

/** Read merged request parameters from POST, JSON/urlencoded body, and GET. */
function apiReadInput()
{
    $data = [];
    if (!empty($_POST) && is_array($_POST)) {
        $data = $_POST;
    }
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $data = array_merge($data, $json);
        } else {
            $parsed = [];
            parse_str($raw, $parsed);
            if (is_array($parsed) && $parsed !== []) {
                $data = array_merge($data, $parsed);
            }
        }
    }
    if (!empty($_GET) && is_array($_GET)) {
        foreach ($_GET as $k => $v) {
            if ($k === 'action') {
                continue;
            }
            if (!array_key_exists($k, $data)) {
                $data[$k] = $v;
            }
        }
    }
    return $data;
}

/** Read trimmed scalar param from parsed request array. */
function apiParam($data, $key, $default = '')
{
    if (!is_array($data) || !array_key_exists($key, $data)) {
        return $default;
    }
    $v = $data[$key];
    if (is_string($v)) {
        return trim($v);
    }
    if (is_numeric($v) || is_bool($v)) {
        return $v;
    }
    return $default;
}

/**
 * Normalize route action: leave/type/list | leave-type-list → leave_type_list
 */
function apiNormalizeRouteAction($action)
{
    $action = strtolower(trim(str_replace('\\', '/', (string) $action), '/'));
    if ($action === '') {
        return '';
    }
    $action = str_replace(['-', '/'], '_', $action);
    $action = preg_replace('/_+/', '_', $action);
    return trim((string) $action, '_');
}

/** Resolve endpoint action from ?action=... , PATH_INFO, or /api/... URI. */
function apiResolveAction()
{
    $action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));
    if ($action === '') {
        $path = trim((string) ($_SERVER['PATH_INFO'] ?? ''), '/');
        if ($path !== '') {
            $action = $path;
        }
    }
    if ($action === '') {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (preg_match('#/api(?:\.php)?/(.+)$#i', $uri, $m)) {
            $action = trim(explode('?', $m[1])[0], '/');
        }
    }
    return apiNormalizeRouteAction($action);
}

/* ==========================================================================
 * 3. Authentication, Role & Token Helpers
 * ========================================================================== */

function apiLoginRoleEnum()
{
    return ['admin', 'sales_person'];
}

function apiNormalizeUsername($username)
{
    $username = trim((string) $username);
    if ($username === '') {
        return '';
    }
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($username, 'UTF-8');
    }
    return strtoupper($username);
}

function apiNormalizeLoginRole($role)
{
    $role = strtolower(trim((string) $role));
    $role = str_replace([' ', '-'], '_', $role);
    if ($role === 'salesperson' || $role === 'sales') {
        $role = 'sales_person';
    }
    return $role;
}

function apiMapUserToLoginRole(array $user, $roleName = '', $roleCode = '')
{
    $uname = strtoupper(trim((string) ($user['username'] ?? '')));
    if ($uname === 'ADMIN') {
        return 'admin';
    }
    $code = strtoupper(trim((string) $roleCode));
    $name = strtolower(trim((string) $roleName));
    if ($code === 'SALES' || strpos($name, 'sales') !== false) {
        return 'sales_person';
    }
    return 'sales_person';
}

function apiEnsureTokenTable($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    syncDatabase($conn, false);
}

/** Device field keys accepted on login and stored on users. */
function apiDeviceFieldKeys()
{
    return [
        'device_brand',
        'device_model',
        'device_id',
        'device_sdk',
        'device_version_code',
        'device_host',
        'device_serial',
    ];
}

/** Parse device_* params from login request (non-empty only). */
function apiParseDeviceFields(array $input)
{
    $device = [];
    foreach (apiDeviceFieldKeys() as $k) {
        $v = apiParam($input, $k, '');
        if ($v === '' || $v === null) {
            continue;
        }
        $device[$k] = is_scalar($v) ? (string) $v : '';
    }
    return $device;
}

/** Build device_details JSON from device_* fields (or legacy device_details string). */
function apiCollectDeviceDetails(array $input)
{
    $device = apiParseDeviceFields($input);
    if ($device !== []) {
        $json = json_encode($device, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '';
    }
    return (string) apiParam(
        $input,
        'device_details',
        apiParam($input, 'device_info', apiParam($input, 'device', ''))
    );
}

/** Persist device_* fields on users row after successful login. */
function apiSaveUserDeviceFields($userId, array $input)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return false;
    }
    $device = apiParseDeviceFields($input);
    if ($device === []) {
        return false;
    }

    $conn = getDBConnection();
    if (!dbTableExists($conn, 'users')) {
        return false;
    }
    // Ensure columns exist (schema sync)
    if (function_exists('syncDatabase')) {
        syncDatabase($conn, false);
    }
    $cols = dbTableColumns($conn, 'users');
    $sets = [];
    $lengths = [
        'device_brand'         => 100,
        'device_model'         => 150,
        'device_id'            => 150,
        'device_sdk'           => 20,
        'device_version_code'  => 40,
        'device_host'          => 150,
        'device_serial'        => 100,
    ];
    foreach ($device as $k => $v) {
        if (!in_array($k, $cols, true)) {
            continue;
        }
        $max = (int) ($lengths[$k] ?? 150);
        $v = function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
        $sets[] = '`' . $k . "` = '" . $conn->real_escape_string($v) . "'";
    }
    if ($sets === []) {
        return false;
    }
    $ok = $conn->query(
        'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ' . (int) $userId . ' LIMIT 1'
    );
    return (bool) $ok;
}

/**
 * Today's active attendance row for user (check_in set), or null.
 * @return array|null
 */
function apiTodayAttendanceRow($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return null;
    }
    $conn = getDBConnection();
    if (!dbTableExists($conn, 'attendance')) {
        return null;
    }
    $today = date('Y-m-d');
    // Prefer open punch session when multi-punch table exists
    if (dbTableExists($conn, 'attendance_punches')) {
        $res = $conn->query(
            "SELECT check_in, check_out FROM attendance_punches
             WHERE user_id = " . (int) $userId . "
               AND attendance_date = '" . $conn->real_escape_string($today) . "'
               AND status = 'active'
               AND check_in IS NOT NULL AND check_in <> ''
               AND (check_out IS NULL OR check_out = '')
             ORDER BY id DESC
             LIMIT 1"
        );
        if ($res && ($row = $res->fetch_assoc())) {
            return $row;
        }
    }
    $res = $conn->query(
        "SELECT check_in, check_out FROM attendance
         WHERE user_id = " . (int) $userId . "
           AND attendance_date = '" . $conn->real_escape_string($today) . "'
           AND status = 'active'
           AND check_in IS NOT NULL AND check_in <> ''
         LIMIT 1"
    );
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

/** Today's active (or first) punch-in time (HH:MM:SS) for user, or empty string. */
function apiTodayPunchInTime($userId)
{
    $row = apiTodayAttendanceRow($userId);
    $t = trim((string) ($row['check_in'] ?? ''));
    if ($t === '') {
        return '';
    }
    // Normalize to HH:MM:SS when possible
    if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $t)) {
        $parts = explode(':', $t);
        if (count($parts) === 2) {
            $t .= ':00';
        }
        return sprintf('%02d:%02d:%02d', (int) $parts[0], (int) $parts[1], (int) ($parts[2] ?? 0));
    }
    return $t;
}

/**
 * Whether user is currently punched in today (open punch session without check_out).
 * @return int 1|0
 */
function apiUserIsPunchedIn($userId)
{
    $conn = getDBConnection();
    $today = date('Y-m-d');
    if (dbTableExists($conn, 'attendance_punches')) {
        $res = $conn->query(
            "SELECT id FROM attendance_punches
             WHERE user_id = " . (int) $userId . "
               AND attendance_date = '" . $conn->real_escape_string($today) . "'
               AND status = 'active'
               AND check_in IS NOT NULL AND check_in <> ''
               AND (check_out IS NULL OR check_out = '')
             LIMIT 1"
        );
        return ($res && $res->fetch_assoc()) ? 1 : 0;
    }
    $row = apiTodayAttendanceRow($userId);
    if (!$row) {
        return 0;
    }
    $out = trim((string) ($row['check_out'] ?? ''));
    return $out === '' ? 1 : 0;
}

function apiCreateToken($userId, $apiRole, $deviceDetails = '', $deviceToken = '')
{
    $conn = getDBConnection();
    apiEnsureTokenTable($conn);
    $userId = (int) $userId;
    $apiRole = apiNormalizeLoginRole($apiRole);
    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', time() + (60 * 60 * 24 * 30));
    $deviceDetails = function_exists('mb_substr')
        ? mb_substr(trim((string) $deviceDetails), 0, 2000)
        : substr(trim((string) $deviceDetails), 0, 2000);
    $deviceToken = function_exists('mb_substr')
        ? mb_substr(trim((string) $deviceToken), 0, 512)
        : substr(trim((string) $deviceToken), 0, 512);

    $apiRoleEsc = $conn->real_escape_string($apiRole);
    $tokenEsc = $conn->real_escape_string($token);
    $deviceDetailsEsc = $conn->real_escape_string($deviceDetails);
    $deviceTokenEsc = $conn->real_escape_string($deviceToken);
    $expiresAtEsc = $conn->real_escape_string($expiresAt);
    $conn->query(
        "DELETE FROM api_tokens WHERE user_id = " . (int) $userId . " AND api_role = '{$apiRoleEsc}'"
    );

    $ok = $conn->query(
        "INSERT INTO api_tokens (user_id, token, api_role, device_details, device_token, expires_at)
         VALUES (" . (int) $userId . ", '{$tokenEsc}', '{$apiRoleEsc}', '{$deviceDetailsEsc}', '{$deviceTokenEsc}', '{$expiresAtEsc}')"
    );
    $err = $conn->error;
    if (!$ok) {
        return ['ok' => false, 'token' => '', 'expires_at' => '', 'error' => $err];
    }
    return ['ok' => true, 'token' => $token, 'expires_at' => $expiresAt, 'error' => ''];
}

function apiRevokeToken($token)
{
    $token = trim((string) $token);
    if ($token === '') {
        return false;
    }
    $conn = getDBConnection();
    apiEnsureTokenTable($conn);
    $tokenEsc = $conn->real_escape_string($token);
    $ok = $conn->query("DELETE FROM api_tokens WHERE token = '{$tokenEsc}'");
    $n = (int) $conn->affected_rows;
    return $ok && $n > 0;
}

function apiGetBearerToken()
{
    $header = '';
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (!empty($_SERVER['HTTP_X_API_TOKEN'])) {
        return trim((string) $_SERVER['HTTP_X_API_TOKEN']);
    }

    if ($header === '' && (function_exists('getallheaders') || function_exists('apache_request_headers'))) {
        $hdrs = function_exists('getallheaders') ? getallheaders() : apache_request_headers();
        if (is_array($hdrs)) {
            foreach ($hdrs as $k => $v) {
                $lk = strtolower(trim((string) $k));
                if ($lk === 'authorization' && trim((string) $v) !== '') {
                    $header = (string) $v;
                    break;
                }
                if ($lk === 'x-api-token' && trim((string) $v) !== '') {
                    return trim((string) $v);
                }
            }
        }
    }

    if (preg_match('/Bearer\s+(\S+)/i', $header, $m)) {
        return trim($m[1]);
    }
    $input = apiReadInput();
    $t = apiParam($input, 'token', '');
    return is_string($t) ? trim($t) : '';
}

function apiGetRequestRole()
{
    $raw = '';
    if (!empty($_SERVER['HTTP_ROLE'])) {
        $raw = (string) $_SERVER['HTTP_ROLE'];
    } elseif (!empty($_SERVER['HTTP_X_ROLE'])) {
        $raw = (string) $_SERVER['HTTP_X_ROLE'];
    } elseif (!empty($_SERVER['HTTP_X_USER_ROLE'])) {
        $raw = (string) $_SERVER['HTTP_X_USER_ROLE'];
    } elseif (function_exists('getallheaders') || function_exists('apache_request_headers')) {
        $hdrs = function_exists('getallheaders') ? getallheaders() : apache_request_headers();
        if (is_array($hdrs)) {
            foreach ($hdrs as $k => $v) {
                $lk = strtolower(trim((string) $k));
                if (in_array($lk, ['role', 'x-role', 'x-user-role'], true) && trim((string) $v) !== '') {
                    $raw = (string) $v;
                    break;
                }
            }
        }
    }
    $raw = trim($raw);
    return $raw !== '' ? apiNormalizeLoginRole($raw) : '';
}

/** Validate API token, apply optional Role header scoping, and return user row. */
function apiAuthUser($required = true)
{
    $token = apiGetBearerToken();
    if ($token === '') {
        if ($required) {
            apiJson(false, 'Unauthorized. Token required.', null, 401);
        }
        return null;
    }
    $conn = getDBConnection();
    apiEnsureTokenTable($conn);
    $tokenEsc = $conn->real_escape_string($token);
    $authRes = $conn->query(
        "SELECT t.id AS token_id, t.token, t.api_role, t.expires_at,
                u.id, u.username, u.full_name, u.employee_code, u.department_id, u.designation_id,
                u.role_id, u.employee_id, u.status
         FROM api_tokens t
         INNER JOIN users u ON u.id = t.user_id
         WHERE t.token = '{$tokenEsc}' LIMIT 1"
    );
    $row = ($authRes && ($ar = $authRes->fetch_assoc())) ? $ar : null;

    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        if ($required) {
            apiJson(false, 'Unauthorized. Invalid token.', null, 401);
        }
        return null;
    }
    if (!empty($row['expires_at']) && strtotime($row['expires_at']) < time()) {
        if ($required) {
            apiJson(false, 'Unauthorized. Token expired.', null, 401);
        }
        return null;
    }

    // Only username ADMIN is super-admin; other users use role_permissions / app_role_permissions
    $accountIsAdmin = strtoupper(trim((string) ($row['username'] ?? ''))) === 'ADMIN';
    $accountRole = $accountIsAdmin ? 'admin' : 'sales_person';
    $hdrRole = apiGetRequestRole();
    if ($hdrRole !== '') {
        if (!in_array($hdrRole, apiLoginRoleEnum(), true)) {
            apiJson(false, 'Invalid role header. Allowed: admin, sales_person.', null, 422);
        }
        if ($hdrRole === 'admin' && !$accountIsAdmin) {
            apiJson(false, 'Access denied. Cannot use admin role on a sales_person account.', null, 403);
        }
    }
    $effectiveRole = ($hdrRole !== '' && $accountIsAdmin) ? $hdrRole : $accountRole;
    $row['_account_is_admin'] = $accountIsAdmin;
    $row['_effective_role'] = $effectiveRole;
    if (!headers_sent()) {
        header('Role: ' . $effectiveRole);
    }

    $tid = (int) $row['token_id'];
    $conn->query('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ' . $tid);

    return $row;
}

/**
 * Resolve which app_role_permissions.role_id to use for permission checks.
 * Admin account + Role: sales_person header → Sales role matrix (not full bypass).
 */
function apiResolveAppPermissionRoleId(array $authUser)
{
    $effectiveRole = (string) ($authUser['_effective_role'] ?? 'sales_person');
    $userRoleId = (int) ($authUser['role_id'] ?? 0);

    if ($effectiveRole === 'admin') {
        return 0; // Admin matrix / full access
    }

    if ($userRoleId > 0) {
        return $userRoleId;
    }

    // Admin token scoped as sales_person → use Sales Person role permissions
    require_once __DIR__ . '/includes/app_permission_helper.php';
    $conn = getDBConnection();
    $res = $conn->query(
        "SELECT id FROM roles WHERE status = 'active' AND (code = 'SALES' OR name = 'Sales Person') ORDER BY id ASC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;
    return $row ? (int) $row['id'] : 1;
}

function apiHasAppPermission(array $authUser, string $module, string $action)
{
    $effectiveRole = (string) ($authUser['_effective_role'] ?? 'sales_person');
    // True ADMIN username with effective admin role → allow all
    if ($effectiveRole === 'admin' && !empty($authUser['_account_is_admin'])) {
        return true;
    }

    $targetRoleId = apiResolveAppPermissionRoleId($authUser);
    if ($targetRoleId < 0) {
        return false;
    }
    // role_id 0 only when effective admin — already returned true above
    if ($targetRoleId === 0) {
        return true;
    }

    require_once __DIR__ . '/includes/app_permission_helper.php';
    $conn = getDBConnection();
    if (!dbTableExists($conn, 'app_role_permissions')) {
        return false;
    }
    $chk = $conn->query('SELECT COUNT(*) AS c FROM app_role_permissions WHERE role_id = ' . (int) $targetRoleId);
    $cnt = $chk ? (int) ($chk->fetch_assoc()['c'] ?? 0) : 0;
    if ($cnt === 0) {
        return false;
    }

    $matrix = getAppRolePermissionMatrix($targetRoleId);
    return isset($matrix[$module]) && !empty($matrix[$module][$action]);
}

function apiCheckAppPermission(array $authUser, string $module, string $action)
{
    if (!apiHasAppPermission($authUser, $module, $action)) {
        $moduleLabel = str_replace('_', ' ', $module);
        apiJson(false, 'You do not have ' . $action . ' permission for ' . $moduleLabel . '.', null, 403);
    }
    return true;
}

function apiLoadRoleMeta($roleId)
{
    $roleId = (int) $roleId;
    $name = '';
    $code = '';
    if ($roleId <= 0) {
        return [$name, $code];
    }
    $conn = getDBConnection();
    $roleRes = $conn->query(
        "SELECT name, code FROM roles WHERE id = " . (int) $roleId . " AND status = 'active' LIMIT 1"
    );
    $rr = ($roleRes && ($rrow = $roleRes->fetch_assoc())) ? $rrow : null;
    if ($rr) {
        $name = (string) ($rr['name'] ?? '');
        $code = strtoupper(trim((string) ($rr['code'] ?? '')));
    }
    return [$name, $code];
}

/** Bootstrap web session from API token user so isAdmin/canAccess/saveInquiry work. */
function apiBootstrapSession(array $userRow)
{
    if (!function_exists('isLoggedIn')) {
        require_once __DIR__ . '/includes/auth.php';
    }
    $uid = (int) ($userRow['id'] ?? 0);
    if ($uid <= 0) {
        return;
    }
    $_SESSION['user_id'] = $uid;
    $_SESSION['username'] = (string) ($userRow['username'] ?? '');
    $_SESSION['full_name'] = (string) ($userRow['full_name'] ?? '');
    $_SESSION['role_id'] = (int) ($userRow['role_id'] ?? 0);
    $_SESSION['employee_id'] = (int) ($userRow['employee_id'] ?? 0);
    $_SESSION['department_id'] = (int) ($userRow['department_id'] ?? 0);
    $_SESSION['designation_id'] = (int) ($userRow['designation_id'] ?? 0);

    if (function_exists('syncSessionAccessFromDb')) {
        // allow sync to run for this request
        // syncSessionAccessFromDb uses static $synced — call only if needed
    }
    if (function_exists('deriveUserType')) {
        $_SESSION['role'] = deriveUserType([
            'username'    => (string) ($userRow['username'] ?? ''),
            'role_id'     => (int) ($userRow['role_id'] ?? 0),
            'employee_id' => (int) ($userRow['employee_id'] ?? 0),
        ]);
    }

    $roleId = (int) ($userRow['role_id'] ?? 0);
    $roleName = '';
    $roleCode = '';
    $uname = strtoupper(trim((string) ($userRow['username'] ?? '')));
    if ($roleId > 0) {
        list($roleName, $roleCode) = apiLoadRoleMeta($roleId);
        if (function_exists('loadUserPermissionsIntoSession')) {
            loadUserPermissionsIntoSession($roleId, true);
        }
    } elseif ($uname === 'ADMIN') {
        $roleName = 'Admin';
        $roleCode = 'ADMIN';
        $_SESSION['permissions'] = [];
        $_SESSION['permissions_role_id'] = 0;
    } else {
        $_SESSION['permissions'] = [];
        $_SESSION['permissions_role_id'] = 0;
    }
    $_SESSION['role_name'] = $roleName;
    $_SESSION['role_code'] = $roleCode;
}

/* ==========================================================================
 * 4. Payload & Formatting Helpers
 * ========================================================================== */

/** DB users.status (1/0) → API label active|inactive */
function apiStatusLabel($status)
{
    if (is_string($status)) {
        $s = strtolower(trim($status));
        if ($s === 'active' || $s === '1' || $s === 'true' || $s === 'yes') {
            return 'active';
        }
        if ($s === 'inactive' || $s === 'deleted' || $s === '0' || $s === 'false' || $s === 'no') {
            return 'inactive';
        }
    }
    return function_exists('apiRecordStatusLabel')
        ? apiRecordStatusLabel($status)
        : (((int) $status) === 1 ? 'active' : 'inactive');
}

function apiResolveMasterName($table, $id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return '';
    }
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    if ($table === '') {
        return '';
    }
    $conn = getDBConnection();
    $mRes = $conn->query(
        "SELECT name FROM `{$table}` WHERE id = " . (int) $id . " AND status = 'active' LIMIT 1"
    );
    $row = ($mRes && ($mrow = $mRes->fetch_assoc())) ? $mrow : null;
    return trim((string) ($row['name'] ?? ''));
}

function apiUserPayload(array $user, $apiRole = '', $roleName = '', $roleCode = '')
{
    $apiRole = apiNormalizeLoginRole($apiRole);

    $empCode = '';
    if (array_key_exists('employee_code', $user)) {
        $empCode = (string) ($user['employee_code'] ?? '');
    }

    $departmentId = (int) ($user['department_id'] ?? 0);
    $designationId = (int) ($user['designation_id'] ?? 0);
    $departmentName = trim((string) ($user['department_name'] ?? ''));
    $designationName = trim((string) ($user['designation_name'] ?? ''));
    if ($departmentName === '' && $departmentId > 0) {
        $departmentName = apiResolveMasterName('master_departments', $departmentId);
    }
    if ($designationName === '' && $designationId > 0) {
        $designationName = apiResolveMasterName('master_designations', $designationId);
    }

    return [
        'id'               => (int) ($user['id'] ?? 0),
        'username'         => (string) ($user['username'] ?? ''),
        'full_name'        => (string) ($user['full_name'] ?? ''),
        'role'             => $apiRole,
        'department_id'    => $departmentId,
        'department_name'  => $departmentName,
        'designation_id'   => $designationId,
        'designation_name' => $designationName,
        'employee_id'      => (int) ($user['employee_id'] ?? 0),
        'employee_code'    => $empCode,
        // DB: 1/0  →  API: active/inactive
        'status'           => apiStatusLabel($user['status'] ?? 0),
    ];
}

/** Format TIME / HH:MM to H:i:s for login payload. */
function apiFormatWorkingTime($value, $default = '09:00:00')
{
    $default = trim((string) $default);
    if ($default === '' || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $default)) {
        $default = '09:00:00';
    }
    $value = trim((string) $value);
    if ($value === '') {
        return $default;
    }
    if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $m)) {
        $h = (int) $m[1];
        $min = (int) $m[2];
        $s = isset($m[3]) ? (int) $m[3] : 0;
        if ($h <= 23 && $min <= 59 && $s <= 59) {
            return sprintf('%02d:%02d:%02d', $h, $min, $s);
        }
    }
    return $default;
}

/**
 * Login response data (Ocean demo / mobile app shape).
 * IDs and config values are strings; token lives inside data.
 */
function apiLoginDataPayload(array $user, $apiRole, $roleName, $token, array $input = [])
{
    $apiRole = apiNormalizeLoginRole($apiRole);
    $uid = (int) ($user['id'] ?? 0);
    $roleId = (int) ($user['role_id'] ?? 0);
    $designationId = (int) ($user['designation_id'] ?? 0);
    $countryId = (int) ($user['country_id'] ?? 0);
    $stateId = (int) ($user['state_id'] ?? 0);
    $cityId = (int) ($user['city_id'] ?? 0);
    $areaId = (int) ($user['area_id'] ?? 0);

    $designationName = trim((string) ($user['designation_name'] ?? ''));
    if ($designationName === '' && $designationId > 0) {
        $designationName = apiResolveMasterName('master_designations', $designationId);
    }
    $countryName = trim((string) ($user['country_name'] ?? ''));
    $stateName = trim((string) ($user['state_name'] ?? ''));
    $cityName = trim((string) ($user['city_name'] ?? ''));
    $areaName = trim((string) ($user['area_name'] ?? ''));
    if ($countryName === '' && $countryId > 0) {
        $countryName = apiResolveMasterName('master_countries', $countryId);
    }
    if ($stateName === '' && $stateId > 0) {
        $stateName = apiResolveMasterName('master_states', $stateId);
    }
    if ($cityName === '' && $cityId > 0) {
        $cityName = apiResolveMasterName('master_cities', $cityId);
    }
    if ($areaName === '' && $areaId > 0) {
        $areaName = apiResolveMasterName('master_areas', $areaId);
    }

    $teamRoleName = trim((string) $roleName);
    if ($teamRoleName === '' && $roleId > 0) {
        list($teamRoleName, ) = apiLoadRoleMeta($roleId);
    }

    $appVersion = (string) apiParam($input, 'app_version', apiParam($input, 'version', ''));

    return [
        'id'                                   => (string) $uid,
        'company_id'                           => '1',
        'parent_type_id'                       => '0',
        'name'                                 => (string) ($user['full_name'] ?? ''),
        'email'                                => (string) ($user['email'] ?? ''),
        'mobile_no'                            => (string) ($user['phone'] ?? ''),
        'employee_code'                        => (string) ($user['employee_code'] ?? ''),
        'username'                             => (string) ($user['username'] ?? ''),
        'profile_image_url'                    => trim((string) ($user['profile_image'] ?? '')) !== ''
            ? app_full_url(ltrim(trim((string) $user['profile_image']), '/'))
            : '',
        'per_minutes_request_current_location' => '5',
        'request_current_location_in_meters'   => '500',
        'min_working_start_time'               => apiFormatWorkingTime($user['min_working_start_time'] ?? null, '09:00:00'),
        'max_working_start_time'               => apiFormatWorkingTime($user['max_working_start_time'] ?? null, '21:00:00'),
        'working_end_time'                     => apiFormatWorkingTime($user['working_end_time'] ?? null, '19:00:00'),
        'second_half_time'                     => '13:00:00',
        'address'                              => (string) ($user['address'] ?? ''),
        'country_id'                           => (string) $countryId,
        'state_id'                             => (string) $stateId,
        'city_id'                              => (string) $cityId,
        'area_id'                              => (string) $areaId,
        'country_name'                         => $countryName,
        'state_name'                           => $stateName,
        'city_name'                            => $cityName,
        'area_name'                            => $areaName,
        'birth_date'                           => '',
        'designation_id'                       => (string) $designationId,
        'designation_name'                     => $designationName,
        'team_role_id'                         => (string) $roleId,
        'team_role_name'                       => $teamRoleName,
        'app_version'                          => $appVersion,
        'status'                               => apiStatusLabel($user['status'] ?? 0),
        'gemini_api_key'                       => '',
        'is_punch'                             => (string) apiUserIsPunchedIn($uid),
        'punch_in_time'                        => apiTodayPunchInTime($uid),
        'token'                                => (string) $token,
        // RSmith helpers (app Role header / permission mapping)
        'role'                                 => $apiRole,
    ];
}

/**
 * Normalize product lines from JSON for saveInquiryProducts().
 * Accepts either product_id[] + qty[] + line_requirements[]
 * or products: [{ product_id, qty, requirements }].
 */
function apiNormalizeInquiryInput(array $input)
{
    if ((!array_key_exists('id', $input) || $input['id'] === '' || $input['id'] === null || (int) $input['id'] <= 0)
        && isset($input['edit_id']) && $input['edit_id'] !== '' && (int) $input['edit_id'] > 0) {
        $input['id'] = $input['edit_id'];
    }
    if ((!isset($input['phone']) || trim((string) $input['phone']) === '') && isset($input['mobile_no'])) {
        $input['phone'] = $input['mobile_no'];
    }
    if ((!isset($input['phone']) || trim((string) $input['phone']) === '') && isset($input['mobileNo'])) {
        $input['phone'] = $input['mobileNo'];
    }
    if ((!isset($input['whatsapp']) || trim((string) $input['whatsapp']) === '') && isset($input['whatsapp_no'])) {
        $input['whatsapp'] = $input['whatsapp_no'];
    }
    if ((!isset($input['whatsapp']) || trim((string) $input['whatsapp']) === '') && isset($input['whatsappNo'])) {
        $input['whatsapp'] = $input['whatsappNo'];
    }
    if (!array_key_exists('follow_up_status_id', $input) && array_key_exists('followup_status_id', $input)) {
        $input['follow_up_status_id'] = $input['followup_status_id'];
    }
    if (!array_key_exists('inquiry_source_id', $input) && array_key_exists('source_of_inquiry_id', $input)) {
        $input['inquiry_source_id'] = $input['source_of_inquiry_id'];
    }
    if (!array_key_exists('assign_to', $input) && array_key_exists('inquiry_assigned_to', $input)) {
        $input['assign_to'] = $input['inquiry_assigned_to'];
    }
    if (!array_key_exists('created_by', $input) && array_key_exists('inquiry_created_by', $input)) {
        $input['created_by'] = $input['inquiry_created_by'];
    }
    if ((!isset($input['follow_up_date']) || trim((string) $input['follow_up_date']) === '') && isset($input['followup_date'])) {
        $input['follow_up_date'] = $input['followup_date'];
    }
    if (!array_key_exists('follow_up_details', $input) && array_key_exists('followup_details', $input)) {
        $input['follow_up_details'] = $input['followup_details'];
    }
    if (isset($input['products']) && is_string($input['products'])) {
        $decodedProducts = json_decode($input['products'], true);
        if (is_array($decodedProducts)) {
            $input['products'] = $decodedProducts;
        }
    }
    if (isset($input['products']) && is_array($input['products'])) {
        $pids = [];
        $qtys = [];
        $reqs = [];
        foreach ($input['products'] as $p) {
            if (!is_array($p)) {
                continue;
            }
            $pids[] = (int) ($p['product_id'] ?? 0);
            $qtys[] = $p['qty'] ?? 1;
            $reqs[] = (string) ($p['requirements'] ?? ($p['line_requirements'] ?? ''));
        }
        $input['product_id'] = $pids;
        $input['qty'] = $qtys;
        $input['line_requirements'] = $reqs;
    }
    return $input;
}

function apiInquiryIdOut($value)
{
    $id = (int) $value;
    return $id > 0 ? (string) $id : '';
}

function apiInquiryPayload($inquiryId)
{
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0 || !function_exists('getInquiryRow')) {
        return null;
    }
    $row = getInquiryRow($inquiryId);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return null;
    }
    $fuDate = trim((string) ($row['follow_up_date'] ?? ''));
    if (strlen($fuDate) >= 10) {
        $fuDate = substr($fuDate, 0, 10);
    }
    $fuDetails = function_exists('inquiryLatestFollowUpDetails')
        ? inquiryLatestFollowUpDetails($inquiryId)
        : '';
    $platform = function_exists('normalizeApiPlatform')
        ? normalizeApiPlatform($row['platform'] ?? 'web')
        : (string) ($row['platform'] ?? 'web');

    return [
        'edit_id'              => (string) $inquiryId,
        'id'                   => (string) $inquiryId,
        'inquiry_no'           => (string) ($row['inquiry_no'] ?? ''),
        'inquiry_date'         => (string) ($row['inquiry_date'] ?? ''),
        'customer_name'        => (string) ($row['customer_name'] ?? ''),
        'contact_person_name'  => (string) ($row['contact_person_name'] ?? ''),
        'mobile_no'            => (string) ($row['phone'] ?? ''),
        'whatsapp_no'          => (string) ($row['whatsapp'] ?? ''),
        'email'                => (string) ($row['email'] ?? ''),
        'website'              => (string) ($row['website'] ?? ''),
        'inquiry_status_id'    => apiInquiryIdOut($row['inquiry_status_id'] ?? 0),
        'followup_status_id'   => apiInquiryIdOut($row['follow_up_status_id'] ?? 0),
        'source_of_inquiry_id' => apiInquiryIdOut($row['inquiry_source_id'] ?? 0),
        'address'              => (string) ($row['address'] ?? ''),
        'country_id'           => apiInquiryIdOut($row['country_id'] ?? 0),
        'state_id'             => apiInquiryIdOut($row['state_id'] ?? 0),
        'city_id'              => apiInquiryIdOut($row['city_id'] ?? 0),
        'area_id'              => apiInquiryIdOut($row['area_id'] ?? 0),
        'inquiry_created_by'   => apiInquiryIdOut($row['created_by'] ?? 0),
        'inquiry_assigned_to'  => apiInquiryIdOut($row['assign_to'] ?? 0),
        'requirement_details'  => (string) ($row['requirement_details'] ?? ''),
        'followup_date'        => $fuDate,
        'followup_details'     => $fuDetails,
        'platform'             => $platform,
    ];
}

/* ==========================================================================
 * 5. Endpoint Handlers
 * ========================================================================== */

/** GET /api — API index & available endpoints. */
function apiHandleIndex()
{
    apiJson(true, 'Ocean CRM API', [
        'endpoints' => [
            'login'                    => app_url('api/login'),
            'logout'                   => app_url('api/logout'),
            'inquiry_add_edit'         => app_url('api/inquiry/add_edit'),
            'inquiry_update_status'    => app_url('api/inquiry/update-status'),
            'inquiry_list'             => app_url('api/inquiry/list'),
            'inquiry_status_list'      => app_url('api/inquiry_status/list'),
            'follow_up_status_list'    => app_url('api/follow_up_status/list'),
            'source_of_inquiry_list'   => app_url('api/source_of_inquiry/list'),
            'product_category_list'    => app_url('api/product_category/list'),
            'product_subcategory_list' => app_url('api/product_subcategory/list'),
            'product_list'             => app_url('api/product/list'),
            'permissions'              => app_url('api/permissions'),
            'app_configuration'        => app_url('api/app-configuration'),
            'leave_list'               => app_url('api/leave/list'),
            'expense_list'             => app_url('api/expense/list'),
            'customer_list'            => app_url('api/customer/list'),
            'visit_list'               => app_url('api/visit/list'),
            'v2_sales_order_list'      => app_url('api/v2/sales-order/list'),
            'v2_quotation_list'        => app_url('api/v2/quotation/list'),
        ],
        'docs' => 'API.txt | RSmith_Mobile_API.postman_collection.json',
    ]);
}

/** GET|POST /api/app-configuration — Public pre-login app config. */
function apiHandleAppConfiguration(array $input)
{
    require_once __DIR__ . '/includes/app_config_helper.php';
    $clientVersion = (string) apiParam($input, 'app_version', apiParam($input, 'version', ''));
    $cfg = getAppConfiguration($clientVersion);
    apiJson(true, 'App configuration retrieved successfully.', $cfg);
}

/** POST /api/login — Username/password + optional device_* → demo-shaped data + token. */
function apiHandleLogin(array $input)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJson(false, 'Method not allowed. Use POST.', null, 405);
    }

    $usernameRaw = trim((string) apiParam($input, 'username', ''));
    $password = (string) apiParam($input, 'password', '');
    // Usernames are stored lowercase — normalize for BINARY match
    $username = function_exists('mb_strtolower')
        ? mb_strtolower($usernameRaw, 'UTF-8')
        : strtolower($usernameRaw);
    $deviceDetails = apiCollectDeviceDetails($input);
    $deviceToken = (string) apiParam($input, 'device_token', '');

    if ($username === '' || $password === '') {
        apiJson(false, 'username and password are required.', [
            'required' => ['username', 'password'],
        ], 422);
    }

    ensureRoleTables();
    $conn = getDBConnection();
    syncDatabase($conn, false);
    $usernameEsc = $conn->real_escape_string($username);
    $loginUserCols = dbTableColumns($conn, 'users');
    $hasWorkingCols = in_array('min_working_start_time', $loginUserCols, true);
    $workingSelect = $hasWorkingCols
        ? 'u.min_working_start_time, u.max_working_start_time, u.working_end_time,'
        : "'09:00:00' AS min_working_start_time, '21:00:00' AS max_working_start_time, '19:00:00' AS working_end_time,";
    $photoSelect = in_array('profile_image', $loginUserCols, true) ? 'u.profile_image,' : 'NULL AS profile_image,';
    $loginRes = $conn->query(
        "SELECT u.id, u.username, u.password, u.full_name, u.employee_code, u.email, u.phone, u.address,
                u.department_id, u.designation_id, u.role_id, u.employee_id, u.status,
                u.country_id, u.state_id, u.city_id, u.area_id,
                {$workingSelect}
                {$photoSelect}
                d.name AS department_name, ds.name AS designation_name,
                c.name AS country_name, s.name AS state_name, ci.name AS city_name, a.name AS area_name
         FROM users u
         LEFT JOIN master_departments d ON d.id = u.department_id AND d.status = 'active'
         LEFT JOIN master_designations ds ON ds.id = u.designation_id AND ds.status = 'active'
         LEFT JOIN master_countries c ON c.id = u.country_id AND c.status = 'active'
         LEFT JOIN master_states s ON s.id = u.state_id AND s.status = 'active'
         LEFT JOIN master_cities ci ON ci.id = u.city_id AND ci.status = 'active'
         LEFT JOIN master_areas a ON a.id = u.area_id AND a.status = 'active'
         WHERE LOWER(u.username) = '{$usernameEsc}' AND u.status = 'active'
         LIMIT 1"
    );
    $user = ($loginRes && ($urow = $loginRes->fetch_assoc())) ? $urow : null;

    if (!$user || !password_verify($password, (string) ($user['password'] ?? ''))) {
        apiJson(false, 'Invalid username or password.', null, 401);
    }

    list($roleName, $roleCode) = apiLoadRoleMeta((int) ($user['role_id'] ?? 0));
    $role = apiMapUserToLoginRole($user, $roleName, $roleCode);

    // Store device_* on users table (latest device used for login)
    apiSaveUserDeviceFields((int) $user['id'], $input);

    $tok = apiCreateToken((int) $user['id'], $role, $deviceDetails, $deviceToken);
    if (empty($tok['ok'])) {
        apiJson(false, 'Login OK but failed to create token.', [
            'error' => (string) ($tok['error'] ?? ''),
        ], 500);
    }

    if (!headers_sent()) {
        header('Role: ' . $role);
    }
    apiJson(
        true,
        'You are login successfully.',
        apiLoginDataPayload($user, $role, $roleName, (string) ($tok['token'] ?? ''), $input)
    );
}

/** GET|POST /api/logout — Revoke active Bearer token. */
function apiHandleLogout()
{
    $token = apiGetBearerToken();
    if ($token === '') {
        apiJson(false, 'token is required.', [
            'headers' => ['Authorization: Bearer <token>', 'X-Api-Token: <token>'],
            'body'    => ['token' => '<token>'],
        ], 422);
    }
    if (!apiRevokeToken($token)) {
        apiJson(false, 'Token not found or already logged out.', null, 404);
    }
    apiJson(true, 'Logout successful.', null);
}

/** GET|POST /api/permissions — Role-wise mobile app rights. */
function apiHandlePermissions(array $input)
{
    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);

    require_once __DIR__ . '/includes/app_permission_helper.php';
    $requestedRoleId = array_key_exists('role_id', $input) && $input['role_id'] !== '' && $input['role_id'] !== null
        ? (int) $input['role_id']
        : null;
    $payload = appApiPermissionsPayload($authUser, $requestedRoleId);
    apiJson(true, 'Permissions fetched successfully.', $payload);
}

/** GET|POST /api/product_category/list, /api/product_subcategory/list & /api/product/list */
function apiHandleProductList($mode, array $input)
{
    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);

    if ($mode === 'subcategory') {
        apiCheckAppPermission($authUser, 'product_subcategory', 'view');
    } elseif ($mode === 'product') {
        if (
            !apiHasAppPermission($authUser, 'product_category', 'view')
            && !apiHasAppPermission($authUser, 'product_subcategory', 'view')
        ) {
            apiCheckAppPermission($authUser, 'product_category', 'view');
        }
    } else {
        apiCheckAppPermission($authUser, 'product_category', 'view');
    }

    require_once __DIR__ . '/includes/product_api_helper.php';
    if (function_exists('ensureMasterTables')) {
        require_once __DIR__ . '/includes/master_helper.php';
        ensureMasterTables();
    }

    if ($mode === 'product') {
        $result = productApiList($input);
        apiJson(
            true,
            'Product list fetched successfully.',
            ($result['pagination'] ?? []) + ['items' => $result['items'] ?? []]
        );
    }
    if ($mode === 'subcategory') {
        $rawPath = strtolower(trim(str_replace('\\', '/', (string) ($_GET['action'] ?? '')), '/'));
        if ($rawPath === 'product/sub-category/list') {
            unset($input['page'], $input['per_page'], $input['limit']);
            $result = productApiSubcategoryList($input);
            $items = [];
            foreach ($result['items'] ?? [] as $item) {
                $items[] = [
                    'id'                    => (string) ($item['id'] ?? ''),
                    'name'                  => (string) ($item['name'] ?? ''),
                    'product_category_id'   => (string) ($item['product_category_id'] ?? ''),
                    'product_category_name' => (string) ($item['product_category_name'] ?? ''),
                ];
            }
            apiJson(true, 'Product Sub Category List.', $items);
        }
        $result = productApiSubcategoryList($input);
        apiJson(
            true,
            'Product Sub Category list fetched successfully.',
            ($result['pagination'] ?? []) + ['items' => $result['items'] ?? []]
        );
    }
    $rawPath = strtolower(trim(str_replace('\\', '/', (string) ($_GET['action'] ?? '')), '/'));
    if ($rawPath === 'product/category/list') {
        unset($input['page'], $input['per_page'], $input['limit']);
        $result = productApiCategoryList($input);
        apiJson(true, 'Product category list fetched successfully.', $result['items'] ?? []);
    }
    $result = productApiCategoryList($input);
    apiJson(
        true,
        'Product category list fetched successfully.',
        ($result['pagination'] ?? []) + ['items' => $result['items'] ?? []]
    );
}

/** GET|POST /api/(inquiry_status|follow_up_status|source_of_inquiry)/list */
function apiHandleInquiryMasterList(array $routeCfg, array $input)
{
    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);
    apiCheckAppPermission($authUser, 'inquiry', 'view');

    require_once __DIR__ . '/includes/inquiry_helper.php';
    ensureInquiryTables();

    $input['_api_role'] = (string) ($authUser['_effective_role'] ?? 'sales_person');
    // Mobile master lists: only active rows
    $input['status'] = 'active';
    $input['record_status'] = 'active';
    $result = inquiryApiMasterList($routeCfg['type'], $input);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Failed to fetch list.'), null, (int) ($result['http'] ?? 400));
    }
    apiJson(true, $routeCfg['msg'], $result['items'] ?? []);
}

/** GET|POST /api/inquiry/list — Paginated inquiries (Ocean-style data + optional extraData). */
function apiHandleInquiryList(array $input)
{
    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);
    apiCheckAppPermission($authUser, 'inquiry', 'view');

    require_once __DIR__ . '/includes/inquiry_helper.php';
    ensureInquiryTables();

    $input['_api_role'] = (string) ($authUser['_effective_role'] ?? 'sales_person');
    $result = inquiryApiList($input);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'List failed.'), null, (int) ($result['http'] ?? 403));
    }

    $pag = is_array($result['pagination'] ?? null) ? $result['pagination'] : [];
    $total = (int) ($pag['total_records'] ?? 0);
    $perPage = (int) ($pag['per_page'] ?? 10);
    $currentPage = (int) ($pag['current_page'] ?? 1);
    $totalPage = (int) ($pag['total_pages'] ?? 0);

    $data = [
        'total'       => (string) $total,
        'perPage'     => (string) $perPage,
        'currentPage' => (string) $currentPage,
        'totalPage'   => (string) $totalPage,
        'items'       => $result['items'] ?? [],
    ];

    $extraData = [];
    if (empty($result['skip_followup_count'])) {
        $extraData['total_followup'] = (string) ((int) ($result['total_followup'] ?? 0));
    }
    if (!empty($result['want_inquiry_status'])) {
        $extraData['get_inquiry_status'] = $result['get_inquiry_status'] ?? [];
    }

    apiJson(
        true,
        'Your Inquiry List.',
        $data,
        200,
        $extraData !== [] ? ['extraData' => $extraData] : []
    );
}

/** POST /api/inquiry/add_edit — Create or update inquiry + optional attachment. */
function apiHandleInquiryAddEdit(array $input)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJson(false, 'Method not allowed. Use POST.', null, 405);
    }

    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);

    require_once __DIR__ . '/includes/inquiry_helper.php';
    ensureInquiryTables();

    $input = apiNormalizeInquiryInput($input);

    // ADD  : id null/empty/0  AND  (inquiry_no blank OR new number)
    // EDIT : id + inquiry_no both required together, must match same row
    $rawId = array_key_exists('id', $input) ? $input['id'] : null;

    $isEdit = ($rawId !== null && $rawId !== '' && $rawId !== false && (int) $rawId > 0);
    apiCheckAppPermission($authUser, 'inquiry', $isEdit ? 'update' : 'add');
    if ($rawId === null || $rawId === '' || $rawId === false) {
        $id = 0;
    } else {
        $id = (int) $rawId;
        if ($id < 0) {
            $id = 0;
        }
    }
    $inquiryNoIn = trim((string) ($input['inquiry_no'] ?? ''));
    if ($id > 0 && $inquiryNoIn === '') {
        $byId = getInquiryRow($id);
        if ($byId && dbIsStatusActive($byId['status'] ?? 0)) {
            $inquiryNoIn = trim((string) ($byId['inquiry_no'] ?? ''));
            $input['inquiry_no'] = $inquiryNoIn;
        }
    }
    $existing = null;
    $hasId = $id > 0;
    $hasNo = $inquiryNoIn !== '';

    // Edit requires both together — if only one is provided, return error
    if ($hasId xor $hasNo) {
        apiJson(false, 'For editing, both id and inquiry_no are required together. For adding, leave both empty or null.', [
            'id'         => $hasId ? $id : null,
            'inquiry_no' => $hasNo ? $inquiryNoIn : null,
            'hint'       => [
                'add'  => ['id' => null, 'inquiry_no' => ''],
                'edit' => ['id' => 15, 'inquiry_no' => 'INQ-00015'],
            ],
        ], 422);
    }

    if ($hasId && $hasNo) {
        $existing = getInquiryRow($id);
        if (!$existing || !dbIsStatusActive($existing['status'] ?? 0)) {
            apiJson(false, 'Inquiry not found for given id.', [
                'id'         => $id,
                'inquiry_no' => $inquiryNoIn,
            ], 404);
        }
        $existingNo = trim((string) ($existing['inquiry_no'] ?? ''));
        if (strcasecmp($existingNo, $inquiryNoIn) !== 0) {
            apiJson(false, 'The provided id and inquiry_no do not match the same inquiry.', [
                'id'                  => $id,
                'inquiry_no'          => $inquiryNoIn,
                'expected_inquiry_no' => $existingNo,
            ], 422);
        }
    }

    $isEdit = $hasId && $hasNo && $existing !== null;
    $input['id'] = $id;
    if ($hasNo) {
        $input['inquiry_no'] = $inquiryNoIn;
    }
    $userId = (int) ($authUser['id'] ?? 0);
    if ($userId <= 0) {
        apiJson(false, 'Unauthorized. Invalid user on token.', null, 401);
    }

    $isApiAdmin = (($authUser['_effective_role'] ?? '') === 'admin');
    if ($isEdit) {
        if (!canAccess('inquiry', 'edit')) {
            apiJson(false, 'Access denied. inquiry/edit permission required.', null, 403);
        }
        $canEditOwnOrAssigned = $isApiAdmin
            || (int) ($existing['created_by'] ?? 0) === $userId
            || (int) ($existing['assign_to'] ?? 0) === $userId;
        if (!$canEditOwnOrAssigned) {
            apiJson(false, 'Access denied for this inquiry.', null, 403);
        }
        // Sales/app user cannot change created_by on update — only updated_by = login user
        if (!$isApiAdmin) {
            unset($input['created_by']);
        }
    } else {
        if (!canAccess('inquiry', 'add')) {
            apiJson(false, 'Access denied. inquiry/add permission required.', null, 403);
        }
        // App/API add → created_by hamesha login user (token) no id
        $input['created_by'] = $userId;
    }

    $trackLat = trim((string) ($input['tracking_latitude'] ?? ($input['latitude'] ?? '')));
    $trackLng = trim((string) ($input['tracking_longitude'] ?? ($input['longitude'] ?? '')));
    $trackAddress = trim((string) ($input['tracking_address'] ?? ''));
    if (!$isEdit) {
        if ($trackLat === '' || $trackLng === '') {
            apiJson(false, 'tracking_latitude and tracking_longitude are required.', null, 422);
        }
        if (!is_numeric($trackLat) || !is_numeric($trackLng)
            || abs((float) $trackLat) > 90 || abs((float) $trackLng) > 180) {
            apiJson(false, 'tracking_latitude and tracking_longitude must be valid coordinates.', null, 422);
        }
    }

    $attRes = inquiryPrepareAttachmentUpload(
        $input,
        $_FILES['attachment'] ?? null,
        $isEdit ? $existing : null
    );
    if (empty($attRes['ok'])) {
        apiJson(false, (string) ($attRes['error'] ?? 'Invalid attachment.'), null, 422);
    }
    if (!empty($attRes['has_change'])) {
        $input['attachment'] = (string) ($attRes['value'] ?? '');
    } else {
        unset($input['attachment']);
    }

    $result = saveInquiry($input, $id, $userId);
    if (empty($result['ok'])) {
        if (!empty($attRes['new_file'])) {
            inquiryDeleteAttachmentFile($attRes['new_file']);
        }
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 422);
    }
    if (!empty($attRes['old_file'])) {
        inquiryDeleteAttachmentFile($attRes['old_file']);
    }

    $savedId = (int) ($result['id'] ?? $id);
    if ($savedId > 0 && array_key_exists('follow_up_details', $input) && function_exists('saveInquiryLatestFollowUpDetails')) {
        saveInquiryLatestFollowUpDetails($savedId, (string) $input['follow_up_details'], $userId);
    }
    if ($savedId > 0 && isset($input['platform']) && trim((string) $input['platform']) !== '') {
        $plat = normalizeApiPlatform($input['platform']);
        $conn = getDBConnection();
        $conn->query(
            "UPDATE inquiries SET platform = '" . $conn->real_escape_string($plat) . "' WHERE id = " . $savedId
        );
    }
    if (!$isEdit) {
        require_once __DIR__ . '/includes/api_mobile_extra.php';
        apiMobileLogUserTracking($userId, 15, $trackLat, $trackLng, $trackAddress, $input['current_datetime'] ?? '');
    }

    $payload = apiInquiryPayload($savedId);
    if (!is_array($payload)) {
        $payload = ['id' => $savedId];
    }
    apiJson(
        true,
        $isEdit ? 'Inquiry updated.' : 'Inquiry added.',
        $payload,
        200
    );
}

/** POST /api/inquiry/delete — Soft-delete an inquiry. */
function apiHandleInquiryDelete(array $input)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJson(false, 'Method not allowed. Use POST.', null, 405);
    }

    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);
    apiCheckAppPermission($authUser, 'inquiry', 'delete');

    require_once __DIR__ . '/includes/inquiry_helper.php';
    ensureInquiryTables();

    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'Inquiry id is required.', null, 422);
    }

    $existing = getInquiryRow($id);
    if (!$existing || !dbIsStatusActive($existing['status'] ?? 0)) {
        apiJson(false, 'Inquiry not found.', null, 404);
    }

    if (!softDeleteInquiry($id)) {
        apiJson(false, 'Failed to delete inquiry.', null, 500);
    }

    apiJson(true, 'Inquiry deleted successfully.');
}

/** POST /api/inquiry/restore — Restore a soft-deleted inquiry. */
function apiHandleInquiryRestore(array $input)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJson(false, 'Method not allowed. Use POST.', null, 405);
    }

    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);

    $effectiveRole = (string) ($authUser['_effective_role'] ?? 'sales_person');
    if ($effectiveRole !== 'admin') {
        apiJson(false, 'Only admin can restore inquiries.', null, 403);
    }

    require_once __DIR__ . '/includes/inquiry_helper.php';
    ensureInquiryTables();

    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'Inquiry id is required.', null, 422);
    }

    if (!restoreInquiry($id)) {
        apiJson(false, 'Inquiry not found or already active.', null, 404);
    }

    apiJson(true, 'Inquiry restored successfully.');
}

/** POST /api/inquiry/update-status — Change inquiry_status_id on an inquiry. */
function apiHandleInquiryUpdateStatus(array $input)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiJson(false, 'Method not allowed. Use POST.', null, 405);
    }

    $authUser = apiAuthUser(true);
    apiBootstrapSession($authUser);
    apiCheckAppPermission($authUser, 'inquiry', 'update');

    require_once __DIR__ . '/includes/inquiry_helper.php';
    ensureInquiryTables();

    $id = (int) ($input['id'] ?? ($input['inquiry_id'] ?? 0));
    $statusId = (int) ($input['inquiry_status_id'] ?? ($input['status_id'] ?? 0));
    if ($id <= 0 || $statusId <= 0) {
        apiJson(false, 'id and inquiry_status_id are required.', null, 422);
    }

    $result = updateInquiryStatusField($id, 'inquiry_status_id', $statusId);
    if (empty($result['ok'])) {
        $err = (string) ($result['error'] ?? 'Could not update status.');
        $http = 400;
        if (stripos($err, 'not found') !== false) {
            $http = 404;
        } elseif (stripos($err, 'Access denied') !== false) {
            $http = 403;
        } elseif (stripos($err, 'Invalid') !== false) {
            $http = 422;
        }
        apiJson(false, $err, null, $http);
    }

    $rows = getInquiryStatusRows();
    $statusRow = $rows[$statusId] ?? [];
    $row = getInquiryRow($id);

    apiJson(true, 'Inquiry status updated successfully.', [
        'id'                   => (string) $id,
        'inquiry_no'           => (string) ($row['inquiry_no'] ?? ''),
        'inquiry_status_id'    => (string) $statusId,
        'inquiry_status_name'  => (string) ($statusRow['name'] ?? ''),
        'inquiry_status_color' => (string) ($statusRow['color'] ?? ''),
        'inquiry_text_color'   => (string) ($statusRow['text_color'] ?? ''),
    ]);
}

/* ==========================================================================
 * 6. Central Router Dispatch
 * ========================================================================== */

$action = apiResolveAction();
$input = apiReadInput();

// Flutter-friendly aliases → existing Ocean handlers
$apiActionAliases = [
    'get_inquiry_status'       => 'inquiry_status_list',
    'update_inquiry_status'    => 'inquiry_update_status',
    'inquiry_status_update'    => 'inquiry_update_status',
    'get_followup_status'      => 'follow_up_status_list',
    'get_follow_up_status'     => 'follow_up_status_list',
    'get_source_of_inquiry'    => 'source_of_inquiry_list',
    'check_app_version'        => 'app_configuration',
    'role_permission_list'     => 'permissions',
    'app_permissions'          => 'permissions',
    'product_sub_category_list'=> 'product_subcategory_list',
    'products_list'            => 'product_list',
    'inquiry_source_list'      => 'source_of_inquiry_list',
];
if (isset($apiActionAliases[$action])) {
    $action = $apiActionAliases[$action];
}

$inquiryMasterRoutes = [
    'inquiry_status_list'     => ['type' => 'inquiry_status',    'msg' => 'Inquiry status list fetched successfully.'],
    'follow_up_status_list'   => ['type' => 'follow_up_status',  'msg' => 'Follow-up status list fetched successfully.'],
    'source_of_inquiry_list'  => ['type' => 'source_of_inquiry', 'msg' => 'Source of Inquiry list.'],
];

if (isset($inquiryMasterRoutes[$action])) {
    apiHandleInquiryMasterList($inquiryMasterRoutes[$action], $input);
}

switch ($action) {
    case '':
    case 'help':
    case 'docs':
        apiHandleIndex();
        break;

    case 'app_configuration':
        apiHandleAppConfiguration($input);
        break;

    case 'login':
        apiHandleLogin($input);
        break;

    case 'logout':
        apiHandleLogout();
        break;

    case 'permissions':
        apiHandlePermissions($input);
        break;

    case 'product_category_list':
        apiHandleProductList('category', $input);
        break;

    case 'product_subcategory_list':
        apiHandleProductList('subcategory', $input);
        break;

    case 'product_list':
        apiHandleProductList('product', $input);
        break;

    case 'inquiry_list':
        apiHandleInquiryList($input);
        break;

    case 'inquiry_add_edit':
        apiHandleInquiryAddEdit($input);
        break;

    case 'inquiry_update_status':
        apiHandleInquiryUpdateStatus($input);
        break;

    case 'inquiry_delete':
        apiHandleInquiryDelete($input);
        break;

    case 'inquiry_restore':
        apiHandleInquiryRestore($input);
        break;

    default:
        require_once __DIR__ . '/includes/api_mobile_extra.php';
        if (!apiMobileDispatch($action, $input)) {
            apiJson(false, 'Unknown action. See API.txt for endpoints.', [
                'action' => $action,
                'docs'   => 'API.txt',
            ], 404);
        }
}
