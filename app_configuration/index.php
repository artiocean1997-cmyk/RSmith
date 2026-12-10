<?php
/**
 * Admin — Mobile App Configuration
 * Manage app version control, force update, play store URL, and maintenance mode.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/app_config_helper.php';

requireLogin();

if (!isAdmin()) {
    header('Location: ' . app_url('dashboard.php'));
    exit;
}

$conn = getDBConnection();
ensureAppConfigSchema($conn);

$current = getAppConfiguration();
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = saveAppConfiguration([
        'current_version'     => $_POST['current_version'] ?? '',
        'min_version'         => $_POST['min_version'] ?? '',
        'latest_version'      => $_POST['latest_version'] ?? '',
        'is_maintenance_mode' => isset($_POST['is_maintenance_mode']) ? 1 : 0,
        'maintenance_title'   => $_POST['maintenance_title'] ?? '',
        'maintenance_message' => $_POST['maintenance_message'] ?? '',
        'is_update_required'  => isset($_POST['is_update_required']) ? 1 : 0,
        'force_update'        => isset($_POST['force_update']) ? 1 : 0,
        'app_update_url'      => $_POST['app_update_url'] ?? '',
    ], (int) ($_SESSION['user_id'] ?? 0));

    if (!empty($res['ok'])) {
        header('Location: ' . app_url('app_configuration/index.php?saved=1'));
        exit;
    }

    $message = (string) ($res['error'] ?? 'Failed to save app configuration.');
    $messageType = 'error';
    $current = [
        'current_version'     => trim((string) ($_POST['current_version'] ?? '1.0.0')),
        'min_version'         => trim((string) ($_POST['min_version'] ?? '1.0.0')),
        'latest_version'      => trim((string) ($_POST['latest_version'] ?? '')) !== '' ? trim((string) $_POST['latest_version']) : null,
        'is_maintenance_mode' => isset($_POST['is_maintenance_mode']),
        'maintenance_title'   => trim((string) ($_POST['maintenance_title'] ?? 'Under Maintenance')),
        'maintenance_message' => trim((string) ($_POST['maintenance_message'] ?? '')),
        'is_update_required'  => isset($_POST['is_update_required']),
        'force_update'        => isset($_POST['force_update']),
        'app_update_url'      => trim((string) ($_POST['app_update_url'] ?? '')),
    ];
} elseif (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $message = 'App configuration saved successfully.';
    $messageType = 'success';
    $current = getAppConfiguration();
}

$pageTitle = 'App Configuration';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'app_configuration';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>

    <div class="form-page-card">
        <div class="settings-card-header">
                <i class="fa-solid fa-mobile-screen-button"></i>
                <div>
                    <h2>App Configuration</h2>
                    <p>Mobile app versions, update prompt, Play Store URL &amp; maintenance screen settings.</p>
                </div>
            </div>

            <form method="POST" action="<?php echo htmlspecialchars(app_url('app_configuration/index.php')); ?>" id="appConfigForm" class="settings-form" autocomplete="off">
                <div class="crm-row mb-8">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="current_version">Current Version <span class="req">*</span></label>
                            <input type="text" id="current_version" name="current_version" class="form-control js-ac-field"
                                   required maxlength="30" placeholder="1.0.0"
                                   value="<?php echo htmlspecialchars((string) ($current['current_version'] ?? '1.0.0')); ?>">
                            <small class="form-help">Active release version (e.g. 1.0.0).</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="min_version">Minimum Version <span class="req">*</span></label>
                            <input type="text" id="min_version" name="min_version" class="form-control js-ac-field"
                                   required maxlength="30" placeholder="1.0.0"
                                   value="<?php echo htmlspecialchars((string) ($current['min_version'] ?? '1.0.0')); ?>">
                            <small class="form-help">Versions below this require update.</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="latest_version">Latest Version</label>
                            <input type="text" id="latest_version" name="latest_version" class="form-control js-ac-field"
                                   maxlength="30" placeholder="Leave blank for null"
                                   value="<?php echo htmlspecialchars((string) ($current['latest_version'] ?? '')); ?>">
                            <small class="form-help">Optional (empty returns <code>null</code> in JSON).</small>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="app_update_url">App Update URL <span class="req">*</span></label>
                    <input type="url" id="app_update_url" name="app_update_url" class="form-control js-ac-field"
                           required maxlength="255"
                           placeholder="https://play.google.com/store/apps/details?id=com.rsmith.kitchenware"
                           value="<?php echo htmlspecialchars((string) ($current['app_update_url'] ?? '')); ?>">
                    <small class="form-help">Play Store / App Store link opened when user taps Update.</small>
                </div>

                <div class="crm-row my-12-8">
                    <div class="col-md-4">
                        <label class="ac-switch-card" for="is_update_required">
                            <div>
                                <strong>Update Required</strong>
                                <small>Prompt app users to update</small>
                            </div>
                            <input type="checkbox" id="is_update_required" name="is_update_required" value="1"
                                   class="ac-switch-input js-ac-field"
                                   <?php echo !empty($current['is_update_required']) ? 'checked' : ''; ?>>
                            <span class="ac-switch-slider"></span>
                        </label>
                    </div>
                    <div class="col-md-4">
                        <label class="ac-switch-card" for="force_update">
                            <div>
                                <strong>Force Update</strong>
                                <small>Block app until updated</small>
                            </div>
                            <input type="checkbox" id="force_update" name="force_update" value="1"
                                   class="ac-switch-input js-ac-field"
                                   <?php echo !empty($current['force_update']) ? 'checked' : ''; ?>>
                            <span class="ac-switch-slider"></span>
                        </label>
                    </div>
                    <div class="col-md-4">
                        <label class="ac-switch-card is-warn" for="is_maintenance_mode">
                            <div>
                                <strong>Maintenance Mode</strong>
                                <small>Show downtime notice in app</small>
                            </div>
                            <input type="checkbox" id="is_maintenance_mode" name="is_maintenance_mode" value="1"
                                   class="ac-switch-input js-ac-field"
                                   <?php echo !empty($current['is_maintenance_mode']) ? 'checked' : ''; ?>>
                            <span class="ac-switch-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="doc-brand-block mt-14">
                    <div class="logo-split-title mb-12">
                        <i class="fa-solid fa-screwdriver-wrench"></i>
                        <div>
                            <strong>Maintenance Screen Content</strong>
                            <span>Shown on mobile app when Maintenance Mode is enabled</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="maintenance_title">Maintenance Title</label>
                        <input type="text" id="maintenance_title" name="maintenance_title" class="form-control js-ac-field"
                               maxlength="150" placeholder="Under Maintenance"
                               value="<?php echo htmlspecialchars((string) ($current['maintenance_title'] ?? 'Under Maintenance')); ?>">
                    </div>

                    <div class="form-group">
                        <label for="maintenance_message">Maintenance Message</label>
                        <textarea id="maintenance_message" name="maintenance_message" class="form-control js-ac-field" rows="3"
                                  placeholder="Our app is currently under maintenance. We will be back shortly."><?php echo htmlspecialchars((string) ($current['maintenance_message'] ?? '')); ?></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Configuration
                    </button>
                    <a href="<?php echo app_url('dashboard.php'); ?>" class="btn-secondary">Cancel</a>
                </div>
            </form>
    </div>
</main>

<?php if ($message !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof toastr !== 'undefined') {
        toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 3500 };
        toastr[<?php echo json_encode($messageType === 'error' ? 'error' : 'success'); ?>](<?php echo json_encode($message); ?>);
    }
    if (window.history && typeof window.history.replaceState === 'function' && window.location.search.indexOf('saved=1') !== -1) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});
</script>
<?php endif; ?>

<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/../includes/footer.php';

