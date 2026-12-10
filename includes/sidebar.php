<?php
/**
 * CRM Sidebar — Main menu + accordion submenus
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/auth.php';
if (!function_exists('canAccess')) {
    require_once __DIR__ . '/permission_helper.php';
}

$sidebarActive = $sidebarActive ?? '';

if (!function_exists('getDashboardLogo')) {
    require_once __DIR__ . '/settings.php';
}
$sidebarLogoPath = function_exists('getLoginLogo') ? getLoginLogo() : getDashboardLogo();
if (function_exists('getDashboardLogo')) {
    $dashLogo = getDashboardLogo();
    if (function_exists('isCustomLogo') && isCustomLogo($sidebarLogoPath) === false && isCustomLogo($dashLogo)) {
        $sidebarLogoPath = $dashLogo;
    }
}
$sidebarLogoSrc = $sidebarLogoPath;
if ($sidebarLogoSrc && strpos($sidebarLogoSrc, 'http') !== 0 && strpos($sidebarLogoSrc, '/') !== 0) {
    $sidebarLogoSrc = app_url($sidebarLogoSrc);
}
$sidebarLogoFile = '';
if (!empty($sidebarLogoPath) && strpos((string) $sidebarLogoPath, 'http') !== 0) {
    $sidebarLogoFile = __DIR__ . '/../' . ltrim((string) $sidebarLogoPath, '/');
}
$sidebarLogoVer = (is_file($sidebarLogoFile) ? (int) @filemtime($sidebarLogoFile) : time());
if ($sidebarLogoSrc !== '') {
    $sidebarLogoSrc .= (strpos($sidebarLogoSrc, '?') === false ? '?' : '&') . 'v=' . $sidebarLogoVer;
}
$sidebarCompanyName = function_exists('getCompanyName') ? getCompanyName() : 'Ocean CRM';

$masterKeys = [
    'hub', 'departments', 'designations', 'countries', 'states', 'cities', 'areas',
    'inquiry_statuses', 'follow_up_statuses', 'follow_up_reasons', 'inquiry_sources',
    'customer_types', 'terms_conditions', 'transport_by', 'transporter_details',
    'product_tax', 'product_categories', 'product_subcategories', 'product_variant_masters', 'products', 'product_variants',
    'sales_statuses', 'packing_types', 'units', 'complain_types', 'product_combos', 'warehouses',
    'expense_categories', 'expense_subcategories', 'leave_types',
];
$mastersOpen = in_array($sidebarActive, $masterKeys, true);
$marketingOpen = in_array($sidebarActive, ['inquiry', 'followups'], true);
$customersOpen = in_array($sidebarActive, ['customers', 'visits', 'complains'], true);
$salesOpen = in_array($sidebarActive, [
    'quotation', 'sales_orders', 'dispatch', 'price_list', 'packing_slips',
], true);
$purchaseOpen = in_array($sidebarActive, ['vendors', 'purchase_orders', 'inwards'], true);
$inventoryOpen = in_array($sidebarActive, [
    'product_stock', 'product_stock_history',
], true);
$teamHrOpen = in_array($sidebarActive, [
    'staff_users', 'attendance', 'expenses', 'leave_applications',
], true);
$integrationsOpen = in_array($sidebarActive, ['integrations_indiamart', 'integrations_tradeindia', 'integrations_facebook'], true);
$adminOpen = in_array($sidebarActive, ['roles', 'settings', 'dbsync', 'app_configuration'], true);

$showMarketing = isAdmin() || canAccess('inquiry', 'view');
$showCustomers = isAdmin()
    || canAccess('customers', 'view')
    || canAccess('visits', 'view')
    || canAccess('complains', 'view');
$showSalesMgmt = isAdmin()
    || canAccess('quotation', 'view')
    || canAccess('sales_orders', 'view')
    || canAccess('dispatch', 'view')
    || canAccess('price_list', 'view')
    || canAccess('packing_slips', 'view');
$showPurchase = isAdmin()
    || canAccess('vendors', 'view')
    || canAccess('purchase_orders', 'view')
    || canAccess('inwards', 'view');
$showInventory = isAdmin() || canAccess('product_stock', 'view');
$showTeamHr = isAdmin()
    || canAccess('attendance', 'view')
    || canAccess('expenses', 'view')
    || canAccess('leave_applications', 'view')
    || canAccess('users', 'view');
$showMasters = isAdmin() || canAccess('masters', 'view');
$showIntegrations = isAdmin() || canAccess('integrations', 'view');

if ($showMasters && !function_exists('getMastersConfig')) {
    require_once __DIR__ . '/masters_config.php';
}
$sidebarMasters = $showMasters ? getMastersConfig() : [];
?>

<aside class="app-sidebar app-sidebar--styled" id="appSidebar" aria-label="Sidebar navigation">
    <div class="sidebar-top">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="sidebar-logo-link" title="<?php echo htmlspecialchars($sidebarCompanyName); ?>">
            <img src="<?php echo htmlspecialchars($sidebarLogoSrc); ?>"
                 alt="<?php echo htmlspecialchars($sidebarCompanyName); ?>"
                 class="sidebar-logo-img"
                 onerror="this.src='<?php echo app_url('assets/images/ocean-crm-logo.png'); ?>?v=<?php echo time(); ?>'">
        </a>
        <button type="button" class="sidebar-toggle" id="sidebarToggle" title="Collapse menu" aria-label="Collapse menu to icons">
            <i class="fa-solid fa-angles-left"></i>
        </button>
    </div>

    <div class="sidebar-search-empty" id="sidebarSearchEmpty" hidden>No menu items found</div>

    <div class="sidebar-scroll" id="sidebarScroll">
        <div class="sidebar-section">
            <nav class="sidebar-nav">
                <a href="<?php echo app_url('dashboard.php'); ?>"
                   class="sidebar-link <?php echo $sidebarActive === 'dashboard' ? 'active' : ''; ?>"
                   title="Dashboard">
                    <i class="fa-solid fa-gauge-high"></i><span>Dashboard</span>
                </a>

                <?php if ($showMarketing): ?>
                <div class="sidebar-accordion<?php echo $marketingOpen ? ' is-open' : ''; ?>"
                     data-accordion="marketing"
                     <?php echo $marketingOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $marketingOpen ? ' is-active' : ''; ?>"
                            title="Marketing"
                            aria-expanded="<?php echo $marketingOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-bullhorn"></i>
                            <span>Marketing</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <a href="<?php echo app_url('inquiry/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'inquiry' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clipboard-question"></i><span>Inquiry</span>
                        </a>
                        <a href="<?php echo app_url('inquiry/followups.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'followups' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clock-rotate-left"></i><span>Follow Up</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showCustomers): ?>
                <div class="sidebar-accordion<?php echo $customersOpen ? ' is-open' : ''; ?>"
                     data-accordion="customers"
                     <?php echo $customersOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $customersOpen ? ' is-active' : ''; ?>"
                            title="Customers"
                            aria-expanded="<?php echo $customersOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-users"></i>
                            <span>Customers</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if (isAdmin() || canAccess('customers', 'view')): ?>
                        <a href="<?php echo app_url('customers/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'customers' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user"></i><span>Customers</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('visits', 'view')): ?>
                        <a href="<?php echo app_url('visits/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'visits' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-location-dot"></i><span>Visits</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('complains', 'view')): ?>
                        <a href="<?php echo app_url('complains/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'complains' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-headset"></i><span>Complains</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showSalesMgmt): ?>
                <div class="sidebar-accordion<?php echo $salesOpen ? ' is-open' : ''; ?>"
                     data-accordion="sales"
                     <?php echo $salesOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $salesOpen ? ' is-active' : ''; ?>"
                            title="Sales Management"
                            aria-expanded="<?php echo $salesOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-chart-line"></i>
                            <span>Sales Management</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if (isAdmin() || canAccess('quotation', 'view')): ?>
                        <a href="<?php echo app_url('quotation/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'quotation' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-file-invoice-dollar"></i><span>Quotation</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('sales_orders', 'view')): ?>
                        <a href="<?php echo app_url('sales_orders/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'sales_orders' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-cart-shopping"></i><span>Sales Orders</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('dispatch', 'view')): ?>
                        <a href="<?php echo app_url('dispatch/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'dispatch' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck"></i><span>Dispatch</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('price_list', 'view')): ?>
                        <a href="<?php echo app_url('price_list/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'price_list' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-tags"></i><span>Price List</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('packing_slips', 'view')): ?>
                        <a href="<?php echo app_url('packing_slips/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'packing_slips' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-box-open"></i><span>Packing Slip</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showPurchase): ?>
                <div class="sidebar-accordion<?php echo $purchaseOpen ? ' is-open' : ''; ?>"
                     data-accordion="purchase"
                     <?php echo $purchaseOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $purchaseOpen ? ' is-active' : ''; ?>"
                            title="Purchase"
                            aria-expanded="<?php echo $purchaseOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-basket-shopping"></i>
                            <span>Purchase</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if (isAdmin() || canAccess('vendors', 'view')): ?>
                        <a href="<?php echo app_url('vendors/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'vendors' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck-field"></i><span>Vendors</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('purchase_orders', 'view')): ?>
                        <a href="<?php echo app_url('purchase_orders/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'purchase_orders' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-file-invoice"></i><span>Purchase Orders</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('inwards', 'view')): ?>
                        <a href="<?php echo app_url('inwards/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'inwards' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-dolly"></i><span>Inwards</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showInventory): ?>
                <div class="sidebar-accordion<?php echo $inventoryOpen ? ' is-open' : ''; ?>"
                     data-accordion="inventory"
                     <?php echo $inventoryOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $inventoryOpen ? ' is-active' : ''; ?>"
                            title="Inventory"
                            aria-expanded="<?php echo $inventoryOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-boxes-stacked"></i>
                            <span>Inventory</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if (isAdmin() || canAccess('product_stock', 'view')): ?>
                        <a href="<?php echo app_url('product_stock/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_stock' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-warehouse"></i><span>Product Stock</span>
                        </a>
                        <a href="<?php echo app_url('product_stock_history/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_stock_history' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clock-rotate-left"></i><span>Product Stock History</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showTeamHr): ?>
                <div class="sidebar-accordion<?php echo $teamHrOpen ? ' is-open' : ''; ?>"
                     data-accordion="team_hr"
                     <?php echo $teamHrOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $teamHrOpen ? ' is-active' : ''; ?>"
                            title="Team Management"
                            aria-expanded="<?php echo $teamHrOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-people-group"></i>
                            <span>Team Management</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if (isAdmin() || canAccess('users', 'view')): ?>
                        <a href="<?php echo app_url('users/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'staff_users' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-tie"></i><span>Team Person</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('attendance', 'view')): ?>
                        <a href="<?php echo app_url('attendance/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'attendance' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-clock"></i><span>Team Attendance</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('expenses', 'view')): ?>
                        <a href="<?php echo app_url('expenses/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expenses' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-receipt"></i><span>Expense</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isAdmin() || canAccess('leave_applications', 'view')): ?>
                        <a href="<?php echo app_url('leave_applications/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'leave_applications' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-calendar-minus"></i><span>Leave Application</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showMasters): ?>
                <div class="sidebar-accordion<?php echo $mastersOpen ? ' is-open' : ''; ?>"
                     data-accordion="masters"
                     <?php echo $mastersOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $mastersOpen ? ' is-active' : ''; ?>"
                            title="Masters"
                            aria-expanded="<?php echo $mastersOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-database"></i>
                            <span>Masters</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <a href="<?php echo app_url('masters/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'hub' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-table-cells-large"></i><span>All Masters</span>
                        </a>
                        <?php foreach ($sidebarMasters as $sm): ?>
                            <?php if (!empty($sm['hide_in_sidebar'])) { continue; } ?>
                            <?php if (($sm['key'] ?? '') === 'product_variants') { continue; } ?>
                            <a href="<?php echo app_url('masters/' . $sm['folder'] . '/index.php'); ?>"
                               class="sidebar-link sidebar-sublink <?php echo $sidebarActive === ($sm['key'] ?? '') ? 'active' : ''; ?>">
                                <i class="fa-solid <?php echo htmlspecialchars((string) ($sm['icon'] ?? 'fa-circle')); ?>"></i>
                                <span><?php echo htmlspecialchars((string) ($sm['singular'] ?? '')); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showIntegrations): ?>
                <div class="sidebar-accordion<?php echo $integrationsOpen ? ' is-open' : ''; ?>"
                     data-accordion="integrations"
                     <?php echo $integrationsOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $integrationsOpen ? ' is-active' : ''; ?>"
                            title="Integrations"
                            aria-expanded="<?php echo $integrationsOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-plug"></i>
                            <span>Integrations</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <a href="<?php echo app_url('integrations/settings.php?platform=indiamart'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'integrations_indiamart' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-industry"></i><span>IndiaMart</span>
                        </a>
                        <a href="<?php echo app_url('integrations/settings.php?platform=tradeindia'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'integrations_tradeindia' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-globe"></i><span>TradeIndia</span>
                        </a>
                        <a href="<?php echo app_url('integrations/settings.php?platform=facebook'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'integrations_facebook' ? 'active' : ''; ?>">
                            <i class="fa-brands fa-facebook-f"></i><span>Facebook</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (isAdmin()): ?>
                <div class="sidebar-accordion<?php echo $adminOpen ? ' is-open' : ''; ?>"
                     data-accordion="administration"
                     <?php echo $adminOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $adminOpen ? ' is-active' : ''; ?>"
                            title="Administration"
                            aria-expanded="<?php echo $adminOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-screwdriver-wrench"></i>
                            <span>Administration</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <a href="<?php echo app_url('roles/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'roles' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-shield"></i><span>Roles &amp; Access</span>
                        </a>
                        <a href="<?php echo app_url('company_settings.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'settings' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-building"></i><span>Company Settings</span>
                        </a>
                        <a href="<?php echo app_url('dbsync.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'dbsync' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-database"></i><span>DB Sync</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </nav>
        </div>
    </div>
</aside>
