<?php
/**
 * Authentication Helper Functions
 * Admin, HR, and Employee portal logins.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('navResolveBack')) {
    require_once __DIR__ . '/nav_helper.php';
}

/**
 * Check if user is logged in
 */
function isLoggedIn()
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Current logged-in user id for audit columns (created_by / updated_by / deleted_by)
 */
function currentAuditUserId()
{
    if (function_exists('auditUserId')) {
        return auditUserId();
    }
    return (int) ($_SESSION['user_id'] ?? 0);
}

/**
 * Force login - redirect if not logged in
 */
function requireLogin()
{
    if (!isLoggedIn()) {
        require_once __DIR__ . '/../config/app.php';
        header('Location: ' . app_url('index.php'));
        exit;
    }
    syncSessionAccessFromDb();
}

/**
 * Derive login type from role_id / employee_id (users.role column removed).
 * admin = username ADMIN only | hr = has role_id | employee = linked employee_id | user = no role
 */
function deriveUserType(array $user)
{
    if ((int) ($user['employee_id'] ?? 0) > 0) {
        return 'employee';
    }
    if ((int) ($user['role_id'] ?? 0) > 0) {
        return 'hr';
    }
    $uname = strtoupper(trim((string) ($user['username'] ?? '')));
    if ($uname === 'ADMIN') {
        return 'admin';
    }
    return 'user';
}

/**
 * Keep session role_id / permissions in sync with DB (avoids stale Admin access).
 */
function syncSessionAccessFromDb()
{
    static $synced = false;
    if ($synced || !isLoggedIn()) {
        return;
    }
    $synced = true;

    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        return;
    }
    if (!function_exists('getDBConnection')) {
        require_once __DIR__ . '/../config/config.php';
    }
    $conn = getDBConnection();
    $res = $conn->query(
        'SELECT id, username, role_id, employee_id, department_id, full_name, phone FROM users WHERE id = ' . (int) $uid . " AND status = 'active' LIMIT 1"
    );
    $user = ($res && ($row = $res->fetch_assoc())) ? $row : null;
    if (!$user) {
        session_unset();
        session_destroy();
        require_once __DIR__ . '/../config/app.php';
        header('Location: ' . app_url('index.php'));
        exit;
    }

    $roleId = (int) ($user['role_id'] ?? 0);
    $empId = (int) ($user['employee_id'] ?? 0);
    $_SESSION['username'] = (string) ($user['username'] ?? $_SESSION['username'] ?? '');
    $_SESSION['role_id'] = $roleId;
    $_SESSION['employee_id'] = $empId;
    $_SESSION['department_id'] = $user['department_id'] ?? null;
    $_SESSION['role'] = deriveUserType($user);
    $_SESSION['full_name'] = (string) ($user['full_name'] ?? $_SESSION['full_name'] ?? 'User');
    $_SESSION['phone'] = (string) ($user['phone'] ?? '');

    $roleName = '';
    $roleCode = '';
    $uname = strtoupper(trim((string) ($_SESSION['username'] ?? '')));
    if ($roleId > 0) {
        $rs = $conn->query(
            'SELECT name, code FROM roles WHERE id = ' . (int) $roleId . " AND status = 'active' LIMIT 1"
        );
        $rr = ($rs && ($rrow = $rs->fetch_assoc())) ? $rrow : null;
        $roleName = (string) ($rr['name'] ?? '');
        $roleCode = strtoupper(trim((string) ($rr['code'] ?? '')));
    } elseif ($uname === 'ADMIN') {
        $roleName = 'Admin';
        $roleCode = 'ADMIN';
    }
    $_SESSION['role_name'] = $roleName;
    $_SESSION['role_code'] = $roleCode;

    if ($roleId > 0) {
        if (!function_exists('loadUserPermissionsIntoSession')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        loadUserPermissionsIntoSession($roleId, true);
    } else {
        $_SESSION['permissions'] = [];
        $_SESSION['permissions_role_id'] = 0;
    }
}

/**
 * Check if current user is Admin (full module access).
 * Only the ADMIN username is super-admin. Other users must have a role_id + role_permissions.
 */
function isAdmin()
{
    if (!isLoggedIn()) {
        return false;
    }
    $uname = strtoupper(trim((string) ($_SESSION['username'] ?? '')));
    return $uname === 'ADMIN';
}

/**
 * Check if current user is HR / staff with CRM role
 */
function isHR()
{
    if (!isLoggedIn()) {
        return false;
    }
    return (int) ($_SESSION['role_id'] ?? 0) > 0 && (int) ($_SESSION['employee_id'] ?? 0) <= 0;
}

/**
 * Employee portal user (linked employee_id)
 */
function isEmployee()
{
    if (!isLoggedIn()) {
        return false;
    }
    return (int) ($_SESSION['employee_id'] ?? 0) > 0;
}

/**
 * Admin or HR (staff portal users — not employee)
 */
function isStaffUser()
{
    return isAdmin() || isHR();
}

/**
 * Any logged-in portal user (module access still gated by canAccess / requireAccess).
 */
function isPortalUser()
{
    return isLoggedIn();
}

/**
 * Force Admin role
 */
function requireAdmin()
{
    requireLogin();
    if (!isAdmin()) {
        require_once __DIR__ . '/../config/app.php';
        http_response_code(403);
        header('Location: ' . app_url('dashboard.php'));
        exit;
    }
}

/**
 * Force Admin / HR / Employee portal (module pages use requireAccess after this)
 */
function requireStaff()
{
    requireLogin();
    if (!isPortalUser()) {
        require_once __DIR__ . '/../config/app.php';
        header('Location: ' . app_url('index.php'));
        exit;
    }
}

/**
 * Get logged-in user display name
 */
function getUserName()
{
    return isset($_SESSION['full_name']) ? $_SESSION['full_name'] : 'User';
}

/**
 * Get logged-in user role label
 */
function getUserRoleLabel()
{
    $name = trim((string) ($_SESSION['role_name'] ?? ''));
    if ($name !== '') {
        return strtoupper($name);
    }
    if (isAdmin()) {
        return 'ADMINISTRATOR';
    }
    if (isEmployee()) {
        return 'EMPLOYEE';
    }
    if (isHR()) {
        return 'STAFF';
    }
    return '';
}

/**
 * Production / Production Manager role — sales orders show products only
 * (no customer details, no prices). Matched by role name or code.
 */
function isProductionRole()
{
    if (!isLoggedIn() || isAdmin()) {
        return false;
    }
    $code = strtoupper(trim((string) ($_SESSION['role_code'] ?? '')));
    if ($code === 'PRODUCTION' || $code === 'PRODUCTION_MANAGER' || $code === 'PROD_MANAGER') {
        return true;
    }
    $name = strtolower(trim((string) ($_SESSION['role_name'] ?? '')));
    if ($name === '') {
        return false;
    }
    // "Production", "Production Manager", etc.
    return (bool) preg_match('/\bproduction\b/', $name);
}

/**
 * Linked employee id for employee portal users
 */
function getSessionEmployeeId()
{
    return (int) ($_SESSION['employee_id'] ?? 0);
}

/**
 * Wrap a plain password for users.suggested_password:
 * 4 random alphanumeric chars + $plainPassword + 3 random chars (letters/digits/symbols).
 */
function generateSuggestedPassword($plainPassword)
{
    $plainPassword = (string) $plainPassword;
    if ($plainPassword === '') {
        return '';
    }
    $alphaNum = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz0123456789';
    $allChars = $alphaNum . '!@#$%&*?';
    $prefix = '';
    $maxAlpha = strlen($alphaNum) - 1;
    for ($i = 0; $i < 4; $i++) {
        $prefix .= $alphaNum[random_int(0, $maxAlpha)];
    }
    $suffix = '';
    $maxAll = strlen($allChars) - 1;
    for ($i = 0; $i < 3; $i++) {
        $suffix .= $allChars[random_int(0, $maxAll)];
    }
    $result = $prefix . $plainPassword . $suffix;
    if (strlen($result) > 50) {
        $result = substr($result, 0, 50);
    }
    return $result;
}

/**
 * Recover plain password from users.suggested_password wrapper
 * (4-char prefix + plain + 3-char suffix). Returns '' if unknown.
 */
function unwrapSuggestedPassword($wrapped)
{
    $wrapped = (string) $wrapped;
    if ($wrapped === '' || strlen($wrapped) <= 7) {
        return '';
    }
    return substr($wrapped, 4, -3);
}

/**
 * True when value looks like a bcrypt/argon password hash (must never be re-hashed).
 */
function looksLikePasswordHash($value)
{
    $value = (string) $value;
    if ($value === '') {
        return false;
    }
    if (preg_match('/^\$(2[aby]|argon2id|argon2i)\$/', $value) === 1) {
        return true;
    }
    return strlen($value) >= 60 && strpos($value, '$') === 0;
}
