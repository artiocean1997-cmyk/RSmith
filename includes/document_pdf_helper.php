<?php
/**
 * Clean A4 mPDF HTML builders (table-based — no flex/grid).
 */

require_once __DIR__ . '/mpdf_helper.php';

/**
 * Absolute path for letterhead banner image, or ''.
 */
function crmPdfLetterheadImgSrc()
{
    $rel = getCompanyLetterheadPrintImage(false);
    if ($rel === '') {
        return '';
    }
    $abs = letterheadAbsPath($rel);
    return $abs !== '' ? $abs : '';
}

/**
 * Escape for PDF HTML.
 */
function crmPdfEsc($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Resolve product/variant description for PDF line items.
 * Prefer explicit product_description on the item, else variant description, else product description.
 */
function crmPdfResolveProductDescription(array $it)
{
    static $descCache = [];
    $explicit = trim((string) ($it['product_description'] ?? ''));
    if ($explicit !== '') {
        return $explicit;
    }
    $pid = (int) ($it['product_id'] ?? 0);
    $vid = (int) ($it['variant_id'] ?? 0);
    if ($pid <= 0 && $vid <= 0) {
        return '';
    }
    $key = $pid . ':' . $vid;
    if (array_key_exists($key, $descCache)) {
        return $descCache[$key];
    }
    $desc = '';
    $conn = function_exists('getDBConnection') ? getDBConnection() : (function_exists('getDB') ? getDB() : null);
    if ($conn) {
        if ($vid > 0) {
            $vres = @$conn->query(
                'SELECT description FROM master_product_variants WHERE id = ' . $vid . ' LIMIT 1'
            );
            if ($vres && ($vr = $vres->fetch_assoc())) {
                $desc = trim((string) ($vr['description'] ?? ''));
            }
        }
        if ($desc === '' && $pid > 0) {
            $pres = @$conn->query(
                'SELECT description FROM master_products WHERE id = ' . $pid . ' LIMIT 1'
            );
            if ($pres && ($pr = $pres->fetch_assoc())) {
                $desc = trim((string) ($pr['description'] ?? ''));
            }
        }
    }
    $descCache[$key] = $desc;
    return $desc;
}

function crmPdfProductCellHtml(array $it, $overrideName = null)
{
    static $attCache = [];
    $nameHtml = crmPdfEsc($overrideName !== null ? $overrideName : ($it['product_name'] ?? ''));
    $desc = crmPdfResolveProductDescription($it);
    $descHtml = $desc !== ''
        ? '<div style="font-size:8.5pt;color:#475569;margin-top:2px;line-height:1.35;">'
            . nl2br(crmPdfEsc($desc))
            . '</div>'
        : '';
    $nameBlock = $nameHtml . $descHtml;
    $att = trim((string) ($it['product_attachment'] ?? ''));
    $pid = (int) ($it['product_id'] ?? 0);
    if ($att === '' && $pid > 0) {
        if (!array_key_exists($pid, $attCache)) {
            $attCache[$pid] = '';
            $conn = function_exists('getDBConnection') ? getDBConnection() : (function_exists('getDB') ? getDB() : null);
            if ($conn) {
                $res = @$conn->query("SELECT attachment FROM master_products WHERE id = {$pid} LIMIT 1");
                if ($res && ($r = $res->fetch_assoc())) {
                    $attCache[$pid] = trim((string) ($r['attachment'] ?? ''));
                }
            }
        }
        $att = $attCache[$pid];
    }
    $att = ltrim($att, '/');
    $ext = strtolower(pathinfo($att, PATHINFO_EXTENSION));
    if ($att !== '' && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $abs = dirname(__DIR__) . '/' . $att;
        if (is_file($abs)) {
            $mime = $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg');
            $dataUri = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($abs));
            return '<table cellspacing="0" cellpadding="0" style="border:none;border-collapse:collapse;"><tr>'
                . '<td style="border:none;padding:0 6px 0 0;vertical-align:top;"><img src="' . $dataUri . '" style="width:24px;height:24px;object-fit:cover;border-radius:3px;border:1px solid #e2e8f0;" /></td>'
                . '<td style="border:none;padding:0;vertical-align:middle;">' . $nameBlock . '</td>'
                . '</tr></table>';
        }
    }
    return $nameBlock;
}

/**
 * Format money for PDF on a single line (non-breaking space after currency symbol).
 *
 * @param mixed $amount
 * @param bool $withSymbol
 * @param string|null $symbol Country currency symbol (default ₹)
 */
function crmPdfMoney($amount, $withSymbol = true, $symbol = null)
{
    $n = number_format((float) $amount, 2);
    if (!$withSymbol) {
        return $n;
    }
    $sym = trim((string) ($symbol ?? ''));
    if ($sym === '') {
        $sym = '₹';
    }
    return crmPdfEsc($sym) . '&nbsp;' . $n;
}

/**
 * Build quotation PDF HTML for mPDF.
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmBuildQuotationPdfHtml(array $row, array $items, array $opts = [])
{
    $title = (string) ($opts['doc_title'] ?? 'QUOTATION');
    $isIGST = !empty($opts['is_igst']);
    $hideAmounts = !empty($opts['hide_amounts']);
    $metaNoLabel = (string) ($opts['meta_no_label'] ?? 'Quotation No');
    // Letterhead PDF is stamped by mPDF on every page — do not embed banner in body
    $embedLetterheadImg = !empty($opts['embed_letterhead_img']);
    $showSign = !array_key_exists('show_sign', $opts) || !empty($opts['show_sign']);
    $lh = $embedLetterheadImg ? crmPdfLetterheadImgSrc() : '';

    if (!function_exists('getCountryCurrencySymbol')) {
        require_once __DIR__ . '/master_helper.php';
    }
    if (array_key_exists('show_gst', $opts)) {
        $showGst = !empty($opts['show_gst']);
    } else {
        $showGst = isIndiaCountryId((int) ($row['country_id'] ?? 0));
    }
    $currency = trim((string) ($opts['currency_symbol'] ?? ''));
    if ($currency === '') {
        $currency = getCountryCurrencySymbol((int) ($row['country_id'] ?? 0));
    }
    $pdfMoney = static function ($amount, $withSymbol = true) use ($currency) {
        return crmPdfMoney($amount, $withSymbol, $currency);
    };

    $qNo = crmPdfEsc($row['quotation_no'] ?? '');
    $qDate = '';
    $rawDate = trim((string) ($row['quotation_date'] ?? ''));
    if ($rawDate !== '' && strtotime($rawDate)) {
        $qDate = date('d-m-Y', strtotime($rawDate));
    }
    $qExpiry = '';
    $rawExpiry = trim((string) ($row['expiry_date'] ?? ''));
    if ($rawExpiry !== '' && strtotime($rawExpiry)) {
        $qExpiry = date('d-m-Y', strtotime($rawExpiry));
    }
    $grand = number_format((float) ($row['grand_total'] ?? 0), 2);
    $subtotal = number_format((float) ($row['subtotal'] ?? 0), 2);
    $taxTotal = number_format((float) ($row['tax_total'] ?? 0), 2);
    $transportChargesVal = (float) ($row['transport_charges'] ?? 0);
    $freightChargesVal = (float) ($row['freight_charges'] ?? 0);

    $customerName = trim((string) ($row['customer_name'] ?? ''));
    $companyName = trim((string) ($row['company_name'] ?? ''));
    $phone = trim((string) ($row['phone'] ?? ''));
    $email = trim((string) ($row['email'] ?? ''));
    $gstin = $showGst ? trim((string) ($row['gstin'] ?? '')) : '';
    $transportBy = trim((string) ($row['transport_by'] ?? ''));
    $transporterDetail = trim((string) ($row['transporter_detail'] ?? ''));
    $billing = trim((string) ($row['billing_address'] ?? ''));
    $shipping = trim((string) ($row['shipping_address'] ?? ''));
    $terms = (string) ($opts['terms_html'] ?? '');

    $html = '';
    if ($lh !== '') {
        $html .= '<div class="pdf-lh"><img src="' . crmPdfEsc($lh) . '" alt=""></div>';
    }

    // Table cell = mPDF does not clip bold title glyphs the way a div often does
    $html .= '<table class="pdf-title-wrap" width="100%" cellspacing="0" cellpadding="0">'
        . '<tr><td class="pdf-title">' . crmPdfEsc($title) . '</td></tr></table>';

    $metaW = $hideAmounts ? '49%' : '32%';
    $html .= '<table class="pdf-meta" width="100%" cellspacing="0" cellpadding="0"><tr>';
    $html .= '<td class="pdf-meta-box" width="' . $metaW . '"><div class="lbl">' . crmPdfEsc($metaNoLabel) . '</div><div class="val">' . $qNo . '</div></td>';
    $html .= '<td class="pdf-meta-gap" width="2%"></td>';
    if ($qExpiry !== '') {
        $html .= '<td class="pdf-meta-box" width="' . $metaW . '"><div class="lbl">Date</div><div class="val">' . crmPdfEsc($qDate) . '</div>'
            . '<div class="lbl" style="margin-top:6px;">Expiry</div><div class="val">' . crmPdfEsc($qExpiry) . '</div></td>';
    } else {
        $html .= '<td class="pdf-meta-box" width="' . $metaW . '"><div class="lbl">Date</div><div class="val">' . crmPdfEsc($qDate) . '</div></td>';
    }
    if (!$hideAmounts) {
        $html .= '<td class="pdf-meta-gap" width="2%"></td>';
        $html .= '<td class="pdf-meta-box pdf-meta-total" width="32%"><div class="lbl">Grand Total</div><div class="val pdf-num">'
            . $pdfMoney($row['grand_total'] ?? 0) . '</div></td>';
    }
    $html .= '</tr></table>';

    // Flat lines (not nested tables) — mPDF often drops nested tables inside pdf-2col cells
    $whatsapp = trim((string) ($row['whatsapp'] ?? ''));
    $custRows = [
        'Name' => $customerName,
        'Company' => $companyName,
        'Phone' => $phone,
        'WhatsApp' => $whatsapp,
        'Email' => $email,
        'GSTIN' => $gstin,
    ];
    $custLines = '';
    foreach ($custRows as $lbl => $val) {
        if ($val === '') {
            continue;
        }
        $custLines .= '<div class="pdf-line"><span class="pdf-line-lbl">' . crmPdfEsc($lbl) . ':</span> '
            . crmPdfEsc($val) . '</div>';
    }
    if ($custLines === '') {
        $custLines = '<div class="pdf-line">—</div>';
    }

    $delRows = [
        'Transport' => $transportBy,
        'Transporter' => $transporterDetail,
    ];
    $delLines = '';
    foreach ($delRows as $lbl => $val) {
        if ($val === '') {
            continue;
        }
        $delLines .= '<div class="pdf-line"><span class="pdf-line-lbl">' . crmPdfEsc($lbl) . ':</span> '
            . crmPdfEsc($val) . '</div>';
    }
    if ($delLines === '') {
        $delLines = '<div class="pdf-line">—</div>';
    }

    $html .= '<table class="pdf-2col" width="100%" cellspacing="0" cellpadding="0"><tr>';
    $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Customer Details</div>' . $custLines . '</td>';
    $html .= '<td class="pdf-gap" width="2%"></td>';
    $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Delivery Details</div>' . $delLines . '</td>';
    $html .= '</tr></table>';

    if ($billing !== '' || $shipping !== '') {
        $html .= '<table class="pdf-2col" width="100%" cellspacing="0" cellpadding="0"><tr>';
        $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Billing Address</div><div>'
            . nl2br(crmPdfEsc($billing !== '' ? $billing : '—')) . '</div></td>';
        $html .= '<td class="pdf-gap" width="2%"></td>';
        $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Shipping Address</div><div>'
            . nl2br(crmPdfEsc($shipping !== '' ? $shipping : '—')) . '</div></td>';
        $html .= '</tr></table>';
    }

    if ($hideAmounts) {
        $html .= '<table class="pdf-items" width="100%" cellspacing="0" cellpadding="0">';
        $html .= '<thead><tr>'
            . '<th width="8%" align="center">Sr.</th>'
            . '<th width="48%" align="left">Product</th>'
            . '<th width="16%" align="left">HSN</th>'
            . '<th width="14%" align="left">Unit</th>'
            . '<th width="14%" align="right">Qty</th>'
            . '</tr></thead><tbody>';
        if ($items === []) {
            $html .= '<tr><td colspan="5" align="center">No items</td></tr>';
        } else {
            foreach ($items as $i => $it) {
                $html .= '<tr>';
                $html .= '<td align="center">' . ($i + 1) . '</td>';
                $html .= '<td>' . crmPdfProductCellHtml($it) . '</td>';
                $html .= '<td>' . crmPdfEsc($it['hsn'] ?? '') . '</td>';
                $html .= '<td>' . crmPdfEsc($it['unit'] ?? '') . '</td>';
                $html .= '<td align="right">' . number_format((float) ($it['qty'] ?? 0), 2) . '</td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table>';
    } else {
        // Product ~30% so typical names stay one line; money cols stay nowrap
        if ($showGst) {
            $taxHead = $isIGST
                ? '<th class="pdf-num" width="10%" align="right">IGST</th>'
                : '<th class="pdf-num" width="8%" align="right">CGST</th><th class="pdf-num" width="8%" align="right">SGST</th>';
            $prodW = $isIGST ? '33%' : '30%';
            $colspan = $isIGST ? 9 : 10;
        } else {
            $taxHead = '';
            $prodW = '45%';
            $colspan = 7;
        }

        $html .= '<table class="pdf-items" width="100%" cellspacing="0" cellpadding="0">';
        $html .= '<thead><tr>'
            . '<th width="3%" align="center">Sr.</th>'
            . '<th width="' . $prodW . '" align="left">Product</th>'
            . '<th class="pdf-num" width="8%" align="left">HSN</th>'
            . '<th width="5%" align="left">Unit</th>'
            . '<th class="pdf-num" width="5%" align="right">Qty</th>'
            . '<th class="pdf-num" width="11%" align="right">Rate (' . crmPdfEsc($currency) . ')</th>'
            . ($showGst ? '<th class="pdf-num" width="6%" align="right">GST%</th>' . $taxHead : '')
            . '<th class="pdf-num" width="14%" align="right">Amount (' . crmPdfEsc($currency) . ')</th>'
            . '</tr></thead><tbody>';

        if ($items === []) {
            $html .= '<tr><td colspan="' . $colspan . '" align="center">No items</td></tr>';
        } else {
            foreach ($items as $i => $it) {
                $itemTax = (float) ($it['tax_amount'] ?? 0);
                $html .= '<tr>';
                $html .= '<td align="center">' . ($i + 1) . '</td>';
                $html .= '<td class="pdf-prod">' . crmPdfProductCellHtml($it) . '</td>';
                $html .= '<td class="pdf-num" align="left">' . crmPdfEsc($it['hsn'] ?? '') . '</td>';
                $html .= '<td>' . crmPdfEsc($it['unit'] ?? '') . '</td>';
                $html .= '<td class="pdf-num" align="right">' . number_format((float) ($it['qty'] ?? 0), 2) . '</td>';
                $html .= '<td class="pdf-num" align="right">' . $pdfMoney($it['rate'] ?? 0, true) . '</td>';
                if ($showGst) {
                    $html .= '<td class="pdf-num" align="right">' . number_format((float) ($it['gst_rate'] ?? 0), 2) . '</td>';
                    if ($isIGST) {
                        $html .= '<td class="pdf-num" align="right">' . $pdfMoney($itemTax, true) . '</td>';
                    } else {
                        $html .= '<td class="pdf-num" align="right">' . $pdfMoney($itemTax / 2, true) . '</td>';
                        $html .= '<td class="pdf-num" align="right">' . $pdfMoney($itemTax / 2, true) . '</td>';
                    }
                }
                $html .= '<td class="pdf-num" align="right"><b>' . $pdfMoney($it['amount'] ?? 0, true) . '</b></td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table>';

        $html .= '<table class="pdf-totals" width="100%" cellspacing="0" cellpadding="0"><tr><td width="48%"></td><td width="52%">';
        $html .= '<table class="pdf-totals-inner" width="100%" cellspacing="0" cellpadding="0">';
        $pdfCash = (float) ($row['cash_discount_amount'] ?? 0);
        $pdfAdd = (float) ($row['additional_discount_amount'] ?? 0);
        $pdfTaxable = (float) ($row['taxable_total'] ?? 0);
        $pdfTcs = (float) ($row['tcs_amount'] ?? 0);
        $pdfRound = (float) ($row['round_off'] ?? 0);
        if ($pdfCash > 0 || $pdfAdd > 0 || $pdfTaxable > 0) {
            $html .= '<tr><td class="lbl">Amount</td><td class="val pdf-num">' . $pdfMoney($row['subtotal'] ?? 0) . '</td></tr>';
            if ($pdfCash > 0) {
                $html .= '<tr><td class="lbl">Cash Discount</td><td class="val pdf-num">' . $pdfMoney($pdfCash) . '</td></tr>';
            }
            if ($pdfAdd > 0) {
                $html .= '<tr><td class="lbl">Additional Discount</td><td class="val pdf-num">' . $pdfMoney($pdfAdd) . '</td></tr>';
            }
            $html .= '<tr><td class="lbl">Total Taxable</td><td class="val pdf-num">' . $pdfMoney($pdfTaxable) . '</td></tr>';
        } else {
            $html .= '<tr><td class="lbl">Subtotal</td><td class="val pdf-num">' . $pdfMoney($row['subtotal'] ?? 0) . '</td></tr>';
        }
        if ($showGst) {
            $html .= '<tr><td class="lbl">GST Amount</td><td class="val pdf-num">' . $pdfMoney($row['tax_total'] ?? 0) . '</td></tr>';
        }
        if ($pdfTcs > 0) {
            $html .= '<tr><td class="lbl">TCS Amount</td><td class="val pdf-num">' . $pdfMoney($pdfTcs) . '</td></tr>';
        }
        if ($freightChargesVal > 0) {
            $html .= '<tr><td class="lbl">Packing &amp; Forwarding</td><td class="val pdf-num">' . $pdfMoney($freightChargesVal) . '</td></tr>';
        }
        if ($transportChargesVal > 0) {
            $html .= '<tr><td class="lbl">Transport</td><td class="val pdf-num">' . $pdfMoney($transportChargesVal) . '</td></tr>';
        }
        if (abs($pdfRound) >= 0.01) {
            $html .= '<tr><td class="lbl">Round Off</td><td class="val pdf-num">' . $pdfMoney(abs($pdfRound)) . '</td></tr>';
        }
        // Inline white color — mPDF often keeps .val { color:#111 } over tr.grand
        $html .= '<tr class="grand">'
            . '<td class="lbl" style="background:#0F172A;color:#ffffff;border:0;font-weight:700;">Grand Total</td>'
            . '<td class="val pdf-num" style="background:#0F172A;color:#ffffff;border:0;font-weight:700;white-space:nowrap;">'
            . $pdfMoney($row['grand_total'] ?? 0)
            . '</td>'
            . '</tr>';
        $html .= '</table></td></tr></table>';
    }

    // Company & Customer Bank Details
    $bankBoxes = [];
    $conn = function_exists('getDBConnection') ? getDBConnection() : (function_exists('getDB') ? getDB() : null);
    if ($conn) {
        $csRes = @$conn->query("SELECT bank_name, account_no, ifsc_code, bank_address FROM company_settings LIMIT 1");
        if ($csRes && ($csRow = $csRes->fetch_assoc())) {
            $cBank = trim((string) ($csRow['bank_name'] ?? ''));
            $cAcc  = trim((string) ($csRow['account_no'] ?? ''));
            $cIfsc = trim((string) ($csRow['ifsc_code'] ?? ''));
            $cAddr = trim((string) ($csRow['bank_address'] ?? ''));
            if ($cBank !== '' || $cAcc !== '' || $cIfsc !== '' || $cAddr !== '') {
                $bankBoxes[] = ['title' => 'Company Bank Details', 'bank' => $cBank, 'acc' => $cAcc, 'ifsc' => $cIfsc, 'addr' => $cAddr];
            }
        }
        $custId = (int) ($row['customer_id'] ?? 0);
        if ($custId > 0) {
            $cuRes = @$conn->query("SELECT bank_name, account_no, ifsc_code, bank_address FROM customers WHERE id = {$custId} LIMIT 1");
            if ($cuRes && ($cuRow = $cuRes->fetch_assoc())) {
                $uBank = trim((string) ($cuRow['bank_name'] ?? ''));
                $uAcc  = trim((string) ($cuRow['account_no'] ?? ''));
                $uIfsc = trim((string) ($cuRow['ifsc_code'] ?? ''));
                $uAddr = trim((string) ($cuRow['bank_address'] ?? ''));
                if ($uBank !== '' || $uAcc !== '' || $uIfsc !== '' || $uAddr !== '') {
                    $bankBoxes[] = ['title' => 'Customer Bank Details', 'bank' => $uBank, 'acc' => $uAcc, 'ifsc' => $uIfsc, 'addr' => $uAddr];
                }
            }
        }
    }
    if (!empty($bankBoxes)) {
        $html .= '<div class="pdf-sec"><div class="pdf-sec-title">Bank Details</div>';
        $html .= '<table class="pdf-two" width="100%" cellspacing="0" cellpadding="0"><tr>';
        $leftBox = $bankBoxes[0] ?? null;
        $rightBox = $bankBoxes[1] ?? null;
        if ($leftBox && $leftBox['title'] === 'Customer Bank Details') {
            $rightBox = $leftBox;
            $leftBox = null;
        }
        $renderBankBox = static function ($bx, $fallbackTitle) {
            if (!$bx) {
                return '<div class="pdf-box-title">' . crmPdfEsc($fallbackTitle) . '</div><div>—</div>';
            }
            $lines = [];
            if ($bx['bank'] !== '') { $lines[] = 'Bank Name: ' . crmPdfEsc($bx['bank']); }
            if ($bx['acc']  !== '') { $lines[] = 'Account No: ' . crmPdfEsc($bx['acc']); }
            if ($bx['ifsc'] !== '') { $lines[] = 'IFSC Code: ' . crmPdfEsc($bx['ifsc']); }
            if ($bx['addr'] !== '') { $lines[] = 'Bank Address: ' . crmPdfEsc($bx['addr']); }
            return '<div class="pdf-box-title">' . crmPdfEsc($bx['title']) . '</div><div>'
                . implode('<br>', $lines) . '</div>';
        };
        $html .= '<td class="pdf-box" width="49%">' . $renderBankBox($leftBox, 'Company Bank Details') . '</td>';
        $html .= '<td width="2%"></td>';
        $html .= '<td class="pdf-box" width="49%">' . $renderBankBox($rightBox, 'Customer Bank Details') . '</td>';
        $html .= '</tr></table></div>';
    }

    if (trim(strip_tags($terms)) !== '') {
        $html .= '<pagebreak />';
        $html .= '<div class="pdf-sec pdf-terms-page"><div class="pdf-sec-title">Terms &amp; Conditions</div><div class="pdf-sec-body">' . $terms . '</div></div>';
    }

    // Remarks / company footer / generated stamp / signature are omitted —
    // letterhead PDF already carries company header + authorised signatory.
    if ($showSign) {
        $html .= '<table class="pdf-sign" width="100%" cellspacing="0" cellpadding="0"><tr>';
        $html .= '<td width="55%"></td>';
        $html .= '<td width="45%" align="center"><div class="pdf-sign-line">Authorized Signature</div></td>';
        $html .= '</tr></table>';
    }

    return $html;
}

/**
 * Shared document styles for mPDF + browser print (same look / larger fonts).
 *
 * @param string $unit pt|px
 * @param string $brand Hex brand color
 */
function crmDocumentSharedCss($unit = 'pt', $brand = '#ea5e20')
{
    $u = $unit === 'px' ? 'px' : 'pt';
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $brand)) {
        $brand = '#ea5e20';
    }
    // Larger readable scale (approx 1pt ≈ 1.33px for browser)
    $s = $unit === 'px'
        ? [
            'body' => 15, 'title' => 18, 'metaLbl' => 11, 'metaVal' => 15,
            'boxTitle' => 14, 'boxBody' => 13, 'th' => 11, 'td' => 13,
            'tot' => 14, 'grand' => 15, 'secTitle' => 14, 'secBody' => 13,
        ]
        : [
            'body' => 11, 'title' => 13.5, 'metaLbl' => 9, 'metaVal' => 12,
            'boxTitle' => 11, 'boxBody' => 10.5, 'th' => 9, 'td' => 10.5,
            'tot' => 11, 'grand' => 12, 'secTitle' => 11, 'secBody' => 10.5,
        ];

    return '
      .pdf-lh { width: 100%; margin: 0 0 10px; padding: 0; text-align: center; }
      .pdf-lh img { width: 100%; height: auto; display: block; }
      table.pdf-title-wrap {
        width: 100%; border-collapse: collapse; border-spacing: 0;
        margin: 10px 0 14px;
      }
      .pdf-title {
        background: #0F172A; color: #fff; text-align: center; font-weight: 700;
        padding: 10px 8px 9px; margin: 0; font-size: 12pt;
        letter-spacing: 0.4px; text-transform: uppercase; line-height: 1.55;
      }
      table.pdf-meta { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 12px; }
      table.pdf-meta td.pdf-meta-box {
        border: 1px solid #cbd5e1; padding: 10px 10px 9px; text-align: center; vertical-align: middle;
      }
      table.pdf-meta td.pdf-meta-gap { border: 0; width: 2%; padding: 0; }
      table.pdf-meta td.pdf-meta-total { border-color: ' . $brand . '; background: #fff7ed; }
      table.pdf-meta .lbl {
        font-size: 8.5pt; color: #64748b; text-transform: uppercase; font-weight: 700;
        white-space: nowrap; line-height: 1.5; padding: 2px 0 0;
      }
      table.pdf-meta .val {
        font-size: 11pt; font-weight: 700; margin-top: 4px; color: #111;
        white-space: nowrap; line-height: 1.5;
      }
      table.pdf-2col { width: 100%; margin: 0 0 12px; border-collapse: collapse; border-spacing: 0; }
      td.pdf-box { border: 1px solid #cbd5e1; padding: 11px 11px 10px; vertical-align: top; }
      td.pdf-gap { border: 0; width: 2%; padding: 0; }
      .pdf-box-title {
        font-weight: 700; font-size: 10pt; margin: 0 0 7px; padding: 3px 0 0; color: #0F172A;
        white-space: nowrap; line-height: 1.5;
      }
      td.pdf-box div { font-size: ' . $s['boxBody'] . $u . '; line-height: 1.45; color: #111; }
      .pdf-line {
        font-size: ' . $s['boxBody'] . $u . '; line-height: 1.45; color: #111;
        margin: 0 0 3px; padding: 0;
      }
      .pdf-line-lbl { font-weight: 700; color: #111; }
      table.pdf-kv { width: 100%; border-collapse: collapse; table-layout: auto; }
      table.pdf-kv td { font-size: ' . $s['boxBody'] . $u . '; padding: 2px 0; vertical-align: top; border: 0; line-height: 1.4; }
      table.pdf-kv td.pdf-lbl {
        width: 1%; font-weight: 700; white-space: nowrap; color: #111; padding-right: 10px;
        overflow: visible; line-height: 1.4;
      }
      table.pdf-kv td.pdf-val { width: 99%; color: #111; white-space: normal; line-height: 1.4; }
      table.pdf-items {
        width: 100%; border-collapse: collapse; margin: 4px 0 12px; table-layout: fixed;
      }
      table.pdf-items th {
        background: #0F172A; color: #fff; font-size: 8pt; font-weight: 700;
        padding: 7px 3px 6px; border: 1px solid #0F172A; white-space: nowrap;
        overflow: visible; line-height: 1.35;
      }
      table.pdf-items td {
        font-size: 8pt; padding: 6px 3px; border: 1px solid #cbd5e1;
        vertical-align: middle; word-wrap: break-word; overflow-wrap: break-word; line-height: 1.35;
      }
      table.pdf-items td.pdf-prod {
        font-size: 7.5pt; white-space: nowrap; word-wrap: normal; overflow-wrap: normal;
        overflow: visible;
      }
      table.pdf-items th.pdf-num,
      table.pdf-items td.pdf-num,
      .pdf-num {
        white-space: nowrap !important; word-wrap: normal !important; overflow-wrap: normal !important;
        word-break: keep-all !important; text-align: right;
      }
      table.pdf-items td.pdf-num[align="left"],
      table.pdf-items th.pdf-num[align="left"] { text-align: left; }
      table.pdf-totals { width: 100%; margin: 4px 0 12px; }
      table.pdf-totals-inner { width: 100%; border-collapse: collapse; table-layout: fixed; }
      table.pdf-totals-inner td {
        padding: 7px 8px; font-size: ' . $s['tot'] . $u . '; border-bottom: 1px solid #e2e8f0;
      }
      table.pdf-totals-inner .lbl { text-align: right; color: #475569; font-weight: 600; width: 48%; }
      table.pdf-totals-inner .val {
        text-align: right; font-weight: 700; width: 52%; color: #111;
        white-space: nowrap; word-wrap: normal; overflow-wrap: normal;
      }
      table.pdf-totals-inner tr.grand td,
      table.pdf-totals-inner tr.grand td.lbl,
      table.pdf-totals-inner tr.grand td.val {
        background: #0F172A; color: #ffffff; border: 0;
        font-size: ' . $s['grand'] . $u . '; font-weight: 700;
        white-space: nowrap;
      }
      .pdf-sec { margin: 14px 0 0; }
      .pdf-terms-page { margin-top: 0; }
      .pdf-sec-title { font-weight: 700; font-size: ' . $s['secTitle'] . $u . '; margin-bottom: 6px; color: #0F172A; }
      .pdf-sec-body { font-size: ' . $s['secBody'] . $u . '; line-height: 1.5; color: #111; }
      .pdf-sec-body p { margin: 0 0 6px; }
      .pdf-sec-body table { width: 100%; border-collapse: collapse; margin-top: 4px; }
      .pdf-sec-body table th, .pdf-sec-body table td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; text-align: left; font-size: ' . $s['secBody'] . $u . '; line-height: 1.45; }
      .pdf-sec-body table th, .pdf-sec-body table tr td:first-child { font-weight: 600; background: #f8fafc; }
      .pdf-notes { font-size: ' . $s['secBody'] . $u . '; line-height: 1.5; color: #111; }
      .pdf-notes p { margin: 0 0 5px; }
      .pdf-notes table { width: 100%; border-collapse: collapse; margin-top: 4px; }
      .pdf-notes table th, .pdf-notes table td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; text-align: left; font-size: ' . $s['secBody'] . $u . '; line-height: 1.45; }
      .pdf-notes table th, .pdf-notes table tr td:first-child { font-weight: 600; background: #f8fafc; }
      table.pdf-sign { width: 100%; margin-top: 18px; }
      .pdf-sign-line {
        border-top: 1px solid #111; margin-top: 28px; padding-top: 5px;
        font-size: ' . $s['boxBody'] . $u . '; font-weight: 700; text-align: center;
      }
    ';
}

/**
 * Theme brand color for document accents (letterhead / company theme).
 */
function crmDocumentBrandColor()
{
    if (!function_exists('letterheadBrandColor')) {
        require_once __DIR__ . '/letterhead_layout.php';
    }
    return letterheadBrandColor();
}

/**
 * CSS for document PDF builder (mPDF) — Arial theme fonts + brand accent.
 */
function crmDocumentPdfCss()
{
    $brand = crmDocumentBrandColor();
    // Arial = theme / letterhead font; DejaVu keeps ₹ glyph available
    return 'body { font-family: arial, dejavusans, helvetica, sans-serif; font-size: 10.5pt; color: #111; }'
        . crmDocumentSharedCss('pt', $brand);
}

/**
 * CSS for browser print preview (same layout as PDF).
 */
function crmDocumentBrowserCss()
{
    $brand = crmDocumentBrandColor();
    return '
      .quo-print {
        font-family: Arial, Helvetica, sans-serif;
        font-size: 15px;
        color: #111;
        line-height: 1.45;
      }
    ' . crmDocumentSharedCss('px', $brand);
}

/**
 * Ensure project-root uploads/pdf/{type} exists (NOT assets/uploads).
 * Returns absolute dir path or ''.
 *
 * @param string $type quotation|sales_order|…
 */
function crmDocumentPdfUploadDir($type = 'quotation')
{
    $type = preg_replace('/[^a-z0-9_\-]+/i', '', (string) $type);
    if ($type === '') {
        $type = 'quotation';
    }
    // Normalize legacy plural folder names
    if ($type === 'quotations') {
        $type = 'quotation';
    }
    if ($type === 'sales_orders') {
        $type = 'sales_order';
    }
    if ($type === 'dispatches') {
        $type = 'dispatch';
    }
    if ($type === 'inwards') {
        $type = 'inward';
    }
    $dir = dirname(__DIR__) . '/uploads/pdf/' . $type;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return is_dir($dir) ? $dir : '';
}

/**
 * Absolute storage path for a document PDF filename.
 *
 * @param string $type quotation|sales_order
 * @param string $docNo
 */
function crmDocumentPdfStoragePath($type, $docNo, $withoutPrice = false)
{
    $dir = crmDocumentPdfUploadDir($type);
    if ($dir === '') {
        return '';
    }
    $safe = preg_replace('/[^A-Za-z0-9_\-]+/', '_', trim((string) $docNo));
    if ($safe === '') {
        $safe = $type . '_' . date('Ymd_His');
    }
    return $dir . '/' . $safe . ($withoutPrice ? '_without_price' : '') . '.pdf';
}

/**
 * Regenerate quotation / sales order PDF with the same layout as web Print.
 * Without-price copy hides rates, amounts and totals and is stored as <no>_without_price.pdf.
 *
 * @param string $type quotation|sales_order
 * @return string Absolute path of the saved PDF, or '' on failure
 */
function crmDocumentPdfGenerate($type, $id, $withoutPrice = false)
{
    $id = (int) $id;
    if ($id <= 0 || !in_array($type, ['quotation', 'sales_order'], true)) {
        return '';
    }
    if (!function_exists('isIndiaCountryId')) {
        require_once __DIR__ . '/master_helper.php';
    }
    if ($type === 'quotation') {
        if (!function_exists('getQuotationRow')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        $row = getQuotationRow($id);
        if (!$row) {
            return '';
        }
        $docNo = (string) ($row['quotation_no'] ?? ('quotation_' . $id));
        $items = getQuotationItems($id);
        $termsHtml = sanitizeQuotationHtml($row['terms_conditions'] ?? '');
        $isProductionView = false;
    } else {
        if (!function_exists('getSalesOrderRow')) {
            require_once __DIR__ . '/sales_order_helper.php';
        }
        $row = getSalesOrderRow($id);
        if (!$row) {
            return '';
        }
        $docNo = (string) ($row['sales_order_no'] ?? ('sales_order_' . $id));
        $items = getSalesOrderItems($id);
        $termsHtml = sanitizeSalesOrderHtml($row['terms_conditions'] ?? '');
        $isProductionView = function_exists('isProductionRole') && isProductionRole();
    }

    $showGst = isIndiaCountryId((int) ($row['country_id'] ?? 0));
    $isIGST = $showGst && isIgstForCustomerState((int) ($row['state_id'] ?? 0));
    $storePath = crmDocumentPdfStoragePath($type, $docNo, $withoutPrice);
    if ($storePath === '') {
        return '';
    }
    if (is_file($storePath)) {
        @unlink($storePath);
    }
    $opts = [
        'dest' => 'F',
        'file' => $storePath,
        'is_igst' => $isIGST,
        'show_gst' => $showGst,
        'terms_html' => $isProductionView ? '' : $termsHtml,
        'hide_amounts' => $withoutPrice || $isProductionView,
        'letterhead' => true,
        'show_sign' => false,
        'embed_letterhead_img' => false,
        'watermark' => true,
    ];
    if ($type === 'quotation') {
        $opts['doc_title'] = 'QUOTATION';
        $saved = crmOutputQuotationPdf($row, $items, $opts);
    } else {
        $opts['doc_title'] = $isProductionView ? 'PRODUCTION ORDER' : 'SALES ORDER';
        $opts['meta_no_label'] = 'Sales Order No';
        $saved = crmOutputSalesOrderPdf($row, $items, $opts);
    }
    if (is_string($saved) && is_file($saved)) {
        return $saved;
    }
    return is_file($storePath) ? $storePath : '';
}

/**
 * Delete a stored document PDF if present.
 *
 * @param string $type quotation|sales_order
 * @param string $docNo
 */
function crmDocumentPdfDeleteStored($type, $docNo)
{
    $noPricePath = crmDocumentPdfStoragePath($type, $docNo, true);
    if ($noPricePath !== '' && is_file($noPricePath)) {
        @unlink($noPricePath);
    }
    $path = crmDocumentPdfStoragePath($type, $docNo);
    if ($path === '' || !is_file($path)) {
        return false;
    }
    return @unlink($path);
}

/**
 * True when a stored PDF already exists for this document.
 */
function crmDocumentPdfExists($type, $docNo)
{
    $path = crmDocumentPdfStoragePath($type, $docNo);
    return $path !== '' && is_file($path);
}

/**
 * After edit: remove stale PDF and write a fresh one (same path).
 * Only regenerates when a PDF was already generated once (or $force).
 *
 * @param string $type quotation|sales_order
 * @param int $id
 * @param bool $force
 * @return string Absolute path of new PDF, or '' if skipped/failed
 */
function crmDocumentPdfRefreshAfterSave($type, $id, $force = false)
{
    $type = $type === 'sales_orders' ? 'sales_order' : $type;
    $type = $type === 'quotations' ? 'quotation' : $type;
    $id = (int) $id;
    if ($id <= 0) {
        return '';
    }

    try {
        if ($type === 'quotation') {
            if (!function_exists('getQuotationRow')) {
                require_once __DIR__ . '/quotation_helper.php';
            }
            $row = getQuotationRow($id);
            if (!$row) {
                return '';
            }
            $docNo = (string) ($row['quotation_no'] ?? '');
            $existed = crmDocumentPdfExists('quotation', $docNo);
            if (!$force && !$existed) {
                return '';
            }
            // Drop any PDF for previous/current number, then rewrite
            if ($docNo !== '') {
                crmDocumentPdfDeleteStored('quotation', $docNo);
            }
            $items = getQuotationItems($id);
            if (!function_exists('isIndiaCountryId')) {
                require_once __DIR__ . '/master_helper.php';
            }
            $showGst = isIndiaCountryId((int) ($row['country_id'] ?? 0));
            $isIGST = $showGst && isIgstForCustomerState((int) ($row['state_id'] ?? 0));
            $termsHtml = function_exists('sanitizeQuotationHtml')
                ? sanitizeQuotationHtml($row['terms_conditions'] ?? '')
                : trim((string) ($row['terms_conditions'] ?? ''));
            $path = crmDocumentPdfStoragePath('quotation', $docNo);
            $saved = crmOutputQuotationPdf($row, $items, [
                'dest' => 'F',
                'file' => $path,
                'is_igst' => $isIGST,
                'show_gst' => $showGst,
                'terms_html' => $termsHtml,
                'letterhead' => true,
                'show_sign' => false,
                'embed_letterhead_img' => false,
                'watermark' => true,
            ]);
            return (is_string($saved) && is_file($saved)) ? $saved : (is_file($path) ? $path : '');
        }

        if ($type === 'sales_order') {
            if (!function_exists('getSalesOrderRow')) {
                require_once __DIR__ . '/sales_order_helper.php';
            }
            $row = getSalesOrderRow($id);
            if (!$row) {
                return '';
            }
            $docNo = (string) ($row['sales_order_no'] ?? '');
            $existed = crmDocumentPdfExists('sales_order', $docNo);
            if (!$force && !$existed) {
                return '';
            }
            if ($docNo !== '') {
                crmDocumentPdfDeleteStored('sales_order', $docNo);
            }
            $items = getSalesOrderItems($id);
            if (!function_exists('isIndiaCountryId')) {
                require_once __DIR__ . '/master_helper.php';
            }
            $showGst = isIndiaCountryId((int) ($row['country_id'] ?? 0));
            $isIGST = $showGst && isIgstForCustomerState((int) ($row['state_id'] ?? 0));
            $isProductionView = function_exists('isProductionRole') && isProductionRole();
            $termsHtml = function_exists('sanitizeSalesOrderHtml')
                ? sanitizeSalesOrderHtml($row['terms_conditions'] ?? '')
                : trim((string) ($row['terms_conditions'] ?? ''));
            $path = crmDocumentPdfStoragePath('sales_order', $docNo);
            $saved = crmOutputSalesOrderPdf($row, $items, [
                'dest' => 'F',
                'file' => $path,
                'is_igst' => $isIGST,
                'show_gst' => $showGst,
                'terms_html' => $isProductionView ? '' : $termsHtml,
                'doc_title' => $isProductionView ? 'PRODUCTION ORDER' : 'SALES ORDER',
                'meta_no_label' => 'Sales Order No',
                'hide_amounts' => $isProductionView,
                'letterhead' => true,
                'show_sign' => false,
                'embed_letterhead_img' => false,
                'watermark' => true,
            ]);
            return (is_string($saved) && is_file($saved)) ? $saved : (is_file($path) ? $path : '');
        }

        if ($type === 'dispatch') {
            if (!function_exists('getDispatchRow')) {
                require_once __DIR__ . '/dispatch_helper.php';
            }
            $row = getDispatchRow($id);
            if (!$row) {
                return '';
            }
            $docNo = (string) ($row['dispatch_no'] ?? '');
            $existed = crmDocumentPdfExists('dispatch', $docNo);
            if (!$force && !$existed) {
                return '';
            }
            if ($docNo !== '') {
                crmDocumentPdfDeleteStored('dispatch', $docNo);
            }
            $items = getDispatchItems($id);
            $ctx = getDispatchViewContext($row);
            $path = crmDocumentPdfStoragePath('dispatch', $docNo);
            $saved = crmOutputDispatchPdf($row, $items, [
                'dest' => 'F',
                'file' => $path,
                'letterhead' => true,
                'show_sign' => false,
                'embed_letterhead_img' => false,
                'watermark' => true,
                'context' => $ctx,
            ]);
            return (is_string($saved) && is_file($saved)) ? $saved : (is_file($path) ? $path : '');
        }

        if ($type === 'inward') {
            if (!function_exists('getInwardRow')) {
                require_once __DIR__ . '/inward_helper.php';
            }
            $row = getInwardRow($id);
            if (!$row) {
                return '';
            }
            $docNo = (string) ($row['inward_no'] ?? '');
            $existed = crmDocumentPdfExists('inward', $docNo);
            if (!$force && !$existed) {
                return '';
            }
            if ($docNo !== '') {
                crmDocumentPdfDeleteStored('inward', $docNo);
            }
            $items = getInwardItems($id);
            $path = crmDocumentPdfStoragePath('inward', $docNo);
            $saved = crmOutputInwardPdf($row, $items, [
                'dest' => 'F',
                'file' => $path,
                'letterhead' => true,
                'show_sign' => false,
                'embed_letterhead_img' => false,
                'watermark' => true,
            ]);
            return (is_string($saved) && is_file($saved)) ? $saved : (is_file($path) ? $path : '');
        }
    } catch (Throwable $e) {
        return '';
    }

    return '';
}

/**
 * Project-relative path for a stored PDF (e.g. uploads/pdf/quotation/QT-1.pdf).
 */
function crmDocumentPdfRelPath($absPath)
{
    $absPath = str_replace('\\', '/', (string) $absPath);
    $root = str_replace('\\', '/', dirname(__DIR__));
    if (strpos($absPath, $root . '/') === 0) {
        return ltrim(substr($absPath, strlen($root)), '/');
    }
    return '';
}

/**
 * Public URL for a stored PDF under uploads/pdf/…
 */
function crmDocumentPdfPublicUrl($absPath)
{
    $rel = crmDocumentPdfRelPath($absPath);
    if ($rel === '' || !is_file($absPath)) {
        return '';
    }
    if (function_exists('app_url')) {
        $url = app_url($rel);
    } else {
        $base = '';
        if (defined('APP_BASE_URL')) {
            $base = rtrim((string) APP_BASE_URL, '/');
        }
        // CLI / missing config: keep /RSmith when project lives under htdocs/RSmith
        if ($base === '' && stripos(str_replace('\\', '/', dirname(__DIR__)), '/RSmith') !== false) {
            $base = '/RSmith';
        }
        $url = ($base === '' ? '' : $base) . '/' . ltrim($rel, '/');
    }
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . (string) (@filemtime($absPath) ?: time());
    return $url;
}

/**
 * Redirect browser to the in-app PDF viewer (Company Settings favicon applies).
 * Raw /uploads/pdf/… URLs cannot set a custom tab icon in most browsers.
 */
function crmRedirectToStoredPdf($absPath)
{
    $rel = crmDocumentPdfRelPath($absPath);
    if ($rel === '' || !is_file($absPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'PDF not found.';
        exit;
    }
    $viewer = function_exists('app_url')
        ? app_url('pdf_view.php')
        : '/pdf_view.php';
    $url = $viewer
        . (strpos($viewer, '?') === false ? '?' : '&')
        . 'f=' . rawurlencode($rel)
        . '&v=' . (string) (@filemtime($absPath) ?: time());
    header('Location: ' . $url);
    exit;
}

/**
 * Stream a saved PDF file as download (from upload folder file).
 *
 * @param string $absPath
 * @param string $filename
 * @param string $disposition inline|attachment
 */
function crmStreamStoredPdf($absPath, $filename, $disposition = 'inline')
{
    if ($absPath === '' || !is_file($absPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'PDF not found.';
        exit;
    }
    $disposition = strtolower($disposition) === 'attachment' ? 'attachment' : 'inline';
    $filename = preg_replace('/[^A-Za-z0-9_\.\-]+/', '_', (string) $filename);
    if ($filename === '') {
        $filename = 'document.pdf';
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . (string) filesize($absPath));
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    readfile($absPath);
    exit;
}

/**
 * Output quotation as mPDF download/inline.
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmOutputQuotationPdf(array $row, array $items, array $opts = [])
{
    $useLh = !array_key_exists('letterhead', $opts) || !empty($opts['letterhead']);
    $buildOpts = $opts;
    if ($useLh) {
        $buildOpts['embed_letterhead_img'] = false;
        $buildOpts['show_sign'] = false;
        // Ensure letterhead header/footer assets ready
        if (function_exists('ensureCompanyLetterheadBanner')) {
            ensureCompanyLetterheadBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadFooterBanner')) {
            ensureCompanyLetterheadFooterBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadMargins')) {
            ensureCompanyLetterheadMargins();
        }
    }
    $html = crmBuildQuotationPdfHtml($row, $items, $buildOpts);
    $docNo = (string) ($row['quotation_no'] ?? 'quotation');
    $safeName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $docNo);
    $filename = 'Quotation-' . $safeName . '.pdf';

    $dest = strtoupper((string) ($opts['dest'] ?? 'F'));
    // Always save under uploads/pdf/quotation/ unless caller set file
    if (!array_key_exists('file', $opts)) {
        $storePath = crmDocumentPdfStoragePath('quotation', $docNo);
        if ($storePath !== '') {
            $opts['file'] = $storePath;
        }
    }
    // View/download are handled by caller via redirect / stream of saved file
    if ($dest === 'I' || $dest === 'D' || $dest === 'SAVE' || $dest === 'REDIRECT') {
        $dest = 'F';
    }

    $pdfOpts = [
        'dest' => $dest,
        'title' => 'Quotation ' . $docNo,
        'letterhead' => $useLh,
        'css' => crmDocumentPdfCss(),
        'watermark' => !array_key_exists('watermark', $opts) || !empty($opts['watermark']),
    ];
    foreach (['margin_top', 'margin_bottom', 'margin_left', 'margin_right', 'file', 'watermark'] as $k) {
        if (array_key_exists($k, $opts)) {
            $pdfOpts[$k] = $opts[$k];
        }
    }
    return crmMpdfOutputHtml($html, $filename, $pdfOpts);
}

/**
 * Output sales order as mPDF (reuses quotation layout).
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmOutputSalesOrderPdf(array $row, array $items, array $opts = [])
{
    $mapped = $row;
    $mapped['quotation_no'] = (string) ($row['sales_order_no'] ?? '');
    $mapped['quotation_date'] = (string) ($row['sales_order_date'] ?? '');
    $opts['doc_title'] = $opts['doc_title'] ?? 'SALES ORDER';
    $useLh = !array_key_exists('letterhead', $opts) || !empty($opts['letterhead']);
    $buildOpts = $opts;
    if ($useLh) {
        $buildOpts['embed_letterhead_img'] = false;
        $buildOpts['show_sign'] = false;
        if (function_exists('ensureCompanyLetterheadBanner')) {
            ensureCompanyLetterheadBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadFooterBanner')) {
            ensureCompanyLetterheadFooterBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadMargins')) {
            ensureCompanyLetterheadMargins();
        }
    }
    if (empty($buildOpts['meta_no_label'])) {
        $buildOpts['meta_no_label'] = 'Sales Order No';
    }
    $html = crmBuildQuotationPdfHtml($mapped, $items, $buildOpts);
    $docNo = (string) ($row['sales_order_no'] ?? 'sales-order');
    $safeName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $docNo);
    $filename = 'SalesOrder-' . $safeName . '.pdf';

    $dest = strtoupper((string) ($opts['dest'] ?? 'F'));
    if (!array_key_exists('file', $opts)) {
        $storePath = crmDocumentPdfStoragePath('sales_order', $docNo);
        if ($storePath !== '') {
            $opts['file'] = $storePath;
        }
    }
    if ($dest === 'I' || $dest === 'D' || $dest === 'SAVE' || $dest === 'REDIRECT') {
        $dest = 'F';
    }

    $pdfOpts = [
        'dest' => $dest,
        'title' => 'Sales Order ' . $docNo,
        'letterhead' => $useLh,
        'css' => crmDocumentPdfCss(),
        'watermark' => !array_key_exists('watermark', $opts) || !empty($opts['watermark']),
    ];
    foreach (['margin_top', 'margin_bottom', 'margin_left', 'margin_right', 'file', 'watermark'] as $k) {
        if (array_key_exists($k, $opts)) {
            $pdfOpts[$k] = $opts[$k];
        }
    }
    return crmMpdfOutputHtml($html, $filename, $pdfOpts);
}

/**
 * Format qty for dispatch PDF (trim trailing zeros).
 */
function crmPdfQty($q)
{
    $n = (float) $q;
    if (abs($n - round($n)) < 0.0005) {
        return (string) (int) round($n);
    }
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

/**
 * Build dispatch PDF HTML for mPDF (qty-focused — no amount columns).
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmBuildDispatchPdfHtml(array $row, array $items, array $opts = [])
{
    $title = (string) ($opts['doc_title'] ?? 'DISPATCH');
    $embedLetterheadImg = !empty($opts['embed_letterhead_img']);
    $showSign = !array_key_exists('show_sign', $opts) || !empty($opts['show_sign']);
    $lh = $embedLetterheadImg ? crmPdfLetterheadImgSrc() : '';

    $ctx = is_array($opts['context'] ?? null) ? $opts['context'] : [];
    $so = is_array($ctx['so'] ?? null) ? $ctx['so'] : [];
    $customer = is_array($ctx['customer'] ?? null) ? $ctx['customer'] : [];

    $dNo = crmPdfEsc($row['dispatch_no'] ?? '');
    $dDate = '';
    $rawDate = trim((string) ($row['dispatch_date'] ?? ''));
    if ($rawDate !== '' && strtotime($rawDate)) {
        $dDate = date('d-m-Y', strtotime($rawDate));
    }
    $soNo = trim((string) ($so['sales_order_no'] ?? ''));

    $companyName = trim((string) ($so['company_name'] ?? ($customer['company_name'] ?? '')));
    $person = trim((string) ($so['customer_name'] ?? ($customer['customer_name'] ?? ($customer['contact_person'] ?? ($row['customer_name'] ?? '')))));
    if ($companyName === '' && $person !== '') {
        $companyName = $person;
        $person = '';
    }
    $phone = trim((string) ($so['phone'] ?? ($customer['phone'] ?? '')));
    $email = trim((string) ($so['email'] ?? ($customer['email'] ?? '')));
    $gstin = trim((string) ($so['gstin'] ?? ($customer['gstin'] ?? '')));
    $transportBy = trim((string) ($row['transport_by'] ?? ($so['transport_by'] ?? '')));
    $transporterDetail = trim((string) ($row['transporter_detail'] ?? ($so['transporter_detail'] ?? '')));
    $vehicleNo = trim((string) ($row['vehicle_no'] ?? ''));
    $lrNo = trim((string) ($row['lr_no'] ?? ''));
    $transportNumber = trim((string) ($row['transport_number'] ?? ''));
    $billing = trim((string) ($so['billing_address'] ?? ($customer['billing_address'] ?? ($customer['address'] ?? ''))));
    $shipping = trim((string) ($so['shipping_address'] ?? ($customer['shipping_address'] ?? '')));
    $remarks = trim((string) ($row['remarks'] ?? ''));

    $html = '';
    if ($lh !== '') {
        $html .= '<div class="pdf-lh"><img src="' . crmPdfEsc($lh) . '" alt=""></div>';
    }

    $html .= '<table class="pdf-title-wrap" width="100%" cellspacing="0" cellpadding="0">'
        . '<tr><td class="pdf-title">' . crmPdfEsc($title) . '</td></tr></table>';

    $html .= '<table class="pdf-meta" width="100%" cellspacing="0" cellpadding="0"><tr>';
    $html .= '<td class="pdf-meta-box" width="32%"><div class="lbl">Dispatch No</div><div class="val">' . $dNo . '</div></td>';
    $html .= '<td class="pdf-meta-gap" width="2%"></td>';
    $html .= '<td class="pdf-meta-box" width="32%"><div class="lbl">Dispatch Date</div><div class="val">' . crmPdfEsc($dDate) . '</div></td>';
    $html .= '<td class="pdf-meta-gap" width="2%"></td>';
    $html .= '<td class="pdf-meta-box" width="32%"><div class="lbl">Sales Order No</div><div class="val">'
        . crmPdfEsc($soNo !== '' ? $soNo : '—') . '</div></td>';
    $html .= '</tr></table>';

    $custRows = [
        'Name' => $companyName,
        'Person' => $person,
        'Phone' => $phone,
        'Email' => $email,
        'GSTIN' => $gstin,
    ];
    $custLines = '';
    foreach ($custRows as $lbl => $val) {
        if ($val === '') {
            continue;
        }
        $custLines .= '<div class="pdf-line"><span class="pdf-line-lbl">' . crmPdfEsc($lbl) . ':</span> '
            . crmPdfEsc($val) . '</div>';
    }
    if ($custLines === '') {
        $custLines = '<div class="pdf-line">—</div>';
    }

    $delRows = [
        'Transport' => $transportBy,
        'Transporter' => $transporterDetail,
        'Vehicle No' => $vehicleNo,
        'LR No' => $lrNo,
        'Transport Number' => $transportNumber,
    ];
    $delLines = '';
    foreach ($delRows as $lbl => $val) {
        if ($val === '') {
            continue;
        }
        $delLines .= '<div class="pdf-line"><span class="pdf-line-lbl">' . crmPdfEsc($lbl) . ':</span> '
            . crmPdfEsc($val) . '</div>';
    }
    if ($delLines === '') {
        $delLines = '<div class="pdf-line">—</div>';
    }

    $html .= '<table class="pdf-2col" width="100%" cellspacing="0" cellpadding="0"><tr>';
    $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Customer Details</div>' . $custLines . '</td>';
    $html .= '<td class="pdf-gap" width="2%"></td>';
    $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Transport Details</div>' . $delLines . '</td>';
    $html .= '</tr></table>';

    if ($billing !== '' || $shipping !== '') {
        $html .= '<table class="pdf-2col" width="100%" cellspacing="0" cellpadding="0"><tr>';
        $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Billing Address</div><div>'
            . nl2br(crmPdfEsc($billing !== '' ? $billing : '—')) . '</div></td>';
        $html .= '<td class="pdf-gap" width="2%"></td>';
        $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Shipping Address</div><div>'
            . nl2br(crmPdfEsc($shipping !== '' ? $shipping : '—')) . '</div></td>';
        $html .= '</tr></table>';
    }

    $html .= '<table class="pdf-items" width="100%" cellspacing="0" cellpadding="0">';
    $html .= '<thead><tr>'
        . '<th width="8%" align="center">Sr.</th>'
        . '<th width="34%" align="left">Item</th>'
        . '<th width="26%" align="left">Description</th>'
        . '<th width="12%" align="left">HSN</th>'
        . '<th width="10%" align="left">Unit</th>'
        . '<th width="10%" align="right">Qty</th>'
        . '</tr></thead><tbody>';

    if ($items === []) {
        $html .= '<tr><td colspan="6" align="center">No items</td></tr>';
    } else {
        foreach ($items as $i => $it) {
            $name = trim((string) ($it['product_name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($it['so_product_name'] ?? ''));
            }
            $html .= '<tr>';
            $html .= '<td align="center">' . ($i + 1) . '</td>';
            $html .= '<td class="pdf-prod">' . crmPdfProductCellHtml($it, $name) . '</td>';
            $html .= '<td>' . crmPdfEsc($it['description'] ?? '') . '</td>';
            $html .= '<td>' . crmPdfEsc($it['hsn'] ?? '') . '</td>';
            $html .= '<td>' . crmPdfEsc($it['unit'] ?? '') . '</td>';
            $html .= '<td align="right">' . crmPdfEsc(crmPdfQty($it['qty'] ?? 0)) . '</td>';
            $html .= '</tr>';
        }
    }
    $html .= '</tbody></table>';

    if ($remarks !== '') {
        $html .= '<div class="pdf-sec"><div class="pdf-sec-title">Note</div><div class="pdf-sec-body">'
            . nl2br(crmPdfEsc($remarks)) . '</div></div>';
    }

    if ($showSign) {
        $html .= '<table class="pdf-sign" width="100%" cellspacing="0" cellpadding="0"><tr>';
        $html .= '<td width="55%"></td>';
        $html .= '<td width="45%" align="center"><div class="pdf-sign-line">Authorized Signature</div></td>';
        $html .= '</tr></table>';
    }

    return $html;
}

/**
 * Output dispatch as mPDF — save under uploads/pdf/dispatch/.
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmOutputDispatchPdf(array $row, array $items, array $opts = [])
{
    $useLh = !array_key_exists('letterhead', $opts) || !empty($opts['letterhead']);
    $buildOpts = $opts;
    if ($useLh) {
        $buildOpts['embed_letterhead_img'] = false;
        $buildOpts['show_sign'] = false;
        if (function_exists('ensureCompanyLetterheadBanner')) {
            ensureCompanyLetterheadBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadFooterBanner')) {
            ensureCompanyLetterheadFooterBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadMargins')) {
            ensureCompanyLetterheadMargins();
        }
    }
    if (empty($buildOpts['context']) && function_exists('getDispatchViewContext')) {
        $buildOpts['context'] = getDispatchViewContext($row);
    }
    $html = crmBuildDispatchPdfHtml($row, $items, $buildOpts);
    $docNo = (string) ($row['dispatch_no'] ?? 'dispatch');
    $safeName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $docNo);
    $filename = 'Dispatch-' . $safeName . '.pdf';

    $dest = strtoupper((string) ($opts['dest'] ?? 'F'));
    if (!array_key_exists('file', $opts)) {
        $storePath = crmDocumentPdfStoragePath('dispatch', $docNo);
        if ($storePath !== '') {
            $opts['file'] = $storePath;
        }
    }
    if ($dest === 'I' || $dest === 'D' || $dest === 'SAVE' || $dest === 'REDIRECT') {
        $dest = 'F';
    }

    $pdfOpts = [
        'dest' => $dest,
        'title' => 'Dispatch ' . $docNo,
        'letterhead' => $useLh,
        'css' => crmDocumentPdfCss(),
        'watermark' => !array_key_exists('watermark', $opts) || !empty($opts['watermark']),
    ];
    foreach (['margin_top', 'margin_bottom', 'margin_left', 'margin_right', 'file', 'watermark'] as $k) {
        if (array_key_exists($k, $opts)) {
            $pdfOpts[$k] = $opts[$k];
        }
    }
    return crmMpdfOutputHtml($html, $filename, $pdfOpts);
}

/**
 * Build inward PDF HTML for mPDF (vendor + qty items).
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmBuildInwardPdfHtml(array $row, array $items, array $opts = [])
{
    $title = (string) ($opts['doc_title'] ?? 'INWARD');
    $embedLetterheadImg = !empty($opts['embed_letterhead_img']);
    $showSign = !array_key_exists('show_sign', $opts) || !empty($opts['show_sign']);
    $lh = $embedLetterheadImg ? crmPdfLetterheadImgSrc() : '';

    $vendor = is_array($opts['vendor'] ?? null) ? $opts['vendor'] : [];
    $poNo = trim((string) ($opts['po_no'] ?? ''));

    $inNo = crmPdfEsc($row['inward_no'] ?? '');
    $inDate = '';
    $rawDate = trim((string) ($row['inward_date'] ?? ''));
    if ($rawDate !== '' && strtotime($rawDate)) {
        $inDate = date('d-m-Y', strtotime($rawDate));
    }

    $vendorName = trim((string) ($row['vendor_name'] ?? ''));
    if ($vendorName === '') {
        $vendorName = trim((string) ($vendor['name'] ?? ''));
        if ($vendorName === '') {
            $vendorName = trim((string) ($vendor['company_name'] ?? ''));
        }
    }
    $vendorPhone = trim((string) ($vendor['phone'] ?? ''));
    $vendorAddress = trim((string) ($vendor['address'] ?? ''));
    $vendorGstin = strtoupper(trim((string) ($vendor['gstin'] ?? '')));
    $transportBy = trim((string) ($row['transport_by'] ?? ''));
    $transporterDetail = trim((string) ($row['transporter_detail'] ?? ''));
    $remarks = trim((string) ($row['remarks'] ?? ''));

    $html = '';
    if ($lh !== '') {
        $html .= '<div class="pdf-lh"><img src="' . crmPdfEsc($lh) . '" alt=""></div>';
    }

    $html .= '<table class="pdf-title-wrap" width="100%" cellspacing="0" cellpadding="0">'
        . '<tr><td class="pdf-title">' . crmPdfEsc($title) . '</td></tr></table>';

    $html .= '<table class="pdf-meta" width="100%" cellspacing="0" cellpadding="0"><tr>';
    $html .= '<td class="pdf-meta-box" width="32%"><div class="lbl">Inward No</div><div class="val">' . $inNo . '</div></td>';
    $html .= '<td class="pdf-meta-gap" width="2%"></td>';
    $html .= '<td class="pdf-meta-box" width="32%"><div class="lbl">Inward Date</div><div class="val">' . crmPdfEsc($inDate) . '</div></td>';
    $html .= '<td class="pdf-meta-gap" width="2%"></td>';
    $html .= '<td class="pdf-meta-box" width="32%"><div class="lbl">PO No</div><div class="val">'
        . crmPdfEsc($poNo !== '' ? $poNo : '—') . '</div></td>';
    $html .= '</tr></table>';

    $vendorRows = [
        'Name' => $vendorName,
        'Phone' => $vendorPhone,
        'Address' => $vendorAddress,
        'GSTIN' => $vendorGstin,
    ];
    $vendorLines = '';
    foreach ($vendorRows as $lbl => $val) {
        if ($val === '') {
            continue;
        }
        $vendorLines .= '<div class="pdf-line"><span class="pdf-line-lbl">' . crmPdfEsc($lbl) . ':</span> '
            . crmPdfEsc($val) . '</div>';
    }
    if ($vendorLines === '') {
        $vendorLines = '<div class="pdf-line">—</div>';
    }

    $transportRows = [
        'Transport' => $transportBy,
        'Transporter' => $transporterDetail,
    ];
    $transportLines = '';
    foreach ($transportRows as $lbl => $val) {
        if ($val === '') {
            continue;
        }
        $transportLines .= '<div class="pdf-line"><span class="pdf-line-lbl">' . crmPdfEsc($lbl) . ':</span> '
            . crmPdfEsc($val) . '</div>';
    }
    if ($transportLines === '') {
        $transportLines = '<div class="pdf-line">—</div>';
    }

    $html .= '<table class="pdf-2col" width="100%" cellspacing="0" cellpadding="0"><tr>';
    $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Vendor Details</div>' . $vendorLines . '</td>';
    $html .= '<td class="pdf-gap" width="2%"></td>';
    $html .= '<td class="pdf-box" width="49%"><div class="pdf-box-title">Transport Details</div>' . $transportLines . '</td>';
    $html .= '</tr></table>';

    $html .= '<table class="pdf-items" width="100%" cellspacing="0" cellpadding="0">';
    $html .= '<thead><tr>'
        . '<th width="8%" align="center">Sr.</th>'
        . '<th width="40%" align="left">Item</th>'
        . '<th width="28%" align="left">Description</th>'
        . '<th width="12%" align="left">Unit</th>'
        . '<th width="12%" align="right">Inward Qty</th>'
        . '</tr></thead><tbody>';

    if ($items === []) {
        $html .= '<tr><td colspan="5" align="center">No items</td></tr>';
    } else {
        foreach ($items as $i => $it) {
            $html .= '<tr>';
            $html .= '<td align="center">' . ($i + 1) . '</td>';
            $html .= '<td class="pdf-prod">' . crmPdfProductCellHtml($it) . '</td>';
            $html .= '<td>' . crmPdfEsc($it['product_description'] ?? '') . '</td>';
            $html .= '<td>' . crmPdfEsc($it['unit'] ?? '') . '</td>';
            $html .= '<td align="right">' . crmPdfEsc(crmPdfQty($it['qty'] ?? 0)) . '</td>';
            $html .= '</tr>';
        }
    }
    $html .= '</tbody></table>';

    if ($remarks !== '') {
        $html .= '<div class="pdf-sec"><div class="pdf-sec-title">Remarks</div><div class="pdf-sec-body">'
            . nl2br(crmPdfEsc($remarks)) . '</div></div>';
    }

    if ($showSign) {
        $html .= '<table class="pdf-sign" width="100%" cellspacing="0" cellpadding="0"><tr>';
        $html .= '<td width="55%"></td>';
        $html .= '<td width="45%" align="center"><div class="pdf-sign-line">Authorized Signature</div></td>';
        $html .= '</tr></table>';
    }

    return $html;
}

/**
 * Output inward as mPDF — save under uploads/pdf/inward/.
 *
 * @param array<string,mixed> $row
 * @param array<int,array<string,mixed>> $items
 * @param array<string,mixed> $opts
 */
function crmOutputInwardPdf(array $row, array $items, array $opts = [])
{
    $useLh = !array_key_exists('letterhead', $opts) || !empty($opts['letterhead']);
    $buildOpts = $opts;
    if ($useLh) {
        $buildOpts['embed_letterhead_img'] = false;
        $buildOpts['show_sign'] = false;
        if (function_exists('ensureCompanyLetterheadBanner')) {
            ensureCompanyLetterheadBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadFooterBanner')) {
            ensureCompanyLetterheadFooterBanner(false);
        }
        if (function_exists('ensureCompanyLetterheadMargins')) {
            ensureCompanyLetterheadMargins();
        }
    }

    // Vendor + PO context
    if (empty($buildOpts['vendor']) && (int) ($row['vendor_id'] ?? 0) > 0) {
        if (!function_exists('getVendorRow')) {
            require_once __DIR__ . '/vendor_helper.php';
        }
        $v = getVendorRow((int) $row['vendor_id']);
        if ($v) {
            $buildOpts['vendor'] = $v;
        }
    }
    if (empty($buildOpts['po_no']) && (int) ($row['purchase_order_id'] ?? 0) > 0) {
        $conn = getDBConnection();
        if (function_exists('dbTableExists') && dbTableExists($conn, 'purchase_orders')) {
            $pres = $conn->query(
                'SELECT po_no FROM purchase_orders WHERE id = ' . (int) $row['purchase_order_id'] . ' LIMIT 1'
            );
            if ($pres && ($prow = $pres->fetch_assoc())) {
                $buildOpts['po_no'] = (string) ($prow['po_no'] ?? '');
            }
        }
    }

    $html = crmBuildInwardPdfHtml($row, $items, $buildOpts);
    $docNo = (string) ($row['inward_no'] ?? 'inward');
    $safeName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $docNo);
    $filename = 'Inward-' . $safeName . '.pdf';

    $dest = strtoupper((string) ($opts['dest'] ?? 'F'));
    if (!array_key_exists('file', $opts)) {
        $storePath = crmDocumentPdfStoragePath('inward', $docNo);
        if ($storePath !== '') {
            $opts['file'] = $storePath;
        }
    }
    if ($dest === 'I' || $dest === 'D' || $dest === 'SAVE' || $dest === 'REDIRECT') {
        $dest = 'F';
    }

    $pdfOpts = [
        'dest' => $dest,
        'title' => 'Inward ' . $docNo,
        'letterhead' => $useLh,
        'css' => crmDocumentPdfCss(),
        'watermark' => !array_key_exists('watermark', $opts) || !empty($opts['watermark']),
    ];
    foreach (['margin_top', 'margin_bottom', 'margin_left', 'margin_right', 'file', 'watermark'] as $k) {
        if (array_key_exists($k, $opts)) {
            $pdfOpts[$k] = $opts[$k];
        }
    }
    return crmMpdfOutputHtml($html, $filename, $pdfOpts);
}
