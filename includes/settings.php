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
        'vendor_code_prefix'   => 'VND',
        'quotation_no_prefix'  => 'QT',
        'quotation_no_mode'    => 'auto',
        'sales_order_no_prefix'  => 'SO',
        'sales_order_no_mode'    => 'auto',
        'dispatch_no_prefix'     => 'DSP',
        'dispatch_no_mode'       => 'auto',
        'packing_slip_no_prefix' => 'PK',
        'packing_slip_no_mode'   => 'auto',
        'price_list_no_prefix'   => 'PL',
        'price_list_no_mode'     => 'auto',
        'visit_no_prefix'        => 'VT',
        'visit_no_mode'          => 'auto',
        'complain_no_prefix'     => 'CMP',
        'complain_no_mode'       => 'auto',
        'purchase_order_no_prefix' => 'PO',
        'purchase_order_no_mode'   => 'auto',
        'inward_no_prefix'         => 'INW',
        'inward_no_mode'           => 'auto',
        'stock_transfer_no_prefix' => 'ST',
        'stock_transfer_no_mode'   => 'auto',
        'expense_no_prefix'        => 'EXP',
        'expense_no_mode'          => 'auto',
        'leave_no_prefix'          => 'LV',
        'leave_no_mode'            => 'auto',
        'phone_max_length'         => 15,
        'inquiry_attachment_types' => 'jpg,jpeg,png,webp,pdf',
        'header_details'           => '',
        'footer_details'           => '',
        'brand_color'              => '',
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
                vendor_code_prefix,
                quotation_no_prefix, quotation_no_mode,
                sales_order_no_prefix, sales_order_no_mode,
                dispatch_no_prefix, dispatch_no_mode,
                packing_slip_no_prefix, packing_slip_no_mode,
                price_list_no_prefix, price_list_no_mode,
                visit_no_prefix, visit_no_mode,
                complain_no_prefix, complain_no_mode,
                purchase_order_no_prefix, purchase_order_no_mode,
                inward_no_prefix, inward_no_mode,
                stock_transfer_no_prefix, stock_transfer_no_mode,
                expense_no_prefix, expense_no_mode,
                leave_no_prefix, leave_no_mode,
                phone_max_length, inquiry_attachment_types, header_details, footer_details,
                brand_color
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
        $vndPrefix = strtoupper(trim((string) ($row['vendor_code_prefix'] ?? 'VND')));
        $vndPrefix = preg_replace('/[^A-Z0-9_-]/', '', $vndPrefix);
        $settings['vendor_code_prefix'] = $vndPrefix !== '' ? $vndPrefix : 'VND';
        $quoPrefix = strtoupper(trim((string) ($row['quotation_no_prefix'] ?? 'QT')));
        $quoPrefix = preg_replace('/[^A-Z0-9_-]/', '', $quoPrefix);
        $settings['quotation_no_prefix'] = $quoPrefix !== '' ? $quoPrefix : 'QT';
        $quoMode = strtolower(trim((string) ($row['quotation_no_mode'] ?? 'auto')));
        $settings['quotation_no_mode'] = in_array($quoMode, ['auto', 'manual'], true) ? $quoMode : 'auto';
        $docNumDefaults = [
            'sales_order_no' => 'SO',
            'dispatch_no' => 'DSP',
            'packing_slip_no' => 'PK',
            'price_list_no' => 'PL',
            'visit_no' => 'VT',
            'complain_no' => 'CMP',
            'purchase_order_no' => 'PO',
            'inward_no' => 'INW',
            'stock_transfer_no' => 'ST',
            'expense_no' => 'EXP',
            'leave_no' => 'LV',
        ];
        foreach ($docNumDefaults as $docKey => $docDef) {
            $pfx = strtoupper(trim((string) ($row[$docKey . '_prefix'] ?? $docDef)));
            $pfx = preg_replace('/[^A-Z0-9_-]/', '', $pfx);
            $settings[$docKey . '_prefix'] = $pfx !== '' ? $pfx : $docDef;
            $mode = strtolower(trim((string) ($row[$docKey . '_mode'] ?? 'auto')));
            $settings[$docKey . '_mode'] = in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
        }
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
        $bc = normalizeBrandColorHex($row['brand_color'] ?? '');
        $settings['brand_color'] = $bc;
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
 * Letterhead path from Company Settings (PDF preferred; legacy image supported).
 */
function getCompanyLetterhead()
{
    $settings = getCompanySettings();
    return (string) ($settings['letterhead'] ?? '');
}

/**
 * Ensure letterhead helper is loaded for print / PDF pages.
 */
function requireLetterheadHelper()
{
    if (!function_exists('renderCompanyPrintLetterheadHtml')) {
        require_once __DIR__ . '/letterhead_helper.php';
    }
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
    return true;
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
    return true;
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
    return true;
}

/**
 * Vendor code prefix (e.g. VND → VND-2026-0001)
 */
function getVendorCodePrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['vendor_code_prefix'] ?? 'VND')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'VND';
}

function isVendorCodeAuto()
{
    return true;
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
    return true;
}

function getSalesOrderNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['sales_order_no_prefix'] ?? 'SO')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'SO';
}

function getSalesOrderNoMode()
{
    $settings = getCompanySettings();
    $mode = strtolower(trim((string) ($settings['sales_order_no_mode'] ?? 'auto')));
    return in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
}

function isSalesOrderNoAuto()
{
    return true;
}

function getDispatchNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['dispatch_no_prefix'] ?? 'DSP')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'DSP';
}

function isDispatchNoAuto()
{
    return true;
}

function getPackingSlipNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['packing_slip_no_prefix'] ?? 'PK')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'PK';
}

function isPackingSlipNoAuto()
{
    return true;
}

function getPriceListNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['price_list_no_prefix'] ?? 'PL')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'PL';
}

function isPriceListNoAuto()
{
    return true;
}

function getVisitNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['visit_no_prefix'] ?? 'VT')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'VT';
}

function isVisitNoAuto()
{
    return true;
}

function getComplainNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['complain_no_prefix'] ?? 'CMP')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'CMP';
}

function isComplainNoAuto()
{
    return true;
}

function getPurchaseOrderNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['purchase_order_no_prefix'] ?? 'PO')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'PO';
}

function isPurchaseOrderNoAuto()
{
    return true;
}

function getInwardNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['inward_no_prefix'] ?? 'INW')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'INW';
}

function isInwardNoAuto()
{
    return true;
}

function getStockTransferNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['stock_transfer_no_prefix'] ?? 'ST')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'ST';
}

function isStockTransferNoAuto()
{
    return true;
}

function getExpenseNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['expense_no_prefix'] ?? 'EXP')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'EXP';
}

function isExpenseNoAuto()
{
    return true;
}

function getLeaveNoPrefix()
{
    $settings = getCompanySettings();
    $prefix = strtoupper(trim((string) ($settings['leave_no_prefix'] ?? 'LV')));
    $prefix = preg_replace('/[^A-Z0-9_-]/', '', $prefix);
    return $prefix !== '' ? $prefix : 'LV';
}

function isLeaveNoAuto()
{
    return true;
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

/**
 * Normalize #RRGGBB brand color.
 */
function normalizeBrandColorHex($hex)
{
    $hex = trim((string) $hex);
    if ($hex === '') {
        return '';
    }
    if ($hex[0] !== '#') {
        $hex = '#' . $hex;
    }
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $hex)) {
        return '';
    }
    return strtolower($hex);
}

/**
 * Default brand fallback (R-Smith orange / company.php).
 */
function getDefaultBrandColor()
{
    if (defined('COMPANY_BRAND_COLOR')) {
        $c = normalizeBrandColorHex(COMPANY_BRAND_COLOR);
        if ($c !== '') {
            return $c;
        }
    }
    return '#ea5e20';
}

/**
 * Resolve absolute filesystem path for a relative logo path.
 */
function resolveCompanyAssetPath($relativePath)
{
    $relativePath = ltrim(str_replace('\\', '/', (string) $relativePath), '/');
    if ($relativePath === '') {
        return '';
    }
    $abs = realpath(__DIR__ . '/../' . $relativePath);
    if ($abs === false || !is_file($abs)) {
        $abs = __DIR__ . '/../' . $relativePath;
        if (!is_file($abs)) {
            return '';
        }
    }
    return $abs;
}

/**
 * Extract dominant saturated brand color from a logo image (png/jpg/webp/gif).
 */
function extractBrandColorFromLogo($relativePath)
{
    $abs = resolveCompanyAssetPath($relativePath);
    if ($abs === '' || !function_exists('imagecreatetruecolor')) {
        return '';
    }

    $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
    $im = null;
    if ($ext === 'png' && function_exists('imagecreatefrompng')) {
        $im = @imagecreatefrompng($abs);
    } elseif (($ext === 'jpg' || $ext === 'jpeg') && function_exists('imagecreatefromjpeg')) {
        $im = @imagecreatefromjpeg($abs);
    } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
        $im = @imagecreatefromwebp($abs);
    } elseif ($ext === 'gif' && function_exists('imagecreatefromgif')) {
        $im = @imagecreatefromgif($abs);
    }
    if (!$im) {
        return '';
    }

    $w = imagesx($im);
    $h = imagesy($im);
    if ($w < 2 || $h < 2) {
        imagedestroy($im);
        return '';
    }

    $step = max(1, (int) floor(min($w, $h) / 80));
    $buckets = [];
    for ($y = 0; $y < $h; $y += $step) {
        for ($x = 0; $x < $w; $x += $step) {
            $rgba = imagecolorat($im, $x, $y);
            $a = ($rgba >> 24) & 0x7F;
            if ($a > 40) {
                continue;
            }
            $r = ($rgba >> 16) & 0xFF;
            $g = ($rgba >> 8) & 0xFF;
            $b = $rgba & 0xFF;

            // Skip near-black / near-white / gray
            if ($r < 35 && $g < 35 && $b < 35) {
                continue;
            }
            if ($r > 235 && $g > 235 && $b > 235) {
                continue;
            }
            $max = max($r, $g, $b);
            $min = min($r, $g, $b);
            if (($max - $min) < 35) {
                continue;
            }

            $rq = (int) (round($r / 12) * 12);
            $gq = (int) (round($g / 12) * 12);
            $bq = (int) (round($b / 12) * 12);
            $key = $rq . ':' . $gq . ':' . $bq;
            if (!isset($buckets[$key])) {
                $buckets[$key] = ['n' => 0, 'r' => 0, 'g' => 0, 'b' => 0, 'sat' => 0];
            }
            $buckets[$key]['n']++;
            $buckets[$key]['r'] += $r;
            $buckets[$key]['g'] += $g;
            $buckets[$key]['b'] += $b;
            $buckets[$key]['sat'] += ($max - $min);
        }
    }
    imagedestroy($im);

    if ($buckets === []) {
        return '';
    }

    $best = null;
    $bestScore = -1;
    foreach ($buckets as $c) {
        $score = ($c['n'] * 1.0) + ($c['sat'] / max(1, $c['n'])) * 0.35;
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $c;
        }
    }
    if (!$best || $best['n'] < 1) {
        return '';
    }

    $r = (int) round($best['r'] / $best['n']);
    $g = (int) round($best['g'] / $best['n']);
    $b = (int) round($best['b'] / $best['n']);
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/**
 * Mix hex color toward white ($amount 0..1).
 */
function mixBrandColorTowardWhite($hex, $amount)
{
    $hex = normalizeBrandColorHex($hex);
    if ($hex === '') {
        return '#ffffff';
    }
    $amount = max(0, min(1, (float) $amount));
    $r = hexdec(substr($hex, 1, 2));
    $g = hexdec(substr($hex, 3, 2));
    $b = hexdec(substr($hex, 5, 2));
    $r = (int) round($r + (255 - $r) * $amount);
    $g = (int) round($g + (255 - $g) * $amount);
    $b = (int) round($b + (255 - $b) * $amount);
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/**
 * Darken hex color by ratio 0..1.
 */
function darkenBrandColor($hex, $amount)
{
    $hex = normalizeBrandColorHex($hex);
    if ($hex === '') {
        return getDefaultBrandColor();
    }
    $amount = max(0, min(1, (float) $amount));
    $r = (int) round(hexdec(substr($hex, 1, 2)) * (1 - $amount));
    $g = (int) round(hexdec(substr($hex, 3, 2)) * (1 - $amount));
    $b = (int) round(hexdec(substr($hex, 5, 2)) * (1 - $amount));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/**
 * Persist brand_color on company_settings.
 */
function saveCompanyBrandColor($hex)
{
    $hex = normalizeBrandColorHex($hex);
    if ($hex === '') {
        return false;
    }
    $conn = @getDBConnection();
    if (!$conn) {
        return false;
    }
    ensureCompanySettingsSchema($conn);
    $cols = dbTableColumns($conn, 'company_settings');
    if (!in_array('brand_color', $cols, true)) {
        return false;
    }
    $esc = $conn->real_escape_string($hex);
    $ok = $conn->query("UPDATE company_settings SET brand_color = '{$esc}' WHERE id = 1");
    return (bool) $ok;
}

/**
 * Recompute brand_color from dashboard logo and save.
 */
function syncBrandColorFromDashboardLogo($dashboardLogoPath = null)
{
    if ($dashboardLogoPath === null || $dashboardLogoPath === '') {
        $dashboardLogoPath = getDashboardLogo();
    }
    $extracted = extractBrandColorFromLogo($dashboardLogoPath);
    if ($extracted === '') {
        $extracted = getDefaultBrandColor();
    }
    saveCompanyBrandColor($extracted);
    return $extracted;
}

/**
 * Active company brand color (from dashboard logo / stored setting).
 */
function getBrandColor()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $settings = getCompanySettings();
    $stored = normalizeBrandColorHex($settings['brand_color'] ?? '');
    if ($stored !== '') {
        $cached = $stored;
        return $cached;
    }

    $extracted = extractBrandColorFromLogo($settings['dashboard_logo'] ?? '');
    if ($extracted === '') {
        $extracted = getDefaultBrandColor();
    } else {
        // Backfill DB so next requests stay cheap
        saveCompanyBrandColor($extracted);
    }
    $cached = $extracted;
    return $cached;
}

/**
 * CSS custom properties derived from brand color.
 *
 * @return array<string,string>
 */
function getBrandThemeCssVars()
{
    $brand = getBrandColor();
    $dark = darkenBrandColor($brand, 0.16);
    $soft = mixBrandColorTowardWhite($brand, 0.90);
    $hover = mixBrandColorTowardWhite($brand, 0.94);
    $r = hexdec(substr($brand, 1, 2));
    $g = hexdec(substr($brand, 3, 2));
    $b = hexdec(substr($brand, 5, 2));
    $rgb = $r . ', ' . $g . ', ' . $b;

    return [
        '--brand' => $brand,
        '--brand-dark' => $dark,
        '--brand-soft' => $soft,
        '--brand-hover' => $hover,
        '--brand-accent-soft' => $soft,
        '--brand-rgb' => $rgb,
        '--cta' => $brand,
        '--cta-dark' => $dark,
        '--cta-soft' => $soft,
        '--cta-gradient' => "linear-gradient(135deg, {$brand} 0%, {$dark} 100%)",
        '--cta-shadow' => "0 8px 18px rgba({$rgb}, .35)",
        '--brand-glow' => "rgba({$rgb}, 0.35)",
        '--brand-deep' => $dark,
    ];
}

/**
 * Echo <style> override so theme follows dashboard logo color.
 */
function renderBrandThemeCss()
{
    $vars = getBrandThemeCssVars();
    echo "<style id=\"crm-brand-theme\">:root{";
    foreach ($vars as $k => $v) {
        echo $k . ':' . $v . ';';
    }
    echo "}</style>\n";
}
