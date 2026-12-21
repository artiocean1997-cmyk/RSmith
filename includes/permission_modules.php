<?php
/**
 * CRM permission modules (Role matrix) + sidebar menu/submenu groups.
 *
 * Every sidebar main menu / submenu has a matching permission module.
 * Parent menu shows if ANY child module has View.
 * Master-type modules also accept legacy `masters` permission (backward compatible).
 */

function permModDef($key, $label, $icon, $desc = '', array $extra = [])
{
    return array_merge([
        'key'   => $key,
        'label' => $label,
        'icon'  => $icon,
        'desc'  => $desc,
    ], $extra);
}

function getPermissionModules()
{
    return [
        // Dashboard
        'tracking_dashboard' => permModDef('tracking_dashboard', 'Tracking Dashboard', 'fa-map-location-dot', 'Sales person route & activity pins on map', ['actions' => ['view']]),

        // Marketing
        'inquiry' => permModDef('inquiry', 'Inquiry', 'fa-clipboard-question', 'View, create, update & transfer inquiries'),
        'followups' => permModDef('followups', 'Follow Up', 'fa-clock-rotate-left', 'Inquiry follow-up list'),
        'inquiry_statuses' => permModDef('inquiry_statuses', 'Inquiry Status', 'fa-tags', 'Inquiry status master', ['legacy_masters' => true]),
        'follow_up_statuses' => permModDef('follow_up_statuses', 'Follow Up Status', 'fa-clock-rotate-left', 'Follow-up status master', ['legacy_masters' => true]),
        'inquiry_sources' => permModDef('inquiry_sources', 'Source of Inquiry', 'fa-bullhorn', 'Inquiry source master', ['legacy_masters' => true]),
        'follow_up_reasons' => permModDef('follow_up_reasons', 'Follow Up Reason', 'fa-comment-dots', 'Follow-up reason master', ['legacy_masters' => true]),

        // Visitor Book
        'expo_categories' => permModDef('expo_categories', 'Expo Category', 'fa-tags', 'Expo category master for Visitor Book'),
        'expo_management' => permModDef('expo_management', 'Expo Management', 'fa-building', 'Expo / event management'),
        'expo_visitors' => permModDef('expo_visitors', 'Expo Visitor', 'fa-address-book', 'Expo visitor book entries'),
        'expo_marketing_slider' => permModDef('expo_marketing_slider', 'Expo Marketing Slider', 'fa-images', 'Expo marketing slider banners'),

        // Customers
        'customers' => permModDef('customers', 'Customers', 'fa-user', 'Customer directory & contact details'),
        'visits' => permModDef('visits', 'Visits', 'fa-location-dot', 'Customer visits & field activity'),
        'complains' => permModDef('complains', 'Complains', 'fa-headset', 'Customer complains & service tickets'),
        'complain_types' => permModDef('complain_types', 'Complain Type', 'fa-triangle-exclamation', 'Complain type master', ['legacy_masters' => true]),
        'customer_types' => permModDef('customer_types', 'Customer Type', 'fa-user-tag', 'Customer type master', ['legacy_masters' => true]),

        // Sales
        'quotation' => permModDef('quotation', 'Quotation', 'fa-file-invoice-dollar', 'Create & manage quotations'),
        'sales_orders' => permModDef('sales_orders', 'Sales Orders', 'fa-cart-shopping', 'Sales orders & production view'),
        'production' => permModDef('production', 'Production', 'fa-industry', 'Production orders from approved sales orders'),
        'dispatch' => permModDef('dispatch', 'Dispatch', 'fa-truck', 'Dispatch & delivery tracking'),
        'price_list' => permModDef('price_list', 'Price List', 'fa-tags', 'Product pricing lists'),
        'sales_statuses' => permModDef('sales_statuses', 'Sales Status', 'fa-truck-ramp-box', 'Sales status master', ['legacy_masters' => true]),
        'terms_conditions' => permModDef('terms_conditions', 'Terms & Conditions', 'fa-file-contract', 'Terms templates', ['legacy_masters' => true]),
        'transport_by' => permModDef('transport_by', 'Transport By', 'fa-truck', 'Transport mode master', ['legacy_masters' => true]),
        'transporter_details' => permModDef('transporter_details', 'Transporter Detail', 'fa-truck-fast', 'Transporter master', ['legacy_masters' => true]),

        // Purchase
        'vendors' => permModDef('vendors', 'Vendors', 'fa-truck-field', 'Vendor directory'),
        'purchase_orders' => permModDef('purchase_orders', 'Purchase Orders', 'fa-file-invoice', 'Purchase order management'),
        'inwards' => permModDef('inwards', 'Inwards', 'fa-dolly', 'Inward receipts against PO'),

        // Inventory
        'product_stock' => permModDef('product_stock', 'Product Stock', 'fa-boxes-packing', 'Stock levels'),
        'product_stock_history' => permModDef('product_stock_history', 'Product Stock History', 'fa-clock-rotate-left', 'Stock movement history'),
        'stock_transfers' => permModDef('stock_transfers', 'Stock Transfers', 'fa-right-left', 'Warehouse stock transfers'),
        'share_product_stock' => permModDef('share_product_stock', 'Share Product Stock', 'fa-share-nodes', 'Share stock with parties'),
        'warehouses' => permModDef('warehouses', 'Warehouse', 'fa-warehouse', 'Warehouse master', ['legacy_masters' => true]),
        'product_categories' => permModDef('product_categories', 'Product Category', 'fa-layer-group', 'Product category master', ['legacy_masters' => true]),
        'product_subcategories' => permModDef('product_subcategories', 'Product Subcategory', 'fa-folder-tree', 'Product subcategory master', ['legacy_masters' => true]),
        'product_tax' => permModDef('product_tax', 'Product Tax', 'fa-percent', 'Product tax master', ['legacy_masters' => true]),
        'product_variant_masters' => permModDef('product_variant_masters', 'Product Variant', 'fa-layer-group', 'Product variant master', ['legacy_masters' => true]),
        'products' => permModDef('products', 'Product', 'fa-cube', 'Product master', ['legacy_masters' => true]),
        'units' => permModDef('units', 'Unit', 'fa-ruler', 'Unit master', ['legacy_masters' => true]),

        // Team
        'users' => permModDef('users', 'Team Person', 'fa-user-tie', 'Staff login accounts & profiles'),
        'attendance' => permModDef('attendance', 'Team Attendance', 'fa-user-clock', 'Team attendance'),
        'expenses' => permModDef('expenses', 'Expense', 'fa-receipt', 'Expense claims'),
        'leave_applications' => permModDef('leave_applications', 'Leave Application', 'fa-calendar-minus', 'Leave requests'),
        'expense_categories' => permModDef('expense_categories', 'Expense Category', 'fa-folder-open', 'Expense category master', ['legacy_masters' => true]),
        'expense_subcategories' => permModDef('expense_subcategories', 'Expense Subcategory', 'fa-folder-tree', 'Expense subcategory master', ['legacy_masters' => true]),
        'leave_types' => permModDef('leave_types', 'Leave Type', 'fa-umbrella-beach', 'Leave type master', ['legacy_masters' => true]),

        // Reports
        'customer_report' => permModDef('customer_report', 'Customer Report', 'fa-users-viewfinder', 'Customer-wise quotation, order & dispatch report'),
        'sales_order_report' => permModDef('sales_order_report', 'Sales Order Report', 'fa-chart-column', 'Month-wise sales order matrix report'),
        'product_sales_report' => permModDef('product_sales_report', 'Product Sales Report', 'fa-boxes-stacked', 'Customer × product sales matrix by period'),

        // Import
        'product_import' => permModDef('product_import', 'Product Import', 'fa-file-csv', 'Bulk import products from CSV (no image)'),

        // Masters hub (items still listed under Masters accordion)
        'masters' => permModDef('masters', 'All Masters', 'fa-table-cells-large', 'Masters hub & leftover master access'),
        'departments' => permModDef('departments', 'Department', 'fa-building', 'Department master', ['legacy_masters' => true]),
        'designations' => permModDef('designations', 'Designation', 'fa-id-badge', 'Designation master', ['legacy_masters' => true]),
        'countries' => permModDef('countries', 'Country', 'fa-globe', 'Country master', ['legacy_masters' => true]),
        'states' => permModDef('states', 'State', 'fa-map', 'State master', ['legacy_masters' => true]),
        'cities' => permModDef('cities', 'City', 'fa-city', 'City master', ['legacy_masters' => true]),
        'areas' => permModDef('areas', 'Area', 'fa-location-crosshairs', 'Area master', ['legacy_masters' => true]),
        'branches' => permModDef('branches', 'Branch', 'fa-code-branch', 'Branch master', ['legacy_masters' => true]),

        // Integrations
        'integrations' => permModDef('integrations', 'Integrations', 'fa-plug', 'IndiaMart, TradeIndia'),

        // Administration — Admin login only (not assignable via role matrix)
        'roles' => permModDef('roles', 'Roles & Access', 'fa-user-shield', 'Roles & access matrix', ['admin_only' => true]),
        'company_settings' => permModDef('company_settings', 'Company Settings', 'fa-building', 'Company profile, logos & letterhead', ['admin_only' => true]),
    ];
}

/**
 * Module reserved for Admin username only (hidden from role permission matrix).
 */
function isAdminOnlyPermissionModule($moduleKey)
{
    $moduleKey = (string) $moduleKey;
    if ($moduleKey === '') {
        return false;
    }
    $all = getPermissionModules();
    return !empty($all[$moduleKey]['admin_only']);
}

/**
 * Sidebar / permission matrix menu groups — mirrors sidebar.php structure.
 *
 * @return array<int,array<string,mixed>>
 */
function getPermissionMenuGroups()
{
    return [
        [
            'key'     => 'dashboard',
            'label'   => 'Dashboard',
            'icon'    => 'fa-gauge-high',
            'modules' => ['tracking_dashboard'],
        ],
        [
            'key'     => 'marketing',
            'label'   => 'Marketing',
            'icon'    => 'fa-bullhorn',
            'modules' => [
                'inquiry', 'followups',
                'inquiry_statuses', 'follow_up_statuses', 'inquiry_sources', 'follow_up_reasons',
            ],
        ],
        [
            'key'     => 'visitor_book',
            'label'   => 'Visitor Book',
            'icon'    => 'fa-book-open',
            'modules' => [
                'expo_categories', 'expo_management', 'expo_visitors', 'expo_marketing_slider',
            ],
        ],
        [
            'key'     => 'customers',
            'label'   => 'Customers',
            'icon'    => 'fa-users',
            'modules' => [
                'customers', 'visits', 'complains',
                'complain_types', 'customer_types',
            ],
        ],
        [
            'key'     => 'sales',
            'label'   => 'Sales Management',
            'icon'    => 'fa-chart-line',
            'modules' => [
                'quotation', 'sales_orders', 'production', 'dispatch', 'price_list',
                'sales_statuses', 'terms_conditions', 'transport_by', 'transporter_details',
            ],
        ],
        [
            'key'     => 'purchase',
            'label'   => 'Purchase',
            'icon'    => 'fa-basket-shopping',
            'modules' => ['vendors', 'purchase_orders', 'inwards'],
        ],
        [
            'key'     => 'inventory',
            'label'   => 'Inventory',
            'icon'    => 'fa-boxes-stacked',
            'modules' => [
                'product_stock', 'product_stock_history',
                'warehouses', 'product_categories', 'product_subcategories',
                'product_tax', 'product_variant_masters', 'products', 'units',
                'stock_transfers', 'share_product_stock',
            ],
        ],
        [
            'key'     => 'team_hr',
            'label'   => 'Team Management',
            'icon'    => 'fa-people-group',
            'modules' => [
                'users', 'attendance', 'expenses', 'leave_applications',
                'expense_categories', 'expense_subcategories', 'leave_types',
            ],
        ],
        [
            'key'     => 'reports',
            'label'   => 'Report',
            'icon'    => 'fa-chart-pie',
            'modules' => ['customer_report', 'sales_order_report', 'product_sales_report'],
        ],
        [
            'key'     => 'import',
            'label'   => 'Import',
            'icon'    => 'fa-file-import',
            'modules' => ['product_import'],
        ],
        [
            'key'     => 'masters',
            'label'   => 'Masters',
            'icon'    => 'fa-database',
            'modules' => [
                'masters',
                'departments', 'designations',
                'countries', 'states', 'cities', 'areas', 'branches',
            ],
        ],
        [
            'key'     => 'integrations',
            'label'   => 'Integrations',
            'icon'    => 'fa-plug',
            'modules' => ['integrations'],
        ],
        [
            'key'        => 'administration',
            'label'      => 'Administration',
            'icon'       => 'fa-screwdriver-wrench',
            'admin_only' => true,
            'modules'    => ['roles', 'company_settings'],
        ],
    ];
}

/**
 * Master page access for a specific master key (e.g. sales_statuses).
 * Allows the granular module OR legacy `masters` permission.
 */
function canAccessMaster($masterKey, $action = 'view', $departmentId = 0)
{
    $masterKey = (string) $masterKey;
    if ($masterKey === '') {
        return canAccessMenu('masters', $action, $departmentId);
    }
    return canAccessMenu($masterKey, $action, $departmentId);
}

/**
 * requireAccess for sidebar/menu modules (supports legacy masters fallback).
 */
function requireAccessMenu($module, $action = 'view', $departmentId = 0)
{
    if (!function_exists('requireLogin')) {
        require_once __DIR__ . '/auth.php';
    }
    requireLogin();
    if (canAccessMenu($module, $action, $departmentId)) {
        return;
    }
    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../config/app.php';
    }
    header('Location: ' . app_url('dashboard.php') . '?msg=denied');
    exit;
}

/**
 * Menu access: module permission, or legacy masters for master-type modules.
 */
function canAccessMenu($module, $action = 'view', $departmentId = 0)
{
    if (!function_exists('canAccess')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    $module = (string) $module;
    if ($module === '') {
        return false;
    }
    // Admin-only menus (Roles & Access, Company Settings) — never via role matrix
    if (isAdminOnlyPermissionModule($module)) {
        return false;
    }
    if (canAccess($module, $action, $departmentId)) {
        return true;
    }
    $all = getPermissionModules();
    if (!empty($all[$module]['legacy_masters']) && canAccess('masters', $action, $departmentId)) {
        return true;
    }
    // Follow Up page historically used inquiry permission
    if ($module === 'followups' && canAccess('inquiry', $action, $departmentId)) {
        return true;
    }
    // Stock history historically used product_stock
    if ($module === 'product_stock_history' && canAccess('product_stock', $action, $departmentId)) {
        return true;
    }
    return false;
}

/**
 * True if current user can view any module in the menu group (parent visibility).
 */
function canShowMenuGroup($groupKey)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    foreach (getPermissionMenuGroups() as $group) {
        if ((string) ($group['key'] ?? '') !== (string) $groupKey) {
            continue;
        }
        if (!empty($group['admin_only'])) {
            return false;
        }
        foreach ((array) ($group['modules'] ?? []) as $mod) {
            if (canAccessMenu((string) $mod, 'view')) {
                return true;
            }
        }
        return false;
    }
    return false;
}

/**
 * Modules ordered for permission UI: group headers + child modules.
 *
 * @return array<int,array<string,mixed>>
 */
function getPermissionMatrixRows()
{
    $all = getPermissionModules();
    $used = [];
    $rows = [];
    foreach (getPermissionMenuGroups() as $group) {
        $childKeys = [];
        // Entire group is Admin-only (e.g. Administration) — omit from role matrix
        if (!empty($group['admin_only'])) {
            foreach ((array) ($group['modules'] ?? []) as $modKey) {
                $used[(string) $modKey] = true;
            }
            continue;
        }
        foreach ((array) ($group['modules'] ?? []) as $modKey) {
            if (!isset($all[$modKey]) || isset($used[$modKey])) {
                continue;
            }
            // Never expose Admin-only modules in role permission matrix
            if (!empty($all[$modKey]['admin_only'])) {
                $used[$modKey] = true;
                continue;
            }
            $childKeys[] = $modKey;
            $used[$modKey] = true;
        }
        if ($childKeys === []) {
            continue;
        }
        $rows[] = [
            'type'  => 'group',
            'key'   => (string) ($group['key'] ?? ''),
            'label' => (string) ($group['label'] ?? ''),
            'icon'  => (string) ($group['icon'] ?? 'fa-folder'),
        ];
        foreach ($childKeys as $modKey) {
            $rows[] = [
                'type'   => 'module',
                'group'  => (string) ($group['key'] ?? ''),
                'module' => $all[$modKey],
            ];
        }
    }
    foreach ($all as $modKey => $mod) {
        if (isset($used[$modKey]) || !empty($mod['admin_only'])) {
            continue;
        }
        $rows[] = [
            'type'   => 'module',
            'group'  => '',
            'module' => $mod,
        ];
    }
    return $rows;
}

function getPermissionActions()
{
    return [
        'view'          => 'View',
        'add'           => 'Add',
        'edit'          => 'Edit',
        'delete'        => 'Delete',
        'personal_data' => 'Personal Data',
        'all_data'      => 'All Data',
    ];
}

/**
 * Actions offered for a module in the role matrix (module `actions` list, else all).
 *
 * @return string[]
 */
function getModulePermissionActions($moduleKey)
{
    $all = getPermissionModules();
    $allowed = $all[(string) $moduleKey]['actions'] ?? null;
    return is_array($allowed) ? $allowed : array_keys(getPermissionActions());
}

function isValidPermissionModule($module)
{
    $modules = getPermissionModules();
    return isset($modules[$module]);
}

function isValidPermissionAction($action)
{
    return in_array($action, ['view', 'add', 'edit', 'delete', 'personal_data', 'all_data'], true);
}
