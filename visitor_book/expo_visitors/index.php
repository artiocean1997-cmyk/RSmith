<?php
/**
 * Visitor Book — Expo Visitor (view-only; no add/edit/delete)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';

requireLogin();
requireAccess('expo_visitors', 'view');

$pageTitle = 'Expo Visitor';
$useSidebar = true;
$sidebarActive = 'expo_visitors';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-address-book"></i>
            </div>
            <div>
                <h1>Expo Visitor</h1>
                <p>Visitor Book — view-only visitor entries</p>
            </div>
        </div>
    </div>
    <div class="data-card data-card-pad">
        <p class="text-muted" style="margin:0;color:#64748b;">
            No visitor records to show. Add / Update / Delete is not available on this module.
        </p>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
