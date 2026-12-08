<?php
/**
 * Login Page — Single company CRM login
 */

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/permission_helper.php';

$companyName = getCompanyName();
$companyLogo = getLoginLogo();
if ($companyLogo === '' || !is_file(__DIR__ . '/' . ltrim((string) $companyLogo, '/'))) {
    $companyLogo = 'assets/images/ocean-crm-logo.png';
}
$hasLogoFile = is_file(__DIR__ . '/' . ltrim((string) $companyLogo, '/'));

if (isLoggedIn()) {
    header('Location: ' . app_url('dashboard.php'));
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    if (function_exists('mb_strtoupper')) {
        $usernameKey = mb_strtoupper($usernameInput, 'UTF-8');
    } else {
        $usernameKey = strtoupper($usernameInput);
    }

    if ($usernameInput === '' || $password === '') {
        $error = 'Please enter username and password.';
        $username = $usernameInput;
    } else {
        ensureRoleTables();
        $conn = getDBConnection();
        $usernameEsc = $conn->real_escape_string($usernameKey);
        $result = $conn->query(
            "SELECT id, username, password, full_name, department_id, role_id, employee_id, status
             FROM users WHERE username = '{$usernameEsc}' AND status = 'active' LIMIT 1"
        );
        $user = ($result && ($urow = $result->fetch_assoc())) ? $urow : null;

        $roleName = '';
        $roleCode = '';
        if ($user && !empty($user['role_id'])) {
            $rid = (int) $user['role_id'];
            $rs = $conn->query(
                'SELECT name, code FROM roles WHERE id = ' . $rid . " AND status = 'active' LIMIT 1"
            );
            $rr = ($rs && ($rrow = $rs->fetch_assoc())) ? $rrow : null;
            $roleName = (string) ($rr['name'] ?? '');
            $roleCode = strtoupper(trim((string) ($rr['code'] ?? '')));
        }

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Invalid username or password.';
            $username = $usernameInput;
        } else {
            $userType = deriveUserType($user);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $userType;
            $_SESSION['department_id'] = $user['department_id'];
            $_SESSION['employee_id'] = !empty($user['employee_id']) ? (int) $user['employee_id'] : 0;
            $_SESSION['role_id'] = !empty($user['role_id']) ? (int) $user['role_id'] : 0;
            $_SESSION['role_name'] = $roleName !== '' ? $roleName : ($userType === 'admin' ? 'Admin' : '');
            $_SESSION['role_code'] = $roleCode !== '' ? $roleCode : ($userType === 'admin' ? 'ADMIN' : '');
            unset($_SESSION['permissions'], $_SESSION['permissions_role_id']);
            if ($_SESSION['role_id'] > 0) {
                loadUserPermissionsIntoSession($_SESSION['role_id'], true);
            } else {
                $_SESSION['permissions'] = [];
                $_SESSION['permissions_role_id'] = 0;
            }
            header('Location: ' . app_url('dashboard.php'));
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo htmlspecialchars($companyName); ?></title>
    <?php renderFaviconTags(); ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?php echo app_url('assets/fonts/manrope/manrope.css'); ?>?v=<?php echo (int) @filemtime(__DIR__ . '/assets/fonts/manrope/manrope.css'); ?>">
    <link rel="stylesheet" href="assets/css/login.css?v=<?php echo filemtime(__DIR__ . '/assets/css/login.css'); ?>">
</head>
<body class="login-page">

<div class="login-bg" aria-hidden="true">
    <div class="login-bg-glow login-bg-glow-a"></div>
    <div class="login-bg-glow login-bg-glow-b"></div>
    <div class="login-bg-glow login-bg-glow-c"></div>
    <div class="login-bg-grid"></div>
    <div class="login-bg-sweep"></div>

    <!-- Laptop -->
    <svg class="bio-wm bio-wm-2" viewBox="0 0 96 72" aria-hidden="true">
        <rect x="14" y="8" width="68" height="44" rx="4" fill="none" stroke="#e08a0a" stroke-width="3"/>
        <rect x="22" y="16" width="52" height="28" rx="2" fill="#e08a0a" opacity="0.2"/>
        <path d="M8 56 h80 l-6 8 H14 Z" fill="#e08a0a" opacity="0.55"/>
        <rect x="42" y="48" width="12" height="4" rx="1" fill="#c77708"/>
    </svg>
    <!-- Code brackets -->
    <svg class="bio-wm bio-wm-3" viewBox="0 0 64 64" aria-hidden="true">
        <path d="M22 12 L8 32 L22 52" fill="none" stroke="#e08a0a" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M42 12 L56 32 L42 52" fill="none" stroke="#c77708" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M36 14 L28 50" fill="none" stroke="#0F172A" stroke-width="4" stroke-linecap="round" opacity="0.45"/>
    </svg>

</div>

<div class="login-center">
    <div class="login-card anim-in">
        <header class="login-brand">
            <?php if ($hasLogoFile): ?>
                <div class="login-logo-wrap anim-logo">
                    <img src="<?php echo htmlspecialchars($companyLogo); ?>?v=<?php echo @filemtime(__DIR__ . '/' . $companyLogo) ?: time(); ?>"
                         alt="<?php echo htmlspecialchars($companyName); ?>"
                         class="login-logo login-logo-custom login-logo-ocean">
                </div>
            <?php else: ?>
                <div class="login-wordmark anim-wordmark">
                    <span class="wm-brand">OCEAN</span>
                    <span class="wm-fire">CRM</span>
                </div>
            <?php endif; ?>

            <span class="login-hub-badge">Secure Login</span>
            <h1 class="login-portal-title">Customer Relationship Management</h1>
            <p class="login-tagline">Ocean CRM</p>
        </header>

        <?php if ($error !== ''): ?>
            <div class="login-alert anim-shake" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="" id="loginForm" class="login-form" autocomplete="off">
            <div class="login-field">
                <label for="username">Username</label>
                <div class="login-input-wrap">
                    <i class="fa-solid fa-user"></i>
                    <input type="text" id="username" name="username" placeholder="Enter username" required
                           autocomplete="username"
                           value="<?php echo htmlspecialchars($username); ?>">
                </div>
            </div>

            <div class="login-field">
                <label for="password">Password</label>
                <div class="login-input-wrap">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" id="password" name="password" placeholder="Enter password" required
                           autocomplete="current-password">
                    <button type="button" class="login-pwd-toggle" id="loginPwdToggle"
                            title="Show password" aria-label="Show password" aria-pressed="false">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="login-btn" id="btnLogin">
                <span class="login-btn-text">
                    Sign In
                    <i class="fa-solid fa-arrow-right"></i>
                </span>
                <span class="login-btn-load" hidden>
                    <i class="fa-solid fa-circle-notch fa-spin"></i>
                    Authenticating...
                </span>
            </button>
        </form>

        <a href="<?php echo htmlspecialchars(app_url('register.php')); ?>" class="login-btn login-btn-secondary">
            <span class="login-btn-text">
                Registration
                <i class="fa-solid fa-user-plus"></i>
            </span>
        </a>

        <footer class="login-card-foot">
            <span class="foot-label">Designed &amp; Developed by</span>
            <a class="foot-brand" href="https://www.oceaninfotech.co.in/" target="_blank" rel="noopener">Ocean Infotech</a>
        </footer>
    </div>

    <p class="login-copy anim-in anim-delay-3">
        © <?php echo date('Y'); ?> <?php echo htmlspecialchars($companyName); ?> · Ocean CRM
    </p>
</div>

<script src="assets/js/login.js"></script>
</body>
</html>
