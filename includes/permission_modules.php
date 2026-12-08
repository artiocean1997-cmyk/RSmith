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
        'quotation' => [
            'key'   => 'quotation',
            'label' => 'Quotation',
            'icon'  => 'fa-file-invoice-dollar',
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
