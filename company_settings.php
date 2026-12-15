<?php
/**
 * Admin - Company Logo Setup
 * Login Logo + Dashboard Logo + Letterhead + Document Header / Footer details
 */

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/letterhead_helper.php';

requireLogin();

if (!isAdmin()) {
    header('Location: ' . app_url('dashboard.php'));
    exit;
}

$conn = getDBConnection();
ensureCompanySettingsSchema($conn);

$current = [
    'company_name'         => 'Ocean CRM',
    'login_logo'           => null,
    'dashboard_logo'       => null,
    'favicon'              => null,
    'letterhead'           => null,
    'inquiry_no_prefix'    => 'INQ',
    'inquiry_no_mode'      => 'auto',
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
    'inquiry_attachment_types' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
    'header_details'           => '',
    'bank_name'                => '',
    'account_no'               => '',
    'ifsc_code'                => '',
    'bank_address'             => '',
    'footer_details'           => '',
];

$applyCompanyRow = static function (array &$current, array $row) {
    $current['company_name']   = $row['company_name'];
    $current['login_logo']     = !empty($row['login_logo']) ? $row['login_logo'] : ($row['company_logo'] ?? null);
    $current['dashboard_logo'] = !empty($row['dashboard_logo']) ? $row['dashboard_logo'] : ($row['company_logo'] ?? null);
    $current['favicon']        = !empty($row['favicon']) ? $row['favicon'] : null;
    $current['letterhead']     = !empty($row['letterhead']) ? $row['letterhead'] : null;
    $pfx = strtoupper(trim((string) ($row['inquiry_no_prefix'] ?? 'INQ')));
    $pfx = preg_replace('/[^A-Z0-9_-]/', '', $pfx);
    $current['inquiry_no_prefix'] = $pfx !== '' ? $pfx : 'INQ';
    $mode = strtolower(trim((string) ($row['inquiry_no_mode'] ?? 'auto')));
    $current['inquiry_no_mode'] = in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
    $empPfx = strtoupper(trim((string) ($row['employee_code_prefix'] ?? 'EMP')));
    $empPfx = preg_replace('/[^A-Z0-9_-]/', '', $empPfx);
    $current['employee_code_prefix'] = $empPfx !== '' ? $empPfx : 'EMP';
    $empMode = strtolower(trim((string) ($row['employee_code_mode'] ?? 'auto')));
    $current['employee_code_mode'] = in_array($empMode, ['auto', 'manual'], true) ? $empMode : 'auto';
    $custPfx = strtoupper(trim((string) ($row['customer_code_prefix'] ?? 'CUST')));
    $custPfx = preg_replace('/[^A-Z0-9_-]/', '', $custPfx);
    $current['customer_code_prefix'] = $custPfx !== '' ? $custPfx : 'CUST';
    $custMode = strtolower(trim((string) ($row['customer_code_mode'] ?? 'auto')));
    $current['customer_code_mode'] = in_array($custMode, ['auto', 'manual'], true) ? $custMode : 'auto';
    $vndPfx = strtoupper(trim((string) ($row['vendor_code_prefix'] ?? 'VND')));
    $vndPfx = preg_replace('/[^A-Z0-9_-]/', '', $vndPfx);
    $current['vendor_code_prefix'] = $vndPfx !== '' ? $vndPfx : 'VND';
    $quoPfx = strtoupper(trim((string) ($row['quotation_no_prefix'] ?? 'QT')));
    $quoPfx = preg_replace('/[^A-Z0-9_-]/', '', $quoPfx);
    $current['quotation_no_prefix'] = $quoPfx !== '' ? $quoPfx : 'QT';
    $quoMode = strtolower(trim((string) ($row['quotation_no_mode'] ?? 'auto')));
    $current['quotation_no_mode'] = in_array($quoMode, ['auto', 'manual'], true) ? $quoMode : 'auto';
    $docNum = [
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
    foreach ($docNum as $key => $def) {
        $pfx = strtoupper(trim((string) ($row[$key . '_prefix'] ?? $def)));
        $pfx = preg_replace('/[^A-Z0-9_-]/', '', $pfx);
        $current[$key . '_prefix'] = $pfx !== '' ? $pfx : $def;
        $mode = strtolower(trim((string) ($row[$key . '_mode'] ?? 'auto')));
        $current[$key . '_mode'] = in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';
    }
    $phoneMax = (int) ($row['phone_max_length'] ?? 15);
    if ($phoneMax < 5) {
        $phoneMax = 5;
    }
    if ($phoneMax > 40) {
        $phoneMax = 40;
    }
    $current['phone_max_length'] = $phoneMax;
    $current['inquiry_attachment_types'] = normalizeInquiryAttachmentTypes($row['inquiry_attachment_types'] ?? '');
    $current['header_details'] = (string) ($row['header_details'] ?? '');
    $current['bank_name']      = (string) ($row['bank_name'] ?? '');
    $current['account_no']     = (string) ($row['account_no'] ?? '');
    $current['ifsc_code']      = (string) ($row['ifsc_code'] ?? '');
    $current['bank_address']   = (string) ($row['bank_address'] ?? '');
    $current['footer_details'] = (string) ($row['footer_details'] ?? '');
};

$res = $conn->query(
    "SELECT company_name, login_logo, dashboard_logo, company_logo, favicon, letterhead,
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
            bank_name, account_no, ifsc_code, bank_address
     FROM company_settings WHERE id = 1 LIMIT 1"
);
if ($res && $row = $res->fetch_assoc()) {
    $applyCompanyRow($current, $row);
}

$message = '';
$messageType = '';

/**
 * Handle one upload field (logo image / letterhead PDF).
 * $protectPath = other path that must not be deleted if shared
 * $allowed = optional extension whitelist; $maxBytes optional size cap
 */
function handleLogoUpload($fileKey, $currentPath, $prefix, &$errorMsg, $protectPath = null, array $allowed = null, $maxBytes = null)
{
    if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] === UPLOAD_ERR_NO_FILE) {
        return $currentPath;
    }

    $file = $_FILES[$fileKey];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = 'Upload failed. Please try again.';
        return $currentPath;
    }

    $allowed = $allowed ?? ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $maxSize = $maxBytes ?? (2 * 1024 * 1024);

    if (!in_array($ext, $allowed, true)) {
        if (count($allowed) === 1 && $allowed[0] === 'pdf') {
            $errorMsg = 'Only PDF files are allowed for letterhead.';
        } else {
            $errorMsg = 'Only JPG, PNG, GIF, WEBP, SVG, ICO files allowed.';
        }
        return $currentPath;
    }

    // Extra MIME check for PDF letterhead
    if (in_array('pdf', $allowed, true) && count($allowed) === 1) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']) ?: '';
        if ($mime !== 'application/pdf' && $mime !== 'application/x-pdf') {
            // Also accept when extension is pdf and magic starts with %PDF
            $head = (string) @file_get_contents($file['tmp_name'], false, null, 0, 5);
            if ($head !== '%PDF-') {
                $errorMsg = 'Only valid PDF files are allowed for letterhead.';
                return $currentPath;
            }
        }
    }

    if ($file['size'] > $maxSize) {
        $mb = max(1, (int) round($maxSize / (1024 * 1024)));
        $errorMsg = 'File size must be under ' . $mb . ' MB.';
        return $currentPath;
    }

    $uploadDir = function_exists('crmModuleUploadDir')
        ? rtrim(crmModuleUploadDir('logo'), '/\\')
        : (__DIR__ . '/uploads/logo');
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $baseName = $prefix . '_' . time() . '_' . mt_rand(100, 999);
    $savedExt = crmSaveUploadedFileAsWebp((string) $file['tmp_name'], $uploadDir . '/' . $baseName, $ext);
    if ($savedExt === false) {
        $errorMsg = 'Could not save uploaded file.';
        return $currentPath;
    }
    $newName = $baseName . $savedExt;
    $destFull = $uploadDir . '/' . $newName;

    // Delete old file only if not still used by another field (new or legacy logo dirs)
    $isManagedLogo = !empty($currentPath) && (
        strpos($currentPath, 'uploads/logo/') === 0
        || strpos($currentPath, 'assets/uploads/logo/') === 0
    );
    if ($isManagedLogo && $currentPath !== $protectPath) {
        $oldFull = __DIR__ . '/' . $currentPath;
        $destReal = is_file($destFull) ? realpath($destFull) : false;
        $oldReal = is_file($oldFull) ? realpath($oldFull) : false;
        if ($oldReal && $oldReal !== $destReal) {
            @unlink($oldFull);
        }
    }

    return function_exists('crmModuleUploadRel')
        ? crmModuleUploadRel('logo', $newName)
        : ('uploads/logo/' . $newName);
}

function removeUploadedLogo($path)
{
    if (
        !empty($path)
        && (strpos($path, 'uploads/logo/') === 0 || strpos($path, 'assets/uploads/logo/') === 0)
    ) {
        $full = __DIR__ . '/' . $path;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $companyName = trim($_POST['company_name'] ?? '');
    $inquiryPrefix = strtoupper(trim((string) ($_POST['inquiry_no_prefix'] ?? 'INQ')));
    $inquiryPrefix = preg_replace('/[^A-Z0-9_-]/', '', $inquiryPrefix);
    if ($inquiryPrefix === '') {
        $inquiryPrefix = 'INQ';
    }
    // Modes removed from UI — always auto-generate
    $inquiryMode = 'auto';
    $employeeCodePrefix = strtoupper(trim((string) ($_POST['employee_code_prefix'] ?? 'EMP')));
    $employeeCodePrefix = preg_replace('/[^A-Z0-9_-]/', '', $employeeCodePrefix);
    if ($employeeCodePrefix === '') {
        $employeeCodePrefix = 'EMP';
    }
    $employeeCodeMode = 'auto';
    $customerCodePrefix = strtoupper(trim((string) ($_POST['customer_code_prefix'] ?? 'CUST')));
    $customerCodePrefix = preg_replace('/[^A-Z0-9_-]/', '', $customerCodePrefix);
    if ($customerCodePrefix === '') {
        $customerCodePrefix = 'CUST';
    }
    $customerCodeMode = 'auto';
    $vendorCodePrefix = strtoupper(trim((string) ($_POST['vendor_code_prefix'] ?? 'VND')));
    $vendorCodePrefix = preg_replace('/[^A-Z0-9_-]/', '', $vendorCodePrefix);
    if ($vendorCodePrefix === '') {
        $vendorCodePrefix = 'VND';
    }
    $quotationPrefix = strtoupper(trim((string) ($_POST['quotation_no_prefix'] ?? 'QT')));
    $quotationPrefix = preg_replace('/[^A-Z0-9_-]/', '', $quotationPrefix);
    if ($quotationPrefix === '') {
        $quotationPrefix = 'QT';
    }
    $quotationMode = 'auto';
    $normDocPrefix = static function ($postKey, $default) {
        $pfx = strtoupper(trim((string) ($_POST[$postKey] ?? $default)));
        $pfx = preg_replace('/[^A-Z0-9_-]/', '', $pfx);
        return $pfx !== '' ? $pfx : $default;
    };
    $salesOrderPrefix = $normDocPrefix('sales_order_no_prefix', 'SO');
    $salesOrderMode = 'auto';
    $dispatchPrefix = $normDocPrefix('dispatch_no_prefix', 'DSP');
    $dispatchMode = 'auto';
    $packingSlipPrefix = $normDocPrefix('packing_slip_no_prefix', 'PK');
    $packingSlipMode = 'auto';
    $priceListPrefix = $normDocPrefix('price_list_no_prefix', 'PL');
    $priceListMode = 'auto';
    $visitPrefix = $normDocPrefix('visit_no_prefix', 'VT');
    $visitMode = 'auto';
    $complainPrefix = $normDocPrefix('complain_no_prefix', 'CMP');
    $complainMode = 'auto';
    $purchaseOrderPrefix = $normDocPrefix('purchase_order_no_prefix', 'PO');
    $purchaseOrderMode = 'auto';
    $inwardPrefix = $normDocPrefix('inward_no_prefix', 'INW');
    $inwardMode = 'auto';
    $stockTransferPrefix = $normDocPrefix('stock_transfer_no_prefix', 'ST');
    $stockTransferMode = 'auto';
    $expensePrefix = $normDocPrefix('expense_no_prefix', 'EXP');
    $expenseMode = 'auto';
    $leavePrefix = $normDocPrefix('leave_no_prefix', 'LV');
    $leaveMode = 'auto';
    $phoneMaxLength = (int) ($_POST['phone_max_length'] ?? 15);
    if ($phoneMaxLength < 5) {
        $phoneMaxLength = 5;
    }
    if ($phoneMaxLength > 40) {
        $phoneMaxLength = 40;
    }
    $inquiryAttachmentTypesArr = normalizeInquiryAttachmentTypes($_POST['inquiry_attachment_types'] ?? []);
    $inquiryAttachmentTypesCsv = implode(',', $inquiryAttachmentTypesArr);
    $headerDetails = trim($_POST['header_details'] ?? '');
    $bankName      = trim($_POST['bank_name'] ?? '');
    $accountNo     = trim($_POST['account_no'] ?? '');
    $ifscCode      = strtoupper(trim($_POST['ifsc_code'] ?? ''));
    $bankAddress   = trim($_POST['bank_address'] ?? '');

    $csCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'company_settings') : [];
    if (!in_array('bank_name', $csCols, true)) {
        @$conn->query("ALTER TABLE company_settings ADD COLUMN bank_name VARCHAR(150) DEFAULT NULL");
    }
    if (!in_array('account_no', $csCols, true)) {
        @$conn->query("ALTER TABLE company_settings ADD COLUMN account_no VARCHAR(60) DEFAULT NULL");
    }
    if (!in_array('ifsc_code', $csCols, true)) {
        @$conn->query("ALTER TABLE company_settings ADD COLUMN ifsc_code VARCHAR(20) DEFAULT NULL");
    }
    if (!in_array('bank_address', $csCols, true)) {
        @$conn->query("ALTER TABLE company_settings ADD COLUMN bank_address VARCHAR(255) DEFAULT NULL");
    }
    $footerDetails = trim($_POST['footer_details'] ?? '');
    $removeLogin = isset($_POST['remove_login_logo']);
    $removeDash  = isset($_POST['remove_dashboard_logo']);
    $removeFavicon = isset($_POST['remove_favicon']);
    $removeLetterhead = isset($_POST['remove_letterhead']);

    if ($companyName === '') {
        $message = 'Company name is required.';
        $messageType = 'error';
        $current['inquiry_no_prefix'] = $inquiryPrefix;
        $current['inquiry_no_mode'] = $inquiryMode;
        $current['employee_code_prefix'] = $employeeCodePrefix;
        $current['employee_code_mode'] = $employeeCodeMode;
        $current['customer_code_prefix'] = $customerCodePrefix;
        $current['customer_code_mode'] = $customerCodeMode;
        $current['vendor_code_prefix'] = $vendorCodePrefix;
        $current['quotation_no_prefix'] = $quotationPrefix;
        $current['quotation_no_mode'] = $quotationMode;
        $current['sales_order_no_prefix'] = $salesOrderPrefix;
        $current['sales_order_no_mode'] = $salesOrderMode;
        $current['dispatch_no_prefix'] = $dispatchPrefix;
        $current['dispatch_no_mode'] = $dispatchMode;
        $current['packing_slip_no_prefix'] = $packingSlipPrefix;
        $current['packing_slip_no_mode'] = $packingSlipMode;
        $current['price_list_no_prefix'] = $priceListPrefix;
        $current['price_list_no_mode'] = $priceListMode;
        $current['visit_no_prefix'] = $visitPrefix;
        $current['visit_no_mode'] = $visitMode;
        $current['complain_no_prefix'] = $complainPrefix;
        $current['complain_no_mode'] = $complainMode;
        $current['phone_max_length'] = $phoneMaxLength;
        $current['inquiry_attachment_types'] = $inquiryAttachmentTypesArr;
        $current['header_details'] = $headerDetails;
        $current['footer_details'] = $footerDetails;
    } else {
        $loginLogo = $current['login_logo'];
        $dashLogo  = $current['dashboard_logo'];
        $favicon   = $current['favicon'];
        $letterhead = $current['letterhead'];
        $oldLogin  = $loginLogo;
        $oldDash   = $dashLogo;
        $oldFavicon = $favicon;
        $oldLetterhead = $letterhead;
        $uploadError = '';

        if ($removeLogin) {
            $loginLogo = null;
        }
        if ($removeDash) {
            $dashLogo = null;
        }
        if ($removeFavicon) {
            $favicon = null;
        }
        if ($removeLetterhead) {
            if (!empty($letterhead)) {
                removeCompanyLetterheadBanner($letterhead);
            }
            $letterhead = null;
        }

        $loginLogo = handleLogoUpload('login_logo', $loginLogo, 'login_logo', $uploadError, $dashLogo ?: $oldDash);
        if ($uploadError === '') {
            $dashLogo = handleLogoUpload('dashboard_logo', $dashLogo, 'dashboard_logo', $uploadError, $loginLogo ?: $oldLogin);
        }
        if ($uploadError === '') {
            $favicon = handleLogoUpload('favicon', $favicon, 'favicon', $uploadError, null);
        }
        if ($uploadError === '') {
            $letterhead = handleLogoUpload('letterhead', $letterhead, 'letterhead', $uploadError, null, ['pdf'], 5 * 1024 * 1024);
            if ($letterhead !== $oldLetterhead && !empty($oldLetterhead)) {
                removeCompanyLetterheadBanner($oldLetterhead);
            }
        }

        if ($uploadError !== '') {
            $message = $uploadError;
            $messageType = 'error';
            $current['inquiry_no_prefix'] = $inquiryPrefix;
            $current['inquiry_no_mode'] = $inquiryMode;
            $current['employee_code_prefix'] = $employeeCodePrefix;
            $current['employee_code_mode'] = $employeeCodeMode;
            $current['customer_code_prefix'] = $customerCodePrefix;
            $current['customer_code_mode'] = $customerCodeMode;
            $current['vendor_code_prefix'] = $vendorCodePrefix;
            $current['quotation_no_prefix'] = $quotationPrefix;
            $current['quotation_no_mode'] = $quotationMode;
            $current['sales_order_no_prefix'] = $salesOrderPrefix;
            $current['sales_order_no_mode'] = $salesOrderMode;
            $current['dispatch_no_prefix'] = $dispatchPrefix;
            $current['dispatch_no_mode'] = $dispatchMode;
            $current['packing_slip_no_prefix'] = $packingSlipPrefix;
            $current['packing_slip_no_mode'] = $packingSlipMode;
            $current['price_list_no_prefix'] = $priceListPrefix;
            $current['price_list_no_mode'] = $priceListMode;
            $current['visit_no_prefix'] = $visitPrefix;
            $current['visit_no_mode'] = $visitMode;
            $current['complain_no_prefix'] = $complainPrefix;
            $current['complain_no_mode'] = $complainMode;
            $current['phone_max_length'] = $phoneMaxLength;
            $current['header_details'] = $headerDetails;
            $current['footer_details'] = $footerDetails;
        } else {
            foreach ([$oldLogin, $oldDash, $oldFavicon, $oldLetterhead] as $oldPath) {
                if (
                    !empty($oldPath)
                    && $oldPath !== $loginLogo
                    && $oldPath !== $dashLogo
                    && $oldPath !== $favicon
                    && $oldPath !== $letterhead
                    && (
                        strpos($oldPath, 'uploads/logo/') === 0
                        || strpos($oldPath, 'assets/uploads/logo/') === 0
                    )
                ) {
                    removeUploadedLogo($oldPath);
                }
            }

            $legacy = $dashLogo;
            $brandColor = '';
            if (function_exists('extractBrandColorFromLogo')) {
                $logoForBrand = $dashLogo;
                if ($logoForBrand === null || $logoForBrand === '') {
                    $logoForBrand = 'assets/images/ocean-crm-logo.png';
                }
                $brandColor = extractBrandColorFromLogo($logoForBrand);
                if ($brandColor === '' && function_exists('getDefaultBrandColor')) {
                    $brandColor = getDefaultBrandColor();
                }
            }
            $esc = static function ($v) use ($conn) {
                return $conn->real_escape_string((string) $v);
            };
            $ok = $conn->query(
                "UPDATE company_settings
                 SET company_name = '" . $esc($companyName) . "',
                     login_logo = '" . $esc($loginLogo) . "',
                     dashboard_logo = '" . $esc($dashLogo) . "',
                     company_logo = '" . $esc($legacy) . "',
                     brand_color = '" . $esc($brandColor) . "',
                     favicon = '" . $esc($favicon) . "',
                     letterhead = '" . $esc($letterhead) . "',
                     inquiry_no_prefix = '" . $esc($inquiryPrefix) . "',
                     inquiry_no_mode = '" . $esc($inquiryMode) . "',
                     employee_code_prefix = '" . $esc($employeeCodePrefix) . "',
                     employee_code_mode = '" . $esc($employeeCodeMode) . "',
                     customer_code_prefix = '" . $esc($customerCodePrefix) . "',
                     customer_code_mode = '" . $esc($customerCodeMode) . "',
                     vendor_code_prefix = '" . $esc($vendorCodePrefix) . "',
                     quotation_no_prefix = '" . $esc($quotationPrefix) . "',
                     quotation_no_mode = '" . $esc($quotationMode) . "',
                     sales_order_no_prefix = '" . $esc($salesOrderPrefix) . "',
                     sales_order_no_mode = '" . $esc($salesOrderMode) . "',
                     dispatch_no_prefix = '" . $esc($dispatchPrefix) . "',
                     dispatch_no_mode = '" . $esc($dispatchMode) . "',
                     packing_slip_no_prefix = '" . $esc($packingSlipPrefix) . "',
                     packing_slip_no_mode = '" . $esc($packingSlipMode) . "',
                     price_list_no_prefix = '" . $esc($priceListPrefix) . "',
                     price_list_no_mode = '" . $esc($priceListMode) . "',
                     visit_no_prefix = '" . $esc($visitPrefix) . "',
                     visit_no_mode = '" . $esc($visitMode) . "',
                     complain_no_prefix = '" . $esc($complainPrefix) . "',
                     complain_no_mode = '" . $esc($complainMode) . "',
                     purchase_order_no_prefix = '" . $esc($purchaseOrderPrefix) . "',
                     purchase_order_no_mode = '" . $esc($purchaseOrderMode) . "',
                     inward_no_prefix = '" . $esc($inwardPrefix) . "',
                     inward_no_mode = '" . $esc($inwardMode) . "',
                     stock_transfer_no_prefix = '" . $esc($stockTransferPrefix) . "',
                     stock_transfer_no_mode = '" . $esc($stockTransferMode) . "',
                     expense_no_prefix = '" . $esc($expensePrefix) . "',
                     expense_no_mode = '" . $esc($expenseMode) . "',
                     leave_no_prefix = '" . $esc($leavePrefix) . "',
                     leave_no_mode = '" . $esc($leaveMode) . "',
                     phone_max_length = " . (int) $phoneMaxLength . ",
                     inquiry_attachment_types = '" . $esc($inquiryAttachmentTypesCsv) . "',
                     header_details = '" . $esc($headerDetails) . "',
                     bank_name = '" . $esc($bankName) . "',
                     account_no = '" . $esc($accountNo) . "',
                     ifsc_code = '" . $esc($ifscCode) . "',
                     bank_address = '" . $esc($bankAddress) . "',
                     footer_details = '" . $esc($footerDetails) . "'
                 WHERE id = 1"
            );

            if ($ok) {
                if (!empty($letterhead) && preg_match('/\.pdf$/i', (string) $letterhead)) {
                    ensureCompanyLetterheadBanner(true, $letterhead);
                    ensureCompanyLetterheadFooterBanner(true, $letterhead);
                    ensureCompanyLetterheadMargins($letterhead);
                }
                header('Location: company_settings.php?saved=1');
                exit;
            }

            $message = 'Failed to save settings.';
            if (!empty($conn->error)) {
                $message .= ' (' . $conn->error . ')';
            }
            $messageType = 'error';
            $conn = getDBConnection();
            $current['inquiry_no_prefix'] = $inquiryPrefix;
            $current['inquiry_no_mode'] = $inquiryMode;
            $current['employee_code_prefix'] = $employeeCodePrefix;
            $current['employee_code_mode'] = $employeeCodeMode;
            $current['customer_code_prefix'] = $customerCodePrefix;
            $current['customer_code_mode'] = $customerCodeMode;
            $current['vendor_code_prefix'] = $vendorCodePrefix;
            $current['quotation_no_prefix'] = $quotationPrefix;
            $current['quotation_no_mode'] = $quotationMode;
            $current['sales_order_no_prefix'] = $salesOrderPrefix;
            $current['sales_order_no_mode'] = $salesOrderMode;
            $current['dispatch_no_prefix'] = $dispatchPrefix;
            $current['dispatch_no_mode'] = $dispatchMode;
            $current['packing_slip_no_prefix'] = $packingSlipPrefix;
            $current['packing_slip_no_mode'] = $packingSlipMode;
            $current['price_list_no_prefix'] = $priceListPrefix;
            $current['price_list_no_mode'] = $priceListMode;
            $current['visit_no_prefix'] = $visitPrefix;
            $current['visit_no_mode'] = $visitMode;
            $current['complain_no_prefix'] = $complainPrefix;
            $current['complain_no_mode'] = $complainMode;
            $current['phone_max_length'] = $phoneMaxLength;
            $current['inquiry_attachment_types'] = $inquiryAttachmentTypesArr;
            $current['header_details'] = $headerDetails;
            $current['footer_details'] = $footerDetails;
        }
    }
}

if (isset($_GET['saved']) && $_GET['saved'] == '1') {
    $message = 'Company settings saved successfully.';
    $messageType = 'success';
    $res = $conn->query(
        "SELECT company_name, login_logo, dashboard_logo, company_logo, favicon, letterhead,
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
                phone_max_length, inquiry_attachment_types, header_details, footer_details,
            bank_name, account_no, ifsc_code, bank_address
         FROM company_settings WHERE id = 1 LIMIT 1"
    );
    if ($res && $row = $res->fetch_assoc()) {
        $applyCompanyRow($current, $row);
    }
}


$pageTitle = 'Company Settings';

$useSidebar = true;
$sidebarMode = 'employees';
$sidebarActive = 'settings';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];

require_once __DIR__ . '/includes/header.php';

$defaultLogo = 'assets/images/ocean-crm-logo.png';
$previewLogin = (!empty($current['login_logo']) && file_exists(__DIR__ . '/' . $current['login_logo']))
    ? $current['login_logo'] : $defaultLogo;
$previewDash = (!empty($current['dashboard_logo']) && file_exists(__DIR__ . '/' . $current['dashboard_logo']))
    ? $current['dashboard_logo'] : $defaultLogo;
$hasLetterhead = !empty($current['letterhead']) && file_exists(__DIR__ . '/' . $current['letterhead']);
$previewLetterhead = $hasLetterhead ? $current['letterhead'] : '';
$letterheadIsPdf = $hasLetterhead && preg_match('/\.pdf$/i', (string) $previewLetterhead);
$letterheadFileName = $hasLetterhead ? basename((string) $previewLetterhead) : '';
?>

<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="dashboard.php" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="settings-layout settings-layout-wide">
        <div class="settings-card">
            <div class="settings-card-header">
                <i class="fa-solid fa-image"></i>
                <div>
                    <h2>Company Logo Setup</h2>
                    <p>Login / Dashboard logos, letterhead + document header &amp; footer for all PDF prints.</p>
                </div>
            </div>

            <form method="POST" enctype="multipart/form-data" class="settings-form">
                <div class="form-group">
                    <label for="company_name">Company Name <span class="req">*</span></label>
                    <input type="text" id="company_name" name="company_name" class="form-control"
                           value="<?php echo htmlspecialchars($current['company_name'] ?? 'Ocean CRM'); ?>" required>
                </div>

                <div class="crm-row cs-code-row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="inquiry_no_prefix">Inquiry No Prefix</label>
                            <input type="text" id="inquiry_no_prefix" name="inquiry_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['inquiry_no_prefix'] ?? 'INQ'); ?>"
                                   placeholder="INQ">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['inquiry_no_prefix'] ?? 'INQ') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="phone_max_length">Phone Max Length</label>
                            <input type="number" id="phone_max_length" name="phone_max_length" class="form-control"
                                   min="5" max="40" step="1"
                                   value="<?php echo (int) ($current['phone_max_length'] ?? 15); ?>">
                            <small class="form-help">
                                Max phone length (5–40). Digits and <strong>+ - ( ) . / space</strong> only.
                            </small>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="employee_code_prefix">Employee Code Prefix</label>
                            <input type="text" id="employee_code_prefix" name="employee_code_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['employee_code_prefix'] ?? 'EMP'); ?>"
                                   placeholder="EMP">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['employee_code_prefix'] ?? 'EMP') . '0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="customer_code_prefix">Customer Code Prefix</label>
                            <input type="text" id="customer_code_prefix" name="customer_code_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['customer_code_prefix'] ?? 'CUST'); ?>"
                                   placeholder="CUST">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['customer_code_prefix'] ?? 'CUST') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="vendor_code_prefix">Vendor Code Prefix</label>
                            <input type="text" id="vendor_code_prefix" name="vendor_code_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['vendor_code_prefix'] ?? 'VND'); ?>"
                                   placeholder="VND">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['vendor_code_prefix'] ?? 'VND') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="quotation_no_prefix">Quotation No Prefix</label>
                            <input type="text" id="quotation_no_prefix" name="quotation_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['quotation_no_prefix'] ?? 'QT'); ?>"
                                   placeholder="QT">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['quotation_no_prefix'] ?? 'QT') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="sales_order_no_prefix">Sales Order No Prefix</label>
                            <input type="text" id="sales_order_no_prefix" name="sales_order_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['sales_order_no_prefix'] ?? 'SO'); ?>"
                                   placeholder="SO">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['sales_order_no_prefix'] ?? 'SO') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="dispatch_no_prefix">Dispatch No Prefix</label>
                            <input type="text" id="dispatch_no_prefix" name="dispatch_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['dispatch_no_prefix'] ?? 'DSP'); ?>"
                                   placeholder="DSP">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['dispatch_no_prefix'] ?? 'DSP') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <?php /* TEMP: Packing Slip disabled
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="packing_slip_no_prefix">Packing Slip No Prefix</label>
                            <input type="text" id="packing_slip_no_prefix" name="packing_slip_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['packing_slip_no_prefix'] ?? 'PK'); ?>"
                                   placeholder="PK">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['packing_slip_no_prefix'] ?? 'PK') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    */ ?>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="price_list_no_prefix">Price List No Prefix</label>
                            <input type="text" id="price_list_no_prefix" name="price_list_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['price_list_no_prefix'] ?? 'PL'); ?>"
                                   placeholder="PL">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['price_list_no_prefix'] ?? 'PL') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="visit_no_prefix">Visit No Prefix</label>
                            <input type="text" id="visit_no_prefix" name="visit_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['visit_no_prefix'] ?? 'VT'); ?>"
                                   placeholder="VT">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['visit_no_prefix'] ?? 'VT') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="complain_no_prefix">Complain No Prefix</label>
                            <input type="text" id="complain_no_prefix" name="complain_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['complain_no_prefix'] ?? 'CMP'); ?>"
                                   placeholder="CMP">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['complain_no_prefix'] ?? 'CMP') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="purchase_order_no_prefix">Purchase Order No Prefix</label>
                            <input type="text" id="purchase_order_no_prefix" name="purchase_order_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['purchase_order_no_prefix'] ?? 'PO'); ?>"
                                   placeholder="PO">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['purchase_order_no_prefix'] ?? 'PO') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="inward_no_prefix">Inward No Prefix</label>
                            <input type="text" id="inward_no_prefix" name="inward_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['inward_no_prefix'] ?? 'INW'); ?>"
                                   placeholder="INW">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['inward_no_prefix'] ?? 'INW') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="stock_transfer_no_prefix">Stock Transfer No Prefix</label>
                            <input type="text" id="stock_transfer_no_prefix" name="stock_transfer_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['stock_transfer_no_prefix'] ?? 'ST'); ?>"
                                   placeholder="ST">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['stock_transfer_no_prefix'] ?? 'ST') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="expense_no_prefix">Expense No Prefix</label>
                            <input type="text" id="expense_no_prefix" name="expense_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['expense_no_prefix'] ?? 'EXP'); ?>"
                                   placeholder="EXP">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['expense_no_prefix'] ?? 'EXP') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="leave_no_prefix">Leave No Prefix</label>
                            <input type="text" id="leave_no_prefix" name="leave_no_prefix" class="form-control force-upper"
                                   maxlength="20"
                                   value="<?php echo htmlspecialchars($current['leave_no_prefix'] ?? 'LV'); ?>"
                                   placeholder="LV">
                            <small class="form-help">
                                Example (auto): <strong><?php echo htmlspecialchars(($current['leave_no_prefix'] ?? 'LV') . '-' . date('Y') . '-0001'); ?></strong>
                            </small>
                        </div>
                    </div>
                </div>

                <?php
                $attachmentCatalog = getInquiryAttachmentCatalog();
                $selectedAttTypes = normalizeInquiryAttachmentTypes($current['inquiry_attachment_types'] ?? []);
                ?>
                <div class="crm-row cs-attach-row">
                    <div class="col-md-12">
                        <div class="form-group crm-multi-select-wrap">
                            <label for="inquiry_attachment_types">Inquiry Attachment Allowed Types</label>
                            <select id="inquiry_attachment_types"
                                    name="inquiry_attachment_types[]"
                                    class="form-control js-select2"
                                    multiple="multiple">
                                <?php foreach ($attachmentCatalog as $extKey => $extLabel): ?>
                                    <option value="<?php echo htmlspecialchars($extKey); ?>"
                                        <?php echo in_array($extKey, $selectedAttTypes, true) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($extLabel . ' (.' . $extKey . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-help">
                                Select allowed file types for Inquiry Add/Edit (Web &amp; API). Selected image types convert to WebP automatically.
                            </small>
                        </div>
                    </div>
                </div>

<?php
$renderLogoUploader = static function (
    $fieldId,
    $removeName,
    $labelText,
    $hasCustomFile,
    $previewId,
    $miniPreviewId,
    $removeLabel,
    array $opts = []
) {
    $accept = $opts['accept'] ?? '.jpg,.jpeg,.png,.gif,.webp,.svg,.ico,image/*';
    $allowedAttr = $opts['allowed'] ?? 'jpg,jpeg,png,gif,webp,svg,ico';
    $maxMb = (int) ($opts['max_mb'] ?? 2);
    $dropTitle = $opts['drop_title'] ?? 'Choose or drop image';
    $dropHint = $opts['drop_hint'] ?? ('JPG, PNG, GIF, WEBP, SVG, ICO &middot; Max ' . $maxMb . ' MB');
    $mode = $opts['mode'] ?? 'image';
?>
    <div class="form-group cs-uploader-group">
        <label for="<?php echo htmlspecialchars($fieldId); ?>"><?php echo htmlspecialchars($labelText); ?></label>
        <div class="inq-upload-wrap js-cs-upload"
             data-input-id="<?php echo htmlspecialchars($fieldId); ?>"
             data-mini-preview="<?php echo htmlspecialchars($miniPreviewId); ?>"
             data-quick-preview="<?php echo htmlspecialchars($previewId); ?>"
             data-allowed="<?php echo htmlspecialchars($allowedAttr); ?>"
             data-max-mb="<?php echo $maxMb; ?>"
             data-mode="<?php echo htmlspecialchars($mode); ?>">
            <input type="file"
                   id="<?php echo htmlspecialchars($fieldId); ?>"
                   name="<?php echo htmlspecialchars($fieldId); ?>"
                   class="inq-upload-input"
                   accept="<?php echo htmlspecialchars($accept); ?>">

            <label for="<?php echo htmlspecialchars($fieldId); ?>" class="inq-upload-drop js-cs-drop">
                <span class="inq-upload-ico"><i class="fa-solid fa-cloud-arrow-up"></i></span>
                <span class="inq-upload-text">
                    <strong><?php echo htmlspecialchars($dropTitle); ?></strong>
                    <small><?php echo $dropHint; ?></small>
                </span>
                <span class="inq-upload-browse">Browse</span>
            </label>

            <div class="inq-upload-preview js-cs-preview" hidden>
                <div class="inq-upload-thumb js-cs-thumb">
                    <i class="fa-solid fa-<?php echo $mode === 'pdf' ? 'file-pdf' : 'image'; ?>"></i>
                </div>
                <div class="inq-upload-meta">
                    <span class="inq-upload-name js-cs-name"></span>
                    <span class="inq-upload-sub js-cs-sub"></span>
                </div>
                <div class="inq-upload-btns">
                    <label for="<?php echo htmlspecialchars($fieldId); ?>" class="inq-upload-btn is-change" title="Change file">
                        <i class="fa-solid fa-pen"></i>
                    </label>
                    <button type="button" class="inq-upload-btn is-remove js-cs-clear" title="Clear selection">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
        </div>

        <?php if ($hasCustomFile): ?>
        <div class="checkbox-group cs-remove-row">
            <label>
                <input type="checkbox" name="<?php echo htmlspecialchars($removeName); ?>" value="1" class="js-cs-remove-chk">
                <?php echo htmlspecialchars($removeLabel); ?>
            </label>
        </div>
        <?php endif; ?>
    </div>
<?php
};
$hasCustomLogin = isCustomLogo($current['login_logo'] ?? '');
$hasCustomDash = isCustomLogo($current['dashboard_logo'] ?? '');
$hasCustomFavicon = isCustomLogo($current['favicon'] ?? '');
$defaultFavicon = 'assets/images/fav.png';
$previewFavicon = (!empty($current['favicon']) && is_file(__DIR__ . '/' . $current['favicon']))
    ? $current['favicon']
    : $defaultFavicon;
?>
                <div class="logo-split-grid">
                    <!-- LOGIN LOGO -->
                    <div class="logo-split-box">
                        <div class="logo-split-title">
                            <i class="fa-solid fa-right-to-bracket"></i>
                            <div>
                                <strong>Login Page Logo</strong>
                                <span>Shown on login / sign-in screen</span>
                            </div>
                        </div>

                        <div class="logo-mini-preview" id="csMiniLogin">
                            <img src="<?php echo htmlspecialchars($previewLogin); ?>?v=<?php echo time(); ?>" alt="Login Logo" data-orig-src="<?php echo htmlspecialchars($previewLogin); ?>?v=<?php echo time(); ?>">
                        </div>

                        <?php $renderLogoUploader('login_logo', 'remove_login_logo', 'Upload Login Logo', $hasCustomLogin, 'csQuickLogin', 'csMiniLogin', 'Remove login logo (use default)'); ?>
                    </div>

                    <!-- DASHBOARD LOGO -->
                    <div class="logo-split-box">
                        <div class="logo-split-title">
                            <i class="fa-solid fa-gauge-high"></i>
                            <div>
                                <strong>Dashboard Logo</strong>
                                <span>Shown in top header after login</span>
                            </div>
                        </div>

                        <div class="logo-mini-preview" id="csMiniDash">
                            <img src="<?php echo htmlspecialchars($previewDash); ?>?v=<?php echo time(); ?>" alt="Dashboard Logo" data-orig-src="<?php echo htmlspecialchars($previewDash); ?>?v=<?php echo time(); ?>">
                        </div>

                        <?php $renderLogoUploader('dashboard_logo', 'remove_dashboard_logo', 'Upload Dashboard Logo', $hasCustomDash, 'csQuickDash', 'csMiniDash', 'Remove dashboard logo (use default)'); ?>
                    </div>
                </div>

                <!-- FAVICON -->
                <div class="logo-split-box cs-stack-block">
                    <div class="logo-split-title">
                        <i class="fa-solid fa-globe"></i>
                        <div>
                            <strong>Favicon</strong>
                            <span>Browser tab icon (PNG / ICO recommended, 32×32 or 64×64)</span>
                        </div>
                    </div>

                    <div class="logo-mini-preview cs-favicon-mini" id="csMiniFavicon">
                        <img class="cs-favicon-img" src="<?php echo htmlspecialchars($previewFavicon); ?>?v=<?php echo time(); ?>"
                             alt="Favicon"
                             data-orig-src="<?php echo htmlspecialchars($previewFavicon); ?>?v=<?php echo time(); ?>">
                    </div>

                    <?php $renderLogoUploader('favicon', 'remove_favicon', 'Upload Favicon', $hasCustomFavicon, 'csQuickFavicon', 'csMiniFavicon', 'Remove favicon (use default)'); ?>
                </div>

                <!-- LETTERHEAD -->
                <div class="logo-split-box cs-stack-block">
                    <div class="logo-split-title">
                        <i class="fa-solid fa-file-pdf"></i>
                        <div>
                            <strong>Letterhead</strong>
                            <span>PDF only — used on letters / print documents</span>
                        </div>
                    </div>

                    <div class="logo-mini-preview logo-mini-preview--letterhead" id="csMiniLetterhead">
                        <?php if ($hasLetterhead): ?>
                            <?php if ($letterheadIsPdf): ?>
                                <a class="cs-pdf-preview" href="<?php echo htmlspecialchars(app_url($previewLetterhead)); ?>" target="_blank" rel="noopener">
                                    <i class="fa-solid fa-file-pdf"></i>
                                    <span><?php echo htmlspecialchars($letterheadFileName); ?></span>
                                </a>
                            <?php else: ?>
                                <img src="<?php echo htmlspecialchars($previewLetterhead); ?>?v=<?php echo time(); ?>" alt="Letterhead" data-orig-src="<?php echo htmlspecialchars($previewLetterhead); ?>?v=<?php echo time(); ?>">
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="doc-preview-text muted js-cs-empty-lh cs-empty-center">No letterhead uploaded</div>
                        <?php endif; ?>
                    </div>

                    <?php $renderLogoUploader(
                        'letterhead',
                        'remove_letterhead',
                        'Upload Letterhead (PDF)',
                        $hasLetterhead,
                        'csQuickLetterhead',
                        'csMiniLetterhead',
                        'Remove letterhead',
                        [
                            'accept' => '.pdf,application/pdf',
                            'allowed' => 'pdf',
                            'max_mb' => 5,
                            'mode' => 'pdf',
                            'drop_title' => 'Choose or drop PDF',
                            'drop_hint' => 'PDF only &middot; Max 5 MB',
                        ]
                    ); ?>
                    <div class="flex-wrap-gap-8 u-mt-10">
                        <a href="<?php echo app_url('letterhead_pdf.php'); ?>" target="_blank" class="btn-secondary btn-sm">
                            <i class="fa-solid fa-file-pdf"></i> View Letterhead (A4)
                        </a>
                        <a href="<?php echo app_url('letterhead_pdf.php?download=1'); ?>" class="btn-secondary btn-sm">
                            <i class="fa-solid fa-download"></i> Download PDF
                        </a>
                        <a href="<?php echo app_url('letterhead_pdf.php?print=1'); ?>" target="_blank" class="btn-secondary btn-sm">
                            <i class="fa-solid fa-print"></i> Print / Save PDF
                        </a>
                    </div>
                    <p class="form-help u-mt-6">Upload letterhead as <strong>PDF only</strong>. This PDF is used on Quotation, Sales Order, Inward, Dispatch, Packing Slip prints and Letterhead view/download.</p>
                </div>

                <div class="doc-brand-block">
                    <div class="logo-split-title cs-doc-title">
                        <i class="fa-solid fa-file-lines"></i>
                        <div>
                            <strong>Document Header &amp; Footer</strong>
                            <span>Used on Offer Letter, Application PDF and other print documents</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="header_details">Header Details</label>
                        <textarea id="header_details" name="header_details" class="form-control" rows="5"
                                  placeholder="e.g.&#10;Plot / Address line&#10;City, State, PIN&#10;Phone · Email · GSTIN"><?php echo htmlspecialchars($current['header_details'] ?? ''); ?></textarea>
                        <small class="form-help">Appears under company name + logo at the top of every document PDF.</small>
                    </div>

                    <div class="form-group">
                        <label for="footer_details">Footer Details</label>
                        <textarea id="footer_details" name="footer_details" class="form-control" rows="4"
                                  placeholder="e.g.&#10;Registered Office: …&#10;CIN / GST / Website"><?php echo htmlspecialchars($current['footer_details'] ?? ''); ?></textarea>
                        <small class="form-help">Appears at the bottom of every document PDF.</small>
                    </div>
                </div>


                <div class="doc-brand-block" style="margin-top:16px;">
                    <div class="logo-split-title cs-doc-title">
                        <i class="fa-solid fa-building-columns"></i>
                        <div>
                            <strong>Company Bank Details</strong>
                            <span>Shown on Quotation &amp; Sales Order PDF / Print</span>
                        </div>
                    </div>

                    <div class="row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;">
                        <div class="form-group">
                            <label for="bank_name">Bank Name</label>
                            <input type="text" id="bank_name" name="bank_name" class="form-control" maxlength="150"
                                   placeholder="Enter company bank name"
                                   value="<?php echo htmlspecialchars($current['bank_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="account_no">Account No</label>
                            <input type="text" id="account_no" name="account_no" class="form-control" maxlength="60"
                                   placeholder="Enter company account number"
                                   value="<?php echo htmlspecialchars($current['account_no'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="ifsc_code">IFSC Code</label>
                            <input type="text" id="ifsc_code" name="ifsc_code" class="form-control force-upper" maxlength="20"
                                   placeholder="e.g. SBIN0001234"
                                   value="<?php echo htmlspecialchars($current['ifsc_code'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="bank_address">Bank Address</label>
                        <input type="text" id="bank_address" name="bank_address" class="form-control" maxlength="255"
                               placeholder="Enter company bank branch address"
                               value="<?php echo htmlspecialchars($current['bank_address'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Settings
                    </button>
                    <a href="dashboard.php" class="btn-secondary">Cancel</a>
                </div>
            </form>
        </div>

        <div class="settings-card preview-card">
            <h3>Quick Preview</h3>

            <div class="dual-preview">
                <div>
                    <p class="preview-label">Login Logo</p>
                    <div class="logo-preview-box" id="csQuickLogin">
                        <img src="<?php echo htmlspecialchars($previewLogin); ?>?v=<?php echo time(); ?>"
                             alt="Login Logo" class="logo-preview-img" data-orig-src="<?php echo htmlspecialchars($previewLogin); ?>?v=<?php echo time(); ?>">
                    </div>
                </div>
                <div>
                    <p class="preview-label">Dashboard Logo</p>
                    <div class="logo-preview-box" id="csQuickDash">
                        <img src="<?php echo htmlspecialchars($previewDash); ?>?v=<?php echo time(); ?>"
                             alt="Dashboard Logo" class="logo-preview-img" data-orig-src="<?php echo htmlspecialchars($previewDash); ?>?v=<?php echo time(); ?>">
                    </div>
                </div>
            </div>

            <p class="preview-label u-mt-14">Favicon</p>
            <div class="logo-preview-box cs-favicon-quick" id="csQuickFavicon">
                <img src="<?php echo htmlspecialchars($previewFavicon); ?>?v=<?php echo time(); ?>"
                     alt="Favicon" class="logo-preview-img cs-favicon-img"
                     data-orig-src="<?php echo htmlspecialchars($previewFavicon); ?>?v=<?php echo time(); ?>">
            </div>

            <p class="preview-label u-mt-14">Letterhead</p>
            <div class="logo-preview-box logo-preview-box--letterhead" id="csQuickLetterhead">
                <?php if ($hasLetterhead): ?>
                    <?php if ($letterheadIsPdf): ?>
                        <a class="cs-pdf-preview cs-pdf-preview--lg" href="<?php echo htmlspecialchars(app_url($previewLetterhead)); ?>" target="_blank" rel="noopener">
                            <i class="fa-solid fa-file-pdf"></i>
                            <span><?php echo htmlspecialchars($letterheadFileName); ?></span>
                        </a>
                    <?php else: ?>
                        <img src="<?php echo htmlspecialchars($previewLetterhead); ?>?v=<?php echo time(); ?>"
                             alt="Letterhead" class="logo-preview-img" data-orig-src="<?php echo htmlspecialchars($previewLetterhead); ?>?v=<?php echo time(); ?>">
                    <?php endif; ?>
                <?php else: ?>
                    <div class="doc-preview-text muted js-cs-empty-lh cs-empty-center-lg">Not uploaded</div>
                <?php endif; ?>
            </div>

            <p class="preview-name"><?php echo htmlspecialchars($current['company_name'] ?? 'Ocean CRM'); ?></p>

            <div class="doc-preview-sample">
                <p class="preview-label">Document header</p>
                <div class="doc-preview-box">
                    <strong><?php echo htmlspecialchars($current['company_name'] ?? 'Ocean CRM'); ?></strong>
                    <?php if (trim((string) ($current['header_details'] ?? '')) !== ''): ?>
                        <div class="doc-preview-text"><?php echo nl2br(htmlspecialchars($current['header_details'])); ?></div>
                    <?php else: ?>
                        <div class="doc-preview-text muted">Header details not set yet.</div>
                    <?php endif; ?>
                </div>
                <p class="preview-label u-mt-12">Document footer</p>
                <div class="doc-preview-box">
                    <?php if (trim((string) ($current['footer_details'] ?? '')) !== ''): ?>
                        <div class="doc-preview-text"><?php echo nl2br(htmlspecialchars($current['footer_details'])); ?></div>
                    <?php else: ?>
                        <div class="doc-preview-text muted">Footer details not set yet.</div>
                    <?php endif; ?>
                </div>
            </div>

            <p class="form-help">Logo watermark + letterhead + this header/footer apply on PDF print pages.</p>
        </div>
    </div>
</main>

<script>
(function () {
    var defaultAllowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico'];

    function fmtSize(bytes) {
        if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    document.querySelectorAll('.js-cs-upload').forEach(function (wrap) {
        var input = document.getElementById(wrap.getAttribute('data-input-id') || '');
        var drop = wrap.querySelector('.js-cs-drop');
        var preview = wrap.querySelector('.js-cs-preview');
        var thumb = wrap.querySelector('.js-cs-thumb');
        var nameEl = wrap.querySelector('.js-cs-name');
        var subEl = wrap.querySelector('.js-cs-sub');
        var clearBtn = wrap.querySelector('.js-cs-clear');
        var miniBox = document.getElementById(wrap.getAttribute('data-mini-preview') || '');
        var quickBox = document.getElementById(wrap.getAttribute('data-quick-preview') || '');
        var removeChk = wrap.parentElement ? wrap.parentElement.querySelector('.js-cs-remove-chk') : null;
        if (!input || !drop || !preview || !thumb || !nameEl || !subEl || !clearBtn) return;

        var mode = (wrap.getAttribute('data-mode') || 'image').toLowerCase();
        var allowed = String(wrap.getAttribute('data-allowed') || '')
            .split(',')
            .map(function (s) { return s.trim().toLowerCase(); })
            .filter(Boolean);
        if (!allowed.length) allowed = defaultAllowed.slice();
        var maxMb = parseInt(wrap.getAttribute('data-max-mb') || '2', 10);
        if (!maxMb || maxMb < 1) maxMb = 2;
        var maxBytes = maxMb * 1024 * 1024;
        var objUrl = '';

        function clearPdfPreview(box) {
            if (!box) return;
            var pdfEl = box.querySelector('.js-cs-pdf-temp');
            if (pdfEl) pdfEl.remove();
        }

        function updateBoxImg(box, url, isQuick, fileName) {
            if (!box) return;
            var emptyEl = box.querySelector('.js-cs-empty-lh');
            var img = box.querySelector('img');
            var existingPdf = box.querySelector('.cs-pdf-preview:not(.js-cs-pdf-temp)');
            clearPdfPreview(box);

            if (url && mode === 'pdf') {
                if (emptyEl) emptyEl.style.display = 'none';
                if (img) img.style.display = 'none';
                if (existingPdf) existingPdf.style.display = 'none';
                var a = document.createElement('a');
                a.className = 'cs-pdf-preview js-cs-pdf-temp' + (isQuick ? ' cs-pdf-preview--lg' : '');
                a.href = url;
                a.target = '_blank';
                a.rel = 'noopener';
                a.innerHTML = '<i class="fa-solid fa-file-pdf"></i><span></span>';
                a.querySelector('span').textContent = fileName || 'letterhead.pdf';
                box.appendChild(a);
                return;
            }

            if (url) {
                if (emptyEl) emptyEl.style.display = 'none';
                if (existingPdf) existingPdf.style.display = 'none';
                if (!img) {
                    img = document.createElement('img');
                    if (isQuick) img.className = 'logo-preview-img';
                    box.appendChild(img);
                }
                img.src = url;
                img.style.display = '';
            } else {
                if (img) {
                    var orig = img.getAttribute('data-orig-src');
                    if (orig) {
                        img.src = orig;
                        img.style.display = '';
                        if (emptyEl) emptyEl.style.display = 'none';
                    } else {
                        img.remove();
                        if (emptyEl) emptyEl.style.display = '';
                    }
                } else if (existingPdf) {
                    existingPdf.style.display = '';
                    if (emptyEl) emptyEl.style.display = 'none';
                } else if (emptyEl) {
                    emptyEl.style.display = '';
                }
            }
        }

        function resetView() {
            if (objUrl && window.URL && window.URL.revokeObjectURL) {
                window.URL.revokeObjectURL(objUrl);
                objUrl = '';
            }
            preview.setAttribute('hidden', '');
            drop.removeAttribute('hidden');
            updateBoxImg(miniBox, '', false);
            updateBoxImg(quickBox, '', true);
        }

        function showFile(file) {
            if (!file) {
                resetView();
                return;
            }
            var ext = (file.name.split('.').pop() || '').toLowerCase();
            if (allowed.indexOf(ext) === -1) {
                input.value = '';
                var errMsg = mode === 'pdf'
                    ? 'Only PDF files are allowed for letterhead.'
                    : 'Only JPG, PNG, GIF, WEBP, SVG, ICO files allowed.';
                if (window.toastr) toastr.error(errMsg);
                else alert(errMsg);
                resetView();
                return;
            }
            if (file.size > maxBytes) {
                input.value = '';
                var sizeMsg = 'File size must be under ' + maxMb + ' MB.';
                if (window.toastr) toastr.error(sizeMsg);
                else alert(sizeMsg);
                resetView();
                return;
            }
            if (removeChk) removeChk.checked = false;
            if (objUrl && window.URL && window.URL.revokeObjectURL) {
                window.URL.revokeObjectURL(objUrl);
            }
            objUrl = (window.URL && window.URL.createObjectURL) ? window.URL.createObjectURL(file) : '';
            thumb.innerHTML = '';
            if (mode === 'pdf') {
                thumb.innerHTML = '<i class="fa-solid fa-file-pdf"></i>';
            } else if (objUrl) {
                var img = document.createElement('img');
                img.src = objUrl;
                img.alt = file.name;
                thumb.appendChild(img);
            } else {
                thumb.innerHTML = '<i class="fa-solid fa-image"></i>';
            }
            nameEl.textContent = file.name;
            nameEl.title = file.name;
            subEl.textContent = fmtSize(file.size);
            drop.setAttribute('hidden', '');
            preview.removeAttribute('hidden');
            if (objUrl) {
                updateBoxImg(miniBox, objUrl, false, file.name);
                updateBoxImg(quickBox, objUrl, true, file.name);
            }
        }

        input.addEventListener('change', function () {
            var f = input.files && input.files[0];
            if (f) showFile(f);
            else resetView();
        });

        clearBtn.addEventListener('click', function () {
            input.value = '';
            resetView();
        });

        ['dragenter', 'dragover'].forEach(function (ev) {
            drop.addEventListener(ev, function (e) {
                e.preventDefault();
                e.stopPropagation();
                drop.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
            drop.addEventListener(ev, function (e) {
                e.preventDefault();
                e.stopPropagation();
                drop.classList.remove('is-dragover');
            });
        });
        drop.addEventListener('drop', function (e) {
            var files = e.dataTransfer && e.dataTransfer.files;
            if (!files || !files.length) return;
            try {
                var dt = new DataTransfer();
                dt.items.add(files[0]);
                input.files = dt.files;
            } catch (err) {}
            showFile(files[0]);
        });
    });
})();
</script>
<?php if ($message !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof toastr !== 'undefined') {
        toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 3500 };
        toastr[<?php echo json_encode($messageType === 'success' ? 'success' : 'error'); ?>](<?php echo json_encode($message); ?>);
    }
    if (window.history && typeof window.history.replaceState === 'function' && window.location.search.indexOf('saved=1') !== -1) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});
</script>
<?php endif; ?>
<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/includes/footer.php'; ?>
