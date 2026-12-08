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
    return 45; // company_settings.favicon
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
                quotation_no_prefix VARCHAR(40) NOT NULL DEFAULT 'QT',
                quotation_no_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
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
                country_id INT NOT NULL DEFAULT 0,
                state_id INT NOT NULL DEFAULT 0,
                city_id INT NOT NULL DEFAULT 0,
                area_id INT NOT NULL DEFAULT 0,
                address VARCHAR(255) DEFAULT NULL,
                phone VARCHAR(40) DEFAULT NULL,
                email VARCHAR(150) DEFAULT NULL,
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
                INDEX idx_cities_state (state_id),
                INDEX idx_cities_status_state (status, state_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_areas' =>
            "CREATE TABLE IF NOT EXISTS master_areas (
                id INT AUTO_INCREMENT PRIMARY KEY,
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
                INDEX idx_areas_city (city_id),
                INDEX idx_areas_status_city (status, city_id)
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
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                product_tax_id INT NOT NULL DEFAULT 0,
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

        'master_product_variants' =>
            "CREATE TABLE IF NOT EXISTS master_product_variants (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL DEFAULT 0,
                name VARCHAR(150) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                sort_order INT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0,
                INDEX idx_product_variants_status (status),
                INDEX idx_product_variants_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'master_inquiry_statuses' =>
            "CREATE TABLE IF NOT EXISTS master_inquiry_statuses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                code VARCHAR(40) DEFAULT NULL,
                color VARCHAR(20) DEFAULT NULL,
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
                INDEX idx_transporter_det_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'inquiries' =>
            "CREATE TABLE IF NOT EXISTS inquiries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inquiry_no VARCHAR(40) NOT NULL,
                inquiry_date DATE NOT NULL,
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
                inquiry_id INT NOT NULL,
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
                INDEX idx_fu_date (follow_up_date),
                INDEX idx_fu_reminder (reminder_at, reminder_sent),
                INDEX idx_fu_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'customers' =>
            "CREATE TABLE IF NOT EXISTS customers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_code VARCHAR(40) NOT NULL,
                customer_type_id INT NOT NULL DEFAULT 0,
                customer_name VARCHAR(150) NOT NULL,
                company_name VARCHAR(150) DEFAULT NULL,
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
                quotation_date DATE NOT NULL,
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
                INDEX idx_quotation_items_quot (quotation_id),
                INDEX idx_quotation_items_product (product_id)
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
                device_details VARCHAR(255) DEFAULT NULL,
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
                app_update_url VARCHAR(255) NOT NULL DEFAULT 'https://play.google.com/store/apps/details?id=com.ocgst.invoice',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_by INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NOT NULL DEFAULT 0,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        'third_party_integrations' =>
            "CREATE TABLE IF NOT EXISTS third_party_integrations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                platform VARCHAR(50) NOT NULL COMMENT 'indiamart, tradeindia, facebook, _cron',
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
        || !dbTableExists($conn, 'master_follow_up_reasons')
        || !dbTableExists($conn, 'master_follow_up_through')
        || !dbTableExists($conn, 'inquiry_follow_ups')
        || !dbTableExists($conn, 'quotation')
        || !dbTableExists($conn, 'quotation_items')
        || !dbTableExists($conn, 'master_terms_conditions')
        || !dbTableExists($conn, 'master_transport_by')
        || !dbTableExists($conn, 'master_transporter_details')
        || !dbTableExists($conn, 'company_settings')
        || !dbTableExists($conn, 'app_configurations')
    ) {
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
    $fuCols = dbTableColumns($conn, 'inquiry_follow_ups');
    return in_array('follow_up_reason_id', $fuCols, true)
        && in_array('follow_up_through', $fuCols, true)
        && in_array('follow_up_details', $fuCols, true)
        && in_array('inquiry_status_id', $fuCols, true)
        && in_array('response', $fuCols, true)
        && in_array('follow_up_action', $fuCols, true);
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
        'favicon'            => 'VARCHAR(255) DEFAULT NULL',
        'letterhead'         => 'VARCHAR(255) DEFAULT NULL',
        'inquiry_no_prefix'  => "VARCHAR(40) NOT NULL DEFAULT 'INQ'",
        'inquiry_no_mode'    => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'employee_code_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'EMP'",
        'employee_code_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'customer_code_prefix' => "VARCHAR(40) NOT NULL DEFAULT 'CUST'",
        'customer_code_mode'   => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
        'quotation_no_prefix'  => "VARCHAR(40) NOT NULL DEFAULT 'QT'",
        'quotation_no_mode'    => "VARCHAR(20) NOT NULL DEFAULT 'auto'",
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

    // users upgrades
    dbAddColumnIfMissing($conn, 'users', 'employee_code', 'VARCHAR(50) DEFAULT NULL AFTER full_name', $log);
    dbAddColumnIfMissing($conn, 'users', 'phone', 'VARCHAR(40) DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'users', 'email', 'VARCHAR(150) DEFAULT NULL AFTER phone', $log);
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
    dbAddColumnIfMissing($conn, 'users', 'employee_id', 'INT NULL DEFAULT NULL AFTER role_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'reports_to', 'INT NOT NULL DEFAULT 0 AFTER employee_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'designation_id', 'INT NOT NULL DEFAULT 0 AFTER reports_to', $log);
    dbAddColumnIfMissing($conn, 'users', 'country_id', 'INT NOT NULL DEFAULT 0 AFTER designation_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'state_id', 'INT NOT NULL DEFAULT 0 AFTER country_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'city_id', 'INT NOT NULL DEFAULT 0 AFTER state_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'area_id', 'INT NOT NULL DEFAULT 0 AFTER city_id', $log);
    dbAddColumnIfMissing($conn, 'users', 'address', 'VARCHAR(255) DEFAULT NULL AFTER area_id', $log);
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
        'master_countries', 'master_states', 'master_cities', 'master_areas',
        'master_departments', 'master_designations',
        'master_inquiry_statuses', 'master_follow_up_statuses', 'master_follow_up_reasons', 'master_follow_up_through',
        'master_inquiry_sources', 'master_customer_types',
        'master_terms_conditions',
        'master_transport_by', 'master_transporter_details',
        'master_product_tax',
        'master_product_categories', 'master_product_subcategories', 'master_products', 'master_product_variants',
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
    }
    if (dbTableExists($conn, 'master_areas')) {
        $idx = $conn->query("SHOW INDEX FROM master_areas WHERE Key_name = 'idx_areas_status_city'");
        if (!$idx || $idx->num_rows === 0) {
            @$conn->query('ALTER TABLE master_areas ADD INDEX idx_areas_status_city (status, city_id)');
            $log[] = ['type' => 'ok', 'msg' => 'Added index master_areas.idx_areas_status_city'];
        }
    }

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
    dbAddColumnIfMissing($conn, 'customers', 'contact_person', 'VARCHAR(150) DEFAULT NULL AFTER company_name', $log);
    dbAddColumnIfMissing($conn, 'customers', 'billing_address', 'TEXT DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'customers', 'shipping_address', 'TEXT DEFAULT NULL AFTER billing_address', $log);
    dbAddColumnIfMissing($conn, 'customers', 'remarks', 'TEXT DEFAULT NULL AFTER shipping_address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'billing_address', 'TEXT DEFAULT NULL AFTER address', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'shipping_address', 'TEXT DEFAULT NULL AFTER billing_address', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'hsn', 'VARCHAR(40) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_products', 'gst_rate', "DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER price", $log);
    dbAddColumnIfMissing($conn, 'master_products', 'product_tax_id', "INT NOT NULL DEFAULT 0 AFTER gst_rate", $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'hsn', 'VARCHAR(40) DEFAULT NULL AFTER product_name', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'unit', 'VARCHAR(40) DEFAULT NULL AFTER hsn', $log);
    dbAddColumnIfMissing($conn, 'quotation_items', 'variant_id', 'INT NOT NULL DEFAULT 0 AFTER product_id', $log);
    dbAddColumnIfMissing($conn, 'quotation', 'apply_gst', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER gstin', $log);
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
    if (function_exists('dbDropColumnIfExists')) {
        dbDropColumnIfExists($conn, 'inquiries', 'subject', $log);
    }
    dbAddColumnIfMissing($conn, 'inquiry_products', 'requirements', 'VARCHAR(500) DEFAULT NULL AFTER qty', $log);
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
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'response', 'TEXT DEFAULT NULL AFTER notes', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'follow_up_action', "VARCHAR(40) DEFAULT NULL AFTER response", $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'response_at', 'DATETIME DEFAULT NULL AFTER follow_up_action', $log);
    dbAddColumnIfMissing($conn, 'inquiry_follow_ups', 'response_by', 'INT NOT NULL DEFAULT 0 AFTER response_at', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_sources', 'color', 'VARCHAR(20) DEFAULT NULL AFTER code', $log);
    dbAddColumnIfMissing($conn, 'master_inquiry_sources', 'is_default', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER color', $log);

    // role_permissions: personal_data + all_data scope columns
    dbAddColumnIfMissing($conn, 'role_permissions', 'can_personal_data', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER can_delete', $log);
    dbAddColumnIfMissing($conn, 'role_permissions', 'can_all_data', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER can_personal_data', $log);

    // api_tokens: device_info → device_details + device_token (FCM / push)
    if (dbTableExists($conn, 'api_tokens')) {
        $tokCols = dbTableColumns($conn, 'api_tokens');
        if (in_array('device_info', $tokCols, true) && !in_array('device_details', $tokCols, true)) {
            $okRename = $conn->query(
                'ALTER TABLE `api_tokens` CHANGE COLUMN `device_info` `device_details` VARCHAR(255) DEFAULT NULL'
            );
            $log[] = [
                'type' => $okRename ? 'ok' : 'error',
                'msg'  => $okRename
                    ? 'api_tokens.device_info renamed to device_details'
                    : ('api_tokens rename failed: ' . $conn->error),
            ];
        }
        dbAddColumnIfMissing($conn, 'api_tokens', 'device_details', 'VARCHAR(255) DEFAULT NULL AFTER api_role', $log);
        dbAddColumnIfMissing($conn, 'api_tokens', 'device_token', 'VARCHAR(512) DEFAULT NULL AFTER device_details', $log);
    }

    // Ensure app_configurations default row
    $conn->query(
        "INSERT INTO app_configurations
         (id, current_version, min_version, latest_version, is_maintenance_mode, maintenance_title, maintenance_message, is_update_required, force_update, app_update_url)
         VALUES (1, '1.0.0', '1.0.0', NULL, 0, 'Under Maintenance', 'Our app is currently under maintenance. We will be back shortly.', 0, 0, 'https://play.google.com/store/apps/details?id=com.ocgst.invoice')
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
    if (function_exists('ensureInquiryPipelineDefaults')) {
        ensureInquiryPipelineDefaults($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Inquiry status / follow-up status / source defaults ensured'];
    } elseif (function_exists('seedInquiryPipelineMasters')) {
        seedInquiryPipelineMasters($conn);
        $log[] = ['type' => 'ok', 'msg' => 'Inquiry pipeline masters seeded'];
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
