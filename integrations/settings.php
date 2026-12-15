<?php
/**
 * Per-platform integration settings (UI aligned to platform mockups)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/third_party_helper.php';

requireLogin();
if (!isAdmin() && !canAccess('integrations', 'view')) {
    header('Location: ' . app_url('dashboard.php'));
    exit;
}

$platform = strtolower(trim((string) ($_GET['platform'] ?? $_POST['platform'] ?? '')));
if (!thirdPartyIsValid($platform)) {
    header('Location: ' . app_url('integrations/index.php'));
    exit;
}

$conn = getDBConnection();
syncDatabase($conn, false);
$meta = thirdPartyCatalog()[$platform];
$canEdit = isAdmin() || canAccess('integrations', 'edit');
$toastMsg = '';
$toastType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['sync_now'])) {
    if (!$canEdit) {
        $toastMsg = 'You do not have permission to sync integrations.';
        $toastType = 'error';
    } else {
        $sync = thirdPartyRunImport($platform, ['force' => true, 'trigger' => 'ui']);
        $imported = (int) ($sync['imported'] ?? 0);
        $skipped = (int) ($sync['skipped'] ?? 0);
        $fetched = (int) ($sync['fetched'] ?? 0);
        if (!empty($sync['ok'])) {
            $toastMsg = $meta['label'] . " sync done — fetched {$fetched}, imported {$imported}, skipped {$skipped}.";
            $toastType = 'success';
        } else {
            $toastMsg = (string) ($sync['message'] ?? ($meta['label'] . ' sync failed.'));
            $toastType = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['save_integration'])) {
    if (!$canEdit) {
        $toastMsg = 'You do not have permission to edit integrations.';
        $toastType = 'error';
    } else {
        thirdPartyEnsureRow($conn, $platform);
        $apiKey = $conn->real_escape_string(trim((string) ($_POST['api_key'] ?? '')));
        $apiSecret = '';
        $accessToken = '';
        $interval = (int) ($_POST['import_interval'] ?? 15);
        if ($interval < 5) {
            $interval = 5;
        }
        if ($interval > 1440) {
            $interval = 1440;
        }
        $updatedBy = (int) ($_SESSION['user_id'] ?? 0);
        $extra = thirdPartyParseExtra((thirdPartyGetSettings($platform, $conn)['extra_config'] ?? ''));

        if ($platform === 'tradeindia') {
            $extra['userid'] = trim((string) ($_POST['userid'] ?? ''));
            $extra['profile_id'] = trim((string) ($_POST['profile_id'] ?? ''));
        }

        // Submit turns integration ON
        $isEnabled = 1;
        $autoImport = 1;

        $extraJson = $conn->real_escape_string(json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $ok = $conn->query(
            "UPDATE third_party_integrations
             SET api_key = '{$apiKey}',
                 api_secret = '{$apiSecret}',
                 access_token = '{$accessToken}',
                 is_enabled = {$isEnabled},
                 auto_import = {$autoImport},
                 import_interval = {$interval},
                 extra_config = '{$extraJson}',
                 updated_by = {$updatedBy}
             WHERE platform = '" . $conn->real_escape_string($platform) . "'"
        );
        $toastMsg = $ok ? $meta['label'] . ' settings saved.' : 'Failed to save settings.';
        $toastType = $ok ? 'success' : 'error';
    }
}

$settings = thirdPartyGetSettings($platform, $conn);
$extra = thirdPartyParseExtra($settings['extra_config'] ?? '');
$intervalVal = max(5, (int) ($settings['import_interval'] ?? 15));

$pageTitle = $meta['label'] . ' Integration';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'integrations_' . $platform;
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('integrations/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Integrations
        </a>
    </div>

    <div class="form-page-card tp-mock-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon">
                    <i class="fa-solid <?php echo htmlspecialchars($meta['icon']); ?>"></i>
                </div>
                <div>
                    <h1><?php echo htmlspecialchars($meta['label']); ?> Integration</h1>
                    <p>Configure API details — leads import into Inquiry with source = <?php echo htmlspecialchars($meta['label']); ?></p>
                </div>
            </div>
        </div>

        <form method="POST" class="employee-form tp-mock-form" autocomplete="off">
            <input type="hidden" name="save_integration" value="1">
            <input type="hidden" name="platform" value="<?php echo htmlspecialchars($platform); ?>">

            <?php if ($platform === 'indiamart'): ?>
                <div class="tp-row tp-row-3">
                    <div class="form-group">
                        <label for="platform_label">Platform</label>
                        <input type="text" class="form-control" id="platform_label"
                               value="IndiaMart" readonly>
                    </div>
                    <div class="form-group">
                        <label for="api_key">API Key</label>
                        <input type="text" class="form-control" id="api_key" name="api_key"
                               placeholder="IndiaMart API Key"
                               value="<?php echo htmlspecialchars((string) ($settings['api_key'] ?? '')); ?>"
                               <?php echo $canEdit ? '' : 'readonly'; ?>>
                    </div>
                    <div class="form-group">
                        <label for="import_interval">API Run Time (In minutes)</label>
                        <div class="tp-addon">
                            <input type="number" class="form-control" id="import_interval" name="import_interval"
                                   placeholder="IndiaMart API Run Time"
                                   value="<?php echo $intervalVal; ?>" min="5" max="1440" step="5"
                                   <?php echo $canEdit ? '' : 'readonly'; ?>>
                            <span class="tp-addon-label">Minutes</span>
                        </div>
                    </div>
                </div>

            <?php elseif ($platform === 'tradeindia'): ?>
                <div class="tp-row tp-row-3">
                    <div class="form-group">
                        <label for="platform_label">Platform</label>
                        <input type="text" class="form-control" id="platform_label"
                               value="TradeIndia" readonly>
                    </div>
                    <div class="form-group">
                        <label for="api_key">API Key</label>
                        <input type="text" class="form-control" id="api_key" name="api_key"
                               placeholder="TradeIndia API Key"
                               value="<?php echo htmlspecialchars((string) ($settings['api_key'] ?? '')); ?>"
                               <?php echo $canEdit ? '' : 'readonly'; ?>>
                    </div>
                    <div class="form-group">
                        <label for="userid">User ID</label>
                        <input type="text" class="form-control" id="userid" name="userid"
                               placeholder="TradeIndia User ID"
                               value="<?php echo htmlspecialchars((string) ($extra['userid'] ?? '')); ?>"
                               <?php echo $canEdit ? '' : 'readonly'; ?>>
                    </div>
                </div>
                <div class="tp-row tp-row-2">
                    <div class="form-group">
                        <label for="profile_id">Profile ID</label>
                        <input type="text" class="form-control" id="profile_id" name="profile_id"
                               placeholder="TradeIndia Profile ID"
                               value="<?php echo htmlspecialchars((string) ($extra['profile_id'] ?? '')); ?>"
                               <?php echo $canEdit ? '' : 'readonly'; ?>>
                    </div>
                    <div class="form-group">
                        <label for="import_interval">API Run Time (in minutes)</label>
                        <div class="tp-addon">
                            <input type="number" class="form-control" id="import_interval" name="import_interval"
                                   placeholder="TradeIndia API Run Time"
                                   value="<?php echo $intervalVal; ?>" min="5" max="1440" step="5"
                                   <?php echo $canEdit ? '' : 'readonly'; ?>>
                            <span class="tp-addon-label">Minutes</span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($canEdit): ?>
            <div class="tp-submit-wrap">
                <button type="submit" class="tp-submit-btn">Submit</button>
            </div>
            <?php endif; ?>
        </form>

        <?php if ($canEdit): ?>
        <form method="POST" class="tp-sync-form" style="margin-top:14px;"
              onsubmit="return confirm('Fetch latest <?php echo htmlspecialchars($meta['label']); ?> inquiries into CRM now?');">
            <input type="hidden" name="sync_now" value="1">
            <input type="hidden" name="platform" value="<?php echo htmlspecialchars($platform); ?>">
            <div class="tp-submit-wrap">
                <button type="submit" class="tp-sync-btn">
                    <i class="fa-solid fa-rotate"></i> Sync Now
                </button>
            </div>
        </form>
        <?php endif; ?>

        <?php if (!empty($settings['last_imported_at']) || !empty($settings['last_error'])): ?>
        <div class="form-group mt-12">
            <?php if (!empty($settings['last_imported_at'])): ?>
            <div class="tp-info">
                <i class="fa-solid fa-clock"></i>
                Last sync: <strong><?php echo htmlspecialchars((string) $settings['last_imported_at']); ?></strong>
            </div>
            <?php endif; ?>
            <?php if (!empty($settings['last_error'])): ?>
            <div class="tp-err mt-8">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <?php echo htmlspecialchars((string) $settings['last_error']); ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</main>
<?php if ($toastMsg !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof toastr !== 'undefined') {
        toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 4500 };
        toastr.<?php echo $toastType === 'error' ? 'error' : 'success'; ?>('<?php echo addslashes($toastMsg); ?>');
    }
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
