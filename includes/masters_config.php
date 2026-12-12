<?php
/**
 * CRM Masters Config — Org + Location masters
 */

function getMastersConfig()
{
    return [
        'departments' => [
            'key'          => 'departments',
            'title'        => 'Department Master',
            'singular'     => 'Department',
            'table'        => 'master_departments',
            'folder'       => 'departments',
            'icon'         => 'fa-sitemap',
            'color'        => '#0EA5E9',
            'name_field'   => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'Department'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Department Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Department name'],
            ],
        ],
        'designations' => [
            'key'          => 'designations',
            'title'        => 'Designation Master',
            'singular'     => 'Designation',
            'table'        => 'master_designations',
            'folder'       => 'designations',
            'icon'         => 'fa-id-badge',
            'color'        => '#F59E0B',
            'name_field'   => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'Designation'],
                ['key' => 'department_id', 'label' => 'Department', 'fk_table' => 'departments'],
            ],
            'fields' => [
                ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'departments', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'Designation Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'options_from' => 'departments'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Designation name'],
            ],
        ],
        'countries' => [
            'key'          => 'countries',
            'title'        => 'Country Master',
            'singular'     => 'Country',
            'table'        => 'master_countries',
            'folder'       => 'countries',
            'icon'         => 'fa-globe',
            'color'        => '#0F766E',
            'name_field'   => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'Country'],
                ['key' => 'code', 'label' => 'Code'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Country Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => false, 'span' => 1, 'help' => 'e.g. IN, US'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Country name / code'],
            ],
        ],
        'states' => [
            'key'          => 'states',
            'title'        => 'State Master',
            'singular'     => 'State',
            'table'        => 'master_states',
            'folder'       => 'states',
            'icon'         => 'fa-map',
            'color'        => '#2563EB',
            'name_field'   => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'State'],
                ['key' => 'country_id', 'label' => 'Country', 'fk_table' => 'countries'],
            ],
            'fields' => [
                ['name' => 'country_id', 'label' => 'Country', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'countries', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'State Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'country_id', 'label' => 'Country', 'type' => 'select', 'options_from' => 'countries'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'State name'],
            ],
        ],
        'cities' => [
            'key'          => 'cities',
            'title'        => 'City Master',
            'singular'     => 'City',
            'table'        => 'master_cities',
            'folder'       => 'cities',
            'icon'         => 'fa-city',
            'color'        => '#7C3AED',
            'name_field'   => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'City'],
                ['key' => 'state_id', 'label' => 'State', 'fk_table' => 'states'],
            ],
            'fields' => [
                ['name' => 'state_id', 'label' => 'State', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'states', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'City Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'country_id', 'label' => 'Country', 'type' => 'select', 'options_from' => 'countries'],
                ['name' => 'state_id', 'label' => 'State', 'type' => 'select', 'options_from' => 'states', 'parent' => 'country_id', 'parent_key' => 'country_id'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'City name'],
            ],
        ],
        'areas' => [
            'key'          => 'areas',
            'title'        => 'Area Master',
            'singular'     => 'Area',
            'table'        => 'master_areas',
            'folder'       => 'areas',
            'icon'         => 'fa-location-dot',
            'color'        => '#DB2777',
            'name_field'   => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'Area'],
                ['key' => 'city_id', 'label' => 'City', 'fk_table' => 'cities'],
            ],
            'fields' => [
                ['name' => 'city_id', 'label' => 'City', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'cities', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'Area Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'country_id', 'label' => 'Country', 'type' => 'select', 'options_from' => 'countries'],
                ['name' => 'state_id', 'label' => 'State', 'type' => 'select', 'options_from' => 'states', 'parent' => 'country_id', 'parent_key' => 'country_id'],
                ['name' => 'city_id', 'label' => 'City', 'type' => 'select', 'options_from' => 'cities', 'parent' => 'state_id', 'parent_key' => 'state_id'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Area name'],
            ],
        ],
        'inquiry_statuses' => [
            'key'             => 'inquiry_statuses',
            'title'           => 'Inquiry Status Master',
            'singular'        => 'Inquiry Status',
            'hide_in_sidebar' => true, // shown under Marketing
            'table'           => 'master_inquiry_statuses',
            'folder'          => 'inquiry_statuses',
            'icon'            => 'fa-tags',
            'color'           => '#ea5e20',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Status'],
                ['key' => 'color', 'label' => 'Color'],
                ['key' => 'is_default', 'label' => 'Default'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Status Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'color', 'label' => 'Color', 'type' => 'color', 'required' => false, 'span' => 1, 'help' => 'Badge color'],
                ['name' => 'is_default', 'label' => 'Default for new Inquiry', 'type' => 'checkbox', 'required' => false, 'span' => 1,
                    'help' => 'Checked status auto-selects on Add Inquiry'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Status name'],
            ],
        ],
        'follow_up_statuses' => [
            'key'             => 'follow_up_statuses',
            'title'           => 'Follow Up Status Master',
            'singular'        => 'Follow Up Status',
            'hide_in_sidebar' => true, // shown under Marketing
            'table'           => 'master_follow_up_statuses',
            'folder'          => 'follow_up_statuses',
            'icon'            => 'fa-clock-rotate-left',
            'color'           => '#0EA5E9',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Status'],
                ['key' => 'color', 'label' => 'Color'],
                ['key' => 'is_default', 'label' => 'Default'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Status Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'color', 'label' => 'Color', 'type' => 'color', 'required' => false, 'span' => 1, 'help' => 'Badge color'],
                ['name' => 'is_default', 'label' => 'Default for new Inquiry', 'type' => 'checkbox', 'required' => false, 'span' => 1,
                    'help' => 'Checked status auto-selects on Add Inquiry'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Status name'],
            ],
        ],
        'inquiry_sources' => [
            'key'             => 'inquiry_sources',
            'title'           => 'Source of Inquiry Master',
            'singular'        => 'Source of Inquiry',
            'hide_in_sidebar' => true, // shown under Marketing
            'table'           => 'master_inquiry_sources',
            'folder'          => 'inquiry_sources',
            'icon'            => 'fa-bullhorn',
            'color'           => '#EA580C',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Source'],
                ['key' => 'code', 'label' => 'Code'],
                ['key' => 'color', 'label' => 'Color'],
                ['key' => 'is_default', 'label' => 'Default'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Source Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => false, 'span' => 1, 'help' => 'e.g. WEB, REF'],
                ['name' => 'color', 'label' => 'Color', 'type' => 'color', 'required' => false, 'span' => 1, 'help' => 'Badge color'],
                ['name' => 'is_default', 'label' => 'Default for new Inquiry', 'type' => 'checkbox', 'required' => false, 'span' => 1,
                    'help' => 'Checked source auto-selects on Add Inquiry'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Source name / code'],
            ],
        ],
        'follow_up_reasons' => [
            'key'             => 'follow_up_reasons',
            'title'           => 'Follow Up Reason Master',
            'singular'        => 'Follow Up Reason',
            'hide_in_sidebar' => true, // shown under Marketing
            'table'           => 'master_follow_up_reasons',
            'folder'          => 'follow_up_reasons',
            'icon'            => 'fa-comment-dots',
            'color'           => '#8B5CF6',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Reason'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Reason Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Reason name'],
            ],
        ],
        'sales_statuses' => [
            'key'             => 'sales_statuses',
            'title'           => 'Sales Status Master',
            'singular'        => 'Sales Status',
            'hide_in_sidebar' => true, // shown under Sales Management
            'table'           => 'master_sales_statuses',
            'folder'          => 'sales_statuses',
            'icon'            => 'fa-truck-ramp-box',
            'color'           => '#059669',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Status'],
                ['key' => 'color', 'label' => 'Color'],
                ['key' => 'is_default', 'label' => 'Default'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Status Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'color', 'label' => 'Color', 'type' => 'color', 'required' => false, 'span' => 1],
                ['name' => 'is_default', 'label' => 'Default for new Sales Order', 'type' => 'checkbox', 'required' => false, 'span' => 1],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Status name'],
            ],
        ],
        'warehouses' => [
            'key'             => 'warehouses',
            'title'           => 'Warehouse Master',
            'singular'        => 'Warehouse',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_warehouses',
            'folder'          => 'warehouses',
            'icon'            => 'fa-warehouse',
            'color'           => '#0D9488',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Warehouse'],
                ['key' => 'address', 'label' => 'Address'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Warehouse Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'address', 'label' => 'Address', 'type' => 'textarea', 'required' => false, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Warehouse name'],
            ],
        ],
        // TEMP: Packing Slip related — Packing Type master disabled
        'packing_types' => [
            'key'             => 'packing_types',
            'title'           => 'Packing Type Master',
            'singular'        => 'Packing Type',
            'hide_in_sidebar' => true,
            'table'           => 'master_packing_types',
            'folder'          => 'packing_types',
            'icon'            => 'fa-boxes-stacked',
            'color'           => '#7C3AED',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns'    => [
                ['key' => 'name', 'label' => 'Packing Type'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Packing Type Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Packing type'],
            ],
        ],
        'units' => [
            'key'             => 'units',
            'title'           => 'Unit Master',
            'singular'        => 'Unit',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_units',
            'folder'          => 'units',
            'icon'            => 'fa-ruler',
            'color'           => '#0284C7',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Unit'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Unit Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Unit name'],
            ],
        ],
        'complain_types' => [
            'key'             => 'complain_types',
            'title'           => 'Complain Type Master',
            'singular'        => 'Complain Type',
            'hide_in_sidebar' => true, // shown under Customers
            'table'           => 'master_complain_types',
            'folder'          => 'complain_types',
            'icon'            => 'fa-triangle-exclamation',
            'color'           => '#DC2626',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Complain Type'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Type Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Type name'],
            ],
        ],
        'product_combos' => [
            'key'             => 'product_combos',
            'title'           => 'Product Combo Master',
            'singular'        => 'Product Combo',
            'hide_in_sidebar' => true,
            'table'           => 'master_product_combos',
            'folder'          => 'product_combos',
            'icon'            => 'fa-layer-group',
            'color'           => '#9333EA',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Combo'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Combo Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => false, 'span' => 3],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Combo name'],
            ],
        ],
        'customer_types' => [
            'key'             => 'customer_types',
            'title'           => 'Customer Type Master',
            'singular'        => 'Customer Type',
            'hide_in_sidebar' => true, // shown under Customers
            'table'           => 'master_customer_types',
            'folder'          => 'customer_types',
            'icon'            => 'fa-user-tag',
            'color'           => '#0D9488',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Customer Type'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Customer Type Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Type name'],
            ],
        ],
        'terms_conditions' => [
            'key'             => 'terms_conditions',
            'title'           => 'Terms & Conditions Master',
            'singular'        => 'Terms & Conditions',
            'hide_in_sidebar' => true, // shown under Sales Management
            'table'           => 'master_terms_conditions',
            'folder'          => 'terms_conditions',
            'icon'            => 'fa-file-contract',
            'color'           => '#B45309',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Title'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Title', 'type' => 'text', 'required' => true, 'span' => 2, 'help' => 'Short name for template list'],
                ['name' => 'content', 'label' => 'Terms & Conditions Content', 'type' => 'ckeditor', 'required' => true, 'span' => 3],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Terms title'],
            ],
        ],
        'transport_by' => [
            'key'             => 'transport_by',
            'title'           => 'Transport By Master',
            'singular'        => 'Transport By',
            'hide_in_sidebar' => true, // shown under Sales Management
            'table'           => 'master_transport_by',
            'folder'          => 'transport_by',
            'icon'            => 'fa-truck',
            'color'           => '#0369A1',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Transport By'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Transport By', 'type' => 'text', 'required' => true, 'span' => 2, 'help' => 'e.g. By Road, Courier, Self'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Transport by'],
            ],
        ],
        'transporter_details' => [
            'key'             => 'transporter_details',
            'title'           => 'Transporter Detail Master',
            'singular'        => 'Transporter Detail',
            'hide_in_sidebar' => true, // shown under Sales Management
            'table'           => 'master_transporter_details',
            'folder'          => 'transporter_details',
            'icon'            => 'fa-truck-fast',
            'color'           => '#0E7490',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Transporter'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Transporter Name / Detail', 'type' => 'text', 'required' => true, 'span' => 2, 'help' => 'Shown in Quotation transporter detail'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Transporter name'],
            ],
        ],
        'product_categories' => [
            'key'             => 'product_categories',
            'title'           => 'Product Category',
            'singular'        => 'Product Category',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_product_categories',
            'folder'          => 'product_categories',
            'icon'            => 'fa-layer-group',
            'color'           => '#7C3AED',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Category Name'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Category Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Category name'],
            ],
        ],
        'product_subcategories' => [
            'key'             => 'product_subcategories',
            'title'           => 'Product Subcategory',
            'singular'        => 'Product Subcategory',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_product_subcategories',
            'folder'          => 'product_subcategories',
            'icon'            => 'fa-folder-tree',
            'color'           => '#DB2777',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'product_category_id', 'label' => 'Category', 'fk_table' => 'product_categories'],
                ['key' => 'name', 'label' => 'Subcategory Name'],
            ],
            'fields' => [
                ['name' => 'product_category_id', 'label' => 'Product Category', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'product_categories', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'Subcategory Name', 'type' => 'text', 'required' => true, 'span' => 1],
            ],
            'filters' => [
                ['name' => 'product_category_id', 'label' => 'Category', 'type' => 'select', 'options_from' => 'product_categories'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Subcategory name'],
            ],
        ],
        'product_tax' => [
            'key'             => 'product_tax',
            'title'           => 'Product Tax',
            'singular'        => 'Product Tax',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_product_tax',
            'folder'          => 'product_tax',
            'icon'            => 'fa-percent',
            'color'           => '#D97706',
            'name_field'      => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'Tax Name'],
                ['key' => 'rate', 'label' => 'Rate (%)'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Tax Name', 'type' => 'text', 'required' => true, 'span' => 1, 'help' => 'e.g. GST 5%, GST 12%, GST 18%'],
                ['name' => 'rate', 'label' => 'Rate (%)', 'type' => 'number', 'required' => true, 'span' => 1, 'step' => '0.01', 'bind' => 'float'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Tax name'],
            ],
        ],
        'product_variant_masters' => [
            'key'             => 'product_variant_masters',
            'title'           => 'Product Variant',
            'singular'        => 'Product Variant',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_product_variant_masters',
            'folder'          => 'product_variant_masters',
            'icon'            => 'fa-layer-group',
            'color'           => '#059669',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Variant Name'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Variant Name', 'type' => 'text', 'required' => true, 'span' => 2,
                    'help' => 'e.g. Without Variant, 500ml, Red, Large'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Variant name'],
            ],
        ],
        'products' => [
            'key'             => 'products',
            'title'           => 'Product',
            'singular'        => 'Product',
            'hide_in_sidebar' => true, // shown under Inventory
            'table'           => 'master_products',
            'folder'          => 'products',
            'icon'            => 'fa-cube',
            'color'           => '#2563EB',
            'name_field'      => 'name',
            'list_columns' => [
                ['key' => 'name', 'label' => 'Product Name'],
                ['key' => 'hsn', 'label' => 'HSN'],
                ['key' => 'unit', 'label' => 'Unit'],
                ['key' => 'gst_rate', 'label' => 'GST %'],
                ['key' => '_variants', 'label' => 'Variants', 'virtual' => true],
                ['key' => 'product_category_id', 'label' => 'Category', 'fk_table' => 'product_categories'],
                ['key' => 'product_subcategory_id', 'label' => 'Subcategory', 'fk_table' => 'product_subcategories'],
            ],
            'list_class' => 'crm-dt-products',
            'fields' => [
                ['name' => 'product_category_id', 'label' => 'Product Category', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'product_categories', 'bind' => 'int'],
                ['name' => 'product_subcategory_id', 'label' => 'Product Sub Category', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'product_subcategories', 'bind' => 'int',
                    'parent' => 'product_category_id', 'parent_key' => 'product_category_id'],
                ['name' => 'name', 'label' => 'Product Name', 'type' => 'text', 'required' => true, 'span' => 1],
                ['name' => 'product_tax_id', 'label' => 'Product Tax', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'product_tax', 'bind' => 'int'],
                ['name' => 'order_unit_id', 'label' => 'Order Unit', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'units', 'bind' => 'int'],
                ['name' => 'hsn', 'label' => 'HSN Code', 'type' => 'text', 'required' => false, 'span' => 1, 'placeholder' => 'Enter HSN Code'],
                ['name' => 'min_stock_qty', 'label' => 'Min Stock', 'type' => 'number', 'required' => false, 'span' => 1,
                    'step' => '0.001', 'bind' => 'float', 'default' => '0', 'help' => 'Used when product has no variants'],
                ['name' => 'max_stock_qty', 'label' => 'Max Stock', 'type' => 'number', 'required' => false, 'span' => 1,
                    'step' => '0.001', 'bind' => 'float', 'default' => '0', 'help' => 'Used when product has no variants'],
                ['name' => 'attachment', 'label' => 'Attachment', 'type' => 'file', 'required' => false, 'span' => 1,
                    'accept' => '.jpg,.jpeg,.png,.webp,.pdf'],
                ['name' => 'video_link', 'label' => 'Video Link', 'type' => 'text', 'required' => false, 'span' => 1,
                    'placeholder' => 'https://youtube.com/... or video URL'],
                ['name' => 'product_variant_picker', 'label' => 'Product Variant', 'type' => 'select', 'required' => false, 'span' => 1,
                    'options_from' => 'product_variant_masters', 'bind' => 'int', 'virtual' => true,
                    'help' => 'Select from master to add a variant row below'],
                // Kept for SO/quotation compatibility — synced from order unit on save
                ['name' => 'unit', 'label' => 'Unit', 'type' => 'hidden'],
                ['name' => 'display_unit_id', 'label' => 'Display Unit', 'type' => 'hidden', 'bind' => 'int', 'default' => '0'],
                ['name' => 'price', 'label' => 'Price', 'type' => 'hidden', 'bind' => 'float', 'default' => '0'],
                ['name' => 'gst_rate', 'label' => 'GST Rate (%)', 'type' => 'hidden', 'bind' => 'float', 'default' => '0'],
                ['name' => 'code', 'label' => 'Code', 'type' => 'hidden'],
            ],
            'filters' => [
                ['name' => 'product_category_id', 'label' => 'Category', 'type' => 'select', 'options_from' => 'product_categories'],
                ['name' => 'product_subcategory_id', 'label' => 'Subcategory', 'type' => 'select', 'options_from' => 'product_subcategories',
                    'parent' => 'product_category_id', 'parent_key' => 'product_category_id'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Product name, code or HSN'],
            ],
        ],
        'expense_categories' => [
            'key'             => 'expense_categories',
            'title'           => 'Expense Category Master',
            'singular'        => 'Expense Category',
            'hide_in_sidebar' => true, // shown under Team Management
            'table'           => 'master_expense_categories',
            'folder'          => 'expense_categories',
            'icon'            => 'fa-folder-open',
            'color'           => '#6366F1',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Category'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Category Name', 'type' => 'text', 'required' => true, 'span' => 2],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Category name'],
            ],
        ],
        'expense_subcategories' => [
            'key'             => 'expense_subcategories',
            'title'           => 'Expense Subcategory Master',
            'singular'        => 'Expense Subcategory',
            'hide_in_sidebar' => true, // shown under Team Management
            'table'           => 'master_expense_subcategories',
            'folder'          => 'expense_subcategories',
            'icon'            => 'fa-folder-tree',
            'color'           => '#8B5CF6',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Subcategory'],
                ['key' => 'category_id', 'label' => 'Category', 'fk_table' => 'expense_categories'],
                ['key' => 'expense_type', 'label' => 'Type'],
                ['key' => '_amount', 'label' => 'Amount'],
                ['key' => '_employees', 'label' => 'Employees'],
                ['key' => 'is_image_required', 'label' => 'Image'],
            ],
            'fields' => [
                ['name' => 'category_id', 'label' => 'Category', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'expense_categories', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'Subcategory Name', 'type' => 'text', 'required' => true, 'span' => 1],
                ['name' => 'employee_ids', 'label' => 'Employees', 'type' => 'multiselect', 'required' => false, 'span' => 1,
                    'virtual' => true, 'options_from' => 'users', 'placeholder' => 'Select Employees'],
                ['name' => 'expense_type', 'label' => 'Select Type', 'type' => 'select', 'required' => true, 'span' => 1,
                    'default' => 'general',
                    'options' => [
                        'general' => 'General',
                        'kilometer' => 'KiloMeter',
                        'food' => 'Food',
                    ]],
                ['name' => 'min_amount', 'label' => 'Min Amount', 'type' => 'number', 'span' => 1, 'step' => '0.01',
                    'bind' => 'float', 'placeholder' => 'Enter Min Amount', 'default' => '',
                    'show_when' => ['expense_type' => 'general'],
                    'required_when' => ['expense_type' => 'general']],
                ['name' => 'max_amount', 'label' => 'Max Amount', 'type' => 'number', 'span' => 1, 'step' => '0.01',
                    'bind' => 'float', 'placeholder' => 'Enter Max Amount', 'default' => '',
                    'show_when' => ['expense_type' => 'general'],
                    'required_when' => ['expense_type' => 'general']],
                ['name' => 'per_km_rate', 'label' => 'Per KM Rate', 'type' => 'number', 'span' => 2, 'step' => '0.01',
                    'bind' => 'float', 'placeholder' => 'Enter Per KM Rate', 'default' => '',
                    'show_when' => ['expense_type' => 'kilometer'],
                    'required_when' => ['expense_type' => 'kilometer']],
                ['name' => 'fix_amount', 'label' => 'Fix Amount', 'type' => 'number', 'span' => 2, 'step' => '0.01',
                    'bind' => 'float', 'placeholder' => 'Enter Fix Amount', 'default' => '',
                    'show_when' => ['expense_type' => 'food'],
                    'required_when' => ['expense_type' => 'food']],
                ['name' => 'is_image_required', 'label' => 'Is Image Required?', 'type' => 'checkbox', 'span' => 3,
                    'default' => 0, 'hide_label' => true, 'checkbox_label' => 'Is Image Required?',
                    'help' => 'Tick this if the user must upload a bill/receipt image for this expense.',
                    'show_when' => ['expense_type' => ['general', 'kilometer', 'food']]],
            ],
            'filters' => [
                ['name' => 'category_id', 'label' => 'Category', 'type' => 'select', 'options_from' => 'expense_categories'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Subcategory name'],
            ],
        ],
        'leave_types' => [
            'key'             => 'leave_types',
            'title'           => 'Leave Type Master',
            'singular'        => 'Leave Type',
            'hide_in_sidebar' => true, // shown under Team Management
            'table'           => 'master_leave_types',
            'folder'          => 'leave_types',
            'icon'            => 'fa-umbrella-beach',
            'color'           => '#14B8A6',
            'name_field'      => 'name',
            'sortable'        => true,
            'list_columns' => [
                ['key' => 'name', 'label' => 'Leave Type'],
                ['key' => 'days_allowed', 'label' => 'Days Allowed'],
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Leave Type Name', 'type' => 'text', 'required' => true, 'span' => 2],
                ['name' => 'days_allowed', 'label' => 'Days Allowed', 'type' => 'number', 'required' => false, 'span' => 1, 'step' => '0.01', 'bind' => 'float'],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Leave type name'],
            ],
        ],
        'product_variants' => [
            'key'             => 'product_variants',
            'title'           => 'Product Variant Lines',
            'singular'        => 'Product Variant Line',
            'hide_in_sidebar' => true,
            'table'        => 'master_product_variants',
            'folder'       => 'product_variants',
            'icon'         => 'fa-cubes',
            'color'        => '#059669',
            'name_field'   => 'name',
            'sortable'     => true,
            'list_columns' => [
                ['key' => 'product_id', 'label' => 'Product', 'fk_table' => 'products'],
                ['key' => 'name', 'label' => 'Variant Name'],
                ['key' => 'code', 'label' => 'Code'],
                ['key' => 'price', 'label' => 'Price'],
            ],
            'fields' => [
                ['name' => 'product_id', 'label' => 'Product', 'type' => 'select', 'required' => true, 'span' => 1,
                    'options_from' => 'products', 'bind' => 'int'],
                ['name' => 'name', 'label' => 'Variant Name', 'type' => 'text', 'required' => true, 'span' => 1, 'help' => 'e.g. 500ml, Red, 10W'],
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => false, 'span' => 1],
                ['name' => 'price', 'label' => 'Price (₹)', 'type' => 'number', 'required' => false, 'span' => 1, 'step' => '0.01', 'bind' => 'float'],
            ],
            'filters' => [
                ['name' => 'product_id', 'label' => 'Product', 'type' => 'select', 'options_from' => 'products'],
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'placeholder' => 'Variant name or code'],
            ],
        ],
    ];
}

function getMasterConfig($key)
{
    $all = getMastersConfig();
    return $all[$key] ?? null;
}
