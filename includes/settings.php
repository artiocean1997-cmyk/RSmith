<?php
/**
 * Company Settings Helper
 * Separate logos for Login page and Dashboard header.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/dbsync.php';

/**
 * Ensure company_settings table (schema managed in includes/dbsync.php)
 */
function ensureCompanySettingsSchema($conn)
{
    syncDatabase($conn, false);
}

/**
 * Get company settings
 */
function getCompanySettings()
{
    static $settings = null;

    if ($settings !== null) {
        return $settings;
    }

    $defaultLogo = 'assets/images/ocean-crm-logo.png';
    $defaultFavicon = 'assets/images/fav.png';
    $settings = [
        'company_name'    => 'Ocean CRM',
        'login_logo'      => $defaultLogo,
        'dashboard_logo'  => $defaultLogo,
        'company_logo'    => $defaultLogo, // legacy
        'favicon'            => $defaultFavicon,
        'letterhead'         => '',
        'inquiry_no_prefix'  => 'INQ',
        'inquiry_no_mode'    => 'auto',
        'employee_code_prefix' => 'EMP',
        'employee_code_mode'   => 'auto',
        'customer_code_prefix' => 'CUST',
        'customer_code_mode'   => 'auto',
        'quotation_no_prefix'  => 'QT',
        'quotation_no_mode'    => 'auto',
        'phone_max_length'         => 15,
        'inquiry_attachment_types' => 'jpg,jpeg,png,webp,pdf',
        'header_details'           => '',
        'footer_details'           => '',
    ];

    $conn = @getDBConnection();
    if (!$conn) {
        return $settings;
    }

    ensureCompanySettingsSchema($conn);

    $result = $conn->query(
        "SELECT company_name, company_logo, login_logo, dashboard_logo, favicon, letterhead,
                inquiry_no_prefix, inquiry_no_mode, employee_code_prefix, employee_code_mode,
                customer_code_prefix, customer_code_mode,
                quotation_no_prefix, quotation_no_mode,
                phone_max_length, inquiry_attachment_types, header_details, footer_details
         FROM company_settings WHERE id = 1 LIMIT 1"
    );

    if ($result && $row = $result->fetch_assoc()) {
        if (!empty($row['company_name'])) {
            $settings['company_name'] = $row['company_name'];
        }

        $login = !empty($row['login_logo']) ? $row['login_logo'] : $row['company_logo'];
        $dash  = !empty($row['dashboard_logo']) ? $row['dashboard_logo'] : $row['company_logo'];

        if (!empty($login) && file_exists(__DIR__ . '/../' . $login)) {
            $settings['login_logo'] = $login;
            $settings['company_logo'] = $login;
        }
        if (!empty($dash) && file_exists(__DIR__ . '/../' . $dash)) {
            $settings['dashboard_logo'] = $dash;
        }
        if (!empty($row['letterhead']) && file_exists(__DIR__ . '/../' . $row['letterhead'])) {
            $settings['letterhead'] = $row['letterhead'];
        }
        if (!empty($row['favicon']) && file_exists(__DIR__ . '/../' . $row['favicon'])) {
            $settings['favicon'] = $row['favicon'];
        }
        $prefix = strtoupper(trim((string) ($row['inquiry_no_prefix'] ?? 'INQ')));
        $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
        $settings['inquiry_no_prefix'] = $prefix !== '' ? $prefix : 'INQ';
        $mode = strtolower(trim((string) ($row['inquiry_no_mode'] ?? 'auto')));
        $settings['inquiry_no_mode'] = in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
        $empPrefix = strtoupper(trim((string) ($row['employee_code_prefix'] ?? 'EMP')));
        $empPrefix = preg_replace('/[^A-Z0-9_-]/', '', $empPrefix);
        $settings['employee_code_prefix'] = $empPrefix !== '' ? $empPrefix : 'EMP';
        $empMode = strtolower(trim((string) ($row['employee_code_mode'] ?? 'auto')));
        $settings['employee_code_mode'] = in_array($empMode, ['auto', 'manual'], true) ? $empMode : 'auto';
        $custPrefix = strtoupper(trim((string) ($row['customer_code_prefix'] ?? 'CUST')));
        $custPrefix = preg_replace('/[^A-Z0-9_-]/', '', $custPrefix);
        $settings['customer_code_prefix'] = $custPrefix !== '' ? $custPrefix : 'CUST';
        $custMode = strtolower(trim((string) ($row['customer_code_mode'] ?? 'auto')));
        $settings['customer_code_mode'] = in_array($custMode, ['auto', 'manual'], true) ? $custMode : 'auto';
        $quoPrefix = strtoupper(trim((string) ($row['quotation_no_prefix'] ?? 'QT')));
        $quoPrefix = preg_replace('/[^A-Z0-9_-]/', '', $quoPrefix);
        $settings['quotation_no_prefix'] = $quoPrefix !== '' ? $quoPrefix : 'QT';
        $quoMode = strtolower(trim((string) ($row['quotation_no_mode'] ?? 'auto')));
        $settings['quotation_no_mode'] = in_array($quoMode, ['auto', 'manual'], true) ? $quoMode : 'auto';
        $phoneMax = (int) ($row['phone_max_length'] ?? 15);
        if ($phoneMax < 5) {
            $phoneMax = 5;
        }
        if ($phoneMax > 40) {
            $phoneMax = 40;
        }
        $settings['phone_max_length'] = $phoneMax;
        $settings['inquiry_attachment_types'] = implode(',', normalizeInquiryAttachmentTypes($row['inquiry_attachment_types'] ?? ''));
        $settings['header_details'] = trim((string) ($row['header_details'] ?? ''));
        $settings['footer_details'] = trim((string) ($row['footer_details'] ?? ''));
    }

    return $settings;
}

/**
 * Login page logo
 */
function getLoginLogo()
{
    $settings = getCompanySettings();
    return $settings['login_logo'];
}

/**
 * Dashboard / header logo
 */
function getDashboardLogo()
{
    $settings = getCompanySettings();
    return $settings['dashboard_logo'];
}

/**
 * Legacy helper (returns dashboard logo)
 */
function getCompanyLogo()
{
    return getDashboardLogo();
}

/**
 * Company display name
 */
function getCompanyName()
{
    $settings = getCompanySettings();
    return $settings['company_name'];
}

/**
 * Letterhead image path (for PDF / print documents)
 */
function getCompanyLetterhead()
{
    $settings = getCompanySettings();
    return (string) ($settings['letterhead'] ?? '');
}

/**
 * Inquiry number prefix (e.g. INQ → INQ-2026-0001)
 */
function getInquiryNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['inquiry_no_prefix'] ?? 'INQ')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'INQ';
}

/**
 * Inquiry number mode: auto | manual
 */
function getInquiryNoMode()
{
    $settings = getCompanySettings();
    $mode = strtolower(trim((string) ($settings['inquiry_no_mode'] ?? 'auto')));
    return in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
}

function isInquiryNoAuto()
{
    return getInquiryNoMode() === 'auto';
}

/**
 * Staff user employee code prefix (e.g. EMP)
 */
function getEmployeeCodePrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['employee_code_prefix'] ?? 'EMP')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'EMP';
}

/**
 * Employee code mode: auto | manual
 */
function getEmployeeCodeMode()
{
    $settings = getCompanySettings();
    $mode = strtolower(trim((string) ($settings['employee_code_mode'] ?? 'auto')));
    return in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
}

function isEmployeeCodeAuto()
{
    return getEmployeeCodeMode() === 'auto';
}

/**
 * Customer code prefix (e.g. CUST → CUST-2026-0001)
 */
function getCustomerCodePrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['customer_code_prefix'] ?? 'CUST')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'CUST';
}

/**
 * Customer code mode: auto | manual
 */
function getCustomerCodeMode()
{
    $settings = getCompanySettings();
    $mode = strtolower(trim((string) ($settings['customer_code_mode'] ?? 'auto')));
    return in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
}

function isCustomerCodeAuto()
{
    return getCustomerCodeMode() === 'auto';
}

/**
 * Quotation no prefix (e.g. QT → QT-2026-0001)
 */
function getQuotationNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['quotation_no_prefix'] ?? 'QT')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'QT';
}

/**
 * Quotation no mode: auto | manual
 */
function getQuotationNoMode()
{
    $settings = getCompanySettings();
    $mode = strtolower(trim((string) ($settings['quotation_no_mode'] ?? 'auto')));
    return in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
}

function isQuotationNoAuto()
{
    return getQuotationNoMode() === 'auto';
}

/**
 * Next staff employee code: PREFIX0001
 */
function generateStaffEmployeeCode($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $prefix = getEmployeeCodePrefix();
    $like = $prefix . '%';
    $likeEsc = $conn->real_escape_string($like);
    $res = $conn->query(
        "SELECT employee_code FROM users
         WHERE employee_code IS NOT NULL AND employee_code LIKE '{$likeEsc}'
         ORDER BY id DESC LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;

    $next = 1;
    if ($row && preg_match('/(\d+)$/', (string) $row['employee_code'], $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/**
 * Max phone characters allowed on inquiry form (5–40).
 */
function getInquiryPhoneMaxLength()
{
    $settings = getCompanySettings();
    $n = (int) ($settings['phone_max_length'] ?? 15);
    if ($n < 5) {
        $n = 5;
    }
    if ($n > 40) {
        $n = 40;
    }
    return $n;
}

/**
 * Phone may contain digits + special chars only: + - ( ) . / space
 */
function isValidInquiryPhoneChars($phone)
{
    $phone = trim((string) $phone);
    if ($phone === '') {
        return true;
    }
    return (bool) preg_match('/^[0-9+\-\(\)\.\/ ]+$/', $phone);
}

/**
 * Available extension options for Inquiry attachment multi-select setting.
 */
function getInquiryAttachmentCatalog()
{
    return [
        'jpg'  => 'JPG',
        'jpeg' => 'JPEG',
        'png'  => 'PNG',
        'webp' => 'WEBP',
        'gif'  => 'GIF',
        'pdf'  => 'PDF',
        'doc'  => 'DOC',
        'docx' => 'DOCX',
        'xls'  => 'XLS',
        'xlsx' => 'XLSX',
        'csv'  => 'CSV',
        'txt'  => 'TXT',
        'zip'  => 'ZIP',
        'rar'  => 'RAR',
    ];
}

/**
 * Normalize selected attachment extensions from CSV string or array.
 */
function normalizeInquiryAttachmentTypes($raw)
{
    $catalog = array_keys(getInquiryAttachmentCatalog());
    if (is_string($raw)) {
        $items = explode(',', $raw);
    } elseif (is_array($raw)) {
        $items = $raw;
    } else {
        $items = [];
    }
    $clean = [];
    foreach ($items as $item) {
        $ext = strtolower(trim((string) $item));
        if ($ext !== '' && in_array($ext, $catalog, true) && !in_array($ext, $clean, true)) {
            $clean[] = $ext;
        }
    }
    if ($clean === []) {
        return ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    }
    return $clean;
}

/**
 * Configured allowed extensions for Inquiry attachments (from Company Settings).
 */
function getInquiryAttachmentExtensions()
{
    $settings = getCompanySettings();
    return normalizeInquiryAttachmentTypes($settings['inquiry_attachment_types'] ?? 'jpg,jpeg,png,webp,pdf');
}

/**
 * Document / PDF header details (address, phone, GST etc.)
 */
function getCompanyHeaderDetails()
{
    $settings = getCompanySettings();
    return (string) ($settings['header_details'] ?? '');
}

/**
 * Document / PDF footer details
 */
function getCompanyFooterDetails()
{
    $settings = getCompanySettings();
    return (string) ($settings['footer_details'] ?? '');
}

/**
 * Favicon path (browser tab icon) — custom upload or default fav.png
 */
function getFaviconPath()
{
    $settings = getCompanySettings();
    $path = trim((string) ($settings['favicon'] ?? ''));
    $default = 'assets/images/fav.png';
    if ($path !== '' && is_file(__DIR__ . '/../' . ltrim($path, '/'))) {
        return $path;
    }
    return $default;
}

/**
 * Absolute/app URL for favicon (with cache-bust version)
 */
function getFaviconUrl($absolute = false)
{
    $path = getFaviconPath();
    $full = __DIR__ . '/../' . ltrim($path, '/');
    $ver = is_file($full) ? (int) @filemtime($full) : time();
    $base = $absolute && function_exists('app_full_url') ? app_full_url($path) : app_url($path);
    return $base . (strpos($base, '?') === false ? '?' : '&') . 'v=' . $ver;
}

/**
 * MIME type for favicon link tags
 */
function getFaviconMimeType($path = null)
{
    $path = $path !== null ? (string) $path : getFaviconPath();
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $map = [
        'ico'  => 'image/x-icon',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
    ];
    return $map[$ext] ?? 'image/png';
}

/**
 * Echo standard favicon <link> tags for page <head>
 */
function renderFaviconTags()
{
    $path = getFaviconPath();
    $href = htmlspecialchars(getFaviconUrl(false));
    $type = htmlspecialchars(getFaviconMimeType($path));
    echo '<link rel="icon" type="' . $type . '" href="' . $href . '">' . "\n";
    echo '    <link rel="shortcut icon" type="' . $type . '" href="' . $href . '">' . "\n";
    echo '    <link rel="apple-touch-icon" href="' . $href . '">' . "\n";
}

/**
 * Check if path is a custom uploaded logo (not Ocean CRM brand default)
 */
function isCustomLogo($path)
{
    $defaults = [
        'assets/images/ocean-crm-logo.png',
        'assets/images/logo-placeholder.svg',
        'assets/images/fav.png',
    ];
    return !empty($path)
        && !in_array($path, $defaults, true)
        && file_exists(__DIR__ . '/../' . $path);
}
