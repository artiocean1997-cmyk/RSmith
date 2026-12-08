<?php
/**
 * My Profile Details — Logged-in User Account Details
 */

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/dbsync.php';
require_once __DIR__ . '/includes/date_helper.php';

requireLogin();

$uid = (int) ($_SESSION['user_id'] ?? 0);
$conn = getDBConnection();
$profile = null;
if ($uid > 0) {
    $stmt = $conn->prepare(
        "SELECT u.id, u.username, u.full_name, u.employee_code, u.department_id, u.designation_id,
                u.role_id, u.employee_id, u.reports_to, u.address, u.status, u.created_at, u.suggested_password,
                r.name AS role_name, r.code AS role_code,
                d.name AS department_name,
                ds.name AS designation_name,
                mgr.full_name AS reports_to_name,
                c.name AS country_name, s.name AS state_name,
                ci.name AS city_name, a.name AS area_name
         FROM users u
         LEFT JOIN roles r ON r.id = u.role_id
         LEFT JOIN master_departments d ON d.id = u.department_id
         LEFT JOIN master_designations ds ON ds.id = u.designation_id
         LEFT JOIN users mgr ON mgr.id = u.reports_to
         LEFT JOIN master_countries c ON c.id = u.country_id
         LEFT JOIN master_states s ON s.id = u.state_id
         LEFT JOIN master_cities ci ON ci.id = u.city_id
         LEFT JOIN master_areas a ON a.id = u.area_id
         WHERE u.id = ? LIMIT 1"
    );
    if ($stmt) {
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $profile = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

$displayName = trim((string) ($profile['full_name'] ?? getUserName()));
if ($displayName === '') {
    $displayName = trim((string) ($profile['username'] ?? 'User'));
}
$username = trim((string) ($profile['username'] ?? ($_SESSION['username'] ?? '')));
$roleId = (int) ($profile['role_id'] ?? ($_SESSION['role_id'] ?? 0));
$roleDisplay = $roleId <= 0
    ? 'Admin'
    : trim((string) ($profile['role_name'] ?? getUserRoleLabel()));
$empCode = trim((string) ($profile['employee_code'] ?? ''));
$deptName = trim((string) ($profile['department_name'] ?? ''));
$desigName = trim((string) ($profile['designation_name'] ?? ''));
$reportsTo = trim((string) ($profile['reports_to_name'] ?? ''));
$locParts = array_filter([
    trim((string) ($profile['area_name'] ?? '')),
    trim((string) ($profile['city_name'] ?? '')),
    trim((string) ($profile['state_name'] ?? '')),
    trim((string) ($profile['country_name'] ?? '')),
], static function ($v) {
    return $v !== '';
});
$locationText = implode(', ', $locParts);
$addressText = trim((string) ($profile['address'] ?? ''));
$isActive = dbIsStatusActive($profile['status'] ?? 'active');
$createdShow = !empty($profile['created_at']) ? (formatDateDisplay(substr((string) $profile['created_at'], 0, 10)) ?: substr((string) $profile['created_at'], 0, 10)) : '—';

$pageTitle = 'My Profile Details';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = '';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
require_once __DIR__ . '/includes/header.php';
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions">
            <a href="<?php echo app_url('logout.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-right-from-bracket"></i> Logout
            </a>
        </div>
    </div>

    <div class="form-page-card profile-card">
        <div class="profile-hero">
            <div class="profile-hero-avatar">
                <i class="fa-solid fa-user"></i>
            </div>
            <div class="profile-hero-meta">
                <h1><?php echo htmlspecialchars($displayName); ?></h1>
                <p>
                    <?php if ($username !== ''): ?>
                        <span class="code-badge">@<?php echo htmlspecialchars($username); ?></span>
                    <?php endif; ?>
                    <span class="badge <?php echo $isActive ? 'badge-success' : 'badge-muted'; ?>">
                        <?php echo $isActive ? 'Active' : 'Inactive'; ?>
                    </span>
                </p>
            </div>
        </div>

        <div class="profile-detail-grid">
            <div class="profile-detail-item">
                <span class="profile-detail-label">Full Name</span>
                <strong class="profile-detail-value"><?php echo htmlspecialchars($displayName); ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Username</span>
                <strong class="profile-detail-value"><?php echo $username !== '' ? htmlspecialchars($username) : '—'; ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Role</span>
                <strong class="profile-detail-value"><?php echo htmlspecialchars($roleDisplay !== '' ? $roleDisplay : '—'); ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Employee Code</span>
                <strong class="profile-detail-value"><?php echo $empCode !== '' ? htmlspecialchars($empCode) : '—'; ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Department</span>
                <strong class="profile-detail-value"><?php echo $deptName !== '' ? htmlspecialchars($deptName) : '—'; ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Designation</span>
                <strong class="profile-detail-value"><?php echo $desigName !== '' ? htmlspecialchars($desigName) : '—'; ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Reports To</span>
                <strong class="profile-detail-value"><?php echo $reportsTo !== '' ? htmlspecialchars($reportsTo) : '—'; ?></strong>
            </div>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Member Since</span>
                <strong class="profile-detail-value"><?php echo htmlspecialchars($createdShow); ?></strong>
            </div>
            <?php if ($locationText !== ''): ?>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Location</span>
                <strong class="profile-detail-value"><?php echo htmlspecialchars($locationText); ?></strong>
            </div>
            <?php endif; ?>
            <?php if ($addressText !== ''): ?>
            <div class="profile-detail-item">
                <span class="profile-detail-label">Address</span>
                <strong class="profile-detail-value"><?php echo htmlspecialchars($addressText); ?></strong>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-page-card profile-card profile-credentials-card">
        <h2 class="profile-section-title"><i class="fa-solid fa-key"></i> Change Password</h2>
        <form id="credForm" autocomplete="off">
            <div class="profile-cred-grid">
                <div class="form-group">
                    <label for="credNewPwd">New Password</label>
                    <div class="pwd-input-wrap">
                        <input type="password" id="credNewPwd" name="new_password" class="form-control" autocomplete="new-password">
                        <button type="button" class="pwd-toggle" id="pwdToggle" tabindex="-1"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="pwd-strength-bar"><div class="pwd-strength-fill" id="pwdStrengthFill"></div></div>
                    <div class="pwd-strength-label" id="pwdStrengthLabel"></div>
                    <ul class="pwd-rules" id="pwdRules">
                        <li id="ruleLen"><i class="fa-solid fa-circle"></i> At least 4 characters</li>
                        <li id="ruleUpper"><i class="fa-solid fa-circle"></i> 1 uppercase letter (A-Z)</li>
                        <li id="ruleNum"><i class="fa-solid fa-circle"></i> 1 number (0-9)</li>
                        <li id="ruleSpecial"><i class="fa-solid fa-circle"></i> 1 special character (!@#$...)</li>
                    </ul>
                </div>
                <div class="form-group">
                    <label for="credConfirmPwd">Confirm New Password</label>
                    <div class="pwd-input-wrap">
                        <input type="password" id="credConfirmPwd" name="confirm_password" class="form-control" autocomplete="new-password">
                        <button type="button" class="pwd-toggle" id="confToggle" tabindex="-1"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="pwd-match-msg" id="pwdMatchMsg"></div>
                </div>
            </div>
            <div class="profile-cred-actions">
                <button type="submit" class="btn-primary" id="credSubmitBtn">
                    <i class="fa-solid fa-check"></i> Update Password
                </button>
            </div>
        </form>
    </div>
</main>

<script>
(function() {
    const form = document.getElementById('credForm');
    const btn = document.getElementById('credSubmitBtn');
    const pwdInput = document.getElementById('credNewPwd');
    const confInput = document.getElementById('credConfirmPwd');
    const fill = document.getElementById('pwdStrengthFill');
    const label = document.getElementById('pwdStrengthLabel');
    const matchMsg = document.getElementById('pwdMatchMsg');
    const rules = {
        len: document.getElementById('ruleLen'),
        upper: document.getElementById('ruleUpper'),
        num: document.getElementById('ruleNum'),
        special: document.getElementById('ruleSpecial')
    };

    function showMsg(text, ok) {
        if (window.toastr) {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 3500 };
            toastr[ok ? 'success' : 'error'](text);
        }
    }

    function setRule(el, pass) {
        el.className = pass ? 'pass' : '';
        el.querySelector('i').className = pass ? 'fa-solid fa-circle-check' : 'fa-solid fa-circle';
    }

    function checkStrength(pwd) {
        var hasLen = pwd.length >= 4;
        var hasUpper = /[A-Z]/.test(pwd);
        var hasNum = /[0-9]/.test(pwd);
        var hasSpecial = /[^A-Za-z0-9]/.test(pwd);

        setRule(rules.len, hasLen);
        setRule(rules.upper, hasUpper);
        setRule(rules.num, hasNum);
        setRule(rules.special, hasSpecial);

        var score = [hasLen, hasUpper, hasNum, hasSpecial].filter(Boolean).length;

        if (pwd.length === 0) {
            fill.style.width = '0';
            fill.className = 'pwd-strength-fill';
            label.textContent = '';
            return false;
        }

        var levels = [
            { w: '25%', cls: 'str-weak', txt: 'Weak' },
            { w: '50%', cls: 'str-fair', txt: 'Fair' },
            { w: '75%', cls: 'str-good', txt: 'Good' },
            { w: '100%', cls: 'str-strong', txt: 'Strong' }
        ];
        var l = levels[Math.min(score, 4) - 1];
        fill.style.width = l.w;
        fill.className = 'pwd-strength-fill ' + l.cls;
        label.textContent = l.txt;
        label.className = 'pwd-strength-label ' + l.cls;

        return score === 4;
    }

    function checkMatch() {
        var pwd = pwdInput.value, conf = confInput.value;
        if (!conf) { matchMsg.textContent = ''; return; }
        if (pwd === conf) {
            matchMsg.textContent = 'Passwords match';
            matchMsg.className = 'pwd-match-msg match-ok';
        } else {
            matchMsg.textContent = 'Passwords do not match';
            matchMsg.className = 'pwd-match-msg match-fail';
        }
    }

    pwdInput.addEventListener('input', function() { checkStrength(this.value); checkMatch(); });
    confInput.addEventListener('input', checkMatch);

    // Toggle visibility
    document.getElementById('pwdToggle').addEventListener('click', function() {
        var t = pwdInput.type === 'password' ? 'text' : 'password';
        pwdInput.type = t;
        this.querySelector('i').className = t === 'text' ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });
    document.getElementById('confToggle').addEventListener('click', function() {
        var t = confInput.type === 'password' ? 'text' : 'password';
        confInput.type = t;
        this.querySelector('i').className = t === 'text' ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });

    form.addEventListener('submit', function(e) {
        e.preventDefault();

        var newPwd = form.new_password.value;
        var confPwd = form.confirm_password.value;

        if (!newPwd) { showMsg('Please enter a new password.', false); return; }
        if (newPwd.length < 4) { showMsg('Password must be at least 4 characters.', false); return; }
        if (!/[A-Z]/.test(newPwd)) { showMsg('Password must contain at least 1 uppercase letter.', false); return; }
        if (!/[0-9]/.test(newPwd)) { showMsg('Password must contain at least 1 number.', false); return; }
        if (!/[^A-Za-z0-9]/.test(newPwd)) { showMsg('Password must contain at least 1 special character.', false); return; }
        if (newPwd !== confPwd) { showMsg('New password and confirm password do not match.', false); return; }

        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Updating...';

        fetch('<?php echo app_url("api/profile/change_credentials.php"); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ new_password: newPwd })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            showMsg(data.message || (data.status ? 'Updated!' : 'Failed.'), !!data.status);
            if (data.status) {
                form.reset();
                checkStrength('');
                matchMsg.textContent = '';
            }
        })
        .catch(function() { showMsg('Network error. Please try again.', false); })
        .finally(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-check"></i> Update Password';
        });
    });
})();
</script>

<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/includes/footer.php'; ?>

