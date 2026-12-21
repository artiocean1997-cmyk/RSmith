<?php
/**
 * Ocean CRM — Database Sync
 * All CREATE / ALTER / rename table SQL managed here.
 */
require_once __DIR__ . '/../config/config.php';
/**
 * Logged-in user id for audit columns (safe without auth.php)
 */
function auditUserId()
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

/**
 * Bump when schema / rename / required columns change.
 * Stored in a local file (not a DB column) so sync can skip heavy work.
 */
function getDbSchemaVersion()
{
    return 120; // master_product_tax: platform
}

function dbUserTrackingTypeComment()
{
    return '1 = Login, 2 = LogOut, 3 = Attendance In, 4 = Attendance Out, 5 = Attendance Auto Out, '
        . '6 = Expense Add, 7 = Complain Add, 8 = Leave Add, '
        . '12 = Visit Start, 13 = Visit End, 14 = Visit Delete, 15 = Inquiry Add, 16 = Inquiry Edit, 17 = Inquiry Delete, '
        . '18 = Customer Add, 19 = Customer Edit, 20 = Customer Delete, 21 = Follow up Add, 22 = Follow up Edit, '
        . '23 = Follow up Delete, 24 = Tracking Sync, 25 = Visit In Process, 26 = Live Tracking, 27 = Order Add, '
        . '28 = Order Edit, 29 = Order Delete, 30 = Quotation Add, 31 = Quotation Edit, 32 = Quotation Delete';
}

/**
 * Standard audit columns — fixed sequence for all tables
 * created_by → created_at → updated_at → updated_by → deleted_at → deleted_by
 */
function dbAuditColumnDefs()
{
    return [
        'created_by' => 'INT NOT NULL DEFAULT 0',
        'created_at' => 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP',
        'updated_at' => 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        'updated_by' => 'INT NOT NULL DEFAULT 0',
        'deleted_at' => 'DATETIME NULL DEFAULT NULL',
        'deleted_by' => 'INT NOT NULL DEFAULT 0',
    ];
}

/**
 * Ensure audit columns exist and sit at table end in proper sequence.
 */
function dbEnsureAuditColumnsOrdered(mysqli $conn, $table, array &$log)
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    if ($table === '' || !dbTableExists($conn, $table)) {
        return;
    }

    $defs = dbAuditColumnDefs();
    $auditNames = array_keys($defs);
    $hadDeletedAt = in_array('deleted_at', dbTableColumns($conn, $table), true);

    foreach ($defs as $col => $def) {
        dbAddColumnIfMissing($conn, $table, $col, $def, $log);
    }

    $addedDeletedAt = !$hadDeletedAt
        && in_array('deleted_at', dbTableColumns($conn, $table), true);

    $cols = dbTableColumns($conn, $table);
    $suffix = array_slice($cols, -count($auditNames));
    if ($suffix === $auditNames) {
        return $addedDeletedAt;
    }

    $lastBusiness = null;
    foreach ($cols as $c) {
        if (!in_array($c, $auditNames, true)) {
            $lastBusiness = $c;
        }
    }

    $after = $lastBusiness;
    foreach ($defs as $col => $def) {
        if ($after === null) {
            $sql = "ALTER TABLE `{$table}` MODIFY COLUMN `{$col}` {$def} FIRST";
        } else {
            $sql = "ALTER TABLE `{$table}` MODIFY COLUMN `{$col}` {$def} AFTER `{$after}`";
        }
        $ok = $conn->query($sql);
        $log[] = [
            'type' => $ok ? 'ok' : 'error',
            'msg'  => ($ok ? 'Reordered' : 'Failed reorder') . " {$table}.{$col}"
                . ($ok ? '' : (': ' . $conn->error)),
        ];
        if ($ok) {
            $after = $col;
            dbTableColumnsCacheClear($table);
        } else {
            break;
        }
    }

    return $addedDeletedAt;
}

/**
 * Normalize create-source platform: web panel = web, Android app = android
 */
function normalizeApiPlatform($value, $default = 'web')
{
    $p = strtolower(trim((string) $value));
    if (in_array($p, ['web', 'android'], true)) {
        return $p;
    }
    return $default;
}

function dbStatusActive()
{
    return 'active';
}

function dbStatusInactive()
{
    return 'inactive';
}

function dbIsStatusActive($v)
{
    if (is_bool($v)) {
        return $v;
    }
    if (is_numeric($v)) {
        return (int) $v === 1;
    }
    $s = strtolower(trim((string) $v));
    return $s === 'active' || $s === '1' || $s === 'true' || $s === 'yes';
}

/**
 * Form/API value → DB status string (active|inactive)
 */
function dbNormalizeRecordStatus($value, $defaultActive = true)
{
    if ($value === null || $value === '') {
        return $defaultActive ? dbStatusActive() : dbStatusInactive();
    }
    return dbIsStatusActive($value) ? dbStatusActive() : dbStatusInactive();
}

/**
 * DB record status → API label active|inactive
 */
function apiRecordStatusLabel($dbStatus)
{
    return dbIsStatusActive($dbStatus) ? dbStatusActive() : dbStatusInactive();
}

/**
 * API filter: active | inactive | all
 * Aliases: deleted/0 → inactive, 1 → active
 */
function apiNormalizeRecordStatusFilter($value, $default = 'active')
{
    $s = strtolower(trim((string) $value));
    if ($s === 'deleted' || $s === '0') {
        $s = 'inactive';
    } elseif ($s === '1') {
        $s = 'active';
    }
    if (!in_array($s, ['active', 'inactive', 'all'], true)) {
        return $default;
    }
    return $s;
}

/**
 * Convert status column on every table: TINYINT/INT 1|0 → VARCHAR active|inactive
 */
function dbMigrateStatusActiveInactive(mysqli $conn, array &$log)
{
    $tables = getDbExpectedTables();
    foreach ($tables as $table) {
        if (!dbTableExists($conn, $table)) {
            continue;
        }
        $cols = dbTableColumns($conn, $table);
        if (!in_array('status', $cols, true)) {
            continue;
        }
        $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE 'status'");
        $info = $res ? $res->fetch_assoc() : null;
        if (!$info) {
            continue;
        }
        $type = strtolower((string) ($info['Type'] ?? ''));
        $isString = (strpos($type, 'varchar') !== false
            || strpos($type, 'char') !== false
            || strpos($type, 'enum') !== false
            || strpos($type, 'text') !== false);

        if (!$isString) {
            // Change type first (keeps 1 → '1', 0 → '0'); avoid pre-UPDATE that can zero-out rows
            $ok = $conn->query(
                "ALTER TABLE `{$table}`
                 MODIFY COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'active'"
            );
            $log[] = [
                'type' => $ok ? 'ok' : 'error',
                'msg'  => ($ok ? 'status → VARCHAR' : 'Failed status VARCHAR') . " {$table}"
                    . ($ok ? '' : (': ' . $conn->error)),
            ];
            if ($ok) {
                dbTableColumnsCacheClear($table);
                $cols = dbTableColumns($conn, $table);
            } else {
                continue;
            }
        }

        $hasDeletedAt = in_array('deleted_at', $cols, true);

        // Map legacy 1/0/'deleted' → active|inactive
        $okMap = $conn->query(
            "UPDATE `{$table}`
             SET status = CASE
                 WHEN LOWER(TRIM(CAST(status AS CHAR))) IN ('1', 'active', 'true', 'yes') THEN 'active'
                 WHEN LOWER(TRIM(CAST(status AS CHAR))) IN ('0', 'inactive', 'deleted', 'false', 'no') THEN 'inactive'
                 WHEN status IS NULL OR TRIM(CAST(status AS CHAR)) = '' THEN 'active'
                 ELSE status
             END"
        );
        if (!$okMap) {
            $log[] = [
                'type' => 'error',
                'msg'  => "Failed map status on {$table}: " . $conn->error,
            ];
            continue;
        }

        // Soft-delete tables: deleted_at is source of truth (also heals bad migrations)
        if ($hasDeletedAt) {
            $sql = "UPDATE `{$table}`
                    SET status = IF(deleted_at IS NULL, 'active', 'inactive')";
        } else {
            $sql = "UPDATE `{$table}` SET status = status"; // no-op; mapped above
        }
        $okUp = $conn->query($sql);
        if ($okUp) {
            $log[] = ['type' => 'ok', 'msg' => "status values normalized on {$table}"];
        } else {
            $log[] = [
                'type' => 'error',
                'msg'  => "Failed normalize status on {$table}: " . $conn->error,
            ];
        }
    }
}

function dbSchemaStampPath()
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir . DIRECTORY_SEPARATOR . 'db_schema.version';
}

/**
 * Full schema definitions (used tables only)
 */
function getDbSchemaSql()
{
    return [
        'company_settings' =>
            "CREATE TABLE IF NOT EXISTS company_settings (
                id INT PRIMARY KEY DEFAULT 1,
                company_name VARCHAR(150) NOT NULL DEFAULT 'Ocean CRM',
                company_logo VARCHAR(255) DEFAULT NULL,
                login_logo VARCHAR(255) DEFAULT NULL,
                dashboard_logo VARCHAR(255) DEFAULT NULL,
                favicon VARCHAR(255) DEFAULT NULL,
                letterhead VARCHAR(255) DEFAULT NULL,
                inquiry_no_prefix VARCHAR(40) NOT NULL DEFAULT 'INQ',
                inquiry_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                employee_code_prefix VARCHAR(40) NOT NULL DEFAULT 'EMP',
                employee_code_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                customer_code_prefix VARCHAR(40) NOT NULL DEFAULT 'CUST',
                customer_code_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                vendor_code_prefix VARCHAR(40) NOT NULL DEFAULT 'VND',
                quotation_no_prefix VARCHAR(40) NOT NULL DEFAULT 'QT',
                quotation_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                sales_order_no_prefix VARCHAR(40) NOT NULL DEFAULT 'SO',
                sales_order_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                dispatch_no_prefix VARCHAR(40) NOT NULL DEFAULT 'DSP',
                dispatch_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                packing_slip_no_prefix VARCHAR(40) NOT NULL DEFAULT 'PK',
                packing_slip_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                price_list_no_prefix VARCHAR(40) NOT NULL DEFAULT 'PL',
                price_list_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                visit_no_prefix VARCHAR(40) NOT NULL DEFAULT 'VT',
                visit_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                complain_no_prefix VARCHAR(40) NOT NULL DEFAULT 'CMP',
                complain_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                purchase_order_no_prefix VARCHAR(40) NOT NULL DEFAULT 'PO',
                purchase_order_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                inward_no_prefix VARCHAR(40) NOT NULL DEFAULT 'INW',
                inward_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                stock_transfer_no_prefix VARCHAR(40) NOT NULL DEFAULT 'ST',
                stock_transfer_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                expense_no_prefix VARCHAR(40) NOT NULL DEFAULT 'EXP',
                expense_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                leave_no_prefix VARCHAR(40) NOT NULL DEFAULT 'LV',
                leave_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
                phone_max_length INT NOT NULL DEFAULT 15,
                inquiry_attachment_types VARCHAR(255) NOT NULL DEFAULT 'jpg,jpeg,png,webp,pdf',
                header_details TEXT DEFAULT NULL,
                footer_details TEXT DEFAULT NULL,
                email VARCHAR(150) DEFAULT NULL,
                phone VARCHAR(30) DEFAULT NULL,
                address VARCHAR(255) DEFAULT NULL,
                city VARCHAR(100) DEFAULT NULL,
                state VARCHAR(100) DEFAULT NULL,
                pincode VARCHAR(20) DEFAULT NULL,
                gstin VARCHAR(30) DEFAULT NULL,
                website VARCHAR(150) DEFAULT NULL,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'users' =>
            "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                full_name VARCHAR(100) NOT NULL,
                employee_code VARCHAR(50) DEFAULT NULL,
                department_id INT NULL,
                role_id INT NULL,
                employee_id INT NULL,
                reports_to INT NOT NULL DEFAULT 0,
                designation_id INT NOT NULL DEFAULT 0,
                branch_id INT NOT NULL DEFAULT 0,
                apply_geofence TINYINT(1) NOT NULL DEFAULT 0,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                address VARCHAR(255) DEFAULT NULL,
                profile_image VARCHAR(255) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                email VARCHAR(150) DEFAULT NULL,
                min_working_start_time TIME NOT NULL DEFAULT '09:00:00',
                max_working_start_time TIME NOT NULL DEFAULT '21:00:00',
                working_end_time TIME NOT NULL DEFAULT '19:00:00',
                last_latitude VARCHAR(40) DEFAULT NULL,
                last_longitude VARCHAR(40) DEFAULT NULL,
                last_location_address VARCHAR(500) DEFAULT NULL,
                last_location_at DATETIME NULL DEFAULT NULL,
                last_location_platform VARCHAR(20) DEFAULT NULL,
                device_brand VARCHAR(100) DEFAULT NULL,
                device_model VARCHAR(150) DEFAULT NULL,
                device_id VARCHAR(150) DEFAULT NULL,
                device_sdk VARCHAR(20) DEFAULT NULL,
                device_version_code VARCHAR(40) DEFAULT NULL,
                device_host VARCHAR(150) DEFAULT NULL,
                device_serial VARCHAR(100) DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_users_role (role_id),
                INDEX idx_users_employee (employee_id),
                INDEX idx_users_reports_to (reports_to),
                INDEX idx_users_designation (designation_id),
                INDEX idx_users_branch (branch_id),
                INDEX idx_users_apply_geofence (apply_geofence),
                INDEX idx_users_country (country_id),
                INDEX idx_users_state (state_id),
                INDEX idx_users_city (city_id),
                INDEX idx_users_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'roles' =>
            "CREATE TABLE IF NOT EXISTS roles (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(50) DEFAULT NULL,
                description TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_roles_name (name),
                INDEX idx_roles_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'role_permissions' =>
            "CREATE TABLE IF NOT EXISTS role_permissions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                role_id INT NOT NULL,
                module_key VARCHAR(50) NOT NULL,
                department_id INT NOT NULL DEFAULT 0 COMMENT '0 = All Departments',
                can_view TINYINT(1) NOT NULL DEFAULT 0,
                can_add TINYINT(1) NOT NULL DEFAULT 0,
                can_edit TINYINT(1) NOT NULL DEFAULT 0,
                can_delete TINYINT(1) NOT NULL DEFAULT 0,
                can_personal_data TINYINT(1) NOT NULL DEFAULT 1,
                can_all_data TINYINT(1) NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_role_mod_dept (role_id, module_key, department_id),
                INDEX idx_rp_role (role_id),
                INDEX idx_rp_module (module_key),
                INDEX idx_rp_dept (department_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'app_role_permissions' =>
            "CREATE TABLE IF NOT EXISTS app_role_permissions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                role_id INT NOT NULL DEFAULT 0 COMMENT '0 = Admin, >0 = roles.id',
                module_key VARCHAR(50) NOT NULL,
                can_add TINYINT(1) NOT NULL DEFAULT 0,
                can_view TINYINT(1) NOT NULL DEFAULT 0,
                can_update TINYINT(1) NOT NULL DEFAULT 0,
                can_delete TINYINT(1) NOT NULL DEFAULT 0,
                can_restore TINYINT(1) NOT NULL DEFAULT 0,
                can_personal_data TINYINT(1) NOT NULL DEFAULT 0,
                can_approval TINYINT(1) NOT NULL DEFAULT 0,
                can_all_data TINYINT(1) NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_app_role_mod (role_id, module_key),
                INDEX idx_arp_role (role_id),
                INDEX idx_arp_module (module_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_countries' =>
            "CREATE TABLE IF NOT EXISTS master_countries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(10) DEFAULT NULL,
                currency_symbol VARCHAR(16) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_countries_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_states' =>
            "CREATE TABLE IF NOT EXISTS master_states (
                id INT AUTO_INCREMENT PRIMARY KEY,
                country_id INT NOT NULL,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_states_status (status),
                INDEX idx_states_country (country_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_cities' =>
            "CREATE TABLE IF NOT EXISTS master_cities (
                id INT AUTO_INCREMENT PRIMARY KEY,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_cities_status (status),
                INDEX idx_cities_country (country_id),
                INDEX idx_cities_state (state_id),
                INDEX idx_cities_status_state (status, state_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_areas' =>
            "CREATE TABLE IF NOT EXISTS master_areas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_areas_status (status),
                INDEX idx_areas_country (country_id),
                INDEX idx_areas_state (state_id),
                INDEX idx_areas_city (city_id),
                INDEX idx_areas_status_city (status, city_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_branches' =>
            "CREATE TABLE IF NOT EXISTS master_branches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                address VARCHAR(255) DEFAULT NULL,
                latitude DECIMAL(10,7) NOT NULL DEFAULT 0,
                longitude DECIMAL(10,7) NOT NULL DEFAULT 0,
                radiance DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'Radius in meters',
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_branches_status (status),
                INDEX idx_branches_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_departments' =>
            "CREATE TABLE IF NOT EXISTS master_departments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_departments_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_designations' =>
            "CREATE TABLE IF NOT EXISTS master_designations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                department_id INT NOT NULL DEFAULT 0,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_designations_status (status),
                INDEX idx_designations_dept (department_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_categories' =>
            "CREATE TABLE IF NOT EXISTS master_product_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                platform VARCHAR(20) NOT NULL DEFAULT 'web',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_categories_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_subcategories' =>
            "CREATE TABLE IF NOT EXISTS master_product_subcategories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_category_id INT NOT NULL DEFAULT 0,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                platform VARCHAR(20) NOT NULL DEFAULT 'web',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_subcategories_status (status),
                INDEX idx_product_subcategories_cat (product_category_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_products' =>
            "CREATE TABLE IF NOT EXISTS master_products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_category_id INT NOT NULL DEFAULT 0,
                product_subcategory_id INT NOT NULL DEFAULT 0,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                hsn VARCHAR(40) DEFAULT NULL,
                unit VARCHAR(40) DEFAULT NULL,
                order_unit_id INT NOT NULL DEFAULT 0,
                display_unit_id INT NOT NULL DEFAULT 0,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                product_tax_id INT NOT NULL DEFAULT 0,
                min_stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                max_stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                attachment VARCHAR(255) DEFAULT NULL,
                video_link VARCHAR(500) DEFAULT NULL,
                description TEXT DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_products_status (status),
                INDEX idx_products_cat (product_category_id),
                INDEX idx_products_sub (product_subcategory_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_variant_masters' =>
            "CREATE TABLE IF NOT EXISTS master_product_variant_masters (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                platform VARCHAR(20) NOT NULL DEFAULT 'web',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_variant_masters_status (status),
                INDEX idx_product_variant_masters_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_variants' =>
            "CREATE TABLE IF NOT EXISTS master_product_variants (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                description VARCHAR(255) DEFAULT NULL,
                weight DECIMAL(12,3) NOT NULL DEFAULT 0.000,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                min_stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                max_stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                including_gst TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_variants_status (status),
                INDEX idx_product_variants_product (product_id),
                INDEX idx_product_variants_master (variant_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_inquiry_statuses' =>
            "CREATE TABLE IF NOT EXISTS master_inquiry_statuses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                color VARCHAR(20) DEFAULT NULL,
                text_color VARCHAR(20) DEFAULT NULL,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_inquiry_statuses_status (status),
                INDEX idx_inquiry_statuses_sort (sort_order),
                INDEX idx_inquiry_statuses_default (is_default)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_follow_up_reasons' =>
            "CREATE TABLE IF NOT EXISTS master_follow_up_reasons (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_fu_reasons_status (status),
                INDEX idx_fu_reasons_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_follow_up_through' =>
            "CREATE TABLE IF NOT EXISTS master_follow_up_through (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_fu_through_status (status),
                INDEX idx_fu_through_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_follow_up_statuses' =>
            "CREATE TABLE IF NOT EXISTS master_follow_up_statuses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                color VARCHAR(20) DEFAULT NULL,
                text_color VARCHAR(20) DEFAULT NULL,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_follow_up_statuses_status (status),
                INDEX idx_follow_up_statuses_sort (sort_order),
                INDEX idx_follow_up_statuses_default (is_default)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_inquiry_sources' =>
            "CREATE TABLE IF NOT EXISTS master_inquiry_sources (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                color VARCHAR(20) DEFAULT NULL,
                text_color VARCHAR(20) DEFAULT NULL,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_inquiry_sources_status (status),
                INDEX idx_inquiry_sources_sort (sort_order),
                INDEX idx_inquiry_sources_default (is_default)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_customer_types' =>
            "CREATE TABLE IF NOT EXISTS master_customer_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_customer_types_status (status),
                INDEX idx_customer_types_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_terms_conditions' =>
            "CREATE TABLE IF NOT EXISTS master_terms_conditions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                content TEXT DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_terms_status (status),
                INDEX idx_terms_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_tax' =>
            "CREATE TABLE IF NOT EXISTS master_product_tax (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_tax_status (status),
                INDEX idx_product_tax_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_transport_by' =>
            "CREATE TABLE IF NOT EXISTS master_transport_by (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_transport_by_status (status),
                INDEX idx_transport_by_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_transporter_details' =>
            "CREATE TABLE IF NOT EXISTS master_transporter_details (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transport_by_id INT NOT NULL DEFAULT 0,
                name VARCHAR(200) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_transporter_det_status (status),
                INDEX idx_transporter_det_sort (sort_order),
                INDEX idx_transporter_det_transport (transport_by_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inquiries' =>
            "CREATE TABLE IF NOT EXISTS inquiries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inquiry_no VARCHAR(40) NOT NULL,
                inquiry_date DATE NOT NULL,
                customer_name VARCHAR(150) NOT NULL,
                contact_person_name VARCHAR(150) DEFAULT NULL,
                company_name VARCHAR(150) DEFAULT NULL,
                gstin VARCHAR(30) DEFAULT NULL,
                apply_gst TINYINT(1) NOT NULL DEFAULT 1,
                email VARCHAR(150) DEFAULT NULL,
                website VARCHAR(255) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                whatsapp VARCHAR(40) DEFAULT NULL,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                address VARCHAR(255) DEFAULT NULL,
                requirement_details TEXT DEFAULT NULL,
                inquiry_status_id INT NOT NULL DEFAULT 0,
                follow_up_status_id INT NOT NULL DEFAULT 0,
                inquiry_source_id INT NOT NULL DEFAULT 0,
                follow_up_date DATE DEFAULT NULL,
                assign_to INT NOT NULL DEFAULT 0,
                customer_id INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                platform VARCHAR(20) NOT NULL DEFAULT 'web',
                integration_uid VARCHAR(160) DEFAULT NULL COMMENT 'platform:external_id for 3rd-party dedupe',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                attachment VARCHAR(255) DEFAULT NULL,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_inquiries_no (inquiry_no),
                UNIQUE KEY uq_inquiries_integration_uid (integration_uid),
                INDEX idx_inquiries_status (status),
                INDEX idx_inquiries_inq_status (inquiry_status_id),
                INDEX idx_inquiries_fu_status (follow_up_status_id),
                INDEX idx_inquiries_source (inquiry_source_id),
                INDEX idx_inquiries_date (inquiry_date),
                INDEX idx_inquiries_fu_date (follow_up_date),
                INDEX idx_inquiries_created_by (created_by),
                INDEX idx_inquiries_assign_to (assign_to),
                INDEX idx_inquiries_customer (customer_id),
                INDEX idx_inquiries_country (country_id),
                INDEX idx_inquiries_state (state_id),
                INDEX idx_inquiries_city (city_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inquiry_follow_ups' =>
            "CREATE TABLE IF NOT EXISTS inquiry_follow_ups (
                id INT AUTO_INCREMENT PRIMARY KEY,
                followup_type VARCHAR(20) NOT NULL DEFAULT 'inquiry',
                inquiry_id INT NOT NULL DEFAULT 0,
                customer_id INT NOT NULL DEFAULT 0,
                follow_up_date DATE NOT NULL,
                follow_up_time TIME DEFAULT NULL,
                follow_up_status_id INT NOT NULL DEFAULT 0,
                follow_up_reason_id INT NOT NULL DEFAULT 0,
                follow_up_through_id INT NOT NULL DEFAULT 0,
                follow_up_through VARCHAR(40) DEFAULT NULL,
                follow_up_details TEXT DEFAULT NULL,
                inquiry_status_id INT NOT NULL DEFAULT 0,
                notes TEXT DEFAULT NULL,
                response TEXT DEFAULT NULL,
                follow_up_action VARCHAR(40) DEFAULT NULL,
                response_at DATETIME DEFAULT NULL,
                response_by INT NOT NULL DEFAULT 0,
                reminder_at DATETIME DEFAULT NULL,
                reminder_sent TINYINT(1) NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_fu_inquiry (inquiry_id),
                INDEX idx_fu_customer (customer_id),
                INDEX idx_fu_type (followup_type),
                INDEX idx_fu_date (follow_up_date),
                INDEX idx_fu_reminder (reminder_at, reminder_sent),
                INDEX idx_fu_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'customers' =>
            "CREATE TABLE IF NOT EXISTS customers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_code VARCHAR(40) NOT NULL,
                customer_type_id INT NOT NULL DEFAULT 0,
                price_list_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL,
                contact_person VARCHAR(150) DEFAULT NULL,
                gstin VARCHAR(30) DEFAULT NULL,
                apply_gst TINYINT(1) NOT NULL DEFAULT 1,
                email VARCHAR(150) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                whatsapp VARCHAR(40) DEFAULT NULL,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                address VARCHAR(255) DEFAULT NULL,
                billing_address TEXT DEFAULT NULL,
                shipping_address TEXT DEFAULT NULL,
                transport_by VARCHAR(150) DEFAULT NULL,
                transporter_detail TEXT DEFAULT NULL,
                terms_conditions TEXT DEFAULT NULL,
                remarks TEXT DEFAULT NULL,
                inquiry_id INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_customers_code (customer_code),
                INDEX idx_customers_status (status),
                INDEX idx_customers_type (customer_type_id),
                INDEX idx_customers_inquiry (inquiry_id),
                INDEX idx_customers_phone (phone),
                INDEX idx_customers_name (customer_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inquiry_products' =>
            "CREATE TABLE IF NOT EXISTS inquiry_products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inquiry_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                qty DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                requirements VARCHAR(500) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_inquiry_products_inq (inquiry_id),
                INDEX idx_inquiry_products_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'quotation' =>
            "CREATE TABLE IF NOT EXISTS quotation (
                id INT AUTO_INCREMENT PRIMARY KEY,
                quotation_no VARCHAR(40) NOT NULL,
                transport_by_id INT NOT NULL DEFAULT 0,
                transport_details_id INT NOT NULL DEFAULT 0,
                terms_condition_id INT NOT NULL DEFAULT 0,
                quotation_date DATE NOT NULL,
                expiry_date DATE DEFAULT NULL,
                inquiry_id INT NOT NULL DEFAULT 0,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL,
                company_name VARCHAR(150) DEFAULT NULL,
                gstin VARCHAR(30) DEFAULT NULL,
                apply_gst TINYINT(1) NOT NULL DEFAULT 1,
                email VARCHAR(150) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                whatsapp VARCHAR(40) DEFAULT NULL,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                address VARCHAR(255) DEFAULT NULL,
                billing_address TEXT DEFAULT NULL,
                shipping_address TEXT DEFAULT NULL,
                transport_by VARCHAR(150) DEFAULT NULL,
                transporter_detail TEXT DEFAULT NULL,
                terms_conditions TEXT DEFAULT NULL,
                remarks TEXT DEFAULT NULL,
                subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                tax_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                transport_charges DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                freight_charges DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                cash_discount_percentage DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                cash_discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                additional_discount_percentage DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                additional_discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                taxable_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                is_tcs_applicable TINYINT(1) NOT NULL DEFAULT 0,
                tcs_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                round_off DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                grand_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_quotation_no (quotation_no),
                INDEX idx_quotation_status (status),
                INDEX idx_quotation_inquiry (inquiry_id),
                INDEX idx_quotation_customer (customer_id),
                INDEX idx_quotation_created_by (created_by),
                INDEX idx_quotation_date (quotation_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'quotation_items' =>
            "CREATE TABLE IF NOT EXISTS quotation_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                quotation_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                description VARCHAR(500) DEFAULT NULL,
                hsn VARCHAR(40) DEFAULT NULL,
                unit VARCHAR(40) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                discount_flat DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                discount_percentage DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                taxable_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                line_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_quotation_items_quot (quotation_id),
                INDEX idx_quotation_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_sales_statuses' =>
            "CREATE TABLE IF NOT EXISTS master_sales_statuses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                color VARCHAR(20) DEFAULT NULL,
                text_color VARCHAR(20) DEFAULT NULL,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_sales_statuses_status (status),
                INDEX idx_sales_statuses_sort (sort_order),
                INDEX idx_sales_statuses_default (is_default)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_packing_types' =>
            "CREATE TABLE IF NOT EXISTS master_packing_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_packing_types_status (status),
                INDEX idx_packing_types_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'sales_orders' =>
            "CREATE TABLE IF NOT EXISTS sales_orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sales_order_no VARCHAR(40) NOT NULL,
                sales_order_date DATE NOT NULL,
                quotation_id INT NOT NULL DEFAULT 0,
                sales_status_id INT NOT NULL DEFAULT 0,
                inquiry_id INT NOT NULL DEFAULT 0,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL,
                company_name VARCHAR(150) DEFAULT NULL,
                gstin VARCHAR(30) DEFAULT NULL,
                apply_gst TINYINT(1) NOT NULL DEFAULT 1,
                email VARCHAR(150) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                whatsapp VARCHAR(40) DEFAULT NULL,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                address VARCHAR(255) DEFAULT NULL,
                billing_address TEXT DEFAULT NULL,
                shipping_address TEXT DEFAULT NULL,
                transport_by VARCHAR(150) DEFAULT NULL,
                transporter_detail TEXT DEFAULT NULL,
                terms_condition_id INT NOT NULL DEFAULT 0,
                terms_conditions TEXT DEFAULT NULL,
                remarks TEXT DEFAULT NULL,
                subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                tax_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                transport_charges DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                freight_charges DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                grand_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_sales_order_no (sales_order_no),
                INDEX idx_sales_order_status (status),
                INDEX idx_sales_order_customer (customer_id),
                INDEX idx_sales_order_quotation (quotation_id),
                INDEX idx_sales_order_sales_status (sales_status_id),
                INDEX idx_sales_order_created_by (created_by),
                INDEX idx_sales_order_date (sales_order_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'sales_order_items' =>
            "CREATE TABLE IF NOT EXISTS sales_order_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sales_order_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                hsn VARCHAR(40) DEFAULT NULL,
                unit VARCHAR(40) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_sales_order_items_so (sales_order_id),
                INDEX idx_sales_order_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'price_list' =>
            "CREATE TABLE IF NOT EXISTS price_list (
                id INT AUTO_INCREMENT PRIMARY KEY,
                price_list_no VARCHAR(40) NOT NULL,
                title VARCHAR(200) NOT NULL,
                effective_from DATE NOT NULL,
                effective_to DATE DEFAULT NULL,
                remarks TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_price_list_no (price_list_no),
                INDEX idx_price_list_status (status),
                INDEX idx_price_list_effective_from (effective_from)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'price_list_items' =>
            "CREATE TABLE IF NOT EXISTS price_list_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                price_list_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                unit VARCHAR(40) DEFAULT NULL,
                base_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                discount_percent DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_price_list_items_list (price_list_id),
                INDEX idx_price_list_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'dispatch' =>
            "CREATE TABLE IF NOT EXISTS dispatch (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dispatch_no VARCHAR(40) NOT NULL,
                dispatch_date DATE NOT NULL,
                expected_dispatch_date DATE NULL DEFAULT NULL,
                sales_order_id INT NOT NULL DEFAULT 0,
                warehouse_id INT NOT NULL DEFAULT 0,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL DEFAULT '',
                transport_by VARCHAR(150) DEFAULT NULL,
                transporter_detail TEXT DEFAULT NULL,
                vehicle_no VARCHAR(50) DEFAULT NULL,
                lr_no VARCHAR(50) DEFAULT NULL,
                transport_number VARCHAR(80) NOT NULL DEFAULT '',
                remarks TEXT DEFAULT NULL,
                dispatch_qty_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_dispatch_no (dispatch_no),
                INDEX idx_dispatch_status (status),
                INDEX idx_dispatch_sales_order (sales_order_id),
                INDEX idx_dispatch_warehouse (warehouse_id),
                INDEX idx_dispatch_customer (customer_id),
                INDEX idx_dispatch_date (dispatch_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'dispatch_items' =>
            "CREATE TABLE IF NOT EXISTS dispatch_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dispatch_id INT NOT NULL,
                sales_order_item_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                unit VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_dispatch_items_dispatch (dispatch_id),
                INDEX idx_dispatch_items_so_item (sales_order_item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'production_orders' =>
            "CREATE TABLE IF NOT EXISTS production_orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                production_no VARCHAR(40) NOT NULL,
                sales_order_id INT NOT NULL DEFAULT 0,
                sales_order_no VARCHAR(40) NOT NULL DEFAULT '',
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL DEFAULT '',
                transfer_date DATE NOT NULL,
                due_date DATE NOT NULL,
                remarks TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_production_no (production_no),
                INDEX idx_production_status (status),
                INDEX idx_production_sales_order (sales_order_id),
                INDEX idx_production_transfer (transfer_date),
                INDEX idx_production_due (due_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'production_order_items' =>
            "CREATE TABLE IF NOT EXISTS production_order_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                production_id INT NOT NULL,
                sales_order_item_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                unit VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_production_items_production (production_id),
                INDEX idx_production_items_so_item (sales_order_item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'packing_slips' =>
            "CREATE TABLE IF NOT EXISTS packing_slips (
                id INT AUTO_INCREMENT PRIMARY KEY,
                packing_slip_no VARCHAR(40) NOT NULL,
                packing_date DATE NOT NULL,
                sales_order_id INT NOT NULL DEFAULT 0,
                dispatch_id INT NOT NULL DEFAULT 0,
                packing_type_id INT NOT NULL DEFAULT 0,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL DEFAULT '',
                packages_count INT NOT NULL DEFAULT 1,
                remarks TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_packing_slip_no (packing_slip_no),
                INDEX idx_packing_slips_status (status),
                INDEX idx_packing_slips_sales_order (sales_order_id),
                INDEX idx_packing_slips_dispatch (dispatch_id),
                INDEX idx_packing_slips_date (packing_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'packing_slip_items' =>
            "CREATE TABLE IF NOT EXISTS packing_slip_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                packing_slip_id INT NOT NULL,
                dispatch_item_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                packing_type_id INT NOT NULL DEFAULT 0,
                carton_no VARCHAR(120) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                weight DECIMAL(12,3) NOT NULL DEFAULT 0.000,
                unit VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_packing_slip_items_slip (packing_slip_id),
                INDEX idx_packing_slip_items_product (product_id),
                INDEX idx_packing_slip_items_dispatch_item (dispatch_item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_units' =>
            "CREATE TABLE IF NOT EXISTS master_units (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_units_status (status),
                INDEX idx_units_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_order_units' =>
            "CREATE TABLE IF NOT EXISTS master_order_units (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_order_units_status (status),
                INDEX idx_order_units_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_complain_types' =>
            "CREATE TABLE IF NOT EXISTS master_complain_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_complain_types_status (status),
                INDEX idx_complain_types_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_expo_categories' =>
            "CREATE TABLE IF NOT EXISTS master_expo_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_expo_categories_status (status),
                INDEX idx_expo_categories_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_expo_management' =>
            "CREATE TABLE IF NOT EXISTS master_expo_management (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(200) NOT NULL,
                expo_category_id INT NOT NULL DEFAULT 0,
                start_date DATE DEFAULT NULL,
                end_date DATE DEFAULT NULL,
                venue VARCHAR(255) DEFAULT NULL,
                expo_url VARCHAR(500) DEFAULT NULL,
                image VARCHAR(255) DEFAULT NULL,
                description TEXT DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_expo_management_status (status),
                INDEX idx_expo_management_category (expo_category_id),
                INDEX idx_expo_management_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_expo_marketing_sliders' =>
            "CREATE TABLE IF NOT EXISTS master_expo_marketing_sliders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(200) NOT NULL,
                image VARCHAR(255) DEFAULT NULL,
                link_url VARCHAR(500) DEFAULT NULL,
                expo_id INT NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_expo_sliders_status (status),
                INDEX idx_expo_sliders_expo (expo_id),
                INDEX idx_expo_sliders_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_combos' =>
            "CREATE TABLE IF NOT EXISTS master_product_combos (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                description TEXT DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_combos_status (status),
                INDEX idx_product_combos_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_product_combo_items' =>
            "CREATE TABLE IF NOT EXISTS master_product_combo_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                combo_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                unit VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_combo_items_combo (combo_id),
                INDEX idx_product_combo_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'visits' =>
            "CREATE TABLE IF NOT EXISTS visits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                visit_no VARCHAR(40) NOT NULL,
                visit_date DATE NOT NULL,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL DEFAULT '',
                purpose VARCHAR(255) DEFAULT NULL,
                notes TEXT DEFAULT NULL,
                visited_by INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_visit_no (visit_no),
                INDEX idx_visits_status (status),
                INDEX idx_visits_customer (customer_id),
                INDEX idx_visits_visited_by (visited_by),
                INDEX idx_visits_date (visit_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'complains' =>
            "CREATE TABLE IF NOT EXISTS complains (
                id INT AUTO_INCREMENT PRIMARY KEY,
                complain_no VARCHAR(40) NOT NULL,
                complain_date DATE NOT NULL,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL DEFAULT '',
                complain_type_id INT NOT NULL DEFAULT 0,
                subject VARCHAR(200) NOT NULL DEFAULT '',
                description TEXT DEFAULT NULL,
                complain_status VARCHAR(40) NOT NULL DEFAULT 'Open',
                resolution_note TEXT DEFAULT NULL,
                assigned_to INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_complain_no (complain_no),
                INDEX idx_complains_status (status),
                INDEX idx_complains_complain_status (complain_status),
                INDEX idx_complains_customer (customer_id),
                INDEX idx_complains_type (complain_type_id),
                INDEX idx_complains_assigned (assigned_to),
                INDEX idx_complains_date (complain_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_warehouses' =>
            "CREATE TABLE IF NOT EXISTS master_warehouses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                address VARCHAR(255) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_warehouses_status (status),
                INDEX idx_warehouses_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'vendors' =>
            "CREATE TABLE IF NOT EXISTS vendors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                vendor_code VARCHAR(40) NOT NULL,
                name VARCHAR(150) NOT NULL,
                company_name VARCHAR(150) DEFAULT NULL,
                email VARCHAR(150) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                whatsapp VARCHAR(40) DEFAULT NULL,
                gstin VARCHAR(30) DEFAULT NULL,
                address VARCHAR(255) DEFAULT NULL,
                pincode VARCHAR(20) DEFAULT NULL,
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_vendors_code (vendor_code),
                INDEX idx_vendors_status (status),
                INDEX idx_vendors_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'purchase_orders' =>
            "CREATE TABLE IF NOT EXISTS purchase_orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                po_no VARCHAR(40) NOT NULL,
                po_date DATE NOT NULL,
                vendor_id INT NOT NULL DEFAULT 0,
                vendor_name VARCHAR(150) NOT NULL DEFAULT '',
                warehouse_id INT NOT NULL DEFAULT 0,
                remarks TEXT DEFAULT NULL,
                subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                tax_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                grand_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                apply_gst TINYINT(1) NOT NULL DEFAULT 1,
                po_status VARCHAR(40) NOT NULL DEFAULT 'pending',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_purchase_orders_po_no (po_no),
                INDEX idx_purchase_orders_status (status),
                INDEX idx_purchase_orders_po_status (po_status),
                INDEX idx_purchase_orders_vendor (vendor_id),
                INDEX idx_purchase_orders_date (po_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'purchase_order_items' =>
            "CREATE TABLE IF NOT EXISTS purchase_order_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                purchase_order_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                hsn VARCHAR(20) DEFAULT NULL,
                unit VARCHAR(40) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                gst_rate DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_po_items_order (purchase_order_id),
                INDEX idx_po_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inwards' =>
            "CREATE TABLE IF NOT EXISTS inwards (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inward_no VARCHAR(40) NOT NULL,
                inward_date DATE NOT NULL,
                purchase_order_id INT NOT NULL DEFAULT 0,
                vendor_id INT NOT NULL DEFAULT 0,
                vendor_name VARCHAR(150) NOT NULL DEFAULT '',
                warehouse_id INT NOT NULL DEFAULT 0,
                transport_by VARCHAR(150) DEFAULT NULL,
                transporter_detail VARCHAR(255) DEFAULT NULL,
                remarks TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_inwards_inward_no (inward_no),
                INDEX idx_inwards_status (status),
                INDEX idx_inwards_po (purchase_order_id),
                INDEX idx_inwards_warehouse (warehouse_id),
                INDEX idx_inwards_date (inward_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inward_items' =>
            "CREATE TABLE IF NOT EXISTS inward_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inward_id INT NOT NULL,
                purchase_order_item_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                product_description VARCHAR(255) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                unit VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_inward_items_inward (inward_id),
                INDEX idx_inward_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'product_stock' =>
            "CREATE TABLE IF NOT EXISTS product_stock (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                qty DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_product_stock_wh_prod_var (warehouse_id, product_id, variant_id),
                INDEX idx_product_stock_warehouse (warehouse_id),
                INDEX idx_product_stock_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'product_stock_history' =>
            "CREATE TABLE IF NOT EXISTS product_stock_history (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                qty_change DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                qty_after DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                ref_type VARCHAR(40) DEFAULT NULL,
                ref_id INT NOT NULL DEFAULT 0,
                notes VARCHAR(255) DEFAULT NULL,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_stock_hist_wh (warehouse_id),
                INDEX idx_stock_hist_product (product_id),
                INDEX idx_stock_hist_ref (ref_type, ref_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'stock_transfers' =>
            "CREATE TABLE IF NOT EXISTS stock_transfers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transfer_no VARCHAR(40) NOT NULL,
                transfer_date DATE NOT NULL,
                from_warehouse_id INT NOT NULL DEFAULT 0,
                to_warehouse_id INT NOT NULL DEFAULT 0,
                remarks TEXT DEFAULT NULL,
                transfer_status VARCHAR(40) NOT NULL DEFAULT 'Pending',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_stock_transfers_no (transfer_no),
                INDEX idx_stock_transfers_status (status),
                INDEX idx_stock_transfers_transfer_status (transfer_status),
                INDEX idx_stock_transfers_date (transfer_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'stock_transfer_items' =>
            "CREATE TABLE IF NOT EXISTS stock_transfer_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                stock_transfer_id INT NOT NULL,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                unit VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_stock_transfer_items_transfer (stock_transfer_id),
                INDEX idx_stock_transfer_items_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'share_product_stock' =>
            "CREATE TABLE IF NOT EXISTS share_product_stock (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(200) DEFAULT NULL,
                warehouse_id INT NOT NULL DEFAULT 0,
                product_id INT NOT NULL DEFAULT 0,
                variant_id INT NOT NULL DEFAULT 0,
                product_name VARCHAR(200) DEFAULT NULL,
                qty DECIMAL(14,3) NOT NULL DEFAULT 0.000,
                remarks TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_share_product_stock_customer (customer_id),
                INDEX idx_share_product_stock_warehouse (warehouse_id),
                INDEX idx_share_product_stock_product (product_id),
                INDEX idx_share_product_stock_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'notifications' =>
            "CREATE TABLE IF NOT EXISTS notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                type VARCHAR(50) NOT NULL DEFAULT 'general',
                title VARCHAR(200) NOT NULL,
                message VARCHAR(500) DEFAULT NULL,
                link VARCHAR(255) DEFAULT NULL,
                ref_type VARCHAR(50) DEFAULT NULL,
                ref_id INT NOT NULL DEFAULT 0,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_notifications_user_read (user_id, is_read),
                INDEX idx_notifications_created (created_at),
                INDEX idx_notifications_ref (ref_type, ref_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'api_tokens' =>
            "CREATE TABLE IF NOT EXISTS api_tokens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                token VARCHAR(80) NOT NULL,
                api_role VARCHAR(30) NOT NULL DEFAULT '',
                device_details TEXT DEFAULT NULL,
                device_token VARCHAR(512) DEFAULT NULL,
                expires_at DATETIME DEFAULT NULL,
                last_used_at DATETIME DEFAULT NULL,
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_api_tokens_token (token),
                INDEX idx_api_tokens_user (user_id),
                INDEX idx_api_tokens_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inquiry_assign_history' =>
            "CREATE TABLE IF NOT EXISTS inquiry_assign_history (
                id INT AUTO_INCREMENT PRIMARY KEY,
                batch_id VARCHAR(40) NOT NULL DEFAULT '',
                action_type VARCHAR(30) NOT NULL DEFAULT 'assign',
                inquiry_id INT NOT NULL DEFAULT 0,
                inquiry_no VARCHAR(40) DEFAULT NULL,
                from_created_by INT NOT NULL DEFAULT 0,
                to_created_by INT NOT NULL DEFAULT 0,
                from_assign_to INT NOT NULL DEFAULT 0,
                to_assign_to INT NOT NULL DEFAULT 0,
                match_by VARCHAR(20) NOT NULL DEFAULT '',
                remarks VARCHAR(255) DEFAULT NULL,
                transferred_by INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_inq_assign_hist_inq (inquiry_id),
                INDEX idx_inq_assign_hist_batch (batch_id),
                INDEX idx_inq_assign_hist_action (action_type),
                INDEX idx_inq_assign_hist_created (created_at),
                INDEX idx_inq_assign_hist_by (transferred_by)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inquiry_status_history' =>
            "CREATE TABLE IF NOT EXISTS inquiry_status_history (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inquiry_id INT NOT NULL DEFAULT 0,
                inquiry_no VARCHAR(40) DEFAULT NULL,
                from_status_id INT NOT NULL DEFAULT 0,
                to_status_id INT NOT NULL DEFAULT 0,
                changed_by INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_inq_status_hist_inq (inquiry_id),
                INDEX idx_inq_status_hist_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'app_configurations' =>
            "CREATE TABLE IF NOT EXISTS app_configurations (
                id INT PRIMARY KEY DEFAULT 1,
                current_version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
                min_version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
                latest_version VARCHAR(30) DEFAULT NULL,
                is_maintenance_mode TINYINT(1) NOT NULL DEFAULT 0,
                maintenance_title VARCHAR(150) NOT NULL DEFAULT 'Under Maintenance',
                maintenance_message TEXT DEFAULT NULL,
                is_update_required TINYINT(1) NOT NULL DEFAULT 0,
                force_update TINYINT(1) NOT NULL DEFAULT 0,
                app_update_url VARCHAR(255) NOT NULL DEFAULT 'https://play.google.com/store/apps/details?id=com.rsmith.kitchenware',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_expense_categories' =>
            "CREATE TABLE IF NOT EXISTS master_expense_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_expense_categories_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_expense_subcategories' =>
            "CREATE TABLE IF NOT EXISTS master_expense_subcategories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                category_id INT NOT NULL DEFAULT 0,
                expense_type VARCHAR(40) NOT NULL DEFAULT 'general',
                min_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                max_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                per_km_rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                fix_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                is_image_required TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_expense_subcategories_status (status),
                INDEX idx_expense_subcategories_cat (category_id),
                INDEX idx_expense_subcategories_type (expense_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'expense_subcategory_employees' =>
            "CREATE TABLE IF NOT EXISTS expense_subcategory_employees (
                id INT AUTO_INCREMENT PRIMARY KEY,
                subcategory_id INT NOT NULL DEFAULT 0,
                user_id INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_exp_sub_emp (subcategory_id, user_id),
                INDEX idx_exp_sub_emp_sub (subcategory_id),
                INDEX idx_exp_sub_emp_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_leave_types' =>
            "CREATE TABLE IF NOT EXISTS master_leave_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                days_allowed DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_leave_types_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'attendance' =>
            "CREATE TABLE IF NOT EXISTS attendance (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL DEFAULT 0,
                attendance_date DATE NOT NULL,
                check_in TIME NULL DEFAULT NULL,
                check_out TIME NULL DEFAULT NULL,
                working_time TIME NULL DEFAULT NULL,
                attendance_status VARCHAR(40) NOT NULL DEFAULT 'Present',
                remarks TEXT DEFAULT NULL,
                check_in_latitude VARCHAR(40) DEFAULT NULL,
                check_in_longitude VARCHAR(40) DEFAULT NULL,
                check_in_address VARCHAR(255) DEFAULT NULL,
                check_in_image VARCHAR(255) DEFAULT NULL,
                check_out_latitude VARCHAR(40) DEFAULT NULL,
                check_out_longitude VARCHAR(40) DEFAULT NULL,
                check_out_address VARCHAR(255) DEFAULT NULL,
                check_out_image VARCHAR(255) DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_attendance_user_date (user_id, attendance_date),
                INDEX idx_attendance_status (status),
                INDEX idx_attendance_date (attendance_date),
                INDEX idx_attendance_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'attendance_punches' =>
            "CREATE TABLE IF NOT EXISTS attendance_punches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                attendance_id INT NOT NULL DEFAULT 0,
                user_id INT NOT NULL DEFAULT 0,
                attendance_date DATE NOT NULL,
                check_in TIME NULL DEFAULT NULL,
                check_out TIME NULL DEFAULT NULL,
                working_time TIME NULL DEFAULT NULL,
                remarks TEXT DEFAULT NULL,
                check_in_latitude VARCHAR(40) DEFAULT NULL,
                check_in_longitude VARCHAR(40) DEFAULT NULL,
                check_in_address VARCHAR(255) DEFAULT NULL,
                check_in_image VARCHAR(255) DEFAULT NULL,
                check_out_latitude VARCHAR(40) DEFAULT NULL,
                check_out_longitude VARCHAR(40) DEFAULT NULL,
                check_out_address VARCHAR(255) DEFAULT NULL,
                check_out_image VARCHAR(255) DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_att_punches_user_date (user_id, attendance_date),
                INDEX idx_att_punches_attendance (attendance_id),
                INDEX idx_att_punches_status (status),
                INDEX idx_att_punches_open (user_id, attendance_date, check_out)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'user_tracking' =>
            "CREATE TABLE IF NOT EXISTS user_tracking (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL DEFAULT 0,
                type TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '" . dbUserTrackingTypeComment() . "',
                latitude VARCHAR(40) DEFAULT NULL,
                longitude VARCHAR(40) DEFAULT NULL,
                address VARCHAR(500) DEFAULT NULL,
                current_datetime DATETIME NULL DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active, inactive',
                created_by INT NOT NULL DEFAULT 0,
                updated_by INT NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                deleted_by INT NULL DEFAULT NULL,
                deleted_at DATETIME NULL DEFAULT NULL,
                INDEX idx_user_tracking_user_datetime (user_id, current_datetime),
                INDEX idx_user_tracking_type (type),
                INDEX idx_user_tracking_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'expenses' =>
            "CREATE TABLE IF NOT EXISTS expenses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                expense_no VARCHAR(40) NOT NULL,
                expense_date DATE NOT NULL,
                user_id INT NOT NULL DEFAULT 0,
                category_id INT NOT NULL DEFAULT 0,
                subcategory_id INT NOT NULL DEFAULT 0,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                km_qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                attachment VARCHAR(255) DEFAULT NULL,
                latitude VARCHAR(40) DEFAULT NULL,
                longitude VARCHAR(40) DEFAULT NULL,
                description TEXT DEFAULT NULL,
                expense_status VARCHAR(40) NOT NULL DEFAULT 'Pending',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_expenses_no (expense_no),
                INDEX idx_expenses_status (status),
                INDEX idx_expenses_user (user_id),
                INDEX idx_expenses_date (expense_date),
                INDEX idx_expenses_workflow (expense_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'leave_applications' =>
            "CREATE TABLE IF NOT EXISTS leave_applications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                leave_no VARCHAR(40) NOT NULL,
                user_id INT NOT NULL DEFAULT 0,
                leave_type_id INT NOT NULL DEFAULT 0,
                halfday_fullday VARCHAR(20) NOT NULL DEFAULT 'fullday',
                singleday_multipleday VARCHAR(20) NOT NULL DEFAULT 'singleday',
                firsthalf_secondhalf VARCHAR(20) DEFAULT NULL,
                from_date DATE NOT NULL,
                to_date DATE NOT NULL,
                fromdate_time DATETIME NULL DEFAULT NULL,
                todate_time DATETIME NULL DEFAULT NULL,
                days DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                reason TEXT DEFAULT NULL,
                attachment VARCHAR(255) DEFAULT NULL,
                latitude VARCHAR(40) DEFAULT NULL,
                longitude VARCHAR(40) DEFAULT NULL,
                leave_status VARCHAR(40) NOT NULL DEFAULT 'Pending',
                approved_by INT NOT NULL DEFAULT 0,
                approved_at DATETIME NULL DEFAULT NULL,
                reject_reason TEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_leave_applications_no (leave_no),
                INDEX idx_leave_applications_status (status),
                INDEX idx_leave_applications_user (user_id),
                INDEX idx_leave_applications_workflow (leave_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'third_party_integrations' =>
            "CREATE TABLE IF NOT EXISTS third_party_integrations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                platform VARCHAR(50) NOT NULL COMMENT 'indiamart, tradeindia, _cron',
                api_key VARCHAR(255) DEFAULT NULL,
                api_secret VARCHAR(255) DEFAULT NULL,
                access_token TEXT DEFAULT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 0,
                auto_import TINYINT(1) NOT NULL DEFAULT 0,
                import_interval INT NOT NULL DEFAULT 15 COMMENT 'Minutes between auto imports',
                last_imported_at DATETIME DEFAULT NULL,
                last_error TEXT DEFAULT NULL,
                extra_config JSON DEFAULT NULL COMMENT 'Platform-specific settings',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                UNIQUE KEY uq_platform (platform)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    ];
}

/**
 * Expected tables list
 */
function getDbExpectedTables()
{
    return array_keys(getDbSchemaSql());
}

/**
 * Legacy rename map (old → new)
 */
function getDbLegacyRenameMap()
{
    // Old / bare master names → master_* (module-name based)
    return [
        'crm_countries'    => 'master_countries',
        'crm_states'       => 'master_states',
        'crm_cities'       => 'master_cities',
        'crm_areas'        => 'master_areas',
        'crm_departments'  => 'master_departments',
        'crm_designations' => 'master_designations',
        'countries'              => 'master_countries',
        'states'                 => 'master_states',
        'cities'                 => 'master_cities',
        'areas'                  => 'master_areas',
        'departments'            => 'master_departments',
        'designations'           => 'master_designations',
        'inquiry_statuses'       => 'master_inquiry_statuses',
        'follow_up_statuses'     => 'master_follow_up_statuses',
        'follow_up_reasons'      => 'master_follow_up_reasons',
        'follow_up_through'      => 'master_follow_up_through',
        'inquiry_sources'        => 'master_inquiry_sources',
        'customer_types'         => 'master_customer_types',
        'terms_conditions'       => 'master_terms_conditions',
        'transport_by'           => 'master_transport_by',
        'transporter_details'    => 'master_transporter_details',
        'product_categories'     => 'master_product_categories',
        'product_subcategories'  => 'master_product_subcategories',
        'products'               => 'master_products',
        'product_variants'       => 'master_product_variants',
        'product_variant_masters'=> 'master_product_variant_masters',
    ];
}

function dbTableExists(mysqli $conn, $table)
{
    if (!isset($GLOBALS['__db_table_exists_cache']) || !is_array($GLOBALS['__db_table_exists_cache'])) {
        $GLOBALS['__db_table_exists_cache'] = [];
    }
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    if ($table === '') {
        return false;
    }
    if (array_key_exists($table, $GLOBALS['__db_table_exists_cache'])) {
        return (bool) $GLOBALS['__db_table_exists_cache'][$table];
    }
    $res = $conn->query("SHOW TABLES LIKE '{$table}'");
    $GLOBALS['__db_table_exists_cache'][$table] = ($res && $res->num_rows > 0);
    return (bool) $GLOBALS['__db_table_exists_cache'][$table];
}

function dbTableExistsCacheClear($table = null)
{
    if (!isset($GLOBALS['__db_table_exists_cache']) || !is_array($GLOBALS['__db_table_exists_cache'])) {
        $GLOBALS['__db_table_exists_cache'] = [];
        return;
    }
    if ($table === null) {
        $GLOBALS['__db_table_exists_cache'] = [];
        return;
    }
    unset($GLOBALS['__db_table_exists_cache'][$table]);
}

function dbTableColumnsCacheClear($table = null)
{
    if (!isset($GLOBALS['__db_table_columns_cache']) || !is_array($GLOBALS['__db_table_columns_cache'])) {
        $GLOBALS['__db_table_columns_cache'] = [];
        return;
    }
    if ($table === null) {
        $GLOBALS['__db_table_columns_cache'] = [];
        return;
    }
    unset($GLOBALS['__db_table_columns_cache'][$table]);
}

function dbTableColumns(mysqli $conn, $table)
{
    if (!isset($GLOBALS['__db_table_columns_cache']) || !is_array($GLOBALS['__db_table_columns_cache'])) {
        $GLOBALS['__db_table_columns_cache'] = [];
    }
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    if ($table === '') {
        return [];
    }
    if (isset($GLOBALS['__db_table_columns_cache'][$table])) {
        return $GLOBALS['__db_table_columns_cache'][$table];
    }
    $cols = [];
    if (!dbTableExists($conn, $table)) {
        $GLOBALS['__db_table_columns_cache'][$table] = $cols;
        return $cols;
    }
    $res = $conn->query('SHOW COLUMNS FROM `' . $table . '`');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[] = $row['Field'];
        }
    }
    $GLOBALS['__db_table_columns_cache'][$table] = $cols;
    return $cols;
}

function dbAddColumnIfMissing(mysqli $conn, $table, $column, $definition, array &$log)
{
    $cols = dbTableColumns($conn, $table);
    if (!in_array($column, $cols, true)) {
        $ok = $conn->query("ALTER TABLE `{$table}` ADD COLUMN {$column} {$definition}");
        $log[] = [
            'type' => $ok ? 'ok' : 'error',
            'msg'  => ($ok ? 'Added column' : 'Failed column') . " {$table}.{$column}" . ($ok ? '' : (': ' . $conn->error)),
        ];
        if ($ok) {
            dbTableColumnsCacheClear($table);
        }
        return (bool) $ok;
    }
    return true;
}

/**
 * Is schema already synced to current code version? (file stamp + sanity check)
 */
function dbIsSchemaCurrent(mysqli $conn)
{
    $path = dbSchemaStampPath();
    if (!is_file($path)) {
        return false;
    }
    $fileVer = (int) trim((string) @file_get_contents($path));
    if ($fileVer !== (int) getDbSchemaVersion()) {
        return false;
    }
    // Sanity: master tables renamed & latest master/follow-up tables present
    if (
        !dbTableExists($conn, 'master_countries')
        || !dbTableExists($conn, 'master_product_variants')
        || !dbTableExists($conn, 'master_product_variant_masters')
        || !dbTableExists($conn, 'master_follow_up_reasons')
        || !dbTableExists($conn, 'master_follow_up_through')
        || !dbTableExists($conn, 'inquiry_follow_ups')
        || !dbTableExists($conn, 'inquiry_status_history')
        || !dbTableExists($conn, 'quotation')
        || !dbTableExists($conn, 'quotation_items')
        || !dbTableExists($conn, 'sales_orders')
        || !dbTableExists($conn, 'master_sales_statuses')
        || !dbTableExists($conn, 'master_terms_conditions')
        || !dbTableExists($conn, 'master_transport_by')
        || !dbTableExists($conn, 'master_transporter_details')
        || !dbTableExists($conn, 'company_settings')
        || !dbTableExists($conn, 'app_configurations')
        || !dbTableExists($conn, 'master_warehouses')
        || !dbTableExists($conn, 'master_branches')
        || !dbTableExists($conn, 'vendors')
        || !dbTableExists($conn, 'purchase_orders')
        || !dbTableExists($conn, 'product_stock')
        || !dbTableExists($conn, 'attendance')
        || !dbTableExists($conn, 'attendance_punches')
        || !dbTableExists($conn, 'expenses')
        || !dbTableExists($conn, 'leave_applications')
    ) {
        return false;
    }
    $expCols = dbTableColumns($conn, 'expenses');
    if (!in_array('attachment', $expCols, true) || !in_array('km_qty', $expCols, true)
        || !in_array('latitude', $expCols, true) || !in_array('longitude', $expCols, true)) {
        return false;
    }
    $leaveCols = dbTableColumns($conn, 'leave_applications');
    if (!in_array('halfday_fullday', $leaveCols, true) || !in_array('fromdate_time', $leaveCols, true)
        || !in_array('attachment', $leaveCols, true) || !in_array('latitude', $leaveCols, true)) {
        return false;
    }
    $inqCols = dbTableColumns($conn, 'inquiries');
    if (!in_array('attachment', $inqCols, true)) {
        return false;
    }
    $coCols = dbTableColumns($conn, 'company_settings');
    if (!in_array('inquiry_attachment_types', $coCols, true)) {
        return false;
    }
    if (!in_array('favicon', $coCols, true)) {
        return false;
    }
    if (!in_array('purchase_order_no_prefix', $coCols, true)) {
        return false;
    }
    if (!in_array('expense_no_prefix', $coCols, true)) {
        return false;
    }
    if (!in_array('brand_color', $coCols, true)) {
        return false;
    }
    $attCols = dbTableColumns($conn, 'attendance');
    if (!in_array('check_in_latitude', $attCols, true)) {
        return false;
    }
    $visitCols = dbTableColumns($conn, 'visits');
    if (
        !in_array('started_at', $visitCols, true)
        || !in_array('visit_status', $visitCols, true)
        || !in_array('extra_detail', $visitCols, true)
        || !in_array('stop_image', $visitCols, true)
        || !in_array('visit_duration', $visitCols, true)
    ) {
        return false;
    }
    $fuCols = dbTableColumns($conn, 'inquiry_follow_ups');
    if (!(
        in_array('follow_up_reason_id', $fuCols, true)
        && in_array('follow_up_through', $fuCols, true)
        && in_array('follow_up_details', $fuCols, true)
        && in_array('inquiry_status_id', $fuCols, true)
        && in_array('response', $fuCols, true)
        && in_array('follow_up_action', $fuCols, true)
        && in_array('followup_type', $fuCols, true)
        && in_array('customer_id', $fuCols, true)
    )) {
        return false;
    }

    if (dbTableExists($conn, 'master_countries')) {
        $countryCols = dbTableColumns($conn, 'master_countries');
        if (!in_array('currency_symbol', $countryCols, true)) {
            return false;
        }
    }
    if (dbTableExists($conn, 'master_transporter_details')) {
        $tdCols = dbTableColumns($conn, 'master_transporter_details');
        if (!in_array('transport_by_id', $tdCols, true)) {
            return false;
        }
    }
    if (dbTableExists($conn, 'quotation')) {
        $quoCols = dbTableColumns($conn, 'quotation');
        if (!in_array('expiry_date', $quoCols, true)) {
            return false;
        }
    }
    if (dbTableExists($conn, 'master_cities')) {
        $cityCols = dbTableColumns($conn, 'master_cities');
        if (!in_array('country_id', $cityCols, true)) {
            return false;
        }
    }
    if (dbTableExists($conn, 'master_areas')) {
        $areaCols = dbTableColumns($conn, 'master_areas');
        if (!in_array('country_id', $areaCols, true) || !in_array('state_id', $areaCols, true)) {
            return false;
        }
    }
    if (dbTableExists($conn, 'users')) {
        $userCols = dbTableColumns($conn, 'users');
        if (!in_array('branch_id', $userCols, true) || in_array('is_punch', $userCols, true)) {
            return false;
        }
    }

    // api_tokens.device_details must be TEXT so login JSON (up to 2000 chars) is not truncated
    if (dbTableExists($conn, 'api_tokens')) {
        $tokCols = dbTableColumns($conn, 'api_tokens');
        if (!in_array('device_details', $tokCols, true)) {
            return false;
        }
        $ddType = dbColumnType($conn, 'api_tokens', 'device_details');
        if ($ddType === '' || strpos($ddType, 'varchar') === 0) {
            return false;
        }
    }

    return true;
}

/**
 * Lowercase MySQL column type (e.g. "text", "varchar(255)").
 */
function dbColumnType(mysqli $conn, $table, $column)
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    $column = preg_replace('/[^a-z0-9_]/', '', (string) $column);
    if ($table === '' || $column === '') {
        return '';
    }
    $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    if (!$res || !($row = $res->fetch_assoc())) {
        return '';
    }
    return strtolower(trim((string) ($row['Type'] ?? '')));
}

/**
 * ISO country code → currency symbol (fills empty master_countries.currency_symbol).
 *
 * @return array<string, string>
 */
function masterCountryCurrencySymbolMap()
{
    return [
        'AF' => '؋', 'AL' => 'L', 'DZ' => 'دج', 'AS' => '$', 'AD' => '€', 'AO' => 'Kz', 'AI' => '$',
        'AQ' => '$', 'AG' => '$', 'AR' => '$', 'AM' => '֏', 'AW' => 'ƒ', 'AU' => '$', 'AT' => '€', 'AZ' => '₼',
        'BS' => '$', 'BH' => '.د.ب', 'BD' => '৳', 'BB' => '$', 'BY' => 'Br', 'BE' => '€', 'BZ' => '$',
        'BJ' => 'Fr', 'BM' => '$', 'BT' => 'Nu.', 'BO' => 'Bs', 'BA' => 'KM', 'BW' => 'P', 'BV' => 'kr',
        'BR' => 'R$', 'IO' => '$', 'BN' => '$', 'BG' => 'лв', 'BF' => 'Fr', 'BI' => 'Fr', 'KH' => '៛',
        'CM' => 'Fr', 'CA' => '$', 'CV' => '$', 'KY' => '$', 'CF' => 'Fr', 'TD' => 'Fr', 'CL' => '$',
        'CN' => '¥', 'CX' => '$', 'CC' => '$', 'CO' => '$', 'KM' => 'Fr', 'CG' => 'Fr', 'CD' => 'Fr',
        'CK' => '$', 'CR' => '₡', 'CI' => 'Fr', 'HR' => '€', 'CU' => '$', 'CY' => '€', 'CZ' => 'Kč',
        'DK' => 'kr', 'DJ' => 'Fr', 'DM' => '$', 'DO' => '$', 'TP' => '$', 'TL' => '$', 'EC' => '$',
        'EG' => 'E£', 'SV' => '$', 'GQ' => 'Fr', 'ER' => 'Nfk', 'EE' => '€', 'ET' => 'Br', 'XA' => '$',
        'FK' => '£', 'FO' => 'kr', 'FJ' => '$', 'FI' => '€', 'FR' => '€', 'GF' => '€', 'PF' => '₣',
        'TF' => '€', 'GA' => 'Fr', 'GM' => 'D', 'GE' => '₾', 'DE' => '€', 'GH' => '₵', 'GI' => '£',
        'GR' => '€', 'GL' => 'kr', 'GD' => '$', 'GP' => '€', 'GU' => '$', 'GT' => 'Q', 'XU' => '£',
        'GN' => 'Fr', 'GW' => 'Fr', 'GY' => '$', 'HT' => 'G', 'HM' => '$', 'HN' => 'L', 'HK' => '$',
        'HU' => 'Ft', 'IS' => 'kr', 'IN' => '₹', 'ID' => 'Rp', 'IR' => '﷼', 'IQ' => 'ع.د', 'IE' => '€',
        'IL' => '₪', 'IT' => '€', 'JM' => '$', 'JP' => '¥', 'XJ' => '£', 'JO' => 'د.ا', 'KZ' => '₸',
        'KE' => 'Sh', 'KI' => '$', 'KP' => '₩', 'KR' => '₩', 'KW' => 'د.ك', 'KG' => 'сом', 'LA' => '₭',
        'LV' => '€', 'LB' => 'ل.ل', 'LS' => 'L', 'LR' => '$', 'LY' => 'ل.د', 'LI' => 'Fr', 'LT' => '€',
        'LU' => '€', 'MO' => 'MOP$', 'MK' => 'ден', 'MG' => 'Ar', 'MW' => 'MK', 'MY' => 'RM',
        'MV' => 'Rf', 'ML' => 'Fr', 'MT' => '€', 'XM' => '£', 'MH' => '$', 'MQ' => '€', 'MR' => 'UM',
        'MU' => '₨', 'YT' => '€', 'MX' => '$', 'FM' => '$', 'MD' => 'L', 'MC' => '€', 'MN' => '₮',
        'MS' => '$', 'MA' => 'د.م.', 'MZ' => 'MT', 'MM' => 'K', 'NA' => '$', 'NR' => '$', 'NP' => 'रू',
        'AN' => 'ƒ', 'NL' => '€', 'NC' => '₣', 'NZ' => '$', 'NI' => 'C$', 'NE' => 'Fr', 'NG' => '₦',
        'NU' => '$', 'NF' => '$', 'MP' => '$', 'NO' => 'kr', 'OM' => 'ر.ع.', 'PK' => '₨', 'PW' => '$',
        'PS' => '₪', 'PA' => 'B/.', 'PG' => 'K', 'PY' => '₲', 'PE' => 'S/', 'PH' => '₱', 'PN' => '$',
        'PL' => 'zł', 'PT' => '€', 'PR' => '$', 'QA' => 'ر.ق', 'RE' => '€', 'RO' => 'lei', 'RU' => '₽',
        'RW' => 'Fr', 'SH' => '£', 'KN' => '$', 'LC' => '$', 'PM' => '€', 'VC' => '$', 'WS' => 'T',
        'SM' => '€', 'ST' => 'Db', 'SA' => '﷼', 'SN' => 'Fr', 'RS' => 'din', 'SC' => '₨', 'SL' => 'Le',
        'SG' => '$', 'SK' => '€', 'SI' => '€', 'XG' => '£', 'SB' => '$', 'SO' => 'Sh', 'ZA' => 'R',
        'GS' => '£', 'SS' => '£', 'ES' => '€', 'LK' => 'Rs', 'SD' => 'ج.س.', 'SR' => '$', 'SJ' => 'kr',
        'SZ' => 'L', 'SE' => 'kr', 'CH' => 'Fr', 'SY' => '£', 'TW' => 'NT$', 'TJ' => 'ЅМ', 'TZ' => 'Sh',
        'TH' => '฿', 'TG' => 'Fr', 'TK' => '$', 'TO' => 'T$', 'TT' => '$', 'TN' => 'د.ت', 'TR' => '₺',
        'TM' => 'm', 'TC' => '$', 'TV' => '$', 'UG' => 'Sh', 'UA' => '₴', 'AE' => 'د.إ', 'GB' => '£',
        'US' => '$', 'UM' => '$', 'UY' => '$', 'UZ' => "so'm", 'VU' => 'Vt', 'VA' => '€', 'VE' => 'Bs.',
        'VN' => '₫', 'VG' => '$', 'VI' => '$', 'WF' => '₣', 'EH' => 'د.م.', 'YE' => '﷼', 'YU' => 'din',
        'ZM' => 'ZK', 'ZW' => '$',
    ];
}

/**
 * Fill empty currency_symbol values on master_countries from ISO code map.
 */
function seedMasterCountryCurrencySymbols(mysqli $conn, array &$log)
{
    if (!dbTableExists($conn, 'master_countries')) {
        return;
    }
    $cols = dbTableColumns($conn, 'master_countries');
    if (!in_array('currency_symbol', $cols, true)) {
        return;
    }

    $map = masterCountryCurrencySymbolMap();
    $updated = 0;
    $stmt = $conn->prepare(
        "UPDATE master_countries
         SET currency_symbol = ?
         WHERE UPPER(TRIM(IFNULL(code, ''))) = ?
           AND (currency_symbol IS NULL OR currency_symbol = '')"
    );
    if (!$stmt) {
        $log[] = ['type' => 'error', 'msg' => 'currency_symbol seed prepare failed: ' . $conn->error];
        return;
    }
    foreach ($map as $code => $symbol) {
        $codeUp = strtoupper(trim((string) $code));
        $sym = (string) $symbol;
        $stmt->bind_param('ss', $sym, $codeUp);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $updated += (int) $stmt->affected_rows;
        }
    }
    $stmt->close();
    $log[] = [
        'type' => 'ok',
        'msg'  => 'master_countries.currency_symbol filled for ' . $updated . ' row(s)',
    ];
}

/**
 * Persist schema stamp after a successful full sync (local file, not DB)
 */
function dbMarkSchemaCurrent(mysqli $conn, array &$log)
{
    $ver = (int) getDbSchemaVersion();
    $path = dbSchemaStampPath();
    $ok = @file_put_contents($path, (string) $ver) !== false;
    $log[] = [
        'type' => $ok ? 'ok' : 'error',
        'msg'  => ($ok ? 'Schema stamp set to ' : 'Failed schema stamp ') . $ver,
    ];
}

function dbDropColumnIfExists(mysqli $conn, $table, $column, array &$log)
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    $column = preg_replace('/[^a-z0-9_]/', '', (string) $column);
    if ($table === '' || $column === '') {
        return false;
    }
    $cols = dbTableColumns($conn, $table);
    if (!in_array($column, $cols, true)) {
        return true;
    }
    $ok = $conn->query("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
    if ($ok) {
        dbTableColumnsCacheClear($table);
    }
    $log[] = [
        'type' => $ok ? 'ok' : 'error',
        'msg'  => ($ok ? 'Dropped column' : 'Failed drop') . " {$table}.{$column}" . ($ok ? '' : (': ' . $conn->error)),
    ];
    return (bool) $ok;
}

/**
 * Give existing Sales / Production / Dispatch roles access to the Production module.
 */
function dbSeedProductionPermissions(mysqli $conn, array &$log)
{
    if (!dbTableExists($conn, 'role_permissions') || !dbTableExists($conn, 'roles')) {
        return;
    }
    $roles = $conn->query(
        "SELECT id FROM roles
         WHERE status = 'active'
           AND (
                code IN ('PRODUCTION', 'PRODUCTION_MANAGER', 'PROD_MANAGER')
                OR name IN ('Sales Person', 'Production', 'Dispatch')
                OR LOWER(name) LIKE '%production%'
           )"
    );
    if (!$roles) {
        return;
    }
    $added = 0;
    while ($role = $roles->fetch_assoc()) {
        $roleId = (int) ($role['id'] ?? 0);
        if ($roleId <= 0) {
            continue;
        }
        $exists = $conn->query(
            "SELECT id FROM role_permissions
             WHERE role_id = {$roleId} AND module_key = 'production' AND department_id = 0
               AND deleted_at IS NULL
             LIMIT 1"
        );
        if ($exists && $exists->fetch_assoc()) {
            continue;
        }
        $ok = $conn->query(
            "INSERT INTO role_permissions
                (role_id, module_key, department_id, can_view, can_add, can_edit, can_delete,
                 can_personal_data, can_all_data, created_by, updated_by)
             VALUES ({$roleId}, 'production', 0, 1, 1, 1, 0, 0, 1, 0, 0)"
        );
        if ($ok) {
            $added++;
        }
    }
    if ($added > 0) {
        $log[] = ['type' => 'ok', 'msg' => 'Production permission added for ' . $added . ' role(s)'];
    }
}

/**
 * Run full DB sync: rename → create → alter → optional seed
 *
 * @return array{ok:bool,log:array,tables:array}
 */
function syncDatabase($conn = null, $withSeed = true)
{
    // One full schema pass per PHP request (page refresh was slow due to repeated syncs)
    static $synced = false;
    static $lastLog = [];
    static $lastOk = true;
    if ($synced) {
        return ['ok' => $lastOk, 'log' => $lastLog];
    }

    if ($conn === null) {
        $conn = getDBConnection();
    }

    // Fast path: schema already current — skip hundreds of SHOW/ALTER queries
    if (dbIsSchemaCurrent($conn)) {
        $synced = true;
        $lastOk = true;
        $lastLog = [['type' => 'ok', 'msg' => 'Schema current (v' . getDbSchemaVersion() . ')']];
        return ['ok' => true, 'log' => $lastLog];
    }

    $log = [];
    $okAll = true;

    // 1) Legacy renames
    foreach (getDbLegacyRenameMap() as $old => $new) {
        $oldExists = dbTableExists($conn, $old);
        $newExists = dbTableExists($conn, $new);
        if ($oldExists && !$newExists) {
            $ok = $conn->query("RENAME TABLE `{$old}` TO `{$new}`");
            $log[] = [
                'type' => $ok ? 'ok' : 'error',
                'msg'  => ($ok ? 'Renamed' : 'Rename failed') . " {$old} → {$new}" . ($ok ? '' : (': ' . $conn->error)),
            ];
            $okAll = $okAll && $ok;
            if ($ok) {
                dbTableExistsCacheClear($old);
                dbTableExistsCacheClear($new);
                dbTableColumnsCacheClear($old);
                dbTableColumnsCacheClear($new);
            }
        }
    }

    // 2) CREATE TABLE IF NOT EXISTS
    foreach (getDbSchemaSql() as $table => $sql) {
        $existed = dbTableExists($conn, $table);
        $ok = $conn->query($sql);
        if (!$ok) {
            $okAll = false;
            $log[] = ['type' => 'error', 'msg' => "Create {$table} failed: " . $conn->error];
        } else {
            if (!$existed) {
                dbTableExistsCacheClear($table);
                dbTableColumnsCacheClear($table);
            }
            $log[] = [
                'type' => 'ok',
                'msg'  => $existed ? "Table OK: {$table}" : "Created table: {$table}",
            ];
        }
    }

    // 3) Column upgrades — company_settings
    $companyCols = [
        'login_logo'      => 'VARCHAR(255) DEFAULT NULL',
        'dashboard_logo'  => 'VARCHAR(255) DEFAULT NULL',
        'brand_color'        => "VARCHAR(7) DEFAULT NULL",
        'favicon'            => 'VARCHAR(255) DEFAULT NULL',
        'letterhead'         => 'VARCHAR(255) DEFAULT NULL',
        'inquiry_no_prefix'  => "VARCHAR(40) NOT NULL DEFAULT 'INQ'",
        'inquiry_no_mode'    => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'employee_code_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'EMP'",
        'employee_code_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'customer_code_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'CUST'",
        'customer_code_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'vendor_code_prefix'   => "VARCHAR(40) NOT NULL DEFAULT 'VND'",
        'quotation_no_prefix'  => "VARCHAR(40) NOT NULL DEFAULT 'QT'",
        'quotation_no_mode'    => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'sales_order_no_prefix'  => "VARCHAR(40) NOT NULL DEFAULT 'SO'",
        'sales_order_no_mode'    => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'dispatch_no_prefix'     => "VARCHAR(40) NOT NULL DEFAULT 'DSP'",
        'dispatch_no_mode'       => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'packing_slip_no_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'PK'",
        'packing_slip_no_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'price_list_no_prefix'   => "VARCHAR(40) NOT NULL DEFAULT 'PL'",
        'price_list_no_mode'     => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'visit_no_prefix'        => "VARCHAR(40) NOT NULL DEFAULT 'VT'",
        'visit_no_mode'          => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'complain_no_prefix'     => "VARCHAR(40) NOT NULL DEFAULT 'CMP'",
        'complain_no_mode'       => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'purchase_order_no_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'PO'",
        'purchase_order_no_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'inward_no_prefix'         => "VARCHAR(40) NOT NULL DEFAULT 'INW'",
        'inward_no_mode'           => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'stock_transfer_no_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'ST'",
        'stock_transfer_no_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'expense_no_prefix'        => "VARCHAR(40) NOT NULL DEFAULT 'EXP'",
        'expense_no_mode'          => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'leave_no_prefix'          => "VARCHAR(40) NOT NULL DEFAULT 'LV'",
        'leave_no_mode'            => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'phone_max_length'         => 'INT NOT NULL DEFAULT 15',
        'inquiry_attachment_types' => "VARCHAR(255) NOT NULL DEFAULT 'jpg,jpeg,png,webp,pdf'",
        'header_details'           => 'TEXT DEFAULT NULL',
        'footer_details'     => 'TEXT DEFAULT NULL',
        'email'           => 'VARCHAR(150) DEFAULT NULL',
        'phone'           => 'VARCHAR(30) DEFAULT NULL',
        'address'         => 'VARCHAR(255) DEFAULT NULL',
        'city'            => 'VARCHAR(100) DEFAULT NULL',
        'state'           => 'VARCHAR(100) DEFAULT NULL',
        'pincode'         => 'VARCHAR(20) DEFAULT NULL',
        'gstin'           => 'VARCHAR(30) DEFAULT NULL',
        'website'         => 'VARCHAR(150) DEFAULT NULL',
    ];
    // Remove legacy company_settings.db_schema_version (moved to storage/db_schema.version)
    if (function_exists('dbDropColumnIfExists')) {
        dbDropColumnIfExists($conn, 'company_settings', 'db_schema_version', $log);
        // Product category / subcategory — code column removed
        dbDropColumnIfExists($conn, 'master_product_categories', 'code', $log);
        dbDropColumnIfExists($conn, 'master_product_subcategories', 'code', $log);
    }
    // platform: web panel = web, Android app = android
    foreach ([
        'master_product_categories',
        'master_product_subcategories',
        'master_product_variant_masters',
        'master_product_tax',
        'inquiries',
    ] as $platformTable) {
        dbAddColumnIfMissing(
            $conn,
            $platformTable,
            'platform',
            "VARCHAR(20) NOT NULL DEFAULT 'web' AFTER status",
            $log
        );
        if (dbTableExists($conn, $platformTable) && in_array('platform', dbTableColumns($conn, $platformTable), true)) {
            $conn->query(
                "UPDATE `{$platformTable}`
                 SET platform = 'web'
                 WHERE platform IS NULL OR platform = ''"
            );
        }
    }
    foreach ($companyCols as $col => $def) {
        dbAddColumnIfMissing($conn, 'company_settings', $col, $def, $log);
    }

    dbAddColumnIfMissing($conn, 'vendors', 'whatsapp', 'VARCHAR(40) DEFAULT NULL AFTER phone', $log);
    dbAddColumnIfMissing($conn, 'vendors', 'pincode', 'VARCHAR(20) DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'purchase_orders', 'po_status', "VARCHAR(40) NOT NULL DEFAULT 'pending' AFTER apply_gst", $log);
    dbAddColumnIfMissing($conn, 'inwards', 'transport_by', 'VARCHAR(150) DEFAULT NULL AFTER warehouse_id', $log);
    dbAddColumnIfMissing($conn, 'inwards', 'transporter_detail', 'VARCHAR(255) DEFAULT NULL AFTER transport_by', $log);
    dbAddColumnIfMissing($conn, 'inward_items', 'product_description', 'VARCHAR(255) DEFAULT NULL AFTER product_name', $log);

    // Expense subcategory — type / amounts / image flag
    dbAddColumnIfMissing($conn, 'master_expense_subcategories', 'expense_type', "VARCHAR(40) NOT NULL DEFAULT 'general' AFTER category_id", $log);
    dbAddColumnIfMissing($conn, 'master_expense_subcategories', 'min_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER expense_type', $log);
    dbAddColumnIfMissing($conn, 'master_expense_subcategories', 'max_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER min_amount', $log);
    dbAddColumnIfMissing($conn, 'master_expense_subcategories', 'per_km_rate', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER max_amount', $log);
    dbAddColumnIfMissing($conn, 'master_expense_subcategories', 'fix_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER per_km_rate', $log);
    dbAddColumnIfMissing($conn, 'master_expense_subcategories', 'is_image_required', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER fix_amount', $log);

    // Expenses — attachment + km qty
    dbAddColumnIfMissing($conn, 'expenses', 'km_qty', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER amount', $log);
    dbAddColumnIfMissing($conn, 'expenses', 'attachment', 'VARCHAR(255) DEFAULT NULL AFTER km_qty', $log);
    dbAddColumnIfMissing($conn, 'expenses', 'latitude', 'VARCHAR(40) DEFAULT NULL AFTER attachment', $log);
    dbAddColumnIfMissing($conn, 'expenses', 'longitude', 'VARCHAR(40) DEFAULT NULL AFTER latitude', $log);

    // Leave applications — half/full day, single/multiple day, attachment
    dbAddColumnIfMissing($conn, 'leave_applications', 'halfday_fullday', "VARCHAR(20) NOT NULL DEFAULT 'fullday' AFTER leave_type_id", $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'singleday_multipleday', "VARCHAR(20) NOT NULL DEFAULT 'singleday' AFTER halfday_fullday", $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'firsthalf_secondhalf', 'VARCHAR(20) DEFAULT NULL AFTER singleday_multipleday', $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'fromdate_time', 'DATETIME NULL DEFAULT NULL AFTER to_date', $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'todate_time', 'DATETIME NULL DEFAULT NULL AFTER fromdate_time', $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'attachment', 'VARCHAR(255) DEFAULT NULL AFTER reason', $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'latitude', 'VARCHAR(40) DEFAULT NULL AFTER attachment', $log);
    dbAddColumnIfMissing($conn, 'leave_applications', 'longitude', 'VARCHAR(40) DEFAULT NULL AFTER latitude', $log);

    // Attendance — mobile punch geo + images
    dbAddColumnIfMissing($conn, 'attendance', 'check_in_latitude', 'VARCHAR(40) DEFAULT NULL AFTER remarks', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_in_longitude', 'VARCHAR(40) DEFAULT NULL AFTER check_in_latitude', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_in_address', 'VARCHAR(255) DEFAULT NULL AFTER check_in_longitude', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_out_latitude', 'VARCHAR(40) DEFAULT NULL AFTER check_in_address', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_out_longitude', 'VARCHAR(40) DEFAULT NULL AFTER check_out_latitude', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_out_address', 'VARCHAR(255) DEFAULT NULL AFTER check_out_longitude', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_in_image', 'VARCHAR(255) DEFAULT NULL AFTER check_in_address', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'check_out_image', 'VARCHAR(255) DEFAULT NULL AFTER check_out_address', $log);
    dbAddColumnIfMissing($conn, 'attendance', 'working_time', 'TIME NULL DEFAULT NULL AFTER check_out', $log);

    // Migrate legacy day-level punch into attendance_punches (once per day row)
    if (dbTableExists($conn, 'attendance') && dbTableExists($conn, 'attendance_punches')) {
        $migRes = @$conn->query(
            "SELECT a.id, a.user_id, a.attendance_date, a.check_in, a.check_out, a.working_time, a.remarks,
                    a.check_in_latitude, a.check_in_longitude, a.check_in_address, a.check_in_image,
                    a.check_out_latitude, a.check_out_longitude, a.check_out_address, a.check_out_image,
                    a.created_by, a.updated_by
             FROM attendance a
             LEFT JOIN attendance_punches p ON p.attendance_id = a.id AND p.status = 'active'
             WHERE a.status = 'active'
               AND a.check_in IS NOT NULL AND a.check_in <> ''
               AND p.id IS NULL
             LIMIT 500"
        );
        if ($migRes) {
            while ($m = $migRes->fetch_assoc()) {
                $conn->query(
                    "INSERT INTO attendance_punches
                     (attendance_id, user_id, attendance_date, check_in, check_out, working_time, remarks,
                      check_in_latitude, check_in_longitude, check_in_address, check_in_image,
                      check_out_latitude, check_out_longitude, check_out_address, check_out_image,
                      status, created_by, updated_by)
                     VALUES (
                        " . (int) $m['id'] . ",
                        " . (int) $m['user_id'] . ",
                        '" . $conn->real_escape_string((string) $m['attendance_date']) . "',
                        " . ($m['check_in'] !== null && $m['check_in'] !== '' ? ("'" . $conn->real_escape_string((string) $m['check_in']) . "'") : 'NULL') . ",
                        " . ($m['check_out'] !== null && $m['check_out'] !== '' ? ("'" . $conn->real_escape_string((string) $m['check_out']) . "'") : 'NULL') . ",
                        " . ($m['working_time'] !== null && $m['working_time'] !== '' ? ("'" . $conn->real_escape_string((string) $m['working_time']) . "'") : 'NULL') . ",
                        " . ($m['remarks'] !== null && $m['remarks'] !== '' ? ("'" . $conn->real_escape_string((string) $m['remarks']) . "'") : 'NULL') . ",
                        " . (($m['check_in_latitude'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_in_latitude']) . "'") : 'NULL') . ",
                        " . (($m['check_in_longitude'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_in_longitude']) . "'") : 'NULL') . ",
                        " . (($m['check_in_address'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_in_address']) . "'") : 'NULL') . ",
                        " . (($m['check_in_image'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_in_image']) . "'") : 'NULL') . ",
                        " . (($m['check_out_latitude'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_out_latitude']) . "'") : 'NULL') . ",
                        " . (($m['check_out_longitude'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_out_longitude']) . "'") : 'NULL') . ",
                        " . (($m['check_out_address'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_out_address']) . "'") : 'NULL') . ",
                        " . (($m['check_out_image'] ?? '') !== '' ? ("'" . $conn->real_escape_string((string) $m['check_out_image']) . "'") : 'NULL') . ",
                        'active',
                        " . (int) ($m['created_by'] ?? 0) . ",
                        " . (int) ($m['updated_by'] ?? 0) . "
                     )"
                );
            }
        }
    }

    // Visits — mobile start/end session
    dbAddColumnIfMissing($conn, 'visits', 'visit_status', "VARCHAR(40) NOT NULL DEFAULT '' AFTER notes", $log);
    dbAddColumnIfMissing($conn, 'visits', 'started_at', 'DATETIME NULL DEFAULT NULL AFTER visit_status', $log);
    dbAddColumnIfMissing($conn, 'visits', 'ended_at', 'DATETIME NULL DEFAULT NULL AFTER started_at', $log);
    dbAddColumnIfMissing($conn, 'visits', 'start_latitude', 'VARCHAR(40) DEFAULT NULL AFTER ended_at', $log);
    dbAddColumnIfMissing($conn, 'visits', 'start_longitude', 'VARCHAR(40) DEFAULT NULL AFTER start_latitude', $log);
    dbAddColumnIfMissing($conn, 'visits', 'start_address', 'VARCHAR(255) DEFAULT NULL AFTER start_longitude', $log);
    dbAddColumnIfMissing($conn, 'visits', 'end_latitude', 'VARCHAR(40) DEFAULT NULL AFTER start_address', $log);
    dbAddColumnIfMissing($conn, 'visits', 'end_longitude', 'VARCHAR(40) DEFAULT NULL AFTER end_latitude', $log);
    dbAddColumnIfMissing($conn, 'visits', 'end_address', 'VARCHAR(255) DEFAULT NULL AFTER end_longitude', $log);
    dbAddColumnIfMissing($conn, 'visits', 'platform', "VARCHAR(20) NOT NULL DEFAULT 'web' AFTER visited_by", $log);
    dbAddColumnIfMissing($conn, 'visits', 'model', 'VARCHAR(40) DEFAULT NULL AFTER platform', $log);
    dbAddColumnIfMissing($conn, 'visits', 'model_id', 'INT NOT NULL DEFAULT 0 AFTER model', $log);
    dbAddColumnIfMissing($conn, 'visits', 'meet_person_name', 'VARCHAR(150) DEFAULT NULL AFTER model_id', $log);
    dbAddColumnIfMissing($conn, 'visits', 'start_remark', 'TEXT DEFAULT NULL AFTER start_address', $log);
    dbAddColumnIfMissing($conn, 'visits', 'start_image', 'VARCHAR(255) DEFAULT NULL AFTER start_remark', $log);
    dbAddColumnIfMissing($conn, 'visits', 'end_remark', 'TEXT DEFAULT NULL AFTER end_address', $log);
    dbAddColumnIfMissing($conn, 'visits', 'stop_image', 'VARCHAR(255) DEFAULT NULL AFTER end_remark', $log);
    dbAddColumnIfMissing($conn, 'visits', 'visit_duration', "VARCHAR(20) DEFAULT NULL COMMENT 'HH:MM:SS (ended_at - started_at)' AFTER ended_at", $log);
    dbAddColumnIfMissing($conn, 'visits', 'extra_detail', 'TEXT DEFAULT NULL AFTER stop_image', $log);

    // Users — last known mobile location
    dbAddColumnIfMissing($conn, 'users', 'last_latitude', 'VARCHAR(40) DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'users', 'last_longitude', 'VARCHAR(40) DEFAULT NULL AFTER last_latitude', $log);
    dbAddColumnIfMissing($conn, 'users', 'last_location_address', 'VARCHAR(500) DEFAULT NULL AFTER last_longitude', $log);
    dbAddColumnIfMissing($conn, 'users', 'last_location_at', 'DATETIME NULL DEFAULT NULL AFTER last_location_address', $log);
    dbAddColumnIfMissing($conn, 'users', 'last_location_platform', 'VARCHAR(20) DEFAULT NULL AFTER last_location_at', $log);
    if (dbTableExists($conn, 'users') && in_array('last_location_address', dbTableColumns($conn, 'users'), true)) {
        $conn->query('ALTER TABLE users MODIFY last_location_address VARCHAR(500) DEFAULT NULL');
    }
    // Mobile device info (updated on each successful login)
    dbAddColumnIfMissing($conn, 'users', 'device_brand', 'VARCHAR(100) DEFAULT NULL AFTER last_location_at', $log);
    dbAddColumnIfMissing($conn, 'users', 'device_model', 'VARCHAR(150) DEFAULT NULL AFTER device_brand', $log);
    dbAddColumnIfMissing($conn, 'users', 'device_id', 'VARCHAR(150) DEFAULT NULL AFTER device_model', $log);
    dbAddColumnIfMissing($conn, 'users', 'device_sdk', 'VARCHAR(20) DEFAULT NULL AFTER device_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'device_version_code', 'VARCHAR(40) DEFAULT NULL AFTER device_sdk', $log);
    dbAddColumnIfMissing($conn, 'users', 'device_host', 'VARCHAR(150) DEFAULT NULL AFTER device_version_code', $log);
    dbAddColumnIfMissing($conn, 'users', 'device_serial', 'VARCHAR(100) DEFAULT NULL AFTER device_host', $log);
    dbAddColumnIfMissing($conn, 'company_settings', 'app_key', 'VARCHAR(100) DEFAULT NULL AFTER inquiry_attachment_types', $log);

    // users upgrades
    dbAddColumnIfMissing($conn, 'users', 'employee_code', 'VARCHAR(50) DEFAULT NULL AFTER full_name', $log);
    dbAddColumnIfMissing($conn, 'users', 'phone', 'VARCHAR(40) DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'users', 'email', 'VARCHAR(150) DEFAULT NULL AFTER phone', $log);
    dbAddColumnIfMissing($conn, 'users', 'min_working_start_time', "TIME NOT NULL DEFAULT '09:00:00' AFTER email", $log);
    dbAddColumnIfMissing($conn, 'users', 'max_working_start_time', "TIME NOT NULL DEFAULT '21:00:00' AFTER min_working_start_time", $log);
    dbAddColumnIfMissing($conn, 'users', 'working_end_time', "TIME NOT NULL DEFAULT '19:00:00' AFTER max_working_start_time", $log);
    dbDropColumnIfExists($conn, 'users', 'is_punch', $log);
    dbAddColumnIfMissing($conn, 'users', 'role_id', 'INT NULL DEFAULT NULL AFTER department_id', $log);
    // migrate legacy custom_role_id → role_id then drop
    if (dbTableExists($conn, 'users')) {
        $userCols = dbTableColumns($conn, 'users');
        if (in_array('custom_role_id', $userCols, true) && in_array('role_id', $userCols, true)) {
            $conn->query(
                'UPDATE users
                 SET role_id = custom_role_id
                 WHERE (role_id IS NULL OR role_id = 0)
                   AND custom_role_id IS NOT NULL AND custom_role_id <> 0'
            );
            dbDropColumnIfExists($conn, 'users', 'custom_role_id', $log);
            $userCols = dbTableColumns($conn, 'users');
        }
        if (!in_array('employee_id', $userCols, true)) {
            dbAddColumnIfMissing($conn, 'users', 'employee_id', 'INT NULL DEFAULT NULL AFTER role_id', $log);
        }
    }
    // Drop short-lived users.user_type (replaced by apply_geofence)
    if (dbTableExists($conn, 'users')) {
        $idxUtDrop = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'idx_users_user_type'");
        if ($idxUtDrop && $idxUtDrop->num_rows > 0) {
            @$conn->query('ALTER TABLE `users` DROP INDEX idx_users_user_type');
            $log[] = ['ok' => true, 'msg' => 'Dropped index users.idx_users_user_type'];
        }
    }
    dbDropColumnIfExists($conn, 'users', 'user_type', $log);
    dbAddColumnIfMissing($conn, 'users', 'employee_id', 'INT NULL DEFAULT NULL AFTER role_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'reports_to', 'INT NOT NULL DEFAULT 0 AFTER employee_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'designation_id', 'INT NOT NULL DEFAULT 0 AFTER reports_to', $log);
    dbAddColumnIfMissing($conn, 'users', 'branch_id', 'INT NOT NULL DEFAULT 0 AFTER designation_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'apply_geofence', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER branch_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'country_id', 'INT NOT NULL DEFAULT 0 AFTER apply_geofence', $log);
    if (dbTableExists($conn, 'users')) {
        $idxBr = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'idx_users_branch'");
        if ($idxBr && $idxBr->num_rows === 0) {
            @$conn->query('ALTER TABLE `users` ADD INDEX idx_users_branch (branch_id)');
            $log[] = ['ok' => true, 'msg' => 'Added index users.idx_users_branch'];
        }
        $idxGeo = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'idx_users_apply_geofence'");
        if ($idxGeo && $idxGeo->num_rows === 0) {
            @$conn->query('ALTER TABLE `users` ADD INDEX idx_users_apply_geofence (apply_geofence)');
            $log[] = ['ok' => true, 'msg' => 'Added index users.idx_users_apply_geofence'];
        }
    }
    dbAddColumnIfMissing($conn, 'users', 'state_id', 'INT NOT NULL DEFAULT 0 AFTER country_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'city_id', 'INT NOT NULL DEFAULT 0 AFTER state_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'area_id', 'INT NOT NULL DEFAULT 0 AFTER city_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'address', 'VARCHAR(255) DEFAULT NULL AFTER area_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'profile_image', 'VARCHAR(255) DEFAULT NULL AFTER address', $log);
    // Drop legacy users.role ENUM — access now via role_id only
    if (dbTableExists($conn, 'users')) {
        $userColsDrop = dbTableColumns($conn, 'users');
        if (in_array('role', $userColsDrop, true)) {
            dbDropColumnIfExists($conn, 'users', 'role', $log);
        }
    }

    // Soft-delete status on business tables
    $softDeleteTables = [
        'users', 'roles', 'inquiries', 'inquiry_follow_ups', 'customers', 'quotation',
        'master_sales_statuses', 'master_packing_types', 'master_units', 'master_order_units',
        'master_complain_types', 'master_expo_categories', 'master_expo_management',
        'master_expo_marketing_sliders', 'master_product_combos', 'master_warehouses',
        'vendors', 'purchase_orders', 'inwards', 'stock_transfers', 'share_product_stock',
        'attendance', 'attendance_punches', 'expenses', 'leave_applications',
        'sales_orders', 'price_list', 'dispatch', 'production_orders', 'production_order_items', 'packing_slips', 'visits', 'complains',
        'master_countries', 'master_states', 'master_cities', 'master_areas', 'master_branches',
        'master_departments', 'master_designations',
        'master_inquiry_statuses', 'master_follow_up_statuses', 'master_follow_up_reasons', 'master_follow_up_through',
        'master_inquiry_sources', 'master_customer_types',
        'master_terms_conditions',
        'master_transport_by', 'master_transporter_details',
        'master_product_tax',
        'master_product_categories', 'master_product_subcategories', 'master_products', 'master_product_variants',
        'master_product_variant_masters',
        'master_expense_categories', 'master_expense_subcategories', 'master_leave_types',
    ];
    foreach ($softDeleteTables as $sdTable) {
        dbAddColumnIfMissing($conn, $sdTable, 'status', "VARCHAR(20) NOT NULL DEFAULT 'active'", $log);
    }
    // Also ensure assign-history status is string form
    dbAddColumnIfMissing($conn, 'inquiry_assign_history', 'status', "VARCHAR(20) NOT NULL DEFAULT 'active'", $log);

    // Migrate status TINYINT 1/0 → VARCHAR active/inactive on ALL tables that have status
    dbMigrateStatusActiveInactive($conn, $log);

    // Audit columns on ALL tables — sequence:
    // created_by → created_at → updated_at → updated_by → deleted_at → deleted_by
    foreach (getDbExpectedTables() as $auditTable) {
        $addedDeletedAt = dbEnsureAuditColumnsOrdered($conn, $auditTable, $log);
        // One-time backfill only when deleted_at was just added
        if (
            $addedDeletedAt
            && in_array($auditTable, $softDeleteTables, true)
            && dbTableExists($conn, $auditTable)
        ) {
            $conn->query(
                "UPDATE `{$auditTable}`
                 SET deleted_at = NOW()
                 WHERE status IN ('inactive', '0', 0) AND deleted_at IS NULL"
            );
        }
    }

    // inquiries: address + requirement_details + status columns
    if (dbTableExists($conn, 'third_party_integrations')) {
        dbAddColumnIfMissing($conn, 'third_party_integrations', 'last_error', 'TEXT DEFAULT NULL AFTER last_imported_at', $log);
        // Facebook integration removed — drop leftover settings row
        if ($conn->query("DELETE FROM third_party_integrations WHERE platform = 'facebook'")) {
            if ($conn->affected_rows > 0) {
                $log[] = ['type' => 'ok', 'msg' => 'Removed third_party_integrations.facebook row'];
            }
        }
    }

    // Expo Management — image + URL (no company field)
    if (dbTableExists($conn, 'master_expo_management')) {
        dbAddColumnIfMissing($conn, 'master_expo_management', 'expo_url', 'VARCHAR(500) DEFAULT NULL AFTER venue', $log);
        dbAddColumnIfMissing($conn, 'master_expo_management', 'image', 'VARCHAR(255) DEFAULT NULL AFTER expo_url', $log);
    }

    dbAddColumnIfMissing($conn, 'inquiries', 'integration_uid', 'VARCHAR(160) DEFAULT NULL AFTER platform', $log);
    if (dbTableExists($conn, 'inquiries') && in_array('integration_uid', dbTableColumns($conn, 'inquiries'), true)) {
        // Best-effort unique index for third-party dedupe
        $idx = $conn->query("SHOW INDEX FROM inquiries WHERE Key_name = 'uq_inquiries_integration_uid'");
        if (!$idx || $idx->num_rows === 0) {
            @$conn->query(
                "ALTER TABLE inquiries
                 ADD UNIQUE KEY uq_inquiries_integration_uid (integration_uid)"
            );
        }
    }

    // Location cascade: composite indexes for status + parent (AJAX options)
    if (dbTableExists($conn, 'master_states')) {
        $idx = $conn->query("SHOW INDEX FROM master_states WHERE Key_name = 'idx_states_status_country'");
        if (!$idx || $idx->num_rows === 0) {
            @$conn->query('ALTER TABLE master_states ADD INDEX idx_states_status_country (status, country_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_states.idx_states_status_country'];
        }
    }
    if (dbTableExists($conn, 'master_cities')) {
        $idx = $conn->query("SHOW INDEX FROM master_cities WHERE Key_name = 'idx_cities_status_state'");
        if (!$idx || $idx->num_rows === 0) {
            @$conn->query('ALTER TABLE master_cities ADD INDEX idx_cities_status_state (status, state_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_cities.idx_cities_status_state'];
        }
        dbAddColumnIfMissing($conn, 'master_cities', 'country_id', 'INT NOT NULL DEFAULT 0 AFTER id', $log);
        $idxC = $conn->query("SHOW INDEX FROM master_cities WHERE Key_name = 'idx_cities_country'");
        if (!$idxC || $idxC->num_rows === 0) {
            @$conn->query('ALTER TABLE master_cities ADD INDEX idx_cities_country (country_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_cities.idx_cities_country'];
        }
        if (dbTableExists($conn, 'master_states') && in_array('country_id', dbTableColumns($conn, 'master_cities'), true)) {
            $bfOk = $conn->query(
                'UPDATE master_cities c
                 INNER JOIN master_states s ON s.id = c.state_id
                 SET c.country_id = s.country_id
                 WHERE IFNULL(c.country_id, 0) = 0 AND IFNULL(s.country_id, 0) > 0'
            );
            if ($bfOk) {
                $log[] = ['type' => 'ok', 'msg' => 'Backfilled master_cities.country_id from states'];
            }
        }
    }
    if (dbTableExists($conn, 'master_areas')) {
        $idx = $conn->query("SHOW INDEX FROM master_areas WHERE Key_name = 'idx_areas_status_city'");
        if (!$idx || $idx->num_rows === 0) {
            @$conn->query('ALTER TABLE master_areas ADD INDEX idx_areas_status_city (status, city_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_areas.idx_areas_status_city'];
        }
        dbAddColumnIfMissing($conn, 'master_areas', 'country_id', 'INT NOT NULL DEFAULT 0 AFTER id', $log);
        dbAddColumnIfMissing($conn, 'master_areas', 'state_id', 'INT NOT NULL DEFAULT 0 AFTER country_id', $log);
        $idxAc = $conn->query("SHOW INDEX FROM master_areas WHERE Key_name = 'idx_areas_country'");
        if (!$idxAc || $idxAc->num_rows === 0) {
            @$conn->query('ALTER TABLE master_areas ADD INDEX idx_areas_country (country_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_areas.idx_areas_country'];
        }
        $idxAs = $conn->query("SHOW INDEX FROM master_areas WHERE Key_name = 'idx_areas_state'");
        if (!$idxAs || $idxAs->num_rows === 0) {
            @$conn->query('ALTER TABLE master_areas ADD INDEX idx_areas_state (state_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_areas.idx_areas_state'];
        }
        if (dbTableExists($conn, 'master_cities')) {
            $areaCols = dbTableColumns($conn, 'master_areas');
            $cityCols = dbTableColumns($conn, 'master_cities');
            $cityHasCountry = in_array('country_id', $cityCols, true);
            if (in_array('state_id', $areaCols, true)) {
                $bfState = $conn->query(
                    'UPDATE master_areas a
                     INNER JOIN master_cities c ON c.id = a.city_id
                     SET a.state_id = c.state_id
                     WHERE IFNULL(a.state_id, 0) = 0 AND IFNULL(c.state_id, 0) > 0'
                );
                if ($bfState) {
                    $log[] = ['type' => 'ok', 'msg' => 'Backfilled master_areas.state_id from cities'];
                }
            }
            if (in_array('country_id', $areaCols, true) && $cityHasCountry) {
                $bfCountry = $conn->query(
                    'UPDATE master_areas a
                     INNER JOIN master_cities c ON c.id = a.city_id
                     SET a.country_id = c.country_id
                     WHERE IFNULL(a.country_id, 0) = 0 AND IFNULL(c.country_id, 0) > 0'
                );
                if ($bfCountry) {
                    $log[] = ['type' => 'ok', 'msg' => 'Backfilled master_areas.country_id from cities'];
                }
            } elseif (in_array('country_id', $areaCols, true) && dbTableExists($conn, 'master_states')) {
                $bfCountry2 = $conn->query(
                    'UPDATE master_areas a
                     INNER JOIN master_cities c ON c.id = a.city_id
                     INNER JOIN master_states s ON s.id = c.state_id
                     SET a.country_id = s.country_id
                     WHERE IFNULL(a.country_id, 0) = 0 AND IFNULL(s.country_id, 0) > 0'
                );
                if ($bfCountry2) {
                    $log[] = ['type' => 'ok', 'msg' => 'Backfilled master_areas.country_id via states'];
                }
            }
        }
    }

    dbAddColumnIfMissing($conn, 'inquiries', 'contact_person_name', 'VARCHAR(150) DEFAULT NULL AFTER customer_name', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'website', 'VARCHAR(255) DEFAULT NULL AFTER email', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'whatsapp', 'VARCHAR(40) DEFAULT NULL AFTER phone', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'address', 'VARCHAR(255) DEFAULT NULL AFTER area_id', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'requirement_details', 'TEXT DEFAULT NULL AFTER address', $log);
    // migrate legacy message → requirement_details then drop message
    if (dbTableExists($conn, 'inquiries')) {
        $inqCols = dbTableColumns($conn, 'inquiries');
        if (in_array('message', $inqCols, true) && in_array('requirement_details', $inqCols, true)) {
            $conn->query(
                "UPDATE inquiries
                 SET requirement_details = message
                 WHERE (requirement_details IS NULL OR requirement_details = '')
                   AND message IS NOT NULL AND message <> ''"
            );
            if (function_exists('dbDropColumnIfExists')) {
                dbDropColumnIfExists($conn, 'inquiries', 'message', $log);
            }
        }
    }
    dbAddColumnIfMissing($conn, 'inquiries', 'inquiry_status_id', 'INT NOT NULL DEFAULT 0 AFTER requirement_details', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'follow_up_status_id', 'INT NOT NULL DEFAULT 0 AFTER inquiry_status_id', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'inquiry_source_id', 'INT NOT NULL DEFAULT 0 AFTER follow_up_status_id', $log);
    // Rename legacy next_follow_up_date → follow_up_date
    if (dbTableExists($conn, 'inquiries')) {
        $inqCols = dbTableColumns($conn, 'inquiries');
        if (in_array('next_follow_up_date', $inqCols, true) && !in_array('follow_up_date', $inqCols, true)) {
            $okRename = $conn->query(
                'ALTER TABLE `inquiries` CHANGE COLUMN `next_follow_up_date` `follow_up_date` DATE DEFAULT NULL'
            );
            $log[] = [
                'type' => $okRename ? 'ok' : 'error',
                'msg'  => ($okRename ? 'Renamed' : 'Failed rename') . ' inquiries.next_follow_up_date → follow_up_date'
                    . ($okRename ? '' : (': ' . $conn->error)),
            ];
        }
    }
    dbAddColumnIfMissing($conn, 'inquiries', 'follow_up_date', 'DATE DEFAULT NULL AFTER inquiry_source_id', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'assign_to', 'INT NOT NULL DEFAULT 0 AFTER created_by', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'customer_id', 'INT NOT NULL DEFAULT 0 AFTER assign_to', $log);
    dbAddColumnIfMissing($conn, 'inquiries', 'attachment', 'VARCHAR(255) DEFAULT NULL AFTER requirement_details', $log);
    // Rename legacy customers.customer_no → customer_code
    if (dbTableExists($conn, 'customers')) {
        $custCols = dbTableColumns($conn, 'customers');
        if (in_array('customer_no', $custCols, true) && !in_array('customer_code', $custCols, true)) {
            $okRename = $conn->query(
                'ALTER TABLE `customers` CHANGE COLUMN `customer_no` `customer_code` VARCHAR(40) NOT NULL'
            );
            $log[] = [
                'type' => $okRename ? 'ok' : 'error',
                'msg'  => ($okRename ? 'Renamed' : 'Failed rename') . ' customers.customer_no → customer_code'
                    . ($okRename ? '' : (': ' . $conn->error)),
            ];
            if ($okRename) {
                dbTableColumnsCacheClear('customers');
            }
        }
    }
    dbAddColumnIfMissing($conn, 'customers', 'customer_type_id', 'INT NOT NULL DEFAULT 0 AFTER customer_code', $log);
    dbAddColumnIfMissing($conn, 'customers', 'price_list_id', 'INT NOT NULL DEFAULT 0 AFTER customer_type_id', $log);
    dbAddColumnIfMissing($conn, 'customers', 'contact_person', 'VARCHAR(150) DEFAULT NULL AFTER customer_name', $log);
    dbDropColumnIfExists($conn, 'customers', 'company_name', $log);
    dbAddColumnIfMissing($conn, 'customers', 'billing_address', 'TEXT DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'customers', 'shipping_address', 'TEXT DEFAULT NULL AFTER billing_address', $log);
    dbAddColumnIfMissing($conn, 'customers', 'remarks', 'TEXT DEFAULT NULL AFTER shipping_address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'billing_address', 'TEXT DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'shipping_address', 'TEXT DEFAULT NULL AFTER billing_address', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'hsn', 'VARCHAR(40) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'gst_rate', "DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER price", $log);
    dbAddColumnIfMissing($conn, 'master_products', 'product_tax_id', "INT NOT NULL DEFAULT 0 AFTER gst_rate", $log);
    dbAddColumnIfMissing($conn, 'master_products', 'order_unit_id', 'INT NOT NULL DEFAULT 0 AFTER unit', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'display_unit_id', 'INT NOT NULL DEFAULT 0 AFTER order_unit_id', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'attachment', 'VARCHAR(255) DEFAULT NULL AFTER description', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'video_link', 'VARCHAR(500) DEFAULT NULL AFTER attachment', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'min_stock_qty', 'DECIMAL(14,3) NOT NULL DEFAULT 0.000 AFTER product_tax_id', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'max_stock_qty', 'DECIMAL(14,3) NOT NULL DEFAULT 0.000 AFTER min_stock_qty', $log);
    dbAddColumnIfMissing($conn, 'master_product_variants', 'variant_id', 'INT NOT NULL DEFAULT 0 AFTER product_id', $log);
    if (dbTableExists($conn, 'master_product_variants') && in_array('variant_id', dbTableColumns($conn, 'master_product_variants'), true)) {
        $varIdx = $conn->query("SHOW INDEX FROM master_product_variants WHERE Key_name = 'idx_product_variants_master'");
        if ($varIdx && $varIdx->num_rows === 0) {
            $okIdx = $conn->query('ALTER TABLE master_product_variants ADD INDEX idx_product_variants_master (variant_id)');
            $log[] = [
                'type' => $okIdx ? 'ok' : 'error',
                'msg'  => ($okIdx ? 'Added index' : 'Failed index') . ' master_product_variants.idx_product_variants_master'
                    . ($okIdx ? '' : (': ' . $conn->error)),
            ];
        }
        if (dbTableExists($conn, 'master_product_variant_masters')) {
            $okFill = $conn->query(
                "UPDATE master_product_variants v
                 INNER JOIN master_product_variant_masters m
                    ON m.status = 'active'
                   AND LOWER(TRIM(m.name)) = LOWER(TRIM(v.name))
                 SET v.variant_id = m.id
                 WHERE v.variant_id = 0"
            );
            $log[] = [
                'type' => $okFill ? 'ok' : 'error',
                'msg'  => ($okFill ? 'Backfilled' : 'Failed backfill') . ' master_product_variants.variant_id from variant name'
                    . ($okFill ? '' : (': ' . $conn->error)),
            ];
        }
    }
    dbAddColumnIfMissing($conn, 'master_product_variants', 'description', 'VARCHAR(255) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_product_variants', 'weight', 'DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER description', $log);
    dbAddColumnIfMissing($conn, 'master_product_variants', 'min_stock_qty', 'DECIMAL(14,3) NOT NULL DEFAULT 0.000 AFTER price', $log);
    dbAddColumnIfMissing($conn, 'master_product_variants', 'max_stock_qty', 'DECIMAL(14,3) NOT NULL DEFAULT 0.000 AFTER min_stock_qty', $log);
    dbAddColumnIfMissing($conn, 'master_product_variants', 'including_gst', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER max_stock_qty', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'hsn', 'VARCHAR(40) DEFAULT NULL AFTER product_name', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'unit', 'VARCHAR(40) DEFAULT NULL AFTER hsn', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'variant_id', 'INT NOT NULL DEFAULT 0 AFTER product_id', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'apply_gst', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER gstin', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'is_approved', 'INT NOT NULL DEFAULT 0', $log);
    if (dbTableExists($conn, 'quotation') && in_array('is_approved', dbTableColumns($conn, 'quotation'), true)) {
        $okApproveCol = $conn->query('ALTER TABLE quotation MODIFY is_approved INT NOT NULL DEFAULT 0');
        if (!$okApproveCol) {
            $log[] = ['type' => 'error', 'msg' => 'Failed quotation.is_approved type: ' . $conn->error];
        }
    }
    if (
        dbTableExists($conn, 'quotation')
        && dbTableExists($conn, 'sales_orders')
        && dbTableExists($conn, 'master_sales_statuses')
        && in_array('is_approved', dbTableColumns($conn, 'quotation'), true)
    ) {
        $ogRes = $conn->query(
            "SELECT id FROM master_sales_statuses
             WHERE status = 'active' AND LOWER(TRIM(name)) LIKE '%order generat%'
             ORDER BY (IFNULL(sales_type, '') = 'quotation') DESC, id ASC
             LIMIT 1"
        );
        $ogId = ($ogRes && ($ogRow = $ogRes->fetch_assoc())) ? (int) ($ogRow['id'] ?? 0) : 0;
        if ($ogId > 0) {
            $sets = ['q.is_approved = ' . $ogId];
            if (in_array('sales_status_id', dbTableColumns($conn, 'quotation'), true)) {
                $sets[] = 'q.sales_status_id = ' . $ogId;
            }
            $okFill = $conn->query(
                'UPDATE quotation q
                 INNER JOIN sales_orders s ON s.quotation_id = q.id AND s.status = \'active\'
                 SET ' . implode(', ', $sets) . '
                 WHERE q.is_approved <> ' . $ogId
            );
            $log[] = [
                'type' => $okFill ? 'ok' : 'error',
                'msg'  => ($okFill ? 'Set' : 'Failed') . ' quotation.is_approved for existing generated orders'
                    . ($okFill ? '' : (': ' . $conn->error)),
            ];
        }
    }
    dbAddColumnIfMissing($conn, 'customers', 'gstin', 'VARCHAR(30) DEFAULT NULL AFTER contact_person', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'gstin', 'VARCHAR(30) DEFAULT NULL AFTER company_name', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'transport_by', 'VARCHAR(150) DEFAULT NULL AFTER shipping_address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'transporter_detail', 'TEXT DEFAULT NULL AFTER transport_by', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'terms_conditions', 'TEXT DEFAULT NULL AFTER transporter_detail', $log);
    dbAddColumnIfMissing($conn, 'customers', 'gstin', 'VARCHAR(30) DEFAULT NULL AFTER contact_person', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'gstin', 'VARCHAR(30) DEFAULT NULL AFTER company_name', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'transport_by', 'VARCHAR(150) DEFAULT NULL AFTER shipping_address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'transporter_detail', 'TEXT DEFAULT NULL AFTER transport_by', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'terms_conditions', 'TEXT DEFAULT NULL AFTER transporter_detail', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'terms_condition_id', 'INT NOT NULL DEFAULT 0 AFTER transporter_detail', $log);
    dbAddColumnIfMissing($conn, 'sales_orders', 'terms_condition_id', 'INT NOT NULL DEFAULT 0 AFTER transporter_detail', $log);
    if (dbTableExists($conn, 'user_tracking')) {
        $conn->query(
            "ALTER TABLE `user_tracking` MODIFY COLUMN `type` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '"
            . $conn->real_escape_string(dbUserTrackingTypeComment()) . "'"
        );
    }
    dbAddColumnIfMissing($conn, 'quotation', 'transport_by_id', 'INT NOT NULL DEFAULT 0 AFTER shipping_address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'transport_details_id', 'INT NOT NULL DEFAULT 0 AFTER transport_by_id', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'regards', 'TEXT DEFAULT NULL AFTER remarks', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'latitude', 'VARCHAR(40) DEFAULT NULL AFTER regards', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'longitude', 'VARCHAR(40) DEFAULT NULL AFTER latitude', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'tracking_address', 'VARCHAR(255) DEFAULT NULL AFTER longitude', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'pdf_url', 'VARCHAR(255) DEFAULT NULL AFTER tracking_address', $log);
    if (function_exists('dbDropColumnIfExists')) {
        dbDropColumnIfExists($conn, 'inquiries', 'subject', $log);
    }
    dbAddColumnIfMissing($conn, 'inquiry_products', 'requirements', 'VARCHAR(500) DEFAULT NULL AFTER qty', $log);
    dbAddColumnIfMissing($conn, 'master_countries', 'code', 'VARCHAR(10) DEFAULT NULL AFTER name', $log);
    dbAddColumnIfMissing($conn, 'master_countries', 'currency_symbol', 'VARCHAR(16) DEFAULT NULL AFTER code', $log);
    seedMasterCountryCurrencySymbols($conn, $log);
    dbAddColumnIfMissing($conn, 'master_transporter_details', 'transport_by_id', 'INT NOT NULL DEFAULT 0 AFTER id', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'expiry_date', 'DATE DEFAULT NULL AFTER quotation_date', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_statuses', 'color', 'VARCHAR(20) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_statuses', 'is_default', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER color', $log);
    dbAddColumnIfMissing($conn, 'master_follow_up_statuses', 'color', 'VARCHAR(20) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_follow_up_statuses', 'is_default', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER color', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'follow_up_reason_id', 'INT NOT NULL DEFAULT 0 AFTER follow_up_status_id', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'follow_up_through_id', 'INT NOT NULL DEFAULT 0 AFTER follow_up_reason_id', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'follow_up_through', 'VARCHAR(40) DEFAULT NULL AFTER follow_up_through_id', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'follow_up_details', 'TEXT DEFAULT NULL AFTER follow_up_through', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'inquiry_status_id', 'INT NOT NULL DEFAULT 0 AFTER follow_up_details', $log);
    // inquiry_follow_ups.company_name not needed (inquiry_id is enough)
    dbDropColumnIfExists($conn, 'inquiry_follow_ups', 'company_name', $log);
    dbDropColumnIfExists($conn, 'quotation', 'valid_until', $log);
    dbDropColumnIfExists($conn, 'quotation', 'assign_to', $log);
    dbDropColumnIfExists($conn, 'quotation_items', 'requirements', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'gst_rate', "DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER amount", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'tax_amount', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER gst_rate", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'tax_total', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER subtotal", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'transport_charges', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER tax_total", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'freight_charges', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER transport_charges", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'cash_discount_percentage', "DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER freight_charges", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'cash_discount_amount', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER cash_discount_percentage", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'additional_discount_percentage', "DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER cash_discount_amount", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'additional_discount_amount', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER additional_discount_percentage", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'taxable_total', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER additional_discount_amount", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'is_tcs_applicable', "TINYINT(1) NOT NULL DEFAULT 0 AFTER taxable_total", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'tcs_amount', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER is_tcs_applicable", $log);
    dbAddColumnIfMissing($conn, 'quotation', 'round_off', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER tcs_amount", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'description', 'VARCHAR(500) DEFAULT NULL AFTER product_name', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'price', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER unit", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'discount_flat', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER price", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'discount_percentage', "DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER discount_flat", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'taxable_amount', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER tax_amount", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'line_subtotal', "DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER taxable_amount", $log);
    dbDropColumnIfExists($conn, 'company_settings', 'tax_type', $log);
    // Removed Quotation Remarks Master
    if (dbTableExists($conn, 'master_quotation_remarks')) {
        $okDrop = $conn->query('DROP TABLE IF EXISTS `master_quotation_remarks`');
        $log[] = [
            'type' => $okDrop ? 'ok' : 'error',
            'msg'  => ($okDrop ? 'Dropped obsolete table' : 'Drop failed') . ': master_quotation_remarks',
        ];
        if (isset($GLOBALS['__db_table_exists_cache']) && is_array($GLOBALS['__db_table_exists_cache'])) {
            unset($GLOBALS['__db_table_exists_cache']['master_quotation_remarks']);
        }
    }
    // price_list_items — base / GST / discount for Set Price List UI
    dbAddColumnIfMissing($conn, 'price_list_items', 'base_price', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER unit', $log);
    dbAddColumnIfMissing($conn, 'price_list_items', 'gst_rate', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER base_price', $log);
    dbAddColumnIfMissing($conn, 'price_list_items', 'discount_percent', 'DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER rate', $log);

    // Dispatch — warehouse + expected date + variant on items
    dbAddColumnIfMissing($conn, 'dispatch', 'warehouse_id', 'INT NOT NULL DEFAULT 0 AFTER sales_order_id', $log);
    dbAddColumnIfMissing($conn, 'dispatch', 'expected_dispatch_date', 'DATE NULL DEFAULT NULL AFTER dispatch_date', $log);
    dbAddColumnIfMissing($conn, 'dispatch', 'transport_number', "VARCHAR(80) NOT NULL DEFAULT '' AFTER lr_no", $log);
    dbSeedProductionPermissions($conn, $log);
    dbAddColumnIfMissing($conn, 'dispatch_items', 'variant_id', 'INT NOT NULL DEFAULT 0 AFTER product_id', $log);

    // Packing slip — carton / weight / remaining tracking
    dbAddColumnIfMissing($conn, 'packing_slips', 'actual_weight', 'DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER packages_count', $log);
    dbAddColumnIfMissing($conn, 'packing_slip_items', 'dispatch_item_id', 'INT NOT NULL DEFAULT 0 AFTER packing_slip_id', $log);
    dbAddColumnIfMissing($conn, 'packing_slip_items', 'variant_id', 'INT NOT NULL DEFAULT 0 AFTER product_id', $log);
    dbAddColumnIfMissing($conn, 'packing_slip_items', 'packing_type_id', 'INT NOT NULL DEFAULT 0 AFTER product_name', $log);
    dbAddColumnIfMissing($conn, 'packing_slip_items', 'carton_no', 'VARCHAR(120) DEFAULT NULL AFTER packing_type_id', $log);
    dbAddColumnIfMissing($conn, 'packing_slip_items', 'weight', 'DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER qty', $log);

    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'response', 'TEXT DEFAULT NULL AFTER notes', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'follow_up_action', "VARCHAR(40) DEFAULT NULL AFTER response", $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'response_at', 'DATETIME DEFAULT NULL AFTER follow_up_action', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'response_by', 'INT NOT NULL DEFAULT 0 AFTER response_at', $log);
    // Customer + Inquiry follow-ups share table via followup_type
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'followup_type', "VARCHAR(20) NOT NULL DEFAULT 'inquiry' AFTER id", $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'customer_id', 'INT NOT NULL DEFAULT 0 AFTER inquiry_id', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'platform', "VARCHAR(20) NOT NULL DEFAULT 'web' AFTER status", $log);
    if (dbTableExists($conn, 'inquiry_follow_ups')) {
        $conn->query("ALTER TABLE `inquiry_follow_ups` MODIFY COLUMN `inquiry_id` INT NOT NULL DEFAULT 0");
        $conn->query(
            "UPDATE inquiry_follow_ups
             SET followup_type = 'inquiry'
             WHERE followup_type IS NULL OR followup_type = ''"
        );
    }
    dbAddColumnIfMissing($conn, 'master_inquiry_sources', 'color', 'VARCHAR(20) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_sources', 'text_color', 'VARCHAR(20) DEFAULT NULL AFTER color', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_sources', 'is_default', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER color', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_statuses', 'text_color', 'VARCHAR(20) DEFAULT NULL AFTER color', $log);
    dbAddColumnIfMissing($conn, 'master_follow_up_statuses', 'text_color', 'VARCHAR(20) DEFAULT NULL AFTER color', $log);
    dbAddColumnIfMissing($conn, 'master_sales_statuses', 'text_color', 'VARCHAR(20) DEFAULT NULL AFTER color', $log);

    // role_permissions: personal_data + all_data scope columns
    dbAddColumnIfMissing($conn, 'role_permissions', 'can_personal_data', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER can_delete', $log);
    dbAddColumnIfMissing($conn, 'role_permissions', 'can_all_data', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER can_personal_data', $log);
    dbAddColumnIfMissing($conn, 'app_role_permissions', 'can_approval', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER can_personal_data', $log);

    // api_tokens: device_info → device_details + device_token (FCM / push)
    if (dbTableExists($conn, 'api_tokens')) {
        $tokCols = dbTableColumns($conn, 'api_tokens');
        if (in_array('device_info', $tokCols, true) && !in_array('device_details', $tokCols, true)) {
            // Rename directly to TEXT — matches apiCreateToken 2000-char payload
            $okRename = $conn->query(
                'ALTER TABLE `api_tokens` CHANGE COLUMN `device_info` `device_details` TEXT DEFAULT NULL'
            );
            $log[] = [
                'type' => $okRename ? 'ok' : 'error',
                'msg'  => $okRename
                    ? 'api_tokens.device_info renamed to device_details (TEXT)'
                    : ('api_tokens rename failed: ' . $conn->error),
            ];
            if ($okRename) {
                dbTableColumnsCacheClear('api_tokens');
            }
        }
        dbAddColumnIfMissing($conn, 'api_tokens', 'device_details', 'TEXT DEFAULT NULL AFTER api_role', $log);
        dbAddColumnIfMissing($conn, 'api_tokens', 'device_token', 'VARCHAR(512) DEFAULT NULL AFTER device_details', $log);
        // Ensure device_details is TEXT (older syncs may have left VARCHAR(255))
        $ddType = dbColumnType($conn, 'api_tokens', 'device_details');
        if ($ddType !== '' && strpos($ddType, 'varchar') === 0) {
            $okWiden = $conn->query('ALTER TABLE `api_tokens` MODIFY COLUMN `device_details` TEXT DEFAULT NULL');
            $log[] = [
                'type' => $okWiden ? 'ok' : 'error',
                'msg'  => $okWiden
                    ? 'api_tokens.device_details widened to TEXT'
                    : ('api_tokens.device_details widen failed: ' . $conn->error),
            ];
            if ($okWiden) {
                dbTableColumnsCacheClear('api_tokens');
            }
        }
    }

    // Ensure app_configurations default row
    $conn->query(
        "INSERT INTO app_configurations
         (id, current_version, min_version, latest_version, is_maintenance_mode, maintenance_title, maintenance_message, is_update_required, force_update, app_update_url)
         VALUES (1, '1.0.0', '1.0.0', NULL, 0, 'Under Maintenance', 'Our app is currently under maintenance. We will be back shortly.', 0, 0, 'https://play.google.com/store/apps/details?id=com.rsmith.kitchenware')
         ON DUPLICATE KEY UPDATE id = id"
    );
    $log[] = ['type' => 'ok', 'msg' => 'app_configurations default row ensured'];

    // Ensure company_settings row
    $conn->query(
        "INSERT INTO company_settings (id, company_name)
         VALUES (1, 'Ocean CRM')
         ON DUPLICATE KEY UPDATE id = id"
    );
    $log[] = ['type' => 'ok', 'msg' => 'company_settings default row ensured'];

    // Brand logo fill if empty / placeholder
    $brandLogo = 'assets/images/ocean-crm-logo.png';
    $conn->query(
        "UPDATE company_settings
         SET login_logo = IF(login_logo IS NULL OR login_logo = '' OR login_logo LIKE '%logo-placeholder%', '{$brandLogo}', login_logo),
             dashboard_logo = IF(dashboard_logo IS NULL OR dashboard_logo = '' OR dashboard_logo LIKE '%logo-placeholder%', '{$brandLogo}', dashboard_logo),
             company_logo = IF(company_logo IS NULL OR company_logo = '' OR company_logo LIKE '%logo-placeholder%', '{$brandLogo}', company_logo)
         WHERE id = 1"
    );

    // 4) Optional seeds (masters) + one-time empty-table defaults
    if (!function_exists('ensureFollowUpReasonDefaults')) {
        require_once __DIR__ . '/master_helper.php';
    }
    if (function_exists('ensureFollowUpReasonDefaults')) {
        ensureFollowUpReasonDefaults($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Follow-up reason defaults ensured'];
    }
    if (function_exists('ensureTermsConditionsDefaults')) {
        ensureTermsConditionsDefaults($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Terms & Conditions default ensured'];
    }
    if (function_exists('ensureTransportMasterDefaults')) {
        ensureTransportMasterDefaults($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Transport masters defaults ensured'];
    }
    // Product Tax defaults
    $ptCheck = $conn->query("SELECT COUNT(*) as cnt FROM master_product_tax");
    if ($ptCheck && (int) $ptCheck->fetch_assoc()['cnt'] === 0) {
        $ptDefaults = [
            ['GST 5%', 5.00], ['GST 12%', 12.00], ['GST 18%', 18.00], ['GST 28%', 28.00],
        ];
        foreach ($ptDefaults as $si => $pt) {
            $conn->query("INSERT INTO master_product_tax (name, rate, sort_order) VALUES ('" . $conn->real_escape_string($pt[0]) . "', " . $pt[1] . ", " . $si . ")");
        }
        $log[] = ['type' => 'ok', 'msg' => 'Product Tax defaults seeded'];
    }
    // Product Variant master defaults
    if (dbTableExists($conn, 'master_product_variant_masters')) {
        $pvmCheck = $conn->query("SELECT COUNT(*) as cnt FROM master_product_variant_masters WHERE status = 'active'");
        if ($pvmCheck && (int) $pvmCheck->fetch_assoc()['cnt'] === 0) {
            $conn->query(
                "INSERT INTO master_product_variant_masters (name, sort_order, status, created_by, updated_by)
                 VALUES ('Without Variant', 0, 'active', 0, 0)"
            );
            $log[] = ['type' => 'ok', 'msg' => 'Product Variant master default seeded'];
        }
    }
    if (function_exists('ensureInquiryPipelineDefaults')) {
        ensureInquiryPipelineDefaults($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Inquiry status / follow-up status / source defaults ensured'];
    } elseif (function_exists('seedInquiryPipelineMasters')) {
        seedInquiryPipelineMasters($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Inquiry pipeline masters seeded'];
    }
    if (function_exists('seedSalesDocumentMasters')) {
        seedSalesDocumentMasters($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Sales status / packing type defaults ensured'];
    }
    if ($withSeed) {
        if (
            !function_exists('ensureStatusMasterDefaults')
            || !function_exists('migrateInquiryStatusIds')
        ) {
            require_once __DIR__ . '/master_helper.php';
        }
        if (function_exists('ensureStatusMasterDefaults')) {
            ensureStatusMasterDefaults($conn);
            $log[] = ['type' => 'ok', 'msg' => 'Status master defaults ensured'];
        }
        if (function_exists('migrateInquiryStatusIds')) {
            migrateInquiryStatusIds($conn, $log);
        }
        if (!function_exists('ensureLocationMasterDefaults')) {
            require_once __DIR__ . '/location_seeder.php';
        }
        if (function_exists('ensureLocationMasterDefaults')) {
            $loc = seedLocationMasters($conn, ['force' => false]);
            $log[] = [
                'type' => !empty($loc['ok']) ? 'ok' : 'error',
                'msg'  => (string) ($loc['message'] ?? 'Location seed finished'),
            ];
        }
    }

    if ($okAll) {
        dbMarkSchemaCurrent($conn, $log);
    }

    $synced = true;
    $lastOk = $okAll;
    $lastLog = $log;

    return [
        'ok'  => $okAll,
        'log' => $log,
        // Skip getDbSyncStatus() here — it COUNTs every table and made page refresh slow
    ];
}

/**
 * Status of expected + extra tables
 */
function getDbSyncStatus($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }

    $expected = getDbExpectedTables();
    $existing = [];
    $res = $conn->query('SHOW TABLES');
    if ($res) {
        while ($row = $res->fetch_array()) {
            $existing[] = $row[0];
        }
    }

    $rows = [];
    foreach ($expected as $table) {
        $exists = in_array($table, $existing, true);
        $count = null;
        if ($exists) {
            $cRes = $conn->query('SELECT COUNT(*) AS c FROM `' . $table . '`');
            $count = $cRes ? (int) $cRes->fetch_assoc()['c'] : 0;
        }
        $rows[] = [
            'table'  => $table,
            'exists' => $exists,
            'rows'   => $count,
            'extra'  => false,
        ];
    }

    foreach ($existing as $table) {
        if (!in_array($table, $expected, true)) {
            $cRes = $conn->query('SELECT COUNT(*) AS c FROM `' . $table . '`');
            $count = $cRes ? (int) $cRes->fetch_assoc()['c'] : 0;
            $rows[] = [
                'table'  => $table,
                'exists' => true,
                'rows'   => $count,
                'extra'  => true,
            ];
        }
    }

    return $rows;
}

/**
 * Drop tables that are NOT in expected schema (careful)
 */
function dropExtraDbTables($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $expected = getDbExpectedTables();
    $log = [];
    $status = getDbSyncStatus($conn);
    foreach ($status as $row) {
        if (empty($row['extra'])) {
            continue;
        }
        $t = preg_replace('/[^a-z0-9_]/', '', $row['table']);
        if ($t === '' || in_array($t, $expected, true)) {
            continue;
        }
        $ok = $conn->query('DROP TABLE IF EXISTS `' . $t . '`');
        $log[] = [
            'type' => $ok ? 'ok' : 'error',
            'msg'  => ($ok ? 'Dropped extra table' : 'Drop failed') . ": {$t}",
        ];
    }
    return $log;
}
