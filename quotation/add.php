<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';
require_once __DIR__ . '/../includes/settings.php';

requireLogin();
requireAccess('quotation', 'add');
ensureQuotationTables();
ensureCustomerTables();

$id = 0;
$isEdit = false;

$formError = '';
if (!empty($_SESSION['quotation_form_error'])) {
    $formError = (string) $_SESSION['quotation_form_error'];
    unset($_SESSION['quotation_form_error']);
}
$formFlash = [];
if (!empty($_SESSION['quotation_form_flash']) && is_array($_SESSION['quotation_form_flash'])) {
    $formFlash = $_SESSION['quotation_form_flash'];
    unset($_SESSION['quotation_form_flash']);
}

$row = [
    'id' => 0,
    'quotation_no' => '',
    'quotation_date' => date('Y-m-d'),
    'expiry_date' => '',
    'inquiry_id' => (int) ($_GET['inquiry_id'] ?? 0),
    'customer_id' => (int) ($_GET['customer_id'] ?? 0),
    'transport_by_id' => 0,
    'transport_details_id' => 0,
    'terms_condition_id' => 0,
    'terms_conditions' => '',
    'remarks' => '',
    'regards' => '',
    'grand_total' => 0,
];

$quotationItems = [];

// Prefill from inquiry → customer + products + address / remarks
$inqId = (int) $row['inquiry_id'];
if ($inqId > 0 && function_exists('getInquiryRow')) {
    $inq = getInquiryRow($inqId);
    if ($inq && dbIsStatusActive($inq['status'] ?? 0)) {
        $cid = (int) ($inq['customer_id'] ?? 0);
        $conn = getDBConnection();

        // 1) Customer already linked on inquiry / customers.inquiry_id
        if ($cid <= 0) {
            $cres = $conn->query(
                'SELECT id FROM customers WHERE inquiry_id = ' . $inqId . " AND status = 'active' ORDER BY id DESC LIMIT 1"
            );
            if ($cres && ($crow = $cres->fetch_assoc())) {
                $cid = (int) ($crow['id'] ?? 0);
            }
        }

        // 2) Match existing customer by phone / whatsapp
        if ($cid <= 0) {
            $phones = [];
            foreach ([(string) ($inq['phone'] ?? ''), (string) ($inq['whatsapp'] ?? '')] as $p) {
                $p = preg_replace('/\D+/', '', trim($p));
                if ($p !== '' && strlen($p) >= 8) {
                    $phones[$p] = true;
                    if (strlen($p) > 10) {
                        $phones[substr($p, -10)] = true;
                    }
                }
            }
            foreach (array_keys($phones) as $digits) {
                $esc = $conn->real_escape_string($digits);
                $q = "SELECT id FROM customers
                      WHERE status = 'active'
                        AND (
                          REPLACE(REPLACE(REPLACE(REPLACE(IFNULL(phone,''),' ',''),'-',''),'+',''),'/','') LIKE '%{$esc}'
                          OR REPLACE(REPLACE(REPLACE(REPLACE(IFNULL(whatsapp,''),' ',''),'-',''),'+',''),'/','') LIKE '%{$esc}'
                        )
                      ORDER BY id DESC LIMIT 1";
                $pres = $conn->query($q);
                if ($pres && ($prow = $pres->fetch_assoc())) {
                    $cid = (int) ($prow['id'] ?? 0);
                    if ($cid > 0) {
                        break;
                    }
                }
            }
        }

        // 3) Auto-convert inquiry → customer so quotation form can be fully filled
        if ($cid <= 0 && function_exists('convertInquiryToCustomer')
            && function_exists('canAccess')
            && (canAccess('customers', 'add') || canAccess('inquiry', 'edit'))
        ) {
            $conv = convertInquiryToCustomer($inqId, (int) ($_SESSION['user_id'] ?? 0), 0);
            if (!empty($conv['ok']) && !empty($conv['customer_id'])) {
                $cid = (int) $conv['customer_id'];
            }
        }

        if ($cid > 0) {
            $row['customer_id'] = $cid;
            // Keep inquiry ↔ customer link
            if ((int) ($inq['customer_id'] ?? 0) <= 0) {
                @$conn->query('UPDATE inquiries SET customer_id = ' . $cid . ' WHERE id = ' . $inqId . ' LIMIT 1');
            }
        }

        $inqAddress = trim((string) ($inq['address'] ?? ''));
        if ($inqAddress !== '') {
            if (trim((string) ($row['billing_address'] ?? '')) === '') {
                $row['billing_address'] = $inqAddress;
            }
            if (trim((string) ($row['shipping_address'] ?? '')) === '') {
                $row['shipping_address'] = $inqAddress;
            }
        }
        $row['remarks'] = (string) ($inq['requirement_details'] ?? '');

        $inqProducts = function_exists('getInquiryProducts') ? getInquiryProducts($inqId) : [];
        $opts = getQuotationProductOptions();
        foreach ($inqProducts as $ip) {
            $pid = (int) ($ip['product_id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            $rate = isset($opts[$pid]) ? (float) $opts[$pid]['price'] : 0;
            $qty = (float) ($ip['qty'] ?? 1);
            if ($qty <= 0) {
                $qty = 1;
            }
            $quotationItems[] = [
                'product_id' => $pid,
                'description' => isset($opts[$pid]) ? (string) ($opts[$pid]['description'] ?? '') : '',
                'hsn' => isset($opts[$pid]) ? (string) ($opts[$pid]['hsn'] ?? '') : '',
                'unit' => isset($opts[$pid]) ? (string) ($opts[$pid]['unit'] ?? '') : '',
                'qty' => $qty,
                'price' => $rate,
                'rate' => $rate,
                'gst_rate' => isset($opts[$pid]) ? (float) ($opts[$pid]['gst_rate'] ?? 0) : 0,
                'amount' => round($qty * $rate, 0),
                'requirements' => (string) ($ip['requirements'] ?? ''),
            ];
        }
    }
}

if ($formFlash !== []) {
    foreach ($formFlash as $k => $v) {
        if (in_array($k, ['id', 'product_id', 'hsn', 'unit', 'qty', 'rate', 'line_requirements'], true)) {
            continue;
        }
        $row[$k] = $v;
    }
    $flashPids = $formFlash['product_id'] ?? [];
    $flashHsns = $formFlash['hsn'] ?? [];
    $flashUnits = $formFlash['unit'] ?? [];
    $flashQtys = $formFlash['qty'] ?? [];
    $flashRates = $formFlash['rate'] ?? [];
    $flashReqs = $formFlash['line_requirements'] ?? [];
    if (is_array($flashPids) && $flashPids !== []) {
        $quotationItems = [];
        foreach ($flashPids as $i => $pid) {
            $qty = isset($flashQtys[$i]) ? (float) $flashQtys[$i] : 1;
            $rate = isset($flashRates[$i]) ? (float) $flashRates[$i] : 0;
            $quotationItems[] = [
                'product_id' => (int) $pid,
                'hsn' => isset($flashHsns[$i]) ? (string) $flashHsns[$i] : '',
                'unit' => isset($flashUnits[$i]) ? (string) $flashUnits[$i] : '',
                'qty' => $qty,
                'rate' => $rate,
                'amount' => round($qty * $rate, 2),
                'requirements' => isset($flashReqs[$i]) ? (string) $flashReqs[$i] : '',
            ];
        }
    }
}

$customerOptions = getQuotationCustomerOptions();
$productOptions = getQuotationProductOptions();

// Prefill GSTIN from selected customer (add / inquiry convert)
$prefillCid = (int) ($row['customer_id'] ?? 0);
if ($prefillCid > 0 && trim((string) ($row['gstin'] ?? '')) === '' && !empty($customerOptions[$prefillCid]['gstin'])) {
    $row['gstin'] = (string) $customerOptions[$prefillCid]['gstin'];
}

$pageTitle = 'Add Quotation';
$extraCss = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
    'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.css',
];
$useSidebar = true;
$sidebarActive = 'quotation';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo app_url('quotation/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="data-card data-card-pad">
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</main>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.umd.js',
    'assets/js/transport_cascade.js',
    'assets/js/quotation_form.js',
];
require_once __DIR__ . '/../includes/footer.php';
