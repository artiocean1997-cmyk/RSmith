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
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['username'] = (string) $user['username'];
            $_SESSION['full_name'] = (string) $user['full_name'];
            $_SESSION['role'] = $userType;
            $_SESSION['department_id'] = $user['department_id'];
            $_SESSION['employee_id'] = !empty($user['employee_id']) ? (int) $user['employee_id'] : 0;
            $_SESSION['role_id'] = !empty($user['role_id']) ? (int) $user['role_id'] : 0;
            if ($roleName !== '') {
                $_SESSION['role_name'] = $roleName;
            } elseif ($userType === 'admin') {
                $_SESSION['role_name'] = 'Admin';
            } else {
                $_SESSION['role_name'] = '';
            }
            if ($roleCode !== '') {
                $_SESSION['role_code'] = $roleCode;
            } elseif ($userType === 'admin') {
                $_SESSION['role_code'] = 'ADMIN';
            } else {
                $_SESSION['role_code'] = '';
            }
            unset($_SESSION['permissions'], $_SESSION['permissions_role_id']);
            if ($_SESSION['role_id'] > 0) {
                loadUserPermissionsIntoSession((int) $_SESSION['role_id'], true);
            } else {
                $_SESSION['permissions'] = [];
                $_SESSION['permissions_role_id'] = 0;
            }
            if ($_SESSION['role_id'] > 0) {
                require_once __DIR__ . '/includes/department_head_helper.php';
                if (function_exists('refreshHeadedDepartmentsSession')) {
                    refreshHeadedDepartmentsSession();
                }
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
    <link rel="stylesheet" href="<?php echo app_url('assets/css/login.css'); ?>?v=<?php echo filemtime(__DIR__ . '/assets/css/login.css'); ?>">
    <?php if (function_exists('renderBrandThemeCss')) {
        renderBrandThemeCss();
    } ?>
</head>

<body class="login-page">

    <div class="login-bg" aria-hidden="true">
        <div class="login-bg-glow login-bg-glow-a"></div>
        <div class="login-bg-glow login-bg-glow-b"></div>
        <div class="login-bg-glow login-bg-glow-c"></div>
        <div class="login-bg-grid"></div>
        <div class="login-bg-sweep"></div>

        <!-- Commercial Induction Wok Range top-right -->
        <svg class="bio-wm bio-wm-1" viewBox="0 0 120 120" aria-hidden="true">
            <path d="M22 36 H98 V88 H22 Z" fill="none" stroke="var(--brand)" stroke-width="3.5" stroke-linejoin="round" />
            <path d="M22 36 V16 H98 V36" fill="none" stroke="var(--brand)" stroke-width="3" stroke-linejoin="round" />
            <rect x="30" y="21" width="16" height="9" rx="1.5" fill="var(--brand)" opacity="0.5" />
            <ellipse cx="60" cy="46" rx="24" ry="8" fill="none" stroke="var(--brand)" stroke-width="3" />
            <rect x="44" y="62" width="32" height="10" rx="2" fill="none" stroke="var(--brand)" stroke-width="2.5" />
            <path d="M28 88 V98 M92 88 V98" stroke="var(--brand)" stroke-width="4" stroke-linecap="round" />
        </svg>

        <!-- Commercial Induction Stock Pot / Kettle mid-left -->
        <svg class="bio-wm bio-wm-2" viewBox="0 0 100 100" aria-hidden="true">
            <rect x="24" y="24" width="52" height="54" rx="4" fill="none" stroke="var(--brand)" stroke-width="3.5" />
            <path d="M20 24 H80" stroke="var(--brand)" stroke-width="4" stroke-linecap="round" />
            <path d="M42 18 H58" stroke="var(--brand)" stroke-width="3" stroke-linecap="round" />
            <path d="M16 34 H24 M76 34 H84" stroke="var(--brand)" stroke-width="3.5" stroke-linecap="round" />
            <rect x="30" y="60" width="40" height="10" rx="2" fill="var(--brand)" opacity="0.28" />
            <circle cx="38" cy="65" r="2.5" fill="var(--brand)" />
            <circle cx="50" cy="65" r="2.5" fill="var(--brand)" />
            <circle cx="62" cy="65" r="2.5" fill="var(--brand)" />
            <path d="M32 78 V88 M68 78 V88" stroke="var(--brand)" stroke-width="4" stroke-linecap="round" />
        </svg>

        <!-- Commercial Induction Countertop Range bottom-right -->
        <svg class="bio-wm bio-wm-3" viewBox="0 0 64 64" aria-hidden="true">
            <rect x="10" y="24" width="44" height="24" rx="3" fill="none" stroke="var(--brand-dark)" stroke-width="3.5" />
            <ellipse cx="32" cy="24" rx="14" ry="4" fill="none" stroke="var(--brand-dark)" stroke-width="2.5" />
            <circle cx="24" cy="38" r="3" fill="var(--brand-dark)" opacity="0.6" />
            <circle cx="34" cy="38" r="3" fill="var(--brand-dark)" opacity="0.6" />
            <rect x="42" y="35" width="8" height="6" rx="1" fill="var(--brand-dark)" opacity="0.4" />
        </svg>

        <!-- Induction Coil / Heat Wave top-left -->
        <svg class="bio-wm bio-wm-4" viewBox="0 0 64 64" aria-hidden="true">
            <circle cx="32" cy="34" r="18" fill="none" stroke="var(--brand)" stroke-width="3" stroke-dasharray="6 4" />
            <circle cx="32" cy="34" r="10" fill="none" stroke="var(--brand)" stroke-width="2.5" />
            <circle cx="32" cy="34" r="3" fill="var(--brand)" />
        </svg>

        <!-- Commercial Wok Pan mid-right -->
        <svg class="bio-wm bio-wm-5" viewBox="0 0 64 64" aria-hidden="true">
            <path d="M12 28 H52 C50 42 40 48 32 48 C24 48 14 42 12 28 Z" fill="none" stroke="var(--brand)" stroke-width="3" stroke-linejoin="round" />
            <path d="M52 28 L60 22" stroke="var(--brand)" stroke-width="3.5" stroke-linecap="round" />
        </svg>

        <!-- Power / Control Knob accent -->
        <svg class="bio-wm bio-wm-6" viewBox="0 0 32 32" aria-hidden="true">
            <circle cx="16" cy="16" r="10" fill="none" stroke="var(--brand)" stroke-width="2.5" />
            <line x1="16" y1="16" x2="21" y2="11" stroke="var(--brand)" stroke-width="2.5" stroke-linecap="round" />
        </svg>

        <!-- Bottom Conveyor Belt Scene (Commercial Induction Cooking Range) -->
        <div class="bio-belt-scene bio-belt-products">
            <!-- Left Machinery / Assembly Station -->
            <div class="bio-tanks" aria-hidden="true">
                <div class="bio-tank bio-tank-lg">
                    <div class="bio-tank-liquid"></div>
                    <div class="bio-tank-stirrer"></div>
                </div>
                <div class="bio-tank bio-tank-sm">
                    <div class="bio-tank-liquid"></div>
                    <div class="bio-tank-stirrer"></div>
                </div>
                <div class="bio-pipe">
                    <div class="bio-nozzle"></div>
                    <div class="bio-drop"></div>
                </div>
            </div>

            <!-- Moving Belt -->
            <div class="bio-belt">
                <div class="bio-belt-items">
                    <div class="bio-belt-pkg bio-pkg-ind-pot" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-ind-wok" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-box" aria-hidden="true"></div>
                    <div class="bio-belt-pkg bio-pkg-ind-pot" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-ind-wok" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-box" aria-hidden="true"></div>
                    <!-- Duplicate set for seamless loop -->
                    <div class="bio-belt-pkg bio-pkg-ind-pot" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-ind-wok" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-box" aria-hidden="true"></div>
                    <div class="bio-belt-pkg bio-pkg-ind-pot" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-ind-wok" aria-hidden="true"><span></span></div>
                    <div class="bio-belt-pkg bio-pkg-box" aria-hidden="true"></div>
                </div>
                <div class="bio-belt-track"></div>
            </div>

            <!-- Right QC Gate -->
            <div class="bio-qc-gate" aria-hidden="true">
                <span class="bio-qc-badge">QC</span>
                <div class="bio-qc-frame">
                    <div class="bio-qc-laser"></div>
                </div>
            </div>
        </div>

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

            <footer class="login-card-foot">
                <span class="foot-label">Designed &amp; Developed by</span>
                <a class="foot-brand" href="https://www.oceaninfotech.co.in/" target="_blank" rel="noopener">Ocean Infotech</a>
            </footer>
        </div>

        <p class="login-copy anim-in anim-delay-3">
            © <?php echo date('Y'); ?>· Rsmith Kitchen Equipments Pvt Ltd
        </p>
    </div>

    <script src="<?php echo app_url('assets/js/login.js'); ?>"></script>
</body>

</html>