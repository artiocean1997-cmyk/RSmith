<?php
/**
 * CRM Masters Hub
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';

if (!function_exists('canAccessMenu')) {
    require_once __DIR__ . '/../includes/permission_modules.php';
}
// Hub: Masters permission, OR any individual master module
if (!canAccessMenu('masters', 'view')) {
    $anyMaster = false;
    foreach (getPermissionModules() as $modKey => $mod) {
        if (!empty($mod['legacy_masters']) && canAccessMenu($modKey, 'view')) {
            $anyMaster = true;
            break;
        }
    }
    if (!$anyMaster) {
        requireAccessMenu('masters', 'view');
    }
}
ensureMasterTables();
$masters = getMastersConfig();
// Only cards the role can open
$masters = array_filter($masters, static function ($m) {
    $key = (string) ($m['key'] ?? '');
    return $key !== '' && canAccessMenu($key, 'view');
});

$useSidebar = true;
$sidebarActive = 'hub';
$pageTitle = 'Masters';
require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>

    <div class="dashboard-title-block">
        <h1>MASTERS</h1>
        <p>CRM MASTER DATA</p>
    </div>

    <section class="module-section">
        <div class="section-heading">
            <i class="fa-solid fa-database"></i>
            <span>ALL MASTERS</span>
        </div>
        <div class="module-grid masters-hub-grid">
            <?php foreach ($masters as $m): ?>
                <a href="<?php echo app_url('masters/' . $m['folder'] . '/index.php'); ?>" class="module-card master-hub-card">
                    <div class="module-icon" style="--module-icon-bg: <?php echo htmlspecialchars($m['color']); ?>;">
                        <i class="fa-solid <?php echo htmlspecialchars($m['icon']); ?>"></i>
                    </div>
                    <div class="module-label"><?php echo htmlspecialchars($m['title']); ?></div>
                    <div class="module-meta">Add · Edit · Delete</div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
