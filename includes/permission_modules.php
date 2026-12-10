<?php
/**
 * CRM permission modules (Role matrix).
 * Company Settings stays Admin-only.
 */

function getPermissionModules()
{
    return [
        'inquiry' => [
            'key'   => 'inquiry',
            'label' => 'Inquiry',
            'icon'  => 'fa-clipboard-question',
        ],
        'customers' => [
            'key'   => 'customers',
            'label' => 'Customers',
            'icon'  => 'fa-users',
        ],
        'visits' => [
            'key'   => 'visits',
            'label' => 'Visits',
            'icon'  => 'fa-location-dot',
        ],
        'complains' => [
            'key'   => 'complains',
            'label' => 'Complains',
            'icon'  => 'fa-headset',
        ],
        'quotation' => [
            'key'   => 'quotation',
            'label' => 'Quotation',
            'icon'  => 'fa-file-invoice-dollar',
        ],
        'sales_orders' => [
            'key'   => 'sales_orders',
            'label' => 'Sales Orders',
            'icon'  => 'fa-cart-shopping',
        ],
        'dispatch' => [
            'key'   => 'dispatch',
            'label' => 'Dispatch',
            'icon'  => 'fa-truck',
        ],
        'price_list' => [
            'key'   => 'price_list',
            'label' => 'Price List',
            'icon'  => 'fa-tags',
        ],
        // TEMP: Packing Slip disabled
        // 'packing_slips' => [
        //     'key'   => 'packing_slips',
        //     'label' => 'Packing Slip',
        //     'icon'  => 'fa-box-open',
        // ],
        'vendors' => [
            'key'   => 'vendors',
            'label' => 'Vendors',
            'icon'  => 'fa-truck-field',
        ],
        'purchase_orders' => [
            'key'   => 'purchase_orders',
            'label' => 'Purchase Orders',
            'icon'  => 'fa-file-invoice',
        ],
        'inwards' => [
            'key'   => 'inwards',
            'label' => 'Inwards',
            'icon'  => 'fa-dolly',
        ],
        'product_stock' => [
            'key'   => 'product_stock',
            'label' => 'Product Stock',
            'icon'  => 'fa-warehouse',
        ],
        'stock_transfers' => [
            'key'   => 'stock_transfers',
            'label' => 'Stock Transfers',
            'icon'  => 'fa-right-left',
        ],
        'share_product_stock' => [
            'key'   => 'share_product_stock',
            'label' => 'Share Product Stock',
            'icon'  => 'fa-share-nodes',
        ],
        'attendance' => [
            'key'   => 'attendance',
            'label' => 'Attendance',
            'icon'  => 'fa-user-clock',
        ],
        'expenses' => [
            'key'   => 'expenses',
            'label' => 'Expenses',
            'icon'  => 'fa-receipt',
        ],
        'leave_applications' => [
            'key'   => 'leave_applications',
            'label' => 'Leave Applications',
            'icon'  => 'fa-calendar-minus',
        ],
        'masters' => [
            'key'   => 'masters',
            'label' => 'Masters',
            'icon'  => 'fa-database',
        ],
        'users' => [
            'key'   => 'users',
            'label' => 'Users',
            'icon'  => 'fa-users-gear',
        ],
        'roles' => [
            'key'   => 'roles',
            'label' => 'Roles & Access',
            'icon'  => 'fa-user-shield',
        ],
        'integrations' => [
            'key'   => 'integrations',
            'label' => 'Third Party Integrations',
            'icon'  => 'fa-plug',
        ],
    ];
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

function isValidPermissionModule($module)
{
    $modules = getPermissionModules();
    return isset($modules[$module]);
}

function isValidPermissionAction($action)
{
    return in_array($action, ['view', 'add', 'edit', 'delete', 'personal_data', 'all_data'], true);
}
