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
    'hub', 'departments', 'designations', 'countries', 'states', 'cities', 'areas', 'branches',
    'packing_types', 'product_combos',
];
$mastersOpen = in_array($sidebarActive, $masterKeys, true);
$dashboardOpen = in_array($sidebarActive, ['dashboard', 'tracking_dashboard'], true);
$marketingOpen = in_array($sidebarActive, [
    'inquiry', 'followups',
    'inquiry_statuses', 'follow_up_statuses', 'inquiry_sources', 'follow_up_reasons',
], true);
$visitorBookOpen = in_array($sidebarActive, [
    'expo_categories', 'expo_management', 'expo_visitors', 'expo_marketing_slider',
], true);
$customersOpen = in_array($sidebarActive, [
    'customers', 'visits', 'complains',
    'customer_types', 'complain_types',
], true);
$salesOpen = in_array($sidebarActive, [
    'quotation', 'sales_orders', 'production', 'dispatch', 'price_list',
    'sales_statuses', 'terms_conditions', 'transport_by', 'transporter_details',
    // 'packing_slips', // TEMP disabled
], true);
$purchaseOpen = in_array($sidebarActive, ['vendors', 'purchase_orders', 'inwards'], true);
$inventoryOpen = in_array($sidebarActive, [
    'product_stock', 'product_stock_history',
    'warehouses', 'product_categories', 'product_subcategories', 'product_tax',
    'product_variant_masters', 'products', 'units',
], true);
$reportsOpen = in_array($sidebarActive, ['customer_report', 'sales_order_report', 'product_sales_report'], true);
$importOpen = in_array($sidebarActive, ['product_import'], true);
$teamHrOpen = in_array($sidebarActive, [
    'staff_users', 'attendance', 'expenses', 'leave_applications',
    'expense_categories', 'expense_subcategories', 'leave_types',
], true);
$integrationsOpen = in_array($sidebarActive, ['integrations_indiamart', 'integrations_tradeindia'], true);
$adminOpen = in_array($sidebarActive, ['roles', 'settings', 'dbsync', 'app_configuration'], true);

// Parent main menu shows when ANY submenu module has View
if (!function_exists('canShowMenuGroup')) {
    require_once __DIR__ . '/permission_modules.php';
}
$showMarketing = canShowMenuGroup('marketing');
$showVisitorBook = canShowMenuGroup('visitor_book');
$showCustomers = canShowMenuGroup('customers');
$showSalesMgmt = canShowMenuGroup('sales');
$showPurchase = canShowMenuGroup('purchase');
$showInventory = canShowMenuGroup('inventory');
$showReports = canShowMenuGroup('reports');
$showImport = canShowMenuGroup('import');
$showTeamHr = canShowMenuGroup('team_hr');
$showMasters = canShowMenuGroup('masters');
$showIntegrations = canShowMenuGroup('integrations');

// Submenu visibility — one permission module per sidebar item
$canViewTrackingDashboard = canAccessMenu('tracking_dashboard', 'view');
$canViewInquiry = canAccessMenu('inquiry', 'view');
$canViewFollowups = canAccessMenu('followups', 'view');
$canViewInquiryStatuses = canAccessMenu('inquiry_statuses', 'view');
$canViewFollowUpStatuses = canAccessMenu('follow_up_statuses', 'view');
$canViewInquirySources = canAccessMenu('inquiry_sources', 'view');
$canViewFollowUpReasons = canAccessMenu('follow_up_reasons', 'view');
$canViewExpoCategories = canAccessMenu('expo_categories', 'view');
$canViewExpoManagement = canAccessMenu('expo_management', 'view');
$canViewExpoVisitors = canAccessMenu('expo_visitors', 'view');
$canViewExpoMarketingSlider = canAccessMenu('expo_marketing_slider', 'view');
$canViewCustomers = canAccessMenu('customers', 'view');
$canViewVisits = canAccessMenu('visits', 'view');
$canViewComplains = canAccessMenu('complains', 'view');
$canViewComplainTypes = canAccessMenu('complain_types', 'view');
$canViewCustomerTypes = canAccessMenu('customer_types', 'view');
$canViewQuotation = canAccessMenu('quotation', 'view');
$canViewSalesOrders = canAccessMenu('sales_orders', 'view');
$canViewProduction = canAccessMenu('production', 'view');
$canViewDispatch = canAccessMenu('dispatch', 'view');
$canViewPriceList = canAccessMenu('price_list', 'view');
$canViewSalesStatuses = canAccessMenu('sales_statuses', 'view');
$canViewTermsConditions = canAccessMenu('terms_conditions', 'view');
$canViewTransportBy = canAccessMenu('transport_by', 'view');
$canViewTransporterDetails = canAccessMenu('transporter_details', 'view');
$canViewVendors = canAccessMenu('vendors', 'view');
$canViewPurchaseOrders = canAccessMenu('purchase_orders', 'view');
$canViewInwards = canAccessMenu('inwards', 'view');
$canViewProductStock = canAccessMenu('product_stock', 'view');
$canViewProductStockHistory = canAccessMenu('product_stock_history', 'view');
$canViewWarehouses = canAccessMenu('warehouses', 'view');
$canViewProductCategories = canAccessMenu('product_categories', 'view');
$canViewProductSubcategories = canAccessMenu('product_subcategories', 'view');
$canViewProductTax = canAccessMenu('product_tax', 'view');
$canViewProductVariants = canAccessMenu('product_variant_masters', 'view');
$canViewProducts = canAccessMenu('products', 'view');
$canViewUnits = canAccessMenu('units', 'view');
$canViewCustomerReport = canAccessMenu('customer_report', 'view');
$canViewSalesOrderReport = canAccessMenu('sales_order_report', 'view');
$canViewProductSalesReport = canAccessMenu('product_sales_report', 'view');
$canViewProductImport = canAccessMenu('product_import', 'view');
$canViewUsers = canAccessMenu('users', 'view');
$canViewAttendance = canAccessMenu('attendance', 'view');
$canViewExpenses = canAccessMenu('expenses', 'view');
$canViewLeave = canAccessMenu('leave_applications', 'view');
$canViewExpenseCategories = canAccessMenu('expense_categories', 'view');
$canViewExpenseSubcategories = canAccessMenu('expense_subcategories', 'view');
$canViewLeaveTypes = canAccessMenu('leave_types', 'view');
$canViewMastersHub = canAccessMenu('masters', 'view');
$canViewDepartments = canAccessMenu('departments', 'view');
$canViewDesignations = canAccessMenu('designations', 'view');
$canViewCountries = canAccessMenu('countries', 'view');
$canViewStates = canAccessMenu('states', 'view');
$canViewCities = canAccessMenu('cities', 'view');
$canViewAreas = canAccessMenu('areas', 'view');
$canViewIntegrations = canAccessMenu('integrations', 'view');
// Roles & Access / Company Settings — Admin login only (not role-matrix)
$canViewRoles = isAdmin();
$canViewCompanySettings = isAdmin();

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
                <?php if ($canViewTrackingDashboard): ?>
                <div class="sidebar-accordion<?php echo $dashboardOpen ? ' is-open' : ''; ?>"
                     data-accordion="dashboard"
                     <?php echo $dashboardOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $dashboardOpen ? ' is-active' : ''; ?>"
                            title="Dashboard"
                            aria-expanded="<?php echo $dashboardOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-gauge-high"></i>
                            <span>Dashboard</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <a href="<?php echo app_url('dashboard.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'dashboard' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-gauge-high"></i><span>Dashboard</span>
                        </a>
                        <a href="<?php echo app_url('tracking_dashboard/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'tracking_dashboard' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-map-location-dot"></i><span>Tracking Dashboard</span>
                        </a>
                    </div>
                </div>
                <?php else: ?>
                <a href="<?php echo app_url('dashboard.php'); ?>"
                   class="sidebar-link <?php echo $sidebarActive === 'dashboard' ? 'active' : ''; ?>"
                   title="Dashboard">
                    <i class="fa-solid fa-gauge-high"></i><span>Dashboard</span>
                </a>
                <?php endif; ?>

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
                        <?php if ($canViewInquiry): ?>
                        <a href="<?php echo app_url('inquiry/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'inquiry' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clipboard-question"></i><span>Inquiry</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewFollowups): ?>
                        <a href="<?php echo app_url('inquiry/followups.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'followups' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clock-rotate-left"></i><span>Follow Up</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewInquiryStatuses): ?>
                        <a href="<?php echo app_url('masters/inquiry_statuses/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'inquiry_statuses' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-tags"></i><span>Inquiry Status</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewFollowUpStatuses): ?>
                        <a href="<?php echo app_url('masters/follow_up_statuses/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'follow_up_statuses' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clock-rotate-left"></i><span>Follow Up Status</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewInquirySources): ?>
                        <a href="<?php echo app_url('masters/inquiry_sources/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'inquiry_sources' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-bullhorn"></i><span>Source of Inquiry</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewFollowUpReasons): ?>
                        <a href="<?php echo app_url('masters/follow_up_reasons/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'follow_up_reasons' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-comment-dots"></i><span>Follow Up Reason</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showVisitorBook): ?>
                <div class="sidebar-accordion<?php echo $visitorBookOpen ? ' is-open' : ''; ?>"
                     data-accordion="visitor_book"
                     <?php echo $visitorBookOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $visitorBookOpen ? ' is-active' : ''; ?>"
                            title="Visitor Book"
                            aria-expanded="<?php echo $visitorBookOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-book-open"></i>
                            <span>Visitor Book</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if ($canViewExpoCategories): ?>
                        <a href="<?php echo app_url('masters/expo_categories/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expo_categories' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-circle"></i><span>Expo Category</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewExpoManagement): ?>
                        <a href="<?php echo app_url('masters/expo_management/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expo_management' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-circle"></i><span>Expo Management</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewExpoVisitors): ?>
                        <a href="<?php echo app_url('visitor_book/expo_visitors/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expo_visitors' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-circle"></i><span>Expo Visitor</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewExpoMarketingSlider): ?>
                        <a href="<?php echo app_url('masters/expo_marketing_slider/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expo_marketing_slider' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-circle"></i><span>Expo Marketing Slider</span>
                        </a>
                        <?php endif; ?>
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
                        <?php if ($canViewCustomers): ?>
                        <a href="<?php echo app_url('customers/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'customers' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user"></i><span>Customers</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewVisits): ?>
                        <a href="<?php echo app_url('visits/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'visits' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-location-dot"></i><span>Visits</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewComplains): ?>
                        <a href="<?php echo app_url('complains/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'complains' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-headset"></i><span>Complains</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewComplainTypes): ?>
                        <a href="<?php echo app_url('masters/complain_types/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'complain_types' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-triangle-exclamation"></i><span>Complain Type</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewCustomerTypes): ?>
                        <a href="<?php echo app_url('masters/customer_types/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'customer_types' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-tag"></i><span>Customer Type</span>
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
                        <?php if ($canViewQuotation): ?>
                        <a href="<?php echo app_url('quotation/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'quotation' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-file-invoice-dollar"></i><span>Quotation</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewSalesOrders): ?>
                        <a href="<?php echo app_url('sales_orders/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'sales_orders' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-cart-shopping"></i><span>Sales Orders</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProduction): ?>
                        <a href="<?php echo app_url('production/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'production' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-industry"></i><span>Production</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewDispatch): ?>
                        <a href="<?php echo app_url('dispatch/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'dispatch' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck"></i><span>Dispatch</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewPriceList): ?>
                        <a href="<?php echo app_url('price_list/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'price_list' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-tags"></i><span>Price List</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewSalesStatuses): ?>
                        <a href="<?php echo app_url('masters/sales_statuses/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'sales_statuses' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck-ramp-box"></i><span>Sales Status</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewTermsConditions): ?>
                        <a href="<?php echo app_url('masters/terms_conditions/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'terms_conditions' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-file-contract"></i><span>Terms &amp; Conditions</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewTransportBy): ?>
                        <a href="<?php echo app_url('masters/transport_by/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'transport_by' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck"></i><span>Transport By</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewTransporterDetails): ?>
                        <a href="<?php echo app_url('masters/transporter_details/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'transporter_details' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck-fast"></i><span>Transporter Detail</span>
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
                        <?php if ($canViewVendors): ?>
                        <a href="<?php echo app_url('vendors/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'vendors' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-truck-field"></i><span>Vendors</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewPurchaseOrders): ?>
                        <a href="<?php echo app_url('purchase_orders/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'purchase_orders' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-file-invoice"></i><span>Purchase Orders</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewInwards): ?>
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
                        <?php if ($canViewProductStock): ?>
                        <a href="<?php echo app_url('product_stock/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_stock' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-boxes-packing"></i><span>Product Stock</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProductStockHistory): ?>
                        <a href="<?php echo app_url('product_stock_history/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_stock_history' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-clock-rotate-left"></i><span>Product Stock History</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewWarehouses): ?>
                        <a href="<?php echo app_url('masters/warehouses/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'warehouses' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-warehouse"></i><span>Warehouse</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProductCategories): ?>
                        <a href="<?php echo app_url('masters/product_categories/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_categories' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-layer-group"></i><span>Product Category</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProductSubcategories): ?>
                        <a href="<?php echo app_url('masters/product_subcategories/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_subcategories' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-folder-tree"></i><span>Product Subcategory</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProductTax): ?>
                        <a href="<?php echo app_url('masters/product_tax/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_tax' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-percent"></i><span>Product Tax</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProductVariants): ?>
                        <a href="<?php echo app_url('masters/product_variant_masters/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_variant_masters' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-layer-group"></i><span>Product Variant</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProducts): ?>
                        <a href="<?php echo app_url('masters/products/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'products' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-cube"></i><span>Product</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewUnits): ?>
                        <a href="<?php echo app_url('masters/units/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'units' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-ruler"></i><span>Unit</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showReports): ?>
                <div class="sidebar-accordion<?php echo $reportsOpen ? ' is-open' : ''; ?>"
                     data-accordion="reports"
                     <?php echo $reportsOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $reportsOpen ? ' is-active' : ''; ?>"
                            title="Report"
                            aria-expanded="<?php echo $reportsOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-chart-pie"></i>
                            <span>Report</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if ($canViewCustomerReport): ?>
                        <a href="<?php echo app_url('reports/customer_report/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'customer_report' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-users-viewfinder"></i><span>Customer Report</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewSalesOrderReport): ?>
                        <a href="<?php echo app_url('reports/sales_order_report/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'sales_order_report' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-chart-column"></i><span>Sales Order Report</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewProductSalesReport): ?>
                        <a href="<?php echo app_url('reports/product_sales_report/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_sales_report' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-boxes-stacked"></i><span>Product Sales Report</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showImport): ?>
                <div class="sidebar-accordion<?php echo $importOpen ? ' is-open' : ''; ?>"
                     data-accordion="import"
                     <?php echo $importOpen ? 'data-default-open="1"' : ''; ?>>
                    <button type="button" class="sidebar-acc-btn<?php echo $importOpen ? ' is-active' : ''; ?>"
                            title="Import"
                            aria-expanded="<?php echo $importOpen ? 'true' : 'false'; ?>">
                        <span class="sidebar-acc-left">
                            <i class="fa-solid fa-file-import"></i>
                            <span>Import</span>
                        </span>
                        <i class="fa-solid fa-chevron-down sidebar-acc-caret" aria-hidden="true"></i>
                    </button>
                    <div class="sidebar-submenu sidebar-submenu-scroll">
                        <?php if ($canViewProductImport): ?>
                        <a href="<?php echo app_url('import/product_import/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'product_import' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-file-csv"></i><span>Product Import</span>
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
                        <?php if ($canViewUsers): ?>
                        <a href="<?php echo app_url('users/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'staff_users' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-tie"></i><span>Team Person</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewAttendance): ?>
                        <a href="<?php echo app_url('attendance/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'attendance' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-clock"></i><span>Team Attendance</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewExpenses): ?>
                        <a href="<?php echo app_url('expenses/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expenses' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-receipt"></i><span>Expense</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewLeave): ?>
                        <a href="<?php echo app_url('leave_applications/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'leave_applications' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-calendar-minus"></i><span>Leave Application</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewExpenseCategories): ?>
                        <a href="<?php echo app_url('masters/expense_categories/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expense_categories' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-folder-open"></i><span>Expense Category</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewExpenseSubcategories): ?>
                        <a href="<?php echo app_url('masters/expense_subcategories/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'expense_subcategories' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-folder-tree"></i><span>Expense Subcategory</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewLeaveTypes): ?>
                        <a href="<?php echo app_url('masters/leave_types/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'leave_types' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-umbrella-beach"></i><span>Leave Type</span>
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
                        <?php if ($canViewMastersHub): ?>
                        <a href="<?php echo app_url('masters/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'hub' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-table-cells-large"></i><span>All Masters</span>
                        </a>
                        <?php endif; ?>
                        <?php foreach ($sidebarMasters as $sm): ?>
                            <?php if (!empty($sm['hide_in_sidebar'])) { continue; } ?>
                            <?php if (($sm['key'] ?? '') === 'product_variants') { continue; } ?>
                            <?php
                            $smKey = (string) ($sm['key'] ?? '');
                            if ($smKey !== '' && !canAccessMenu($smKey, 'view')) {
                                continue;
                            }
                            ?>
                            <a href="<?php echo app_url('masters/' . $sm['folder'] . '/index.php'); ?>"
                               class="sidebar-link sidebar-sublink <?php echo $sidebarActive === $smKey ? 'active' : ''; ?>">
                                <i class="fa-solid <?php echo htmlspecialchars((string) ($sm['icon'] ?? 'fa-circle')); ?>"></i>
                                <span><?php echo htmlspecialchars((string) ($sm['singular'] ?? '')); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($showIntegrations && $canViewIntegrations): ?>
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
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($canViewRoles || $canViewCompanySettings): ?>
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
                        <?php if ($canViewRoles): ?>
                        <a href="<?php echo app_url('roles/index.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'roles' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-user-shield"></i><span>Roles &amp; Access</span>
                        </a>
                        <?php endif; ?>
                        <?php if ($canViewCompanySettings): ?>
                        <a href="<?php echo app_url('company_settings.php'); ?>"
                           class="sidebar-link sidebar-sublink <?php echo $sidebarActive === 'settings' ? 'active' : ''; ?>">
                            <i class="fa-solid fa-building"></i><span>Company Settings</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </nav>
        </div>
    </div>
</aside>
